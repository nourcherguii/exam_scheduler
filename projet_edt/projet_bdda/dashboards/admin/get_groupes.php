<?php
require_once __DIR__ . '/../../classes/Database.php';
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode([]);
    exit();
}

$db = Database::getInstance()->getConnection();
$section_id = $_GET['section_id'] ?? null;

if (!$section_id) {
    echo json_encode([]);
    exit();
}

$stmt = $db->prepare("SELECT id, nom FROM groupes WHERE section_id = ? ORDER BY nom");
$stmt->execute([$section_id]);
$groupes = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($groupes);
