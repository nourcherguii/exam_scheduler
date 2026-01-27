<?php
session_start();
require_once __DIR__ . '/../../classes/Database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'respo_examens') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db = Database::getInstance()->getConnection();

$action = $_POST['action'] ?? '';
$dept_id = intval($_POST['dept_id'] ?? 0);

if (!$dept_id || !$action) {
    echo json_encode(['success' => false, 'message' => 'Missing parameters']);
    exit;
}

try {
    // Verify department belongs to user's faculty
    $stmt = $db->prepare("
        SELECT re.faculte_id 
        FROM responsables_examens re
        WHERE re.account_id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $resp = $stmt->fetch();
    
    if (!$resp) {
        echo json_encode(['success' => false, 'message' => 'Responsable not found']);
        exit;
    }
    
    // Verify department belongs to faculty
    $stmt = $db->prepare("SELECT id FROM departements WHERE id = ? AND faculte_id = ?");
    $stmt->execute([$dept_id, $resp['faculte_id']]);
    if (!$stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Invalid department']);
        exit;
    }
    
    $deleted_count = 0;
    
    switch ($action) {
        case 'clear_all':
            // Delete all exams for this department
            $stmt = $db->prepare("
                DELETE e, eg, ep
                FROM examens e
                JOIN modules m ON e.module_id = m.id
                JOIN semestres sem ON m.semestre_id = sem.id
                JOIN specialites spec ON sem.specialite_id = spec.id
                JOIN niveaux n ON spec.niveau_id = n.id
                JOIN formations f ON n.formation_id = f.id
                LEFT JOIN examens_groupes eg ON e.id = eg.examen_id
                LEFT JOIN examens_professeurs ep ON eg.id = ep.examens_groupe_id
                WHERE f.departement_id = ?
            ");
            $stmt->execute([$dept_id]);
            $deleted_count = $stmt->rowCount();
            break;
            
        case 'clear_niveau':
            $niveau_id = intval($_POST['niveau_id'] ?? 0);
            if (!$niveau_id) {
                echo json_encode(['success' => false, 'message' => 'Missing niveau_id']);
                exit;
            }
            
            // Verify niveau belongs to department
            $stmt = $db->prepare("
                SELECT n.id 
                FROM niveaux n
                JOIN formations f ON n.formation_id = f.id
                WHERE n.id = ? AND f.departement_id = ?
            ");
            $stmt->execute([$niveau_id, $dept_id]);
            if (!$stmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Invalid niveau']);
                exit;
            }
            
            // Delete exams for this niveau
            $stmt = $db->prepare("
                DELETE e, eg, ep
                FROM examens e
                JOIN modules m ON e.module_id = m.id
                JOIN semestres sem ON m.semestre_id = sem.id
                JOIN specialites spec ON sem.specialite_id = spec.id
                LEFT JOIN examens_groupes eg ON e.id = eg.examen_id
                LEFT JOIN examens_professeurs ep ON eg.id = ep.examens_groupe_id
                WHERE spec.niveau_id = ?
            ");
            $stmt->execute([$niveau_id]);
            $deleted_count = $stmt->rowCount();
            break;
            
        case 'clear_specialite':
            $specialite_id = intval($_POST['specialite_id'] ?? 0);
            if (!$specialite_id) {
                echo json_encode(['success' => false, 'message' => 'Missing specialite_id']);
                exit;
            }
            
            // Verify specialite belongs to department
            $stmt = $db->prepare("
                SELECT spec.id 
                FROM specialites spec
                JOIN niveaux n ON spec.niveau_id = n.id
                JOIN formations f ON n.formation_id = f.id
                WHERE spec.id = ? AND f.departement_id = ?
            ");
            $stmt->execute([$specialite_id, $dept_id]);
            if (!$stmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Invalid specialite']);
                exit;
            }
            
            // Delete exams for this specialite
            $stmt = $db->prepare("
                DELETE e, eg, ep
                FROM examens e
                JOIN modules m ON e.module_id = m.id
                JOIN semestres sem ON m.semestre_id = sem.id
                LEFT JOIN examens_groupes eg ON e.id = eg.examen_id
                LEFT JOIN examens_professeurs ep ON eg.id = ep.examens_groupe_id
                WHERE sem.specialite_id = ?
            ");
            $stmt->execute([$specialite_id]);
            $deleted_count = $stmt->rowCount();
            break;
            
        case 'clear_semestre':
            $semestre_id = intval($_POST['semestre_id'] ?? 0);
            if (!$semestre_id) {
                echo json_encode(['success' => false, 'message' => 'Missing semestre_id']);
                exit;
            }
            
            // Verify semestre belongs to department
            $stmt = $db->prepare("
                SELECT sem.id 
                FROM semestres sem
                JOIN specialites spec ON sem.specialite_id = spec.id
                JOIN niveaux n ON spec.niveau_id = n.id
                JOIN formations f ON n.formation_id = f.id
                WHERE sem.id = ? AND f.departement_id = ?
            ");
            $stmt->execute([$semestre_id, $dept_id]);
            if (!$stmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Invalid semestre']);
                exit;
            }
            
            // Delete exams for this semestre
            $stmt = $db->prepare("
                DELETE e, eg, ep
                FROM examens e
                JOIN modules m ON e.module_id = m.id
                LEFT JOIN examens_groupes eg ON e.id = eg.examen_id
                LEFT JOIN examens_professeurs ep ON eg.id = ep.examens_groupe_id
                WHERE m.semestre_id = ?
            ");
            $stmt->execute([$semestre_id]);
            $deleted_count = $stmt->rowCount();
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
            exit;
    }
    
    // If we deleted exams, check if department still has exams
    if ($deleted_count > 0) {
        // Check if there are any remaining exams for this department
        $stmt = $db->prepare("
            SELECT COUNT(*) as exam_count
            FROM examens e
            JOIN modules m ON e.module_id = m.id
            JOIN semestres sem ON m.semestre_id = sem.id
            JOIN specialites spec ON sem.specialite_id = spec.id
            JOIN niveaux n ON spec.niveau_id = n.id
            JOIN formations f ON n.formation_id = f.id
            WHERE f.departement_id = ?
        ");
        $stmt->execute([$dept_id]);
        $result = $stmt->fetch();
        $remaining_exams = $result['exam_count'] ?? 0;
        
        // Create schedules_confirmations table if it doesn't exist
        $db->exec("CREATE TABLE IF NOT EXISTS schedules_confirmations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            departement_id INT NOT NULL,
            chef_id INT,
            confirmed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            status VARCHAR(20) NOT NULL DEFAULT 'generated',
            UNIQUE KEY unique_dept_confirmation (departement_id),
            FOREIGN KEY (departement_id) REFERENCES departements(id) ON DELETE CASCADE,
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        
        if ($remaining_exams === 0) {
            // No exams left - delete the confirmation record
            $stmt = $db->prepare("DELETE FROM schedules_confirmations WHERE departement_id = ?");
            $stmt->execute([$dept_id]);
        } else {
            // Exams still exist - reset status to 'generated' (unconfirmed)
            $stmt = $db->prepare("
                UPDATE schedules_confirmations 
                SET status = 'generated', confirmed_at = NULL, generated_at = NOW()
                WHERE departement_id = ?
            ");
            $stmt->execute([$dept_id]);
        }
    }
    
    echo json_encode([
        'success' => true,
        'deleted_count' => $deleted_count,
        'message' => "$deleted_count examen(s) supprimé(s) avec succès"
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
