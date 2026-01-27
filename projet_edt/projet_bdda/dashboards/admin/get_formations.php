<?php
session_start();
require_once __DIR__ . '/../../classes/Database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'respo_examens') {
    echo json_encode([]);
    exit;
}

$db = Database::getInstance()->getConnection();
$dept_id = intval($_GET['dept_id'] ?? 0);

$stmt = $db->prepare("SELECT id, nom FROM formations WHERE departement_id = ? ORDER BY nom");
$stmt->execute([$dept_id]);
echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
