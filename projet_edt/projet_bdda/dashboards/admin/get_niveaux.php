<?php
session_start();
require_once __DIR__ . '/../../classes/Database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['chef_departement', 'respo_examens'])) {
    echo json_encode([]);
    exit;
}

$db = Database::getInstance()->getConnection();
$formation_id = intval($_GET['formation_id'] ?? 0);
$dept_id = intval($_GET['dept_id'] ?? 0);

if ($dept_id) {
    // Get all niveaux for department
    $stmt = $db->prepare("
        SELECT DISTINCT n.id, n.nom 
        FROM niveaux n
        JOIN formations f ON n.formation_id = f.id
        WHERE f.departement_id = ?
        ORDER BY n.nom
    ");
    $stmt->execute([$dept_id]);
} else {
    $stmt = $db->prepare("SELECT id, nom FROM niveaux WHERE formation_id = ? ORDER BY nom");
    $stmt->execute([$formation_id]);
}

echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
