<?php
error_reporting(0);
ini_set('display_errors', '0');
session_start();
require_once '../classes/Database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'professeur') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db = Database::getInstance()->getConnection();

// Get professor ID
$stmt = $db->prepare("SELECT id FROM professeurs WHERE account_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$prof = $stmt->fetch();

if (!$prof) {
    echo json_encode(['success' => false, 'message' => 'Professor not found']);
    exit;
}

// Get all surveillance assignments for this professor
$stmt = $db->prepare("
    SELECT DISTINCT
        e.id,
        DATE(e.date_heure) as date,
        TIME_FORMAT(TIME(e.date_heure), '%H:%i') as time_slot,
        m.nom as module_nom,
        GROUP_CONCAT(DISTINCT b.nom ORDER BY b.nom SEPARATOR ', ') as batiment_nom,
        sem.nom as semestre_nom,
        spec.nom as specialite_nom,
        n.nom as niveau_nom
    FROM examens_professeurs ep
    JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
    JOIN examens e ON eg.examen_id = e.id
    JOIN modules m ON e.module_id = m.id
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN batiments b ON eg.batiment_id = b.id
    WHERE ep.professeur_id = ?
    GROUP BY e.id, DATE(e.date_heure), TIME(e.date_heure), m.nom, sem.nom, spec.nom, n.nom
    ORDER BY e.date_heure
");
$stmt->execute([$prof['id']]);
$surveillances = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate date range
$dateRange = null;
if (!empty($surveillances)) {
    $firstDate = new DateTime($surveillances[0]['date']);
    $lastDate = new DateTime($surveillances[count($surveillances) - 1]['date']);
    
    $firstDate->modify('-2 days');
    $lastDate->modify('+2 days');
    
    $dateRange = [
        'start' => $firstDate->format('Y-m-d'),
        'end' => $lastDate->format('Y-m-d')
    ];
}

echo json_encode([
    'success' => true,
    'surveillances' => $surveillances,
    'dateRange' => $dateRange
]);
