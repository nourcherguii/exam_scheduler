<?php
session_start();
require_once __DIR__ . '/../../classes/Database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['chef_departement', 'respo_examens'])) {
    echo json_encode([]);
    exit;
}

$db = Database::getInstance()->getConnection();
$niveau_id = intval($_GET['niveau_id'] ?? 0);
$dept_id = intval($_GET['dept_id'] ?? 0);

if ($dept_id) {
    // Get all specialites for department
    $stmt = $db->prepare("
        SELECT DISTINCT s.id, s.nom 
        FROM specialites s
        JOIN niveaux n ON s.niveau_id = n.id
        JOIN formations f ON n.formation_id = f.id
        WHERE f.departement_id = ?
        ORDER BY s.nom
    ");
    $stmt->execute([$dept_id]);
} else {
    $stmt = $db->prepare("SELECT id, nom FROM specialites WHERE niveau_id = ? ORDER BY nom");
    $stmt->execute([$niveau_id]);
}

echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
