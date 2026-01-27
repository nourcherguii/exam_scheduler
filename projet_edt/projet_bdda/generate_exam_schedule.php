<?php

require_once __DIR__ . '/classes/Database.php';
require_once __DIR__ . '/classes/ExamScheduler.php';

header('Content-Type: application/json; charset=utf-8');

// Get parameters
$specialite_id = $_GET['specialite_id'] ?? $_POST['specialite_id'] ?? null;
$niveau_id = $_GET['niveau_id'] ?? $_POST['niveau_id'] ?? null;
$semestre_id = $_GET['semestre_id'] ?? $_POST['semestre_id'] ?? null;
$start_date = $_GET['start_date'] ?? $_POST['start_date'] ?? null;

if (!$specialite_id || !$niveau_id || !$semestre_id) {
    echo json_encode([
        'success' => false,
        'message' => 'Missing required parameters: specialite_id, niveau_id, semestre_id'
    ]);
    exit;
}

try {
    $scheduler = new ExamScheduler();
    $result = $scheduler->generateSchedule($specialite_id, $niveau_id, $semestre_id, $start_date);
    
    if ($result['success']) {
        $formatted = $scheduler->getFormattedSchedule($result['schedule']);
        $result['formatted_schedule'] = $formatted;
    }
    
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
