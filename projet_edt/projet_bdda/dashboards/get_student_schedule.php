<?php
error_reporting(0);
ini_set('display_errors', '0');
session_start();
require_once '../classes/Database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'etudiant') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db = Database::getInstance()->getConnection();

// Get student's group
$stmt = $db->prepare("
    SELECT e.groupe_id, g.section_id, s.specialite_id, sp.niveau_id
    FROM etudiants e
    JOIN groupes g ON e.groupe_id = g.id
    JOIN sections s ON g.section_id = s.id
    JOIN specialites sp ON s.specialite_id = sp.id
    WHERE e.account_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

if (!$student) {
    echo json_encode(['success' => false, 'message' => 'Student not found']);
    exit;
}

// Get all exams for this student's group with room and professor info
$stmt = $db->prepare("
    SELECT DISTINCT
        e.id,
        DATE(e.date_heure) as date,
        TIME_FORMAT(TIME(e.date_heure), '%H:%i') as time_slot,
        m.nom as module_nom,
        b.nom as batiment_nom,
        b.type as batiment_type,
        sem.nom as semestre_nom,
        spec.nom as specialite_nom,
        n.nom as niveau_nom
    FROM examens e
    JOIN modules m ON e.module_id = m.id
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN examens_groupes eg ON e.id = eg.examen_id
    LEFT JOIN batiments b ON eg.batiment_id = b.id
    WHERE eg.groupe_id = ?
    ORDER BY e.date_heure
");
$stmt->execute([$student['groupe_id']]);
$exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get professors for each exam
foreach ($exams as &$exam) {
    $stmt = $db->prepare("
        SELECT DISTINCT
            p.nom,
            p.prenom
        FROM examens_professeurs ep
        JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
        JOIN professeurs p ON ep.professeur_id = p.id
        WHERE eg.examen_id = ? AND eg.groupe_id = ?
    ");
    $stmt->execute([$exam['id'], $student['groupe_id']]);
    $exam['surveillants'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Calculate week range (2 days before first exam to 2 days after last exam)
$dateRange = null;
$studentInfo = [
    'semestre' => 'N/A',
    'specialite' => 'N/A',
    'niveau' => 'N/A'
];

if (!empty($exams)) {
    $firstDate = new DateTime($exams[0]['date']);
    $lastDate = new DateTime($exams[count($exams) - 1]['date']);
    
    $firstDate->modify('-2 days');
    $lastDate->modify('+2 days');
    
    $dateRange = [
        'start' => $firstDate->format('Y-m-d'),
        'end' => $lastDate->format('Y-m-d')
    ];
    
    $studentInfo = [
        'semestre' => $exams[0]['semestre_nom'],
        'specialite' => $exams[0]['specialite_nom'],
        'niveau' => $exams[0]['niveau_nom']
    ];
}

echo json_encode([
    'success' => true,
    'exams' => $exams,
    'dateRange' => $dateRange,
    'student' => $studentInfo
]);
