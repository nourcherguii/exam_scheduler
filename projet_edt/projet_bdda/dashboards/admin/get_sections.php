<?php
require_once __DIR__ . '/../../classes/Database.php';
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode([]);
    exit();
}

$db = Database::getInstance()->getConnection();
$specialite_id = $_GET['specialite_id'] ?? null;

if (!$specialite_id) {
    echo json_encode([]);
    exit();
}

$stmt = $db->prepare("SELECT id, nom FROM sections WHERE specialite_id = ? ORDER BY nom");
$stmt->execute([$specialite_id]);
$sections = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($sections);
