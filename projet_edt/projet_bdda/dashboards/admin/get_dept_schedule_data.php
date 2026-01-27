<?php
// Ensure clean JSON output - no PHP errors/warnings displayed
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

session_start();
require_once __DIR__ . '/../../classes/Database.php';

header('Content-Type: application/json');

// Allow both respo_examens and chef_departement to use this endpoint
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['respo_examens', 'chef_departement'])) {
    echo json_encode([]);
    exit;
}

$db = Database::getInstance()->getConnection();
$dept_id = intval($_GET['dept_id'] ?? 0);
$start_date = $_GET['start_date'] ?? null;
$end_date = $_GET['end_date'] ?? null;

// Get filters
$filter_formation = intval($_GET['formation_id'] ?? 0);
$filter_niveau = intval($_GET['niveau_id'] ?? 0);
$filter_specialite = intval($_GET['specialite_id'] ?? 0);

// For chef verification view, we might not have date range - get all exams
if (!$dept_id) {
    echo json_encode([]);
    exit;
}

// If no dates specified, get all future exams
if (!$start_date || !$end_date) {
    $start_date = date('Y-m-d');
    $end_date = date('Y-m-d', strtotime('+3 months'));
}

// Build query to get exams
$query = "
    SELECT 
        e.id as examen_id,
        e.module_id,
        e.date_heure,
        e.duree_minutes,
        m.nom as module_nom,
        m.semestre_id,
        eg.groupe_id,
        eg.batiment_id,
        g.nom as groupe_nom,
        g.section_id,
        s.nom as section_nom,
        b.nom as batiment_nom,
        b.type as batiment_type,
        b.capacite as batiment_capacite,
        ep.professeur_id,
        p.nom as prof_nom,
        p.prenom as prof_prenom,
        spec.id as specialite_id,
        spec.nom as specialite_nom,
        n.id as niveau_id,
        n.nom as niveau_nom,
        f.id as formation_id,
        f.nom as formation_nom,
        sem.nom as semestre_nom
    FROM examens e
    JOIN modules m ON e.module_id = m.id
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    JOIN departements d ON f.departement_id = d.id
    JOIN examens_groupes eg ON e.id = eg.examen_id
    JOIN groupes g ON eg.groupe_id = g.id
    LEFT JOIN sections s ON g.section_id = s.id
    JOIN batiments b ON eg.batiment_id = b.id
    LEFT JOIN examens_professeurs ep ON eg.id = ep.examens_groupe_id
    LEFT JOIN professeurs p ON ep.professeur_id = p.id
    WHERE d.id = ?
    AND DATE(e.date_heure) BETWEEN ? AND ?
";

$params = [$dept_id, $start_date, $end_date];

// Add filters
if ($filter_formation) {
    $query .= " AND f.id = ?";
    $params[] = $filter_formation;
}
if ($filter_niveau) {
    $query .= " AND n.id = ?";
    $params[] = $filter_niveau;
}
if ($filter_specialite) {
    $query .= " AND spec.id = ?";
    $params[] = $filter_specialite;
}

$query .= " ORDER BY e.date_heure, m.nom";

$stmt = $db->prepare($query);
$stmt->execute($params);
$exams = $stmt->fetchAll();

// Group exams by time slot
$schedule = [];
foreach ($exams as $exam) {
    $date = date('Y-m-d', strtotime($exam['date_heure']));
    $time = date('H:i', strtotime($exam['date_heure']));
    
    // Determine time slot
    $slot = '08:00-09:30';
    if ($time >= '09:40' && $time < '11:10') $slot = '09:40-11:10';
    elseif ($time >= '11:20' && $time < '12:50') $slot = '11:20-12:50';
    elseif ($time >= '13:00' && $time < '14:30') $slot = '13:00-14:30';
    elseif ($time >= '14:40' && $time < '16:10') $slot = '14:40-16:10';
    
    $key = $date . '_' . $exam['examen_id'];
    
    if (!isset($schedule[$key])) {
        $schedule[$key] = [
            'examen_id' => $exam['examen_id'],
            'date' => $date,
            'time_slot' => $slot,
            'datetime' => $exam['date_heure'],
            'module_id' => $exam['module_id'],
            'module_nom' => $exam['module_nom'],
            'semestre_id' => $exam['semestre_id'],
            'semestre_nom' => $exam['semestre_nom'] ?? '',
            'formation_id' => $exam['formation_id'],
            'formation_nom' => $exam['formation_nom'],
            'niveau_id' => $exam['niveau_id'],
            'niveau_nom' => $exam['niveau_nom'],
            'specialite_id' => $exam['specialite_id'],
            'specialite_nom' => $exam['specialite_nom'],
            'duree_minutes' => $exam['duree_minutes'] ?? 90,
            'groups' => [],
            'batiments' => [],
            'professeurs' => [],
            'professeurs_by_batiment' => [] // Track which professors are in which room
        ];
    }
    
    // Add group if not already added
    $group_key = $exam['groupe_id'];
    if (!isset($schedule[$key]['groups'][$group_key])) {
        $schedule[$key]['groups'][$group_key] = [
            'id' => $exam['groupe_id'],
            'nom' => $exam['groupe_nom'],
            'section_id' => $exam['section_id'],
            'section_nom' => $exam['section_nom'] ?? 'N/A',
            'batiment_id' => $exam['batiment_id'],
            'batiment_nom' => $exam['batiment_nom'],
            'batiment_type' => $exam['batiment_type']
        ];
    }
    
    // Add professor if exists
    if ($exam['professeur_id']) {
        $prof_key = $exam['professeur_id'];
        if (!isset($schedule[$key]['professeurs'][$prof_key])) {
            $schedule[$key]['professeurs'][$prof_key] = [
                'id' => $exam['professeur_id'],
                'nom' => $exam['prof_nom'],
                'prenom' => $exam['prof_prenom'],
                'nom_complet' => $exam['prof_nom'] . ' ' . $exam['prof_prenom']
            ];
        }
        
        // Link professor to batiment
        $bat_id = $exam['batiment_id'];
        if (!isset($schedule[$key]['professeurs_by_batiment'][$bat_id])) {
            $schedule[$key]['professeurs_by_batiment'][$bat_id] = [];
        }
        if (!isset($schedule[$key]['professeurs_by_batiment'][$bat_id][$prof_key])) {
            $schedule[$key]['professeurs_by_batiment'][$bat_id][$prof_key] = [
                'id' => $exam['professeur_id'],
                'nom' => $exam['prof_nom'],
                'prenom' => $exam['prof_prenom'],
                'nom_complet' => $exam['prof_nom'] . ' ' . $exam['prof_prenom'],
                'batiment_nom' => $exam['batiment_nom'],
                'batiment_type' => $exam['batiment_type']
            ];
        }
    }
}

// Convert to array and format
$result = [];
foreach ($schedule as $exam) {
    $exam['groups'] = array_values($exam['groups']);
    $exam['professeurs'] = array_values($exam['professeurs']);
    
    // Convert professeurs_by_batiment (handle case when it doesn't exist)
    $profs_by_bat = [];
    if (isset($exam['professeurs_by_batiment']) && is_array($exam['professeurs_by_batiment'])) {
        foreach ($exam['professeurs_by_batiment'] as $bat_id => $profs) {
            $profs_by_bat[$bat_id] = array_values($profs);
        }
    }
    $exam['professeurs_by_batiment'] = $profs_by_bat;
    
    $result[] = $exam;
}

echo json_encode($result, JSON_UNESCAPED_UNICODE);
