<?php
session_start();
require_once __DIR__ . '/../../classes/Database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['chef_departement', 'respo_examens'])) {
    echo json_encode([]);
    exit;
}

$db = Database::getInstance()->getConnection();
$specialite_id = intval($_GET['specialite_id'] ?? 0);
$dept_id = intval($_GET['dept_id'] ?? 0);

if ($dept_id) {
    // Get all semestres for department
    $stmt = $db->prepare("
        SELECT DISTINCT sem.id, sem.nom 
        FROM semestres sem
        JOIN specialites s ON sem.specialite_id = s.id
        JOIN niveaux n ON s.niveau_id = n.id
        JOIN formations f ON n.formation_id = f.id
        WHERE f.departement_id = ?
        ORDER BY sem.nom
    ");
    $stmt->execute([$dept_id]);
} else {
    $stmt = $db->prepare("SELECT id, nom FROM semestres WHERE specialite_id = ? ORDER BY nom");
    $stmt->execute([$specialite_id]);
}

echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
