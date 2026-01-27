<?php
// Ensure clean JSON output - no PHP errors/warnings displayed
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Increase limits for schedule generation
set_time_limit(300); // 5 minutes
ini_set('memory_limit', '512M');
ini_set('max_execution_time', '300');

session_start();
require_once __DIR__ . '/../../classes/Database.php';
require_once __DIR__ . '/../../classes/ExamScheduler.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'respo_examens') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db = Database::getInstance()->getConnection();

// Get parameters
$dept_id = intval($_POST['dept_id'] ?? $_GET['dept_id'] ?? 0);
$start_date = $_POST['start_date'] ?? null;

// Optional filters for specific scope
$formation_id = intval($_POST['formation_id'] ?? 0);
$niveau_id = intval($_POST['niveau_id'] ?? 0);
$specialite_id = intval($_POST['specialite_id'] ?? 0);
$semestre_id = intval($_POST['semestre_id'] ?? 0);

// Direct semester selection (multiple)
$semestre_ids = $_POST['semestre_ids'] ?? [];
if (!is_array($semestre_ids)) {
    $semestre_ids = [];
}
$semestre_ids = array_map('intval', array_filter($semestre_ids));

// Log what was requested for debugging
error_log("Generate request - Dept: $dept_id, Semester IDs: " . json_encode($semestre_ids));

if (!$dept_id) {
    echo json_encode(['success' => false, 'message' => 'Missing department ID']);
    exit;
}

try {
    // Verify department belongs to user's faculty
    $stmt = $db->prepare("
        SELECT re.faculte_id 
        FROM responsables_examens re
        WHERE re.account_id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $resp = $stmt->fetch();
    
    if (!$resp) {
        echo json_encode(['success' => false, 'message' => 'Responsable not found']);
        exit;
    }
    
    // Verify department belongs to faculty
    $stmt = $db->prepare("SELECT id FROM departements WHERE id = ? AND faculte_id = ?");
    $stmt->execute([$dept_id, $resp['faculte_id']]);
    if (!$stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Invalid department']);
        exit;
    }
    
    // Get ALL semesters for this department (or filtered scope)
    $query = "
        SELECT DISTINCT
            sem.id as semestre_id,
            sem.nom as semestre_nom,
            spec.id as specialite_id,
            spec.nom as specialite_nom,
            n.id as niveau_id,
            n.nom as niveau_nom,
            f.id as formation_id,
            f.nom as formation_nom
        FROM semestres sem
        JOIN specialites spec ON sem.specialite_id = spec.id
        JOIN niveaux n ON spec.niveau_id = n.id
        JOIN formations f ON n.formation_id = f.id
        JOIN departements d ON f.departement_id = d.id
        WHERE d.id = ?
    ";
    
    $params = [$dept_id];
    
    // Add filters based on selection
    if (!empty($semestre_ids)) {
        // Direct semester selection - highest priority
        $placeholders = implode(',', array_fill(0, count($semestre_ids), '?'));
        $query .= " AND sem.id IN ($placeholders)";
        $params = array_merge($params, $semestre_ids);
    } elseif ($semestre_id) {
        $query .= " AND sem.id = ?";
        $params[] = $semestre_id;
    } elseif ($specialite_id) {
        $query .= " AND spec.id = ?";
        $params[] = $specialite_id;
    } elseif ($niveau_id) {
        $query .= " AND n.id = ?";
        $params[] = $niveau_id;
    } elseif ($formation_id) {
        $query .= " AND f.id = ?";
        $params[] = $formation_id;
    }
    
    // Order by priority: L1, L2, L3, M1, M2, etc. (niveau name ASC gives this order naturally)
    $query .= " ORDER BY n.nom ASC, f.nom, spec.nom, sem.nom";
    
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $all_semestres = $stmt->fetchAll();
    
    if (empty($all_semestres)) {
        echo json_encode(['success' => false, 'message' => 'No semesters found for this department']);
        exit;
    }
    
    // Generate schedule for each semester with time slot priority
    $scheduler = new ExamScheduler();
    $all_results = [];
    $total_exams = 0;
    $total_inserted = 0;
    $errors = [];
    
    // Group semesters by niveau for priority scheduling
    $semestres_by_niveau = [];
    foreach ($all_semestres as $sem_data) {
        $niveau_key = $sem_data['niveau_nom'];
        if (!isset($semestres_by_niveau[$niveau_key])) {
            $semestres_by_niveau[$niveau_key] = [];
        }
        $semestres_by_niveau[$niveau_key][] = $sem_data;
    }
    
    // Define priority order with preferred time slots
    // L1 → 08:00-09:30 (slot 0)
    // L2 → 09:40-11:10 (slot 1)
    // L3 → 11:20-12:50 (slot 2)
    // M1 → 13:00-14:30 (slot 3)
    // M2 → 14:40-16:10 (slot 4)
    $priority_config = [
        'L1' => ['order' => 1, 'preferred_slot' => 0],
        'L2' => ['order' => 2, 'preferred_slot' => 1],
        'L3' => ['order' => 3, 'preferred_slot' => 2],
        'M1' => ['order' => 4, 'preferred_slot' => 3],
        'M2' => ['order' => 5, 'preferred_slot' => 4]
    ];
    
    // Sort niveaux by priority order
    $sorted_niveaux = [];
    foreach ($priority_config as $niveau_name => $config) {
        if (isset($semestres_by_niveau[$niveau_name])) {
            $sorted_niveaux[$niveau_name] = [
                'semestres' => $semestres_by_niveau[$niveau_name],
                'preferred_slot' => $config['preferred_slot']
            ];
        }
    }
    
    // Add any remaining niveaux not in priority list (after M2)
    foreach ($semestres_by_niveau as $niv_name => $sems) {
        if (!isset($priority_config[$niv_name])) {
            $sorted_niveaux[$niv_name] = [
                'semestres' => $sems,
                'preferred_slot' => null // No preference, use any available
            ];
        }
    }
    
    // Process each niveau in priority order with their preferred time slots
    // GLOBAL professor tracking across all semesters
    $global_prof_exams_per_day = [];
    $global_prof_slots = []; // Track which professors are in which time slots
    
    foreach ($sorted_niveaux as $niveau_name => $niveau_data) {
        // All niveaux start on the same date
        foreach ($niveau_data['semestres'] as $sem_data) {
            try {
                // Flush output to prevent timeout
                if (ob_get_level()) ob_flush();
                flush();
                
                // Pass preferred time slot to scheduler with shared start date
                // Pass global professor tracking to respect limits across all semesters
                $result = $scheduler->generateScheduleWithPriority(
                    $sem_data['specialite_id'],
                    $sem_data['niveau_id'],
                    $sem_data['semestre_id'],
                    $start_date,  // All niveaux use same start date
                    $niveau_data['preferred_slot'],
                    $global_prof_exams_per_day,  // Pass global tracking
                    $global_prof_slots  // Pass global slot tracking
                );
                
                if ($result['success']) {
                    // Update global professor tracking with assignments from this semester
                    if (isset($result['prof_tracking'])) {
                        foreach ($result['prof_tracking'] as $prof_id => $dates) {
                            if (!isset($global_prof_exams_per_day[$prof_id])) {
                                $global_prof_exams_per_day[$prof_id] = [];
                            }
                            foreach ($dates as $date => $count) {
                                if (!isset($global_prof_exams_per_day[$prof_id][$date])) {
                                    $global_prof_exams_per_day[$prof_id][$date] = 0;
                                }
                                $global_prof_exams_per_day[$prof_id][$date] += $count;
                            }
                        }
                    }
                    
                    $all_results[] = [
                        'semestre' => $sem_data['semestre_nom'],
                        'specialite' => $sem_data['specialite_nom'],
                        'niveau' => $sem_data['niveau_nom'],
                        'formation' => $sem_data['formation_nom'],
                        'exams_count' => count($result['schedule'] ?? []),
                        'inserted' => count($result['inserted'] ?? []),
                        'preferred_slot' => $niveau_data['preferred_slot']
                    ];
                    $total_exams += count($result['schedule'] ?? []);
                    $total_inserted += count($result['inserted'] ?? []);
                } else {
                    // Log as error but also add to results with 0 exams for visibility
                    $all_results[] = [
                        'semestre' => $sem_data['semestre_nom'],
                        'specialite' => $sem_data['specialite_nom'],
                        'niveau' => $sem_data['niveau_nom'],
                        'formation' => $sem_data['formation_nom'],
                        'exams_count' => 0,
                        'inserted' => 0,
                        'preferred_slot' => $niveau_data['preferred_slot'],
                        'skipped' => true,
                        'reason' => $result['message'] ?? 'Unknown error'
                    ];
                    $errors[] = [
                        'semestre' => $sem_data['semestre_nom'],
                        'specialite' => $sem_data['specialite_nom'],
                        'niveau' => $sem_data['niveau_nom'],
                        'error' => $result['message'] ?? 'Unknown error'
                    ];
                }
            } catch (Exception $e) {
                $errors[] = [
                    'semestre' => $sem_data['semestre_nom'],
                    'specialite' => $sem_data['specialite_nom'],
                    'error' => $e->getMessage()
                ];
            }
        }
    }
    
    // CRITICAL: Validate no room conflicts exist
    $conflict_check = $db->prepare("
        SELECT 
            e1.date_heure,
            b.nom as batiment_nom,
            COUNT(DISTINCT e1.id) as exam_count,
            GROUP_CONCAT(DISTINCT m.nom SEPARATOR ', ') as modules
        FROM examens e1
        JOIN examens_groupes eg1 ON e1.id = eg1.examen_id
        JOIN batiments b ON eg1.batiment_id = b.id
        JOIN modules m ON e1.module_id = m.id
        JOIN semestres sem ON m.semestre_id = sem.id
        JOIN specialites spec ON sem.specialite_id = spec.id
        JOIN niveaux n ON spec.niveau_id = n.id
        JOIN formations f ON n.formation_id = f.id
        WHERE f.departement_id = ?
        AND DATE(e1.date_heure) >= ?
        GROUP BY e1.date_heure, eg1.batiment_id
        HAVING exam_count > 1
    ");
    $conflict_check->execute([$dept_id, $start_date]);
    $conflicts = $conflict_check->fetchAll();
    
    if (!empty($conflicts)) {
        foreach ($conflicts as $conflict) {
            $errors[] = [
                'type' => 'CONFLIT DE SALLE',
                'datetime' => $conflict['date_heure'],
                'batiment' => $conflict['batiment_nom'],
                'exam_count' => $conflict['exam_count'],
                'error' => "Salle {$conflict['batiment_nom']} réservée pour {$conflict['exam_count']} examens simultanés: {$conflict['modules']}"
            ];
        }
    }
    
    // If scheduling was successful, create or update schedule confirmation with chef_id
    if (empty($conflicts) && $total_inserted > 0) {
        // Get the chef_id for this department
        $stmt = $db->prepare("SELECT account_id FROM chefs_departement WHERE departement_id = ?");
        $stmt->execute([$dept_id]);
        $chef = $stmt->fetch();
        
        if ($chef) {
            // Insert or update the confirmation record with chef_id
            $stmt = $db->prepare("
                INSERT INTO schedules_confirmations (departement_id, chef_id, confirmed_at, status) 
                VALUES (?, ?, NOW(), 'generated')
                ON DUPLICATE KEY UPDATE 
                    chef_id = ?,
                    confirmed_at = NOW(),
                    status = 'generated'
            ");
            $stmt->execute([$dept_id, $chef['account_id'], $chef['account_id']]);
        }
    }
    
    echo json_encode([
        'success' => empty($conflicts),
        'total_semestres' => count($all_semestres),
        'total_exams' => $total_exams,
        'total_inserted' => $total_inserted,
        'results' => $all_results,
        'errors' => $errors,
        'conflicts' => $conflicts,
        'message' => empty($conflicts) 
            ? "Planning généré avec succès pour " . count($all_semestres) . " semestre(s). Total: $total_exams examens planifiés."
            : "⚠️ ATTENTION: " . count($conflicts) . " conflit(s) de salle détecté(s)! Veuillez effacer et régénérer."
    ], JSON_UNESCAPED_UNICODE);
    
} catch (PDOException $e) {
    error_log("Database error in generate_dept_schedule: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Erreur de base de données: ' . $e->getMessage(),
        'type' => 'database_error'
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log("Error in generate_dept_schedule: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    echo json_encode([
        'success' => false,
        'message' => 'Erreur: ' . $e->getMessage(),
        'type' => 'general_error',
        'line' => $e->getLine(),
        'file' => basename($e->getFile())
    ], JSON_UNESCAPED_UNICODE);
} catch (Error $e) {
    error_log("Fatal error in generate_dept_schedule: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Erreur fatale: ' . $e->getMessage(),
        'type' => 'fatal_error'
    ], JSON_UNESCAPED_UNICODE);
}
