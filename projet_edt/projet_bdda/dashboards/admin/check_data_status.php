<?php
session_start();
require_once __DIR__ . '/../../classes/Database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'respo_examens') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db = Database::getInstance()->getConnection();
$dept_id = intval($_GET['dept_id'] ?? 0);

if (!$dept_id) {
    echo json_encode(['success' => false, 'message' => 'Missing department ID']);
    exit;
}

try {
    // Get all semesters for this department with data status
    $stmt = $db->prepare("
        SELECT 
            n.nom as niveau_nom,
            spec.nom as specialite_nom,
            sem.id as semestre_id,
            sem.nom as semestre_nom,
            (SELECT COUNT(*) FROM modules m WHERE m.semestre_id = sem.id) as modules_count,
            (SELECT COUNT(*) FROM groupes g 
             JOIN sections sec ON g.section_id = sec.id 
             WHERE sec.specialite_id = spec.id) as groups_count,
            (SELECT COUNT(DISTINCT sec.id) FROM sections sec 
             WHERE sec.specialite_id = spec.id) as sections_count
        FROM semestres sem
        JOIN specialites spec ON sem.specialite_id = spec.id
        JOIN niveaux n ON spec.niveau_id = n.id
        JOIN formations f ON n.formation_id = f.id
        WHERE f.departement_id = ?
        ORDER BY n.nom, spec.nom, sem.nom
    ");
    $stmt->execute([$dept_id]);
    $semesters = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Categorize by status
    $ready = [];
    $missing_modules = [];
    $missing_groups = [];
    $missing_both = [];
    
    foreach ($semesters as $sem) {
        $has_modules = $sem['modules_count'] > 0;
        $has_groups = $sem['groups_count'] > 0;
        
        if ($has_modules && $has_groups) {
            $ready[] = $sem;
        } elseif (!$has_modules && !$has_groups) {
            $missing_both[] = $sem;
        } elseif (!$has_modules) {
            $missing_modules[] = $sem;
        } else {
            $missing_groups[] = $sem;
        }
    }
    
    echo json_encode([
        'success' => true,
        'total_semesters' => count($semesters),
        'ready' => $ready,
        'missing_modules' => $missing_modules,
        'missing_groups' => $missing_groups,
        'missing_both' => $missing_both,
        'summary' => [
            'ready_count' => count($ready),
            'missing_modules_count' => count($missing_modules),
            'missing_groups_count' => count($missing_groups),
            'missing_both_count' => count($missing_both)
        ]
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
