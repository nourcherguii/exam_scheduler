<?php

require_once __DIR__ . '/Database.php';

class ExamScheduler {
    private $db;
    
    // Time slots configuration
    private $timeSlots = [
        ['start' => '08:00', 'end' => '09:30'],
        ['start' => '09:40', 'end' => '11:10'],
        ['start' => '11:20', 'end' => '12:50'],
        ['start' => '13:00', 'end' => '14:30'],
        ['start' => '14:40', 'end' => '16:10']
    ];
    
    private $examDuration = 90; // minutes
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }
    
    /**
     * Generate complete exam schedule for a specialty, level, and semester
     */
    public function generateSchedule($specialite_id, $niveau_id, $semestre_id, $start_date = null) {
        return $this->generateScheduleWithPriority($specialite_id, $niveau_id, $semestre_id, $start_date, null);
    }
    
    /**
     * Generate complete exam schedule with time slot priority
     * @param int $preferred_slot Preferred time slot index (0-4), null for no preference
     * @param array $global_prof_tracking Global professor tracking from previous semesters
     * @param array $global_prof_slots Global professor slot tracking (who's in which time slot)
     */
    public function generateScheduleWithPriority($specialite_id, $niveau_id, $semestre_id, $start_date = null, $preferred_slot = null, &$global_prof_tracking = null, &$global_prof_slots = null) {
        try {
            if (!$start_date) {
                $start_date = date('Y-m-d', strtotime('+7 days')); // Default: 7 days from now
            }
            
            // 1. Get all required data
            $data = $this->getScheduleData($specialite_id, $niveau_id, $semestre_id);
            
            if (empty($data['groups']) || empty($data['modules'])) {
                $groups_count = isset($data['debug_info']) ? $data['debug_info']['groups_count'] : 0;
                $modules_count = isset($data['debug_info']) ? $data['debug_info']['modules_count'] : 0;
                
                $message = "Données insuffisantes: ";
                if ($groups_count == 0 && $modules_count == 0) {
                    $message .= "aucun groupe et aucun module trouvé";
                } elseif ($groups_count == 0) {
                    $message .= "aucun groupe trouvé ($modules_count module(s) disponible(s))";
                } else {
                    $message .= "aucun module trouvé ($groups_count groupe(s) disponible(s))";
                }
                
                return ['success' => false, 'message' => $message, 'debug' => $data['debug_info'] ?? []];
            }
            
            // 2. Get student counts per group
            $data['group_students'] = $this->getGroupStudentCounts($data['groups']);
        
            // 3. Get available batiments
            $data['batiments'] = $this->getAvailableBatiments();
            
            // 4. Get available professors
            $data['professeurs'] = $this->getAvailableProfessors($data['departement_id']);
            
            // 5. Clear existing schedule for this semestre
            $this->clearSchedule($semestre_id);
            
            // 6. Generate schedule with priority
            $schedule = $this->createScheduleWithPriority($data, $start_date, $preferred_slot, $global_prof_tracking, $global_prof_slots);
            
            // 7. Insert into database
            $inserted = $this->insertSchedule($schedule);
            
            return [
                'success' => true,
                'schedule' => $schedule,
                'inserted' => $inserted,
                'summary' => $this->generateSummary($schedule),
                'prof_tracking' => $global_prof_tracking  // Return updated tracking
            ];
        } catch (PDOException $e) {
            error_log("Database error in generateScheduleWithPriority: " . $e->getMessage());
            return ['success' => false, 'message' => 'Erreur de base de données: ' . $e->getMessage()];
        } catch (Exception $e) {
            error_log("Error in generateScheduleWithPriority: " . $e->getMessage());
            return ['success' => false, 'message' => 'Erreur: ' . $e->getMessage()];
        }
    }
    
    /**
     * Get all data needed for scheduling
     */
    private function getScheduleData($specialite_id, $niveau_id, $semestre_id) {
        // Get specialty info
        $stmt = $this->db->prepare("
            SELECT s.*, n.id as niveau_id, n.nom as niveau_nom, 
                   f.id as formation_id, f.nom as formation_nom,
                   d.id as departement_id, d.nom as departement_nom
            FROM specialites s
            JOIN niveaux n ON s.niveau_id = n.id
            JOIN formations f ON n.formation_id = f.id
            JOIN departements d ON f.departement_id = d.id
            WHERE s.id = ? AND n.id = ?
        ");
        $stmt->execute([$specialite_id, $niveau_id]);
        $specialite = $stmt->fetch();
        
        if (!$specialite) {
            return [];
        }
        
        // Get semester info
        $stmt = $this->db->prepare("SELECT * FROM semestres WHERE id = ? AND specialite_id = ?");
        $stmt->execute([$semestre_id, $specialite_id]);
        $semestre = $stmt->fetch();
        
        if (!$semestre) {
            return [];
        }
        
        // Get all groups for this specialty
        $stmt = $this->db->prepare("
            SELECT g.*, sec.nom as section_nom
            FROM groupes g
            JOIN sections sec ON g.section_id = sec.id
            WHERE sec.specialite_id = ?
            ORDER BY g.nom
        ");
        $stmt->execute([$specialite_id]);
        $groups = $stmt->fetchAll();
        
        // Get all modules for this semester
        $stmt = $this->db->prepare("
            SELECT * FROM modules WHERE semestre_id = ?
            ORDER BY nom
        ");
        $stmt->execute([$semestre_id]);
        $modules = $stmt->fetchAll();
        
        // Log what we found for debugging
        error_log("ExamScheduler - Specialty ID: $specialite_id, Semester ID: $semestre_id");
        error_log("  Found " . count($groups) . " groups");
        error_log("  Found " . count($modules) . " modules");
        
        return [
            'specialite' => $specialite,
            'semestre' => $semestre,
            'groups' => $groups,
            'modules' => $modules,
            'departement_id' => $specialite['departement_id'],
            'debug_info' => [
                'groups_count' => count($groups),
                'modules_count' => count($modules)
            ]
        ];
    }
    
    /**
     * Get student count per group
     */
    private function getGroupStudentCounts($groups) {
        $counts = [];
        foreach ($groups as $group) {
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM etudiants WHERE groupe_id = ?");
            $stmt->execute([$group['id']]);
            $counts[$group['id']] = $stmt->fetchColumn();
        }
        return $counts;
    }
    
    /**
     * Get available batiments
     */
    private function getAvailableBatiments() {
        $stmt = $this->db->prepare("SELECT * FROM batiments ORDER BY type DESC, capacite DESC");
        $stmt->execute();
        return $stmt->fetchAll();
    }
    
    /**
     * Get available professors (ONLY department professors - no mixing!)
     */
    private function getAvailableProfessors($departement_id) {
        // ONLY get professors from this department - no mixing with other departments
        $stmt = $this->db->prepare("
            SELECT p.* FROM professeurs p
            WHERE p.departement_id = ?
            ORDER BY p.nom, p.prenom
        ");
        $stmt->execute([$departement_id]);
        return $stmt->fetchAll();
    }
    
    /**
     * Check if batiment is already reserved in database at given datetime
     */
    private function isBatimentReserved($batiment_id, $datetime) {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as count
            FROM examens_groupes eg
            JOIN examens e ON eg.examen_id = e.id
            WHERE eg.batiment_id = ?
            AND e.date_heure = ?
        ");
        $stmt->execute([$batiment_id, $datetime]);
        $result = $stmt->fetch();
        return $result['count'] > 0;
    }
    
    /**
     * Create optimized schedule
     */
    private function createSchedule($data, $start_date) {
        return $this->createScheduleWithPriority($data, $start_date, null);
    }
    
    /**
     * Create schedule with time slot priority
     * @param int $preferred_slot Preferred time slot index (0-4), null for no preference
     * @param array $global_prof_tracking Global professor tracking from department-wide generation
     * @param array $global_prof_slots Global professor slot tracking (who's in which time slot)
     */
    private function createScheduleWithPriority($data, $start_date, $preferred_slot = null, &$global_prof_tracking = null, &$global_prof_slots = null) {
        $schedule = [];
        $current_date = $start_date;
        $day_index = 0;
        
        // Track constraints
        $group_exams_per_day = []; // Track exams per group per day
        
        // Use global tracking if provided, otherwise create local tracking
        if ($global_prof_tracking === null) {
            $global_prof_tracking = [];
        }
        $prof_exams_per_day = &$global_prof_tracking; // Reference to global tracking
        $batiment_usage = []; // Track batiment usage per time slot
        
        // Use global slot tracking if provided, otherwise create local tracking
        if ($global_prof_slots === null) {
            $global_prof_slots = [];
        }
        $prof_usage_per_slot = &$global_prof_slots; // Reference to global slot tracking
        
        // Group modules by scheduling priority (same module = same time)
        $module_groups = [];
        foreach ($data['modules'] as $module) {
            $module_groups[$module['id']] = [
                'module' => $module,
                'groups' => $data['groups'] // All groups take same module exam at same time
            ];
        }
        
        // Process each module
        foreach ($module_groups as $module_id => $module_data) {
            $module = $module_data['module'];
            $groups = $module_data['groups'];
            
            // Calculate total students for this module exam
            $total_students = 0;
            foreach ($groups as $group) {
                $total_students += $data['group_students'][$group['id']];
            }
            
            // Find suitable time slot and batiment
            $scheduled = false;
            $attempts = 0;
            $max_attempts = 30; // Max days to try
            
            while (!$scheduled && $attempts < $max_attempts) {
                $check_date = date('Y-m-d', strtotime($start_date . " + $day_index days"));
                
                // Determine slot order based on priority
                $slot_order = range(0, count($this->timeSlots) - 1);
                if ($preferred_slot !== null) {
                    // Prioritize the preferred slot, then try others
                    $slot_order = [$preferred_slot];
                    foreach (range(0, count($this->timeSlots) - 1) as $i) {
                        if ($i !== $preferred_slot) {
                            $slot_order[] = $i;
                        }
                    }
                }
                
                // Try each time slot in priority order
                foreach ($slot_order as $slot_index) {
                    $slot = $this->timeSlots[$slot_index];
                    $datetime = $check_date . ' ' . $slot['start'];
                    $slot_key = $check_date . '_' . $slot_index;
                    
                    // Check if any group already has exam at this time
                    $conflict = false;
                    foreach ($groups as $group) {
                        if (isset($group_exams_per_day[$group['id']][$check_date])) {
                            $conflict = true;
                            break;
                        }
                    }
                    
                    if ($conflict) {
                        continue; // Try next slot
                    }
                    
                    // Find suitable batiment(s)
                    $batiment_assignment = $this->assignBatiments(
                        $groups,
                        $data['group_students'],
                        $data['batiments'],
                        $total_students,
                        $batiment_usage,
                        $slot_key,
                        $datetime  // Pass datetime for database checking
                    );
                    
                    if ($batiment_assignment) {
                        // Assign professors with global slot tracking
                        $prof_assignment = $this->assignProfessors(
                            $batiment_assignment,
                            $data['professeurs'],
                            $prof_exams_per_day,
                            $check_date,
                            $data['departement_id'],
                            $prof_usage_per_slot,
                            $slot_key
                        );
                        
                        if ($prof_assignment) {
                            // Schedule this exam
                            $exam_entry = [
                                'module_id' => $module_id,
                                'module_nom' => $module['nom'],
                                'date' => $check_date,
                                'time_slot' => $slot,
                                'datetime' => $datetime,
                                'groups' => [],
                                'batiments' => $batiment_assignment,
                                'professeurs' => $prof_assignment
                            ];
                            
                            foreach ($groups as $group) {
                                $exam_entry['groups'][] = [
                                    'id' => $group['id'],
                                    'nom' => $group['nom'],
                                    'students' => $data['group_students'][$group['id']]
                                ];
                                
                                // Mark group as having exam this day
                                if (!isset($group_exams_per_day[$group['id']])) {
                                    $group_exams_per_day[$group['id']] = [];
                                }
                                $group_exams_per_day[$group['id']][$check_date] = true;
                            }
                            
                            // Update professor usage (count EACH batiment assignment separately)
                            // If prof assigned to 2 batiments in same exam = 2 surveillances
                            foreach ($prof_assignment as $bat_id => $profs) {
                                foreach ($profs as $prof_id) {
                                    if (!isset($prof_exams_per_day[$prof_id])) {
                                        $prof_exams_per_day[$prof_id] = [];
                                    }
                                    if (!isset($prof_exams_per_day[$prof_id][$check_date])) {
                                        $prof_exams_per_day[$prof_id][$check_date] = 0;
                                    }
                                    $prof_exams_per_day[$prof_id][$check_date]++;
                                    
                                    // Also update global tracking
                                    if (!isset($global_prof_tracking[$prof_id])) {
                                        $global_prof_tracking[$prof_id] = [
                                            'total' => 0,
                                            'dates' => []
                                        ];
                                    }
                                    if (!isset($global_prof_tracking[$prof_id]['dates'])) {
                                        $global_prof_tracking[$prof_id]['dates'] = [];
                                    }
                                    $global_prof_tracking[$prof_id]['total']++;
                                    if (!in_array($check_date, $global_prof_tracking[$prof_id]['dates'])) {
                                        $global_prof_tracking[$prof_id]['dates'][] = $check_date;
                                    }
                                }
                            }
                            
                            // Update batiment usage
                            foreach ($batiment_assignment as $bat_id => $groups_in_bat) {
                                if (!isset($batiment_usage[$slot_key])) {
                                    $batiment_usage[$slot_key] = [];
                                }
                                $batiment_usage[$slot_key][$bat_id] = true;
                            }
                            
                            $schedule[] = $exam_entry;
                            $scheduled = true;
                            break; // Move to next module
                        }
                    }
                }
                
                if (!$scheduled) {
                    $day_index++;
                    $attempts++;
                }
            }
            
            if (!$scheduled) {
                // Could not schedule - provide detailed error
                $reason = "Impossible de planifier après $attempts tentatives";
                if ($batiment_assignment === null) {
                    $reason .= " - PAS ASSEZ DE SALLES DISPONIBLES";
                } elseif ($prof_assignment === null) {
                    $reason .= " - PAS ASSEZ DE SURVEILLANTS DISPONIBLES";
                }
                error_log("ERROR: Module '{$module['nom']}' (ID: $module_id): $reason");
            }
        }
        
        return $schedule;
    }
    
    /**
     * Assign batiments to groups for an exam
     * STRATEGY: Each group = 20 students, Each salle = 20, Each amphi = 60
     * - Always put EXACTLY 3 groups per amphi (60 students, no waste)
     * - Remaining groups (1 or 2) go to salles (1 group per salle)
     */
    private function assignBatiments($groups, $group_students, $batiments, $total_students, $batiment_usage, $slot_key, $datetime = null) {
        $assignment = [];
        $assigned_groups = [];
        
        // Separate salle and amphi
        $salles = array_filter($batiments, fn($b) => $b['type'] === 'salle');
        $amphis = array_filter($batiments, fn($b) => $b['type'] === 'amphi');
        
        // Calculate optimal distribution: 3 groups per amphi, remainder in salles
        $total_groups = count($groups);
        $amphi_needed = intdiv($total_groups, 3);  // How many amphis needed (each takes 3 groups)
        $salle_needed = $total_groups % 3;         // Remaining groups (0, 1, or 2)
        
        // Assign groups to amphis (EXACTLY 3 groups each)
        $amphi_count = 0;
        foreach ($amphis as $amphi) {
            if ($amphi_count >= $amphi_needed) break;
            
            // Check if amphi is available in memory
            if (isset($batiment_usage[$slot_key][$amphi['id']])) {
                continue;
            }
            
            // Check if amphi is already reserved in database
            if ($datetime && $this->isBatimentReserved($amphi['id'], $datetime)) {
                continue;
            }
            
            // Assign EXACTLY 3 groups to this amphi
            $groups_in_amphi = [];
            for ($i = 0; $i < 3; $i++) {
                $group_index = ($amphi_count * 3) + $i;
                if ($group_index < count($groups)) {
                    $groups_in_amphi[] = $groups[$group_index]['id'];
                    $assigned_groups[] = $groups[$group_index]['id'];
                }
            }
            
            if (count($groups_in_amphi) === 3) {
                $assignment[$amphi['id']] = [
                    'batiment' => $amphi,
                    'groups' => $groups_in_amphi,
                    'students' => 60  // Always 3 groups × 20 students
                ];
                $amphi_count++;
            }
        }
        
        // Assign remaining groups to salles (1 group per salle)
        $remaining_group_indices = [];
        for ($i = $amphi_count * 3; $i < count($groups); $i++) {
            $remaining_group_indices[] = $i;
        }
        
        $salle_count = 0;
        foreach ($salles as $salle) {
            if ($salle_count >= count($remaining_group_indices)) break;
            
            // Check if salle is available in memory
            if (isset($batiment_usage[$slot_key][$salle['id']])) {
                continue;
            }
            
            // Check if salle is already reserved in database
            if ($datetime && $this->isBatimentReserved($salle['id'], $datetime)) {
                continue;
            }
            
            // Assign EXACTLY 1 group to this salle (20 students)
            $group_index = $remaining_group_indices[$salle_count];
            $group = $groups[$group_index];
            
            $assignment[$salle['id']] = [
                'batiment' => $salle,
                'groups' => [$group['id']],
                'students' => 20  // Always 1 group × 20 students
            ];
            $assigned_groups[] = $group['id'];
            $salle_count++;
        }
        
        // Check if all groups are assigned
        if (count($assigned_groups) === count($groups)) {
            return $assignment;
        }
        
        // Generate detailed error message
        $unassigned_count = count($groups) - count($assigned_groups);
        error_log("ROOM SHORTAGE: Could not assign $unassigned_count group(s)");
        error_log("  Needed: $amphi_needed amphi(s) + $salle_needed salle(s)");
        error_log("  Available: " . count($amphis) . " amphi(s), " . count($salles) . " salle(s)");
        error_log("  Assigned: " . count($assigned_groups) . "/" . count($groups) . " groups");
        
        return null; // NO ROOMS AVAILABLE
    }
    
    /**
     * Assign professors to batiments
     */
    private function assignProfessors($batiment_assignment, $professeurs, $prof_exams_per_day, $date, $departement_id, &$prof_usage_per_slot, $slot_key) {
        $assignment = [];
        
        // Initialize global slot tracking for this slot if not exists
        if (!isset($prof_usage_per_slot[$slot_key])) {
            $prof_usage_per_slot[$slot_key] = [];
        }
        
        foreach ($batiment_assignment as $bat_id => $bat_data) {
            $batiment = $bat_data['batiment'];
            
            // Determine number of professors needed: 2 for amphi, 1 for salle
            $num_profs_needed = ($batiment['type'] === 'amphi') ? 2 : 1;
            
            // CONSOLIDATION: Max days to 3 FIRST, then prefer high totals
            // Re-sort before EACH batiment assignment
            usort($professeurs, function($a, $b) use ($prof_exams_per_day, $date, $prof_usage_per_slot, $slot_key) {
                $today_a = $prof_exams_per_day[$a['id']][$date] ?? 0;
                $today_b = $prof_exams_per_day[$b['id']][$date] ?? 0;
                
                // Block those at DAILY limit (3 per day) - MUST BE FIRST
                if ($today_a >= 3) return 1;
                if ($today_b >= 3) return -1;
                
                // Block those already used in THIS time slot
                $in_slot_a = in_array($a['id'], $prof_usage_per_slot[$slot_key] ?? []);
                $in_slot_b = in_array($b['id'], $prof_usage_per_slot[$slot_key] ?? []);
                if ($in_slot_a) return 1;
                if ($in_slot_b) return -1;
                
                // Calculate TOTAL
                $total_a = array_sum($prof_exams_per_day[$a['id']] ?? []);
                $total_b = array_sum($prof_exams_per_day[$b['id']] ?? []);
                
                // PRIMARY: Prefer those with work TODAY (max their day to 3!)
                if ($today_a > 0 && $today_b == 0) return -1;
                if ($today_b > 0 && $today_a == 0) return 1;
                
                // SECONDARY: Both have work today OR both have 0 -> prefer MORE total (consolidate)
                if ($total_a != $total_b) {
                    return $total_b - $total_a; // HIGHER first
                }
                
                // TERTIARY: Same total -> prefer more today (max within day)
                if ($today_a != $today_b) {
                    return $today_b - $today_a; // HIGHER first
                }
                
                // QUATERNARY: Lower ID (consistent ordering)
                return $a['id'] - $b['id'];
            });
            
            // Find professors - pick those with least total work
            $assigned_profs = [];
            foreach ($professeurs as $prof) {
                if (count($assigned_profs) >= $num_profs_needed) break;
                
                // Skip if already used in THIS time slot GLOBALLY (across all exams)
                if (in_array($prof['id'], $prof_usage_per_slot[$slot_key])) continue;
                
                // Check daily count (only limit: 3 per day)
                $daily_count = $prof_exams_per_day[$prof['id']][$date] ?? 0;
                if ($daily_count >= 3) continue;
                
                $assigned_profs[] = $prof['id'];
                $prof_usage_per_slot[$slot_key][] = $prof['id']; // Mark as used in this slot GLOBALLY
            }
            
            if (count($assigned_profs) < $num_profs_needed) {
                return null; // Not enough professors
            }
            
            $assignment[$bat_id] = $assigned_profs;
        }
        
        return $assignment;
    }
    
    /**
     * Clear existing schedule for a semestre
     */
    private function clearSchedule($semestre_id) {
        try {
            // Get all module IDs for this semestre
            $stmt = $this->db->prepare("SELECT id FROM modules WHERE semestre_id = ?");
            $stmt->execute([$semestre_id]);
            $module_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (empty($module_ids)) {
                return;
            }
            
            $placeholders = str_repeat('?,', count($module_ids) - 1) . '?';
            
            // Delete exams and related data (CASCADE will handle examens_groupes and examens_professeurs)
            $stmt = $this->db->prepare("DELETE FROM examens WHERE module_id IN ($placeholders)");
            $stmt->execute($module_ids);
            
        } catch (PDOException $e) {
            error_log("Error clearing schedule: " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Insert schedule into database
     */
    private function insertSchedule($schedule) {
        $inserted = [];
        
        try {
            $this->db->beginTransaction();
            
            foreach ($schedule as $exam) {
                // Insert exam
                $stmt = $this->db->prepare("
                    INSERT INTO examens (module_id, date_heure, duree_minutes, type)
                    VALUES (?, ?, ?, 'normal')
                ");
                $stmt->execute([
                    $exam['module_id'],
                    $exam['datetime'],
                    $this->examDuration
                ]);
                $examen_id = $this->db->lastInsertId();
                
                // Insert exam-group-batiment assignments
                foreach ($exam['batiments'] as $bat_id => $bat_data) {
                    foreach ($bat_data['groups'] as $groupe_id) {
                        $stmt = $this->db->prepare("
                            INSERT INTO examens_groupes (examen_id, groupe_id, batiment_id)
                            VALUES (?, ?, ?)
                        ");
                        $stmt->execute([$examen_id, $groupe_id, $bat_id]);
                        $examens_groupe_id = $this->db->lastInsertId();
                        
                        // Insert professor assignments
                        if (isset($exam['professeurs'][$bat_id])) {
                            foreach ($exam['professeurs'][$bat_id] as $prof_id) {
                                $stmt = $this->db->prepare("
                                    INSERT INTO examens_professeurs (examens_groupe_id, professeur_id)
                                    VALUES (?, ?)
                                ");
                                $stmt->execute([$examens_groupe_id, $prof_id]);
                            }
                        }
                    }
                }
                
                $inserted[] = $examen_id;
            }
            
            $this->db->commit();
            return $inserted;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            error_log("Error inserting schedule: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Generate summary of schedule
     */
    private function generateSummary($schedule) {
        $summary = [
            'total_exams' => count($schedule),
            'days' => [],
            'modules' => [],
            'groups' => [],
            'batiments_used' => [],
            'professeurs_used' => []
        ];
        
        foreach ($schedule as $exam) {
            // Days
            if (!in_array($exam['date'], $summary['days'])) {
                $summary['days'][] = $exam['date'];
            }
            
            // Modules
            if (!isset($summary['modules'][$exam['module_id']])) {
                $summary['modules'][$exam['module_id']] = $exam['module_nom'];
            }
            
            // Groups
            foreach ($exam['groups'] as $group) {
                if (!in_array($group['id'], $summary['groups'])) {
                    $summary['groups'][] = $group['id'];
                }
            }
            
            // Batiments
            foreach ($exam['batiments'] as $bat_id => $bat_data) {
                if (!in_array($bat_id, $summary['batiments_used'])) {
                    $summary['batiments_used'][] = $bat_id;
                }
            }
            
            // Professeurs
            foreach ($exam['professeurs'] as $profs) {
                foreach ($profs as $prof_id) {
                    if (!in_array($prof_id, $summary['professeurs_used'])) {
                        $summary['professeurs_used'][] = $prof_id;
                    }
                }
            }
        }
        
        return $summary;
    }
    
    /**
     * Get formatted schedule for display
     */
    public function getFormattedSchedule($schedule) {
        $formatted = [];
        
        // Group by date
        $by_date = [];
        foreach ($schedule as $exam) {
            if (!isset($by_date[$exam['date']])) {
                $by_date[$exam['date']] = [];
            }
            $by_date[$exam['date']][] = $exam;
        }
        
        ksort($by_date);
        
        foreach ($by_date as $date => $exams) {
            $day_schedule = [
                'date' => $date,
                'exams' => []
            ];
            
            foreach ($exams as $exam) {
                $day_schedule['exams'][] = [
                    'time' => $exam['time_slot']['start'] . ' - ' . $exam['time_slot']['end'],
                    'module' => $exam['module_nom'],
                    'groups' => array_map(fn($g) => $g['nom'], $exam['groups']),
                    'batiments' => array_map(function($bat_data) {
                        return $bat_data['batiment']['nom'] . ' (' . $bat_data['batiment']['type'] . ', ' . $bat_data['students'] . ' étudiants)';
                    }, $exam['batiments']),
                    'professeurs' => $this->getProfesseurNames($exam['professeurs'])
                ];
            }
            
            $formatted[] = $day_schedule;
        }
        
        return $formatted;
    }
    
    /**
     * Get professor names from IDs
     */
    private function getProfesseurNames($prof_ids_by_batiment) {
        $all_prof_ids = [];
        foreach ($prof_ids_by_batiment as $profs) {
            $all_prof_ids = array_merge($all_prof_ids, $profs);
        }
        $all_prof_ids = array_unique($all_prof_ids);
        
        if (empty($all_prof_ids)) return [];
        
        $placeholders = implode(',', array_fill(0, count($all_prof_ids), '?'));
        $stmt = $this->db->prepare("SELECT id, nom, prenom FROM professeurs WHERE id IN ($placeholders)");
        $stmt->execute($all_prof_ids);
        $profs = $stmt->fetchAll();
        
        // Create lookup map
        $prof_map = [];
        foreach ($profs as $prof) {
            $prof_map[$prof['id']] = $prof['nom'] . ' ' . $prof['prenom'];
        }
        
        // Build names per batiment
        $names = [];
        foreach ($prof_ids_by_batiment as $bat_id => $profs_for_bat) {
            $bat_names = [];
            foreach ($profs_for_bat as $prof_id) {
                if (isset($prof_map[$prof_id])) {
                    $bat_names[] = $prof_map[$prof_id];
                }
            }
            if (!empty($bat_names)) {
                $names[] = implode(', ', $bat_names);
            }
        }
        
        return $names;
    }
}
