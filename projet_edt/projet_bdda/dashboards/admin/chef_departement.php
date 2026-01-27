<?php
require_once __DIR__ . '/../../classes/User.php';
session_start();

// Protection de la page
if (!isset($_SESSION['user_id']) || !isset($_SESSION['email']) || $_SESSION['role'] !== 'chef_departement') {
    header("Location: ../../login-admin.php");
    exit();
}

$user = new AdminUser($_SESSION['user_id'], $_SESSION['email'], $_SESSION['role']);
$profileData = $user->getStaffProfileData();

if (!$profileData) {
    die("Erreur : Profil non trouvé.");
}

$db = Database::getInstance()->getConnection();
$dept_id = $profileData['departement_id'];

// Handle professor deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_professeur') {
    if (isset($_POST['professeur_id'])) {
        $prof_id = intval($_POST['professeur_id']);
        
        // Verify professor belongs to this department
        $stmt = $db->prepare("SELECT account_id FROM professeurs WHERE id = ? AND departement_id = ?");
        $stmt->execute([$prof_id, $dept_id]);
        $prof = $stmt->fetch();
        
        if ($prof) {
            // Delete professor
            $stmt = $db->prepare("DELETE FROM professeurs WHERE id = ?");
            $stmt->execute([$prof_id]);
            
            // Delete associated account
            $stmt = $db->prepare("DELETE FROM accounts WHERE id = ?");
            $stmt->execute([$prof['account_id']]);
            
            $_SESSION['success_message'] = 'Professeur supprimé avec succès.';
            header("Location: chef_departement.php?view=professeurs");
            exit();
        }
    }
}

// Handle formation add
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_formation') {
    if (isset($_POST['formation_nom']) && !empty(trim($_POST['formation_nom']))) {
        $formation_nom = trim($_POST['formation_nom']);
        $stmt = $db->prepare("INSERT INTO formations (nom, departement_id) VALUES (?, ?)");
        $stmt->execute([$formation_nom, $dept_id]);
        $_SESSION['success_message'] = 'Formation ajoutée avec succès.';
        header("Location: chef_departement.php");
        exit();
    }
}

// Handle formation delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_formation') {
    if (isset($_POST['formation_id'])) {
        $form_id = intval($_POST['formation_id']);
        
        // Verify formation belongs to this department
        $stmt = $db->prepare("SELECT id FROM formations WHERE id = ? AND departement_id = ?");
        $stmt->execute([$form_id, $dept_id]);
        if ($stmt->fetch()) {
            // Delete formation (cascade will delete niveaux, specialites, etc.)
            $stmt = $db->prepare("DELETE FROM formations WHERE id = ?");
            $stmt->execute([$form_id]);
            $_SESSION['success_message'] = 'Formation supprimée avec succès.';
            header("Location: chef_departement.php");
            exit();
        }
    }
}

// Handle niveau add
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_niveau') {
    if (isset($_POST['niveau_nom']) && isset($_POST['formation_id']) && !empty(trim($_POST['niveau_nom']))) {
        $niveau_nom = trim($_POST['niveau_nom']);
        $form_id = intval($_POST['formation_id']);
        
        // Verify formation belongs to this department
        $stmt = $db->prepare("SELECT id FROM formations WHERE id = ? AND departement_id = ?");
        $stmt->execute([$form_id, $dept_id]);
        if ($stmt->fetch()) {
            $stmt = $db->prepare("INSERT INTO niveaux (nom, formation_id) VALUES (?, ?)");
            $stmt->execute([$niveau_nom, $form_id]);
            $_SESSION['success_message'] = 'Niveau ajouté avec succès.';
            header("Location: chef_departement.php?form_id=" . $form_id);
            exit();
        }
    }
}

// Handle niveau delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_niveau') {
    if (isset($_POST['niveau_id'])) {
        $niv_id = intval($_POST['niveau_id']);
        
        // Verify niveau belongs to this department
        $stmt = $db->prepare("SELECT n.id FROM niveaux n JOIN formations f ON n.formation_id = f.id WHERE n.id = ? AND f.departement_id = ?");
        $stmt->execute([$niv_id, $dept_id]);
        if ($stmt->fetch()) {
            // Delete niveau (cascade will delete specialites, etc.)
            $stmt = $db->prepare("DELETE FROM niveaux WHERE id = ?");
            $stmt->execute([$niv_id]);
            $_SESSION['success_message'] = 'Niveau supprimé avec succès.';
            header("Location: chef_departement.php");
            exit();
        }
    }
}

// Handle single student deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_student_single') {
    if (isset($_POST['student_id'])) {
        $student_id = intval($_POST['student_id']);
        
        // Verify student belongs to this department
        $stmt = $db->prepare("
            SELECT e.account_id 
            FROM etudiants e
            JOIN groupes g ON e.groupe_id = g.id
            JOIN sections sec ON g.section_id = sec.id
            JOIN specialites spec ON sec.specialite_id = spec.id
            JOIN niveaux n ON spec.niveau_id = n.id
            JOIN formations f ON n.formation_id = f.id
            WHERE e.id = ? AND f.departement_id = ?
        ");
        $stmt->execute([$student_id, $dept_id]);
        $student = $stmt->fetch();
        
        if ($student) {
            // Delete student
            $stmt = $db->prepare("DELETE FROM etudiants WHERE id = ?");
            $stmt->execute([$student_id]);
            
            // Delete associated account
            $stmt = $db->prepare("DELETE FROM accounts WHERE id = ?");
            $stmt->execute([$student['account_id']]);
            
            $_SESSION['success_message'] = 'Étudiant supprimé avec succès.';
            header("Location: chef_departement.php?view=etudiants");
            exit();
        }
    }
}

// Handle student deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_students') {
    if (isset($_POST['student_ids']) && !empty($_POST['student_ids'])) {
        $student_ids_json = $_POST['student_ids'];
        $student_ids = json_decode($student_ids_json, true);
        
        if (is_array($student_ids) && count($student_ids) > 0) {
            $student_ids = array_map('intval', $student_ids);
            $placeholders = implode(',', array_fill(0, count($student_ids), '?'));
            
            // Get group IDs for M1 and M2 to protect them
            $stmt = $db->prepare("
                SELECT DISTINCT g.id 
                FROM groupes g
                JOIN sections sec ON g.section_id = sec.id
                JOIN specialites spec ON sec.specialite_id = spec.id
                JOIN niveaux n ON spec.niveau_id = n.id
                WHERE n.nom IN ('M1', 'M2')
            ");
            $stmt->execute();
            $protected_groups = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (empty($protected_groups)) {
                $protected_groups = [0]; // Dummy value to prevent SQL error
            }
            
            // Get account IDs of students to delete (only non-protected)
            $stmt = $db->prepare("
                SELECT account_id FROM etudiants 
                WHERE id IN ($placeholders)
                AND groupe_id NOT IN (" . implode(',', array_fill(0, count($protected_groups), '?')) . ")
            ");
            $params = array_merge($student_ids, $protected_groups);
            $stmt->execute($params);
            $account_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            // Delete students (only non-protected)
            $stmt = $db->prepare("
                DELETE FROM etudiants 
                WHERE id IN ($placeholders)
                AND groupe_id NOT IN (" . implode(',', array_fill(0, count($protected_groups), '?')) . ")
            ");
            $stmt->execute($params);
            $deleted_count = $stmt->rowCount();
            
            // Delete associated accounts
            if (!empty($account_ids)) {
                $account_placeholders = implode(',', array_fill(0, count($account_ids), '?'));
                $stmt = $db->prepare("DELETE FROM accounts WHERE id IN ($account_placeholders)");
                $stmt->execute($account_ids);
            }
            
            $_SESSION['success_message'] = $deleted_count . ' étudiant(s) supprimé(s) avec succès.';
            header("Location: chef_departement.php?view=etudiants");
            exit();
        }
    }
}

// Handle schedule confirmation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'confirm_schedule') {
    // Create table if it doesn't exist with proper structure
    $db->exec("CREATE TABLE IF NOT EXISTS schedules_confirmations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        departement_id INT NOT NULL,
        chef_id INT,
        generated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        confirmed_at DATETIME,
        status VARCHAR(20) NOT NULL DEFAULT 'generated',
        UNIQUE KEY unique_dept_confirmation (departement_id),
        FOREIGN KEY (departement_id) REFERENCES departements(id) ON DELETE CASCADE,
        FOREIGN KEY (chef_id) REFERENCES accounts(id) ON DELETE CASCADE,
        INDEX idx_status (status),
        INDEX idx_dept_confirmed (departement_id, confirmed_at DESC)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    // Update confirmation record - set chef_id and confirmed_at, status to 'confirmed'
    $stmt = $db->prepare("
        UPDATE schedules_confirmations 
        SET chef_id = ?, confirmed_at = NOW(), status = 'confirmed'
        WHERE departement_id = ?
    ");
    $stmt->execute([$_SESSION['user_id'], $dept_id]);
    
    // If no rows were updated, insert a new record
    if ($stmt->rowCount() === 0) {
        $stmt = $db->prepare("
            INSERT INTO schedules_confirmations (departement_id, chef_id, confirmed_at, status) 
            VALUES (?, ?, NOW(), 'confirmed')
        ");
        $stmt->execute([$dept_id, $_SESSION['user_id']]);
    }
    
    $_SESSION['success_message'] = 'Le planning a été confirmé avec succès.';
    header("Location: chef_departement.php?view=planning");
    exit();
}

// 1. Fetch Formations for the sidebar
$stmt = $db->prepare("SELECT * FROM formations WHERE departement_id = ? ORDER BY nom");
$stmt->execute([$dept_id]);
$formations = $stmt->fetchAll();

// 2. Global stats for the department
$nb_formations = count($formations);

$stmt = $db->prepare("SELECT COUNT(s.id) FROM specialites s JOIN niveaux n ON s.niveau_id = n.id JOIN formations f ON n.formation_id = f.id WHERE f.departement_id = ?");
$stmt->execute([$dept_id]);
$nb_specialites = $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM professeurs WHERE departement_id = ?");
$stmt->execute([$dept_id]);
$nb_profs = $stmt->fetchColumn();

$stmt = $db->prepare("
    SELECT COUNT(e.id) 
    FROM etudiants e
    JOIN groupes g ON e.groupe_id = g.id
    JOIN sections s ON g.section_id = s.id
    JOIN specialites spec ON s.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    WHERE f.departement_id = ?
");
$stmt->execute([$dept_id]);
$nb_etudiants = $stmt->fetchColumn();

// Navigation logic
$selected_form_id = $_GET['form_id'] ?? null;
$selected_niv_id = $_GET['niv_id'] ?? null;
$selected_spec_id = $_GET['spec_id'] ?? null;
$selected_sec_id = $_GET['sec_id'] ?? null;
$selected_grp_id = $_GET['grp_id'] ?? null;
$view = $_GET['view'] ?? 'overview'; 

// Validation STRICTE des accès
if ($selected_form_id) {
    $stmt = $db->prepare("SELECT 1 FROM formations WHERE id = ? AND departement_id = ?");
    $stmt->execute([$selected_form_id, $dept_id]);
    if (!$stmt->fetch()) { header("Location: chef_departement.php"); exit(); }
}
if ($selected_niv_id) {
    $stmt = $db->prepare("SELECT 1 FROM niveaux n JOIN formations f ON n.formation_id = f.id WHERE n.id = ? AND f.departement_id = ?");
    $stmt->execute([$selected_niv_id, $dept_id]);
    if (!$stmt->fetch()) { header("Location: chef_departement.php"); exit(); }
}
if ($selected_spec_id) {
    $stmt = $db->prepare("SELECT 1 FROM specialites s JOIN niveaux n ON s.niveau_id = n.id JOIN formations f ON n.formation_id = f.id WHERE s.id = ? AND f.departement_id = ?");
    $stmt->execute([$selected_spec_id, $dept_id]);
    if (!$stmt->fetch()) { header("Location: chef_departement.php"); exit(); }
}

// Shortcut name for avatar
$shortcut = strtoupper(substr($profileData['prenom'], 0, 1) . substr($profileData['nom'], 0, 1));

// Get current date for greeting
$currentHour = date('H');
if ($currentHour < 12) {
    $greeting = "Bonjour";
} elseif ($currentHour < 18) {
    $greeting = "Bon après-midi";
} else {
    $greeting = "Bonsoir";
}
?>
<!DOCTYPE html>
<html lang="fr" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chef de Département - FS UMBB</title>
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        primary: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            200: '#bfdbfe',
                            300: '#93c5fd',
                            400: '#60a5fa',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                            800: '#1e40af',
                            900: '#1e3a8a',
                        }
                    },
                    animation: {
                        'float': 'float 3s ease-in-out infinite',
                        'pulse-slow': 'pulse 3s cubic-bezier(0.4, 0, 0.6, 1) infinite',
                        'slide-up': 'slideUp 0.3s ease-out',
                    },
                    keyframes: {
                        float: {
                            '0%, 100%': { transform: 'translateY(0)' },
                            '50%': { transform: 'translateY(-10px)' },
                        },
                        slideUp: {
                            '0%': { transform: 'translateY(10px)', opacity: '0' },
                            '100%': { transform: 'translateY(0)', opacity: '1' },
                        }
                    }
                }
            }
        }
    </script>
    
    <!-- Material Icons -->
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Round" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <style>
        :root {
            --color-primary: #3b82f6;
            --color-primary-dark: #1d4ed8;
            --color-secondary: #8b5cf6;
            --color-accent: #10b981;
            --color-danger: #ef4444;
            --color-warning: #f59e0b;
            --color-info: #0ea5e9;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            min-height: 100vh;
            color: #1e293b;
        }
        
        .dark body {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #f1f5f9;
        }
        
        /* Glassmorphism */
        .glass {
            background: rgba(255, 255, 255, 0.7);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .dark .glass {
            background: rgba(30, 41, 59, 0.7);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        /* Modern cards */
        .modern-card {
            background: white;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .dark .modern-card {
            background: #1e293b;
            border: 1px solid rgba(255, 255, 255, 0.05);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
        }
        
        .modern-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.15);
        }
        
        .dark .modern-card:hover {
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.4);
        }
        
        /* Modern buttons */
        .btn-modern {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            gap: 8px;
            position: relative;
            overflow: hidden;
        }
        
        .btn-modern:before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: 0.5s;
        }
        
        .btn-modern:hover:before {
            left: 100%;
        }
        
        .btn-modern-primary {
            background: linear-gradient(135deg, var(--color-primary) 0%, var(--color-primary-dark) 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }
        
        .btn-modern-primary:hover {
            box-shadow: 0 6px 20px rgba(59, 130, 246, 0.4);
            transform: translateY(-2px);
        }
        
        .btn-modern-secondary {
            background: linear-gradient(135deg, var(--color-secondary) 0%, #7c3aed 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(139, 92, 246, 0.3);
        }
        
        .btn-modern-outline {
            background: transparent;
            border: 2px solid var(--color-primary);
            color: var(--color-primary);
        }
        
        .dark .btn-modern-outline {
            border-color: var(--color-primary);
            color: var(--color-primary);
        }
        
        /* Status badges */
        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            gap: 6px;
        }
        
        .status-badge i {
            font-size: 10px;
        }
        
        .status-active {
            background: rgba(16, 185, 129, 0.15);
            color: #10b981;
            border: 1px solid rgba(16, 185, 129, 0.3);
        }
        
        .status-pending {
            background: rgba(245, 158, 11, 0.15);
            color: #f59e0b;
            border: 1px solid rgba(245, 158, 11, 0.3);
        }
        
        .status-completed {
            background: rgba(59, 130, 246, 0.15);
            color: var(--color-primary);
            border: 1px solid rgba(59, 130, 246, 0.3);
        }
        
        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        
        ::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 4px;
        }
        
        .dark ::-webkit-scrollbar-track {
            background: #334155;
        }
        
        ::-webkit-scrollbar-thumb {
            background: var(--color-primary);
            border-radius: 4px;
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: var(--color-primary-dark);
        }
        
        /* Loading animation */
        .loading-spinner {
            width: 40px;
            height: 40px;
            border: 3px solid #f1f5f9;
            border-top: 3px solid var(--color-primary);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        .dark .loading-spinner {
            border-color: #334155;
            border-top-color: var(--color-primary);
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .timetable-grid {
                grid-template-columns: 80px repeat(7, 1fr);
                font-size: 12px;
            }
            
            .timetable-cell {
                padding: 8px;
                min-height: 80px;
            }
        }
        
        @media (max-width: 640px) {
            .timetable-grid {
                display: block;
                overflow-x: auto;
                white-space: nowrap;
            }
            
            .timetable-grid > div {
                display: inline-block;
                width: 200px;
                vertical-align: top;
            }
        }
        
        /* Theme toggle */
        .theme-toggle {
            position: relative;
            width: 60px;
            height: 30px;
            background: #e2e8f0;
            border-radius: 15px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .dark .theme-toggle {
            background: #334155;
        }
        
        .theme-toggle:after {
            content: '';
            position: absolute;
            top: 2px;
            left: 2px;
            width: 26px;
            height: 26px;
            background: white;
            border-radius: 50%;
            transition: all 0.3s ease;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        
        .theme-toggle.active:after {
            transform: translateX(30px);
            background: #fbbf24;
        }
        
        /* Floating elements */
        .floating-element {
            animation: float 6s ease-in-out infinite;
        }
        
        .floating-element:nth-child(2) {
            animation-delay: 1s;
        }
        
        .floating-element:nth-child(3) {
            animation-delay: 2s;
        }
    </style>
</head>
<body>
    <!-- Top Navigation -->
    <nav class="glass sticky top-0 z-50 border-b border-gray-200 dark:border-gray-800">
        <div class="container mx-auto px-4 py-3">
            <div class="flex items-center justify-between">
                <!-- Logo and Brand -->
                <div class="flex items-center space-x-4">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center shadow-lg">
                        <i class="fas fa-graduation-cap text-white text-xl"></i>
                    </div>
                    <div>
                        <h1 class="text-xl font-bold bg-gradient-to-r from-primary-600 to-secondary-500 bg-clip-text text-transparent">
                            FS UMBB
                        </h1>
                        <p class="text-xs text-gray-600 dark:text-gray-400 font-medium">Dashboard Chef de Département</p>
                    </div>
                </div>
                
                <!-- Right side: User profile and theme toggle -->
                <div class="flex items-center space-x-4">
                    <!-- Theme Toggle -->
                    <div class="flex items-center space-x-2">
                        <i class="fas fa-sun text-yellow-500 text-sm"></i>
                        <div class="theme-toggle" onclick="toggleTheme()"></div>
                        <i class="fas fa-moon text-indigo-500 text-sm"></i>
                    </div>
                    
                    <!-- User Profile -->
                    <div class="relative group">
                        <button class="flex items-center space-x-3 p-2 rounded-xl hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors">
                            <div class="w-10 h-10 rounded-full bg-gradient-to-br from-primary-500 to-secondary-500 flex items-center justify-center text-white font-bold shadow-lg">
                                <?php echo $shortcut; ?>
                            </div>
                            <div class="text-left hidden md:block">
                                <p class="font-semibold text-sm"><?php echo $profileData['prenom'] . ' ' . $profileData['nom']; ?></p>
                                <p class="text-xs text-gray-600 dark:text-gray-400"><?php echo $profileData['departement_nom']; ?></p>
                            </div>
                            <i class="fas fa-chevron-down text-gray-400 text-sm"></i>
                        </button>
                        
                        <!-- Dropdown Menu -->
                        <div class="absolute right-0 top-full mt-2 w-64 bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 invisible opacity-0 group-hover:visible group-hover:opacity-100 transition-all duration-200 z-50">
                            <div class="p-4 border-b border-gray-100 dark:border-gray-700">
                                <div class="flex items-center space-x-3">
                                    <div class="w-12 h-12 rounded-full bg-gradient-to-br from-primary-500 to-secondary-500 flex items-center justify-center text-white font-bold">
                                        <?php echo $shortcut; ?>
                                    </div>
                                    <div>
                                        <p class="font-bold"><?php echo $profileData['prenom'] . ' ' . $profileData['nom']; ?></p>
                                        <p class="text-sm text-gray-600 dark:text-gray-400">Chef de Département</p>
                                        <p class="text-xs text-gray-500 dark:text-gray-500"><?php echo $profileData['departement_nom']; ?></p>
                                    </div>
                                </div>
                            </div>
                            <div class="p-2">
                                <a href="?view=overview" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                                    <i class="fas fa-tachometer-alt text-primary-500"></i>
                                    <span>Dashboard</span>
                                </a>
                                <a href="?view=professeurs" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                                    <i class="fas fa-user-tie text-blue-500"></i>
                                    <span>Professeurs</span>
                                </a>
                                <a href="?view=etudiants" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                                    <i class="fas fa-users text-green-500"></i>
                                    <span>Étudiants</span>
                                </a>
                                <a href="?view=planning" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                                    <i class="fas fa-calendar-check text-purple-500"></i>
                                    <span>Planning</span>
                                </a>
                                <div class="border-t border-gray-100 dark:border-gray-700 my-2"></div>
                                <a href="../../logout.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-red-50 dark:hover:bg-red-900/20 text-red-600 dark:text-red-400 transition-colors">
                                    <i class="fas fa-sign-out-alt"></i>
                                    <span>Déconnexion</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container mx-auto px-4 py-8">
        <!-- Welcome Header -->
        <div class="mb-8">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-3xl font-bold mb-2"><?php echo $greeting; ?>, <span class="bg-gradient-to-r from-primary-600 to-secondary-500 bg-clip-text text-transparent"><?php echo $profileData['prenom']; ?>!</span></h1>
                    <p class="text-gray-600 dark:text-gray-400">Bienvenue sur le dashboard de gestion du département <span class="font-semibold"><?php echo $profileData['departement_nom']; ?></span></p>
                </div>
                <div class="text-right">
                    <div class="inline-flex items-center px-4 py-2 rounded-full bg-gradient-to-r from-primary-50 to-secondary-50 dark:from-gray-800 dark:to-gray-800 border border-primary-200 dark:border-gray-700">
                        <span class="text-sm font-semibold text-primary-700 dark:text-primary-300"><?php echo date('l d F Y'); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <div class="mb-8">
            <div class="flex flex-wrap gap-2 mb-6">
                <a href="chef_departement.php" class="px-4 py-2 rounded-lg <?php echo $view === 'overview' ? 'bg-primary-600 text-white' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'; ?> transition-colors font-medium">
                    <i class="fas fa-tachometer-alt mr-2"></i>
                    Vue d'ensemble
                </a>
                <a href="?view=planning" class="px-4 py-2 rounded-lg <?php echo $view === 'planning' ? 'bg-primary-600 text-white' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'; ?> transition-colors font-medium">
                    <i class="fas fa-calendar-check mr-2"></i>
                    Planning des Examens
                </a>
                <a href="?view=professeurs" class="px-4 py-2 rounded-lg <?php echo $view === 'professeurs' ? 'bg-primary-600 text-white' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'; ?> transition-colors font-medium">
                    <i class="fas fa-user-tie mr-2"></i>
                    Professeurs
                </a>
                <a href="?view=etudiants" class="px-4 py-2 rounded-lg <?php echo $view === 'etudiants' ? 'bg-primary-600 text-white' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'; ?> transition-colors font-medium">
                    <i class="fas fa-users mr-2"></i>
                    Étudiants
                </a>
            </div>
            
            <!-- Formations Navigation -->
            <?php if ($view === 'overview' || $view === 'professeurs' || $view === 'etudiants'): ?>
            <div class="mb-6">
                <h3 class="text-sm font-semibold text-gray-600 dark:text-gray-400 mb-2">FORMATIONS</h3>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($formations as $f): ?>
                    <a href="?form_id=<?php echo $f['id']; ?>" class="px-3 py-1.5 text-sm rounded-full <?php echo $selected_form_id == $f['id'] ? 'bg-primary-100 dark:bg-primary-900/30 text-primary-700 dark:text-primary-400 border border-primary-200 dark:border-primary-800' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'; ?> transition-colors">
                        <?php echo $f['nom']; ?>
                    </a>
                    <?php endforeach; ?>
                    <button onclick="document.getElementById('add-formation-modal').classList.remove('hidden')" class="px-3 py-1.5 text-sm rounded-full bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-200 dark:hover:bg-emerald-800/50 transition-colors">
                        <i class="fas fa-plus mr-1"></i> Ajouter
                    </button>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Add Formation Modal -->
        <div id="add-formation-modal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50">
            <div class="modern-card max-w-md w-full mx-4">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-2xl font-bold">Ajouter Formation</h3>
                    <button onclick="document.getElementById('add-formation-modal').classList.add('hidden')" class="p-2 hover:bg-gray-100 dark:hover:bg-gray-800 rounded-lg">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="add_formation">
                    <div class="mb-6">
                        <label class="block text-sm font-semibold mb-2">Nom de la Formation</label>
                        <input type="text" name="formation_nom" required class="w-full px-3 py-2 border border-gray-300 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800" placeholder="Ex: Informatique (LMD)">
                    </div>
                    <div class="flex items-center gap-4">
                        <button type="submit" class="flex-1 btn-modern btn-modern-primary">
                            Ajouter
                        </button>
                        <button type="button" onclick="document.getElementById('add-formation-modal').classList.add('hidden')" class="btn-modern btn-modern-outline">
                            Annuler
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Success Message -->
        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="mb-6 modern-card bg-green-50 dark:bg-green-900/20 border-green-200 dark:border-green-800">
                <div class="flex items-center gap-3">
                    <i class="fas fa-check-circle text-green-600 dark:text-green-400"></i>
                    <span class="font-semibold"><?php echo htmlspecialchars($_SESSION['success_message']); ?></span>
                </div>
                <?php unset($_SESSION['success_message']); ?>
            </div>
        <?php endif; ?>

        <!-- Main Content Area -->
        <?php if ($view === 'professeurs'): ?>
            <!-- PROFESSORS VIEW -->
            <?php
            // Get filter parameter
            $filter_surveillant = $_GET['filter_surveillant'] ?? 'all';
            
            // Get all professors for this department with surveillance counts
            $query = "
                SELECT 
                    p.id,
                    p.nom,
                    p.prenom,
                    p.grade,
                    a.email,
                    COUNT(DISTINCT e.id) as surveillance_count
                FROM professeurs p
                JOIN accounts a ON p.account_id = a.id
                LEFT JOIN examens_professeurs ep ON p.id = ep.professeur_id
                LEFT JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
                LEFT JOIN examens e ON eg.examen_id = e.id
                WHERE p.departement_id = ?
            ";
            
            if ($filter_surveillant === 'yes') {
                $query .= " GROUP BY p.id, p.nom, p.prenom, p.grade, a.email HAVING surveillance_count > 0";
            } else if ($filter_surveillant === 'no') {
                $query .= " GROUP BY p.id, p.nom, p.prenom, p.grade, a.email HAVING surveillance_count = 0";
            } else {
                $query .= " GROUP BY p.id, p.nom, p.prenom, p.grade, a.email";
            }
            
            $query .= " ORDER BY surveillance_count DESC, p.nom, p.prenom";
            
            $stmt = $db->prepare($query);
            $stmt->execute([$dept_id]);
            $professeurs = $stmt->fetchAll();
            
            // Get grade distribution
            $stmt = $db->prepare("
                SELECT grade, COUNT(*) as count
                FROM professeurs
                WHERE departement_id = ?
                GROUP BY grade
                ORDER BY grade
            ");
            $stmt->execute([$dept_id]);
            $grade_stats = $stmt->fetchAll();
            ?>
            
            <div class="space-y-6">
                <!-- Stats Cards -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                    <!-- Total Professors Card -->
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-user-tie text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-active">
                                <i class="fas fa-circle"></i> Actif
                            </span>
                        </div>
                        <h3 class="text-2xl font-bold mb-2"><?php echo count($professeurs); ?></h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Professeurs</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex items-center text-sm">
                                <i class="fas fa-chart-bar text-primary-500 mr-2"></i>
                                <span class="text-gray-600 dark:text-gray-400">Département <?php echo $profileData['departement_nom']; ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- With Surveillance Card -->
                    <?php
                    $with_surveillance = array_filter($professeurs, function($p) {
                        return $p['surveillance_count'] > 0;
                    });
                    ?>
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-accent to-emerald-500 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-calendar-check text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-pending">
                                <i class="fas fa-circle"></i> Surveillance
                            </span>
                        </div>
                        <h3 class="text-2xl font-bold mb-2"><?php echo count($with_surveillance); ?></h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Avec surveillance</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex items-center text-sm">
                                <i class="fas fa-user-check text-accent mr-2"></i>
                                <span class="text-gray-600 dark:text-gray-400">Affectés aux examens</span>
                            </div>
                        </div>
                    </div>

                    <!-- Without Surveillance Card -->
                    <?php
                    $without_surveillance = array_filter($professeurs, function($p) {
                        return $p['surveillance_count'] == 0;
                    });
                    ?>
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-secondary-500 to-purple-600 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-user-clock text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-completed">
                                <i class="fas fa-circle"></i> Disponible
                            </span>
                        </div>
                        <h3 class="text-xl font-bold mb-2"><?php echo count($without_surveillance); ?></h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Sans surveillance</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex items-center text-sm">
                                <i class="fas fa-clock text-secondary-500 mr-2"></i>
                                <span class="text-gray-600 dark:text-gray-400">Disponibles</span>
                            </div>
                        </div>
                    </div>

                    <!-- Actions Card -->
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-warning to-amber-500 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-cogs text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-active">
                                <i class="fas fa-circle"></i> Actions
                            </span>
                        </div>
                        <h3 class="text-xl font-bold mb-2">Gestion</h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Actions rapides</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <a href="add_professor.php" class="btn-modern btn-modern-primary w-full text-center">
                                <i class="fas fa-user-plus"></i>
                                Ajouter Professeur
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Grade Statistics -->
                <div class="modern-card">
                    <h3 class="text-xl font-bold mb-6 flex items-center gap-3">
                        <i class="fas fa-award text-primary-600"></i>
                        Répartition par Grade
                    </h3>
                    <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
                        <?php foreach($grade_stats as $stat): ?>
                        <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700">
                            <p class="text-sm font-semibold text-gray-600 dark:text-gray-400 mb-1"><?php echo htmlspecialchars($stat['grade'] ?? 'Non spécifié'); ?></p>
                            <p class="text-2xl font-bold text-primary-600 dark:text-primary-400"><?php echo $stat['count']; ?></p>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Surveillance Filter -->
                <div class="modern-card">
                    <form method="GET" action="" class="flex flex-col lg:flex-row lg:items-center gap-4">
                        <input type="hidden" name="view" value="professeurs">
                        <div class="flex items-center gap-3">
                            <i class="fas fa-filter text-primary-600"></i>
                            <label class="font-semibold text-gray-700 dark:text-gray-300">Filtrer par surveillance:</label>
                        </div>
                        <div class="flex gap-3">
                            <button type="submit" name="filter_surveillant" value="all" class="btn-modern <?php echo (!isset($_GET['filter_surveillant']) || $_GET['filter_surveillant'] === 'all') ? 'btn-modern-primary' : 'btn-modern-outline'; ?>">
                                Tous
                            </button>
                            <button type="submit" name="filter_surveillant" value="yes" class="btn-modern <?php echo (isset($_GET['filter_surveillant']) && $_GET['filter_surveillant'] === 'yes') ? 'btn-modern-primary' : 'btn-modern-outline'; ?>">
                                <i class="fas fa-check-circle"></i> Avec surveillance
                            </button>
                            <button type="submit" name="filter_surveillant" value="no" class="btn-modern <?php echo (isset($_GET['filter_surveillant']) && $_GET['filter_surveillant'] === 'no') ? 'btn-modern-primary' : 'btn-modern-outline'; ?>">
                                <i class="fas fa-times-circle"></i> Sans surveillance
                            </button>
                        </div>
                        <div class="ml-auto font-semibold text-gray-600 dark:text-gray-400">
                            <?php echo count($professeurs); ?> professeur(s) trouvé(s)
                        </div>
                    </form>
                </div>

                <!-- Professors Table -->
                <div class="modern-card overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-gray-50 dark:bg-gray-800">
                                <tr>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700 dark:text-gray-300">Professeur</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700 dark:text-gray-300">Grade</th>
                                    <th class="px6 py-4 text-left text-sm font-semibold text-gray-700 dark:text-gray-300">Email</th>
                                    <th class="px-6 py-4 text-center text-sm font-semibold text-gray-700 dark:text-gray-300">Surveillances</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700 dark:text-gray-300">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                <?php if (empty($professeurs)): ?>
                                    <tr>
                                        <td colspan="5" class="px-6 py-12 text-center">
                                            <div class="flex flex-col items-center gap-4">
                                                <i class="fas fa-user-slash text-4xl text-gray-300 dark:text-gray-600"></i>
                                                <p class="text-gray-500 dark:text-gray-400 font-semibold">Aucun professeur trouvé</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach($professeurs as $prof): ?>
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors">
                                        <td class="px-6 py-4">
                                            <div>
                                                <p class="font-semibold text-gray-900 dark:text-white"><?php echo htmlspecialchars($prof['prenom'] . ' ' . $prof['nom']); ?></p>
                                                <p class="text-sm text-gray-500 dark:text-gray-400">ID: <?php echo $prof['id']; ?></p>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <span class="px-3 py-1 bg-primary-100 dark:bg-primary-900/30 text-primary-700 dark:text-primary-400 rounded-lg text-sm font-semibold">
                                                <?php echo htmlspecialchars($prof['grade'] ?? 'Non spécifié'); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <span class="text-sm text-gray-600 dark:text-gray-400"><?php echo htmlspecialchars($prof['email']); ?></span>
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            <?php if ($prof['surveillance_count'] > 0): ?>
                                                <div class="inline-flex items-center gap-2 px-3 py-1 bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400 rounded-full font-semibold">
                                                    <i class="fas fa-check-circle"></i>
                                                    <span><?php echo $prof['surveillance_count']; ?></span>
                                                </div>
                                            <?php else: ?>
                                                <div class="inline-flex items-center gap-2 px-3 py-1 bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-400 rounded-full font-semibold">
                                                    <i class="fas fa-minus-circle"></i>
                                                    <span>Aucune</span>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <form method="POST" action="" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer ce professeur ?');" class="inline">
                                                <input type="hidden" name="action" value="delete_professeur">
                                                <input type="hidden" name="professeur_id" value="<?php echo $prof['id']; ?>">
                                                <button type="submit" class="btn-modern btn-modern-outline !bg-red-50 !text-red-600 !border-red-200 hover:!bg-red-100">
                                                    <i class="fas fa-trash-alt"></i>
                                                    Supprimer
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php elseif ($view === 'planning'): ?>
            <!-- PLANNING VIEW -->
            <?php
            // Get filter options
            $stmt = $db->prepare("SELECT * FROM formations WHERE departement_id = ? ORDER BY nom");
            $stmt->execute([$dept_id]);
            $filter_formations = $stmt->fetchAll();
            
            // Dynamic Week Logic
            $week_offset = isset($_GET['week_offset']) ? (int)$_GET['week_offset'] : 0;
            $start_of_week = new DateTime();
            $start_of_week->modify($week_offset . ' weeks');
            if ($start_of_week->format('w') != 6) {
                $start_of_week->modify('last saturday');
            }
            $end_of_week = clone $start_of_week;
            $end_of_week->modify('+6 days');
            $date_range_label = $start_of_week->format('d M') . ' - ' . $end_of_week->format('d M, Y');
            
            // Check confirmation status for this department
            $conf_query = "SELECT * FROM schedules_confirmations WHERE departement_id = ? LIMIT 1";
            $stmt = $db->prepare($conf_query);
            $stmt->execute([$dept_id]);
            $confirmation = $stmt->fetch();
            $is_confirmed = $confirmation && $confirmation['status'] === 'confirmed';
            ?>
            
            <div class="space-y-6">
                <!-- Stats Cards -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                    <!-- Week Card -->
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-calendar-week text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-active">
                                <i class="fas fa-circle"></i> Semaine
                            </span>
                        </div>
                        <h3 class="text-2xl font-bold mb-2"><?php echo $date_range_label; ?></h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Période du planning</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex items-center text-sm">
                                <i class="fas fa-calendar-day text-primary-500 mr-2"></i>
                                <span class="text-gray-600 dark:text-gray-400">Semaine <?php echo $week_offset >= 0 ? 'courante +' . $week_offset : 'précédente ' . $week_offset; ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Status Card -->
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-<?php echo $is_confirmed ? 'emerald' : 'amber'; ?>-500 to-<?php echo $is_confirmed ? 'emerald' : 'amber'; ?>-600 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-<?php echo $is_confirmed ? 'check-circle' : 'clock'; ?> text-white text-xl"></i>
                            </div>
                            <span class="status-badge <?php echo $is_confirmed ? 'status-active' : 'status-pending'; ?>">
                                <i class="fas fa-circle"></i> <?php echo $is_confirmed ? 'Confirmé' : 'En attente'; ?>
                            </span>
                        </div>
                        <h3 class="text-2xl font-bold mb-2"><?php echo $is_confirmed ? 'Confirmé' : 'À confirmer'; ?></h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Statut du planning</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex items-center text-sm">
                                <i class="fas fa-<?php echo $is_confirmed ? 'shield-check' : 'exclamation-triangle'; ?> text-<?php echo $is_confirmed ? 'emerald' : 'amber'; ?>-500 mr-2"></i>
                                <span class="text-gray-600 dark:text-gray-400">
                                    <?php echo $is_confirmed ? 'Confirmé le ' . date('d/m/Y', strtotime($confirmation['confirmed_at'])) : 'En attente de confirmation'; ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Actions Card -->
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-secondary-500 to-purple-600 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-cogs text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-completed">
                                <i class="fas fa-circle"></i> Actions
                            </span>
                        </div>
                        <h3 class="text-xl font-bold mb-2">Navigation</h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Actions rapides</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex gap-2">
                                <a href="?view=planning&week_offset=<?php echo $week_offset - 1; ?>" class="flex-1 btn-modern btn-modern-outline text-center">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                                <a href="?view=planning&week_offset=0" class="flex-1 btn-modern btn-modern-outline text-center">
                                    Aujourd'hui
                                </a>
                                <a href="?view=planning&week_offset=<?php echo $week_offset + 1; ?>" class="flex-1 btn-modern btn-modern-outline text-center">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Week Navigation -->
                <div class="modern-card">
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div>
                            <h2 class="text-2xl font-bold mb-2 flex items-center">
                                <i class="fas fa-calendar-alt text-primary-500 mr-3"></i>
                                Planning des Examens
                            </h2>
                            <p class="text-gray-600 dark:text-gray-400">Semaine du <?php echo $date_range_label; ?></p>
                        </div>
                        
                        <div class="flex items-center space-x-3 mt-4 lg:mt-0">
                            <div class="flex items-center bg-gray-100 dark:bg-gray-800 rounded-xl p-1">
                                <a href="?view=planning&week_offset=<?php echo $week_offset - 1; ?>" class="p-2 rounded-lg hover:bg-white dark:hover:bg-gray-700">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                                <span class="px-4 py-2 font-semibold text-sm">Semaine</span>
                                <a href="?view=planning&week_offset=<?php echo $week_offset + 1; ?>" class="p-2 rounded-lg hover:bg-white dark:hover:bg-gray-700">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </div>
                            
                            <button onclick="refreshSchedule()" class="btn-modern btn-modern-primary">
                                <i class="fas fa-sync-alt"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="modern-card">
                    <h3 class="text-xl font-bold mb-6 flex items-center gap-3">
                        <i class="fas fa-filter text-primary-600"></i>
                        Filtres
                    </h3>
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-sm font-semibold mb-2">Formation</label>
                            <select id="filter-formation" onchange="updateFilters(); updateNiveauOptions();" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800">
                                <option value="">Toutes</option>
                                <?php foreach($filter_formations as $f): ?>
                                    <option value="<?php echo $f['id']; ?>"><?php echo htmlspecialchars($f['nom']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-2">Niveau</label>
                            <select id="filter-niveau" onchange="updateFilters(); updateSpecialiteOptions();" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800">
                                <option value="">Tous</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-2">Spécialité</label>
                            <select id="filter-specialite" onchange="updateFilters()" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800">
                                <option value="">Toutes</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-2">Vue</label>
                            <select id="filter-view" onchange="updateView()" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800">
                                <option value="tree">Vue Arborescente</option>
                                <option value="calendar">Vue Calendrier</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Tree View -->
                <div id="tree-view" class="modern-card">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-xl font-bold">Planning par Formation</h3>
                    </div>
                    <div id="tree-container" class="space-y-4">
                        <div class="text-center py-8">
                            <div class="loading-spinner mx-auto mb-4"></div>
                            <p class="text-gray-600 dark:text-gray-400">Chargement...</p>
                        </div>
                    </div>
                </div>
                
                <!-- Confirmation Section -->
                <?php if (!$is_confirmed): ?>
                    <div class="modern-card bg-gradient-to-r from-primary-50 to-blue-50 dark:from-primary-900/20 dark:to-blue-900/20 border-primary-200 dark:border-primary-800">
                        <div class="flex items-start justify-between mb-6">
                            <div class="flex-1">
                                <div class="flex items-center gap-3 mb-4">
                                    <i class="fas fa-clipboard-check text-3xl text-primary-600"></i>
                                    <h3 class="text-2xl font-bold">Confirmer le Planning</h3>
                                </div>
                                <p class="text-gray-700 dark:text-gray-300 mb-6">
                                    En confirmant ce planning, vous attestez avoir vérifié l'ensemble des examens programmés 
                                    pour votre département. Cette confirmation sera enregistrée et transmise au Doyen.
                                </p>
                            </div>
                        </div>
                        
                        <form method="POST" class="mt-4">
                            <input type="hidden" name="action" value="confirm_schedule">
                            <button type="submit" class="w-full btn-modern btn-modern-primary py-4 text-lg">
                                <i class="fas fa-check-circle"></i>
                                Confirmer le Planning du Département
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="modern-card bg-gradient-to-r from-green-50 to-emerald-50 dark:from-green-900/20 dark:to-emerald-900/20 border-green-200 dark:border-green-800">
                        <div class="text-center py-6">
                            <i class="fas fa-shield-check text-5xl text-green-600 mb-4"></i>
                            <h3 class="text-2xl font-bold mb-2">Planning Confirmé ✓</h3>
                            <p class="text-gray-700 dark:text-gray-300">
                                Ce planning a été confirmé le <strong><?php echo date('d/m/Y à H:i', strtotime($confirmation['confirmed_at'])); ?></strong>
                            </p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            
            <script>
                // Planning view JavaScript
                let currentDeptId = <?php echo $dept_id; ?>;
                let currentWeekStart = '<?php echo $start_of_week->format('Y-m-d'); ?>';
                let currentWeekEnd = '<?php echo $end_of_week->format('Y-m-d'); ?>';
                let currentView = 'tree';
                let currentFilters = {
                    formation_id: '',
                    niveau_id: '',
                    specialite_id: ''
                };
                
                // Initialize on page load
                window.addEventListener('DOMContentLoaded', function() {
                    if (document.getElementById('tree-container')) {
                        loadTreeView();
                    }
                });
                
                function loadTreeView() {
                    if (!currentDeptId) return;
                    
                    const container = document.getElementById('tree-container');
                    if (container) {
                        container.innerHTML = '<div class="text-center py-8 text-gray-500"><i class="fas fa-spinner fa-spin text-xl mx-auto mb-2"></i><p>Chargement...</p></div>';
                    }
                    
                    const params = new URLSearchParams({
                        dept_id: currentDeptId,
                        start_date: currentWeekStart,
                        end_date: currentWeekEnd,
                        ...currentFilters,
                        tree: '1'
                    });
                    
                    fetch(`get_dept_schedule_data.php?${params}`)
                        .then(r => r.json())
                        .then(exams => {
                            renderTreeView(exams);
                        })
                        .catch(err => {
                            console.error('Error loading tree view:', err);
                            if (container) {
                                container.innerHTML = '<p class="text-center py-8 text-red-500">Erreur lors du chargement</p>';
                            }
                        });
                }
                
                function renderTreeView(exams) {
                    const container = document.getElementById('tree-container');
                    if (!container) return;
                    
                    if (exams.length === 0) {
                        container.innerHTML = '<p class="text-gray-500 text-center py-8">Aucun examen planifié</p>';
                        return;
                    }
                    
                    // Organize exams by formation -> niveau -> specialite
                    const tree = {};
                    
                    exams.forEach(exam => {
                        const formKey = exam.formation_id;
                        const nivKey = exam.niveau_id;
                        const specKey = exam.specialite_id;
                        
                        if (!tree[formKey]) {
                            tree[formKey] = {
                                nom: exam.formation_nom,
                                niveaux: {}
                            };
                        }
                        
                        if (!tree[formKey].niveaux[nivKey]) {
                            tree[formKey].niveaux[nivKey] = {
                                nom: exam.niveau_nom,
                                specialites: {}
                            };
                        }
                        
                        if (!tree[formKey].niveaux[nivKey].specialites[specKey]) {
                            tree[formKey].niveaux[nivKey].specialites[specKey] = {
                                nom: exam.specialite_nom,
                                exams: []
                            };
                        }
                        
                        tree[formKey].niveaux[nivKey].specialites[specKey].exams.push(exam);
                    });
                    
                    // Render tree structure
                    let html = '';
                    Object.keys(tree).forEach(formId => {
                        const form = tree[formId];
                        const totalExams = Object.values(form.niveaux).reduce((sum, niv) => 
                            sum + Object.values(niv.specialites).reduce((s, spec) => s + spec.exams.length, 0), 0
                        );
                        
                        html += `
                            <div class="border-2 border-gray-200 dark:border-gray-700 rounded-xl overflow-hidden mb-4">
                                <div class="bg-emerald-600 text-white p-4 font-bold text-lg cursor-pointer flex items-center justify-between" onclick="toggleNode('form-${formId}')">
                                    <div class="flex items-center gap-3">
                                        <i class="fas fa-chevron-right" id="form-${formId}-icon"></i>
                                        <span>${form.nom}</span>
                                    </div>
                                    <span class="text-sm font-bold bg-white/20 px-3 py-1 rounded-full">${totalExams} examen(s)</span>
                                </div>
                                <div id="form-${formId}" class="hidden">
                        `;
                        
                        Object.keys(form.niveaux).forEach(nivId => {
                            const niv = form.niveaux[nivId];
                            const nivExams = Object.values(niv.specialites).reduce((sum, spec) => sum + spec.exams.length, 0);
                            
                            html += `
                                <div class="bg-blue-50 dark:bg-blue-900/20 border-b border-blue-200 dark:border-blue-800">
                                    <div class="p-4 font-bold text-blue-900 dark:text-blue-300 cursor-pointer flex items-center justify-between" onclick="toggleNode('niv-${nivId}')">
                                        <div class="flex items-center gap-3 pl-8">
                                            <i class="fas fa-chevron-right" id="niv-${nivId}-icon"></i>
                                            <span>${niv.nom}</span>
                                        </div>
                                        <span class="text-xs font-bold bg-blue-100 dark:bg-blue-800 text-blue-700 dark:text-blue-300 px-2 py-1 rounded-full">${nivExams} examen(s)</span>
                                    </div>
                                    <div id="niv-${nivId}" class="hidden">
                            `;
                            
                            Object.keys(niv.specialites).forEach(specId => {
                                const spec = niv.specialites[specId];
                                
                                html += `
                                    <div class="bg-purple-50 dark:bg-purple-900/20 border-b border-purple-200 dark:border-purple-800">
                                        <div class="p-4 font-semibold text-purple-900 dark:text-purple-300 cursor-pointer flex items-center justify-between" onclick="toggleNode('spec-${specId}')">
                                            <div class="flex items-center gap-3 pl-16">
                                                <i class="fas fa-chevron-right" id="spec-${specId}-icon"></i>
                                                <span>${spec.nom}</span>
                                            </div>
                                            <span class="text-xs font-bold bg-purple-100 dark:bg-purple-800 text-purple-700 dark:text-purple-300 px-2 py-1 rounded-full">${spec.exams.length} examen(s)</span>
                                        </div>
                                        <div id="spec-${specId}" class="hidden">
                                            <div class="p-4 pl-24 space-y-3">
                                `;
                                
                                spec.exams.forEach(exam => {
                                    const date = new Date(exam.datetime);
                                    const groups = exam.groups.map(g => g.nom).join(', ');
                                    const batiments = exam.groups.map(g => g.batiment_nom).filter((v,i,a) => a.indexOf(v) === i).join(', ');
                                    const profs = exam.professeurs.map(p => `${p.nom} ${p.prenom}`).join(', ') || 'Non assigné';
                                    
                                    html += `
                                        <div class="bg-white dark:bg-gray-800 border-2 border-purple-200 dark:border-purple-700 rounded-lg p-4">
                                            <div class="flex items-start justify-between mb-3">
                                                <div class="flex-1">
                                                    <h5 class="font-bold text-gray-900 dark:text-white text-lg mb-1">${exam.module_nom}</h5>
                                                    <p class="text-sm text-gray-600 dark:text-gray-400 mb-1">
                                                        <i class="fas fa-calendar mr-1"></i> ${date.toLocaleDateString('fr-FR', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })}
                                                    </p>
                                                    <p class="text-sm text-gray-600 dark:text-gray-400">
                                                        <i class="fas fa-clock mr-1"></i> ${exam.time_slot}
                                                    </p>
                                                </div>
                                                <span class="bg-emerald-100 dark:bg-emerald-900 text-emerald-700 dark:text-emerald-300 px-3 py-1 rounded-full text-xs font-bold ml-4">
                                                    ${exam.duree_minutes || 90} min
                                                </span>
                                            </div>
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
                                                <div>
                                                    <p class="font-bold text-gray-700 dark:text-gray-300 mb-1"><i class="fas fa-users mr-1"></i> Groupes:</p>
                                                    <p class="text-gray-600 dark:text-gray-400">${groups}</p>
                                                </div>
                                                <div>
                                                    <p class="font-bold text-gray-700 dark:text-gray-300 mb-1"><i class="fas fa-building mr-1"></i> Bâtiments:</p>
                                                    <p class="text-gray-600 dark:text-gray-400">${batiments}</p>
                                                </div>
                                                <div class="md:col-span-2">
                                                    <p class="font-bold text-gray-700 dark:text-gray-300 mb-1"><i class="fas fa-user-check mr-1"></i> Professeurs:</p>
                                                    <p class="text-gray-600 dark:text-gray-400">${profs}</p>
                                                </div>
                                            </div>
                                        </div>
                                    `;
                                });
                                
                                html += `</div></div></div>`;
                            });
                            
                            html += `</div></div>`;
                        });
                        
                        html += `</div></div>`;
                    });
                    
                    container.innerHTML = html || '<p class="text-gray-500 text-center py-8">Aucun examen planifié</p>';
                }
                
                function toggleNode(nodeId) {
                    const node = document.getElementById(nodeId);
                    const icon = document.getElementById(nodeId + '-icon');
                    if (node) {
                        node.classList.toggle('hidden');
                        if (icon) {
                            if (node.classList.contains('hidden')) {
                                icon.style.transform = 'rotate(0deg)';
                            } else {
                                icon.style.transform = 'rotate(90deg)';
                            }
                        }
                    }
                }
                
                function updateFilters() {
                    currentFilters.formation_id = document.getElementById('filter-formation')?.value || '';
                    currentFilters.niveau_id = document.getElementById('filter-niveau')?.value || '';
                    currentFilters.specialite_id = document.getElementById('filter-specialite')?.value || '';
                    
                    if (currentDeptId) {
                        loadTreeView();
                    }
                }
                
                function updateNiveauOptions() {
                    const formationId = document.getElementById('filter-formation')?.value;
                    const niveauSelect = document.getElementById('filter-niveau');
                    if (!niveauSelect) return;
                    
                    if (!formationId) {
                        niveauSelect.innerHTML = '<option value="">Tous</option>';
                        const specSelect = document.getElementById('filter-specialite');
                        if (specSelect) {
                            specSelect.innerHTML = '<option value="">Toutes</option>';
                        }
                        return;
                    }
                    
                    fetch(`get_niveaux.php?formation_id=${formationId}`)
                        .then(r => r.json())
                        .then(data => {
                            niveauSelect.innerHTML = '<option value="">Tous</option>';
                            data.forEach(n => {
                                niveauSelect.innerHTML += `<option value="${n.id}">${n.nom}</option>`;
                            });
                            const specSelect = document.getElementById('filter-specialite');
                            if (specSelect) {
                                specSelect.innerHTML = '<option value="">Toutes</option>';
                            }
                        })
                        .catch(err => {
                            console.error('Error loading niveaux:', err);
                            niveauSelect.innerHTML = '<option value="">Erreur de chargement</option>';
                        });
                }
                
                function updateSpecialiteOptions() {
                    const niveauId = document.getElementById('filter-niveau')?.value;
                    const specSelect = document.getElementById('filter-specialite');
                    if (!niveauId) {
                        if (specSelect) {
                            specSelect.innerHTML = '<option value="">Toutes</option>';
                        }
                        return;
                    }
                    fetch(`get_specialites.php?niveau_id=${niveauId}`)
                        .then(r => r.json())
                        .then(data => {
                            if (specSelect) {
                                specSelect.innerHTML = '<option value="">Toutes</option>';
                                data.forEach(s => {
                                    specSelect.innerHTML += `<option value="${s.id}">${s.nom}</option>`;
                                });
                            }
                        });
                }
                
                function updateView() {
                    currentView = document.getElementById('filter-view')?.value || 'tree';
                    const treeView = document.getElementById('tree-view');
                    
                    if (currentView === 'calendar') {
                        alert('La vue calendrier sera bientôt disponible');
                        document.getElementById('filter-view').value = 'tree';
                    } else {
                        loadTreeView();
                    }
                }
                
                function refreshSchedule() {
                    const container = document.getElementById('tree-container');
                    container.innerHTML = '<div class="text-center py-8"><i class="fas fa-spinner fa-spin text-xl mx-auto mb-2"></i><p>Actualisation...</p></div>';
                    loadTreeView();
                }
            </script>

        <?php elseif ($view === 'etudiants'): ?>
            <!-- STUDENTS VIEW -->
            <?php
            // Get filter parameters
            $filter_form = $_GET['filter_form'] ?? null;
            $filter_niv = $_GET['filter_niv'] ?? null;
            $filter_spec = $_GET['filter_spec'] ?? null;
            $filter_sec = $_GET['filter_sec'] ?? null;
            $filter_grp = $_GET['filter_grp'] ?? null;
            $search_query = $_GET['search'] ?? '';
            
            // Build query with filters
            $query = "
                SELECT 
                    e.id,
                    e.matricule,
                    e.nom,
                    e.prenom,
                    g.nom AS groupe_nom,
                    g.id AS groupe_id,
                    sec.nom AS section_nom,
                    sec.id AS section_id,
                    spec.nom AS specialite_nom,
                    spec.id AS specialite_id,
                    n.nom AS niveau_nom,
                    n.id AS niveau_id,
                    f.nom AS formation_nom,
                    f.id AS formation_id
                FROM etudiants e
                JOIN groupes g ON e.groupe_id = g.id
                JOIN sections sec ON g.section_id = sec.id
                JOIN specialites spec ON sec.specialite_id = spec.id
                JOIN niveaux n ON spec.niveau_id = n.id
                JOIN formations f ON n.formation_id = f.id
                WHERE f.departement_id = ?
            ";
            
            $params = [$dept_id];
            
            // Apply filters
            if ($filter_form) {
                $query .= " AND f.id = ?";
                $params[] = $filter_form;
            }
            if ($filter_niv) {
                $query .= " AND n.id = ?";
                $params[] = $filter_niv;
            }
            if ($filter_spec) {
                $query .= " AND spec.id = ?";
                $params[] = $filter_spec;
            }
            if ($filter_sec) {
                $query .= " AND sec.id = ?";
                $params[] = $filter_sec;
            }
            if ($filter_grp) {
                $query .= " AND g.id = ?";
                $params[] = $filter_grp;
            }
            if ($search_query) {
                $query .= " AND (e.matricule LIKE ? OR e.nom LIKE ? OR e.prenom LIKE ?)";
                $search_param = "%{$search_query}%";
                $params[] = $search_param;
                $params[] = $search_param;
                $params[] = $search_param;
            }
            
            $query .= " ORDER BY f.nom, n.nom, spec.nom, sec.nom, g.nom, e.nom, e.prenom";
            
            $stmt = $db->prepare($query);
            $stmt->execute($params);
            $students = $stmt->fetchAll();
            
            // Get filter options with counts
            $stmt = $db->prepare("
                SELECT f.*, COUNT(DISTINCT e.id) as student_count
                FROM formations f
                LEFT JOIN niveaux n ON n.formation_id = f.id
                LEFT JOIN specialites spec ON spec.niveau_id = n.id
                LEFT JOIN sections sec ON sec.specialite_id = spec.id
                LEFT JOIN groupes g ON g.section_id = sec.id
                LEFT JOIN etudiants e ON e.groupe_id = g.id
                WHERE f.departement_id = ?
                GROUP BY f.id
                ORDER BY f.nom
            ");
            $stmt->execute([$dept_id]);
            $filter_formations = $stmt->fetchAll();
            
            $filter_niveaux = [];
            if ($filter_form) {
                $stmt = $db->prepare("
                    SELECT n.*, COUNT(DISTINCT e.id) as student_count
                    FROM niveaux n
                    LEFT JOIN specialites spec ON spec.niveau_id = n.id
                    LEFT JOIN sections sec ON sec.specialite_id = spec.id
                    LEFT JOIN groupes g ON g.section_id = sec.id
                    LEFT JOIN etudiants e ON e.groupe_id = g.id
                    WHERE n.formation_id = ?
                    GROUP BY n.id
                    ORDER BY n.nom
                ");
                $stmt->execute([$filter_form]);
                $filter_niveaux = $stmt->fetchAll();
            }
            
            $filter_specialites = [];
            if ($filter_niv) {
                $stmt = $db->prepare("
                    SELECT spec.*, COUNT(DISTINCT e.id) as student_count
                    FROM specialites spec
                    LEFT JOIN sections sec ON sec.specialite_id = spec.id
                    LEFT JOIN groupes g ON g.section_id = sec.id
                    LEFT JOIN etudiants e ON e.groupe_id = g.id
                    WHERE spec.niveau_id = ?
                    GROUP BY spec.id
                    ORDER BY spec.nom
                ");
                $stmt->execute([$filter_niv]);
                $filter_specialites = $stmt->fetchAll();
            }
            
            $filter_sections = [];
            if ($filter_spec) {
                $stmt = $db->prepare("
                    SELECT sec.*, COUNT(DISTINCT e.id) as student_count
                    FROM sections sec
                    LEFT JOIN groupes g ON g.section_id = sec.id
                    LEFT JOIN etudiants e ON e.groupe_id = g.id
                    WHERE sec.specialite_id = ?
                    GROUP BY sec.id
                    ORDER BY sec.nom
                ");
                $stmt->execute([$filter_spec]);
                $filter_sections = $stmt->fetchAll();
            }
            
            $filter_groupes = [];
            if ($filter_sec) {
                $stmt = $db->prepare("
                    SELECT g.*, COUNT(e.id) as student_count
                    FROM groupes g
                    LEFT JOIN etudiants e ON e.groupe_id = g.id
                    WHERE g.section_id = ?
                    GROUP BY g.id
                    ORDER BY g.nom
                ");
                $stmt->execute([$filter_sec]);
                $filter_groupes = $stmt->fetchAll();
            }
            ?>
            
            <div class="space-y-6">
                <!-- Stats Cards -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                    <!-- Total Students Card -->
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-users text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-active">
                                <i class="fas fa-circle"></i> Actif
                            </span>
                        </div>
                        <h3 class="text-2xl font-bold mb-2"><?php echo count($students); ?></h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Étudiants</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex items-center text-sm">
                                <i class="fas fa-user-graduate text-primary-500 mr-2"></i>
                                <span class="text-gray-600 dark:text-gray-400">Département <?php echo $profileData['departement_nom']; ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Filtered Count Card -->
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-accent to-emerald-500 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-filter text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-pending">
                                <i class="fas fa-circle"></i> Filtre
                            </span>
                        </div>
                        <h3 class="text-2xl font-bold mb-2"><?php echo count($students); ?></h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Résultats filtrés</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex items-center text-sm">
                                <i class="fas fa-search text-accent mr-2"></i>
                                <span class="text-gray-600 dark:text-gray-400">Critères appliqués</span>
                            </div>
                        </div>
                    </div>

                    <!-- M1/M2 Protected Card -->
                    <?php
                    // Get protected M1/M2 group IDs
                    $stmt_protected = $db->prepare("
                        SELECT DISTINCT g.id 
                        FROM groupes g
                        JOIN sections sec ON g.section_id = sec.id
                        JOIN specialites spec ON sec.specialite_id = spec.id
                        JOIN niveaux n ON spec.niveau_id = n.id
                        WHERE n.nom IN ('M1', 'M2')
                    ");
                    $stmt_protected->execute();
                    $protected_groups = $stmt_protected->fetchAll(PDO::FETCH_COLUMN);
                    
                    $protected_count = 0;
                    if (!empty($protected_groups) && !empty($students)) {
                        foreach ($students as $student) {
                            if (in_array($student['groupe_id'], $protected_groups)) {
                                $protected_count++;
                            }
                        }
                    }
                    ?>
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-warning to-amber-500 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-shield-alt text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-completed">
                                <i class="fas fa-circle"></i> Protégé
                            </span>
                        </div>
                        <h3 class="text-xl font-bold mb-2"><?php echo $protected_count; ?></h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">M1/M2 protégés</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex items-center text-sm">
                                <i class="fas fa-lock text-warning mr-2"></i>
                                <span class="text-gray-600 dark:text-gray-400">Non supprimables</span>
                            </div>
                        </div>
                    </div>

                    <!-- Actions Card -->
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-secondary-500 to-purple-600 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-cogs text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-active">
                                <i class="fas fa-circle"></i> Actions
                            </span>
                        </div>
                        <h3 class="text-xl font-bold mb-2">Gestion</h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Actions rapides</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <a href="add_student.php" class="btn-modern btn-modern-primary w-full text-center">
                                <i class="fas fa-user-plus"></i>
                                Ajouter Étudiant
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Filters Card -->
                <div class="modern-card">
                    <form method="GET" action="" class="space-y-6">
                        <input type="hidden" name="view" value="etudiants">
                        
                        <!-- Search Bar -->
                        <div class="relative">
                            <i class="fas fa-search absolute left-4 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                            <input type="text" name="search" value="<?php echo htmlspecialchars($search_query); ?>" 
                                   placeholder="Rechercher par matricule, nom ou prénom..." 
                                   class="w-full pl-12 pr-4 py-3 border border-gray-300 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-800 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20">
                        </div>

                        <!-- Filter Grid -->
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                            <!-- Formation Filter -->
                            <div>
                                <label class="block text-sm font-semibold mb-2">Formation</label>
                                <select name="filter_form" onchange="this.form.submit()" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800">
                                    <option value="">Toutes (<?php echo count($students); ?>)</option>
                                    <?php foreach($filter_formations as $f): ?>
                                        <option value="<?php echo $f['id']; ?>" <?php echo $filter_form == $f['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($f['nom']); ?> (<?php echo $f['student_count'] ?? 0; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Niveau Filter -->
                            <div>
                                <label class="block text-sm font-semibold mb-2">Niveau</label>
                                <select name="filter_niv" onchange="this.form.submit()" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800" <?php echo !$filter_form ? 'disabled' : ''; ?>>
                                    <option value="">Tous</option>
                                    <?php foreach($filter_niveaux as $n): ?>
                                        <option value="<?php echo $n['id']; ?>" <?php echo $filter_niv == $n['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($n['nom']); ?> (<?php echo $n['student_count'] ?? 0; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Spécialité Filter -->
                            <div>
                                <label class="block text-sm font-semibold mb-2">Spécialité</label>
                                <select name="filter_spec" onchange="this.form.submit()" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800" <?php echo !$filter_niv ? 'disabled' : ''; ?>>
                                    <option value="">Toutes</option>
                                    <?php foreach($filter_specialites as $s): ?>
                                        <option value="<?php echo $s['id']; ?>" <?php echo $filter_spec == $s['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($s['nom']); ?> (<?php echo $s['student_count'] ?? 0; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Section Filter -->
                            <div>
                                <label class="block text-sm font-semibold mb-2">Section</label>
                                <select name="filter_sec" onchange="this.form.submit()" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800" <?php echo !$filter_spec ? 'disabled' : ''; ?>>
                                    <option value="">Toutes</option>
                                    <?php foreach($filter_sections as $sec): ?>
                                        <option value="<?php echo $sec['id']; ?>" <?php echo $filter_sec == $sec['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($sec['nom']); ?> (<?php echo $sec['student_count'] ?? 0; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Groupe Filter -->
                            <div>
                                <label class="block text-sm font-semibold mb-2">Groupe</label>
                                <select name="filter_grp" onchange="this.form.submit()" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800" <?php echo !$filter_sec ? 'disabled' : ''; ?>>
                                    <option value="">Tous</option>
                                    <?php foreach($filter_groupes as $grp): ?>
                                        <option value="<?php echo $grp['id']; ?>" <?php echo $filter_grp == $grp['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($grp['nom']); ?> (<?php echo $grp['student_count'] ?? 0; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="flex items-center gap-4">
                            <button type="submit" class="btn-modern btn-modern-primary">
                                <i class="fas fa-filter"></i>
                                Appliquer
                            </button>
                            <a href="?view=etudiants" class="btn-modern btn-modern-outline">
                                <i class="fas fa-times"></i>
                                Réinitialiser
                            </a>
                        </div>
                    </form>
                </div>

                <!-- Action Buttons for Bulk Operations -->
                <div class="modern-card">
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div class="flex items-center gap-4">
                            <button onclick="selectAll()" class="btn-modern btn-modern-outline">
                                <i class="fas fa-check-square"></i>
                                Tout sélectionner
                            </button>
                            <button onclick="deselectAll()" class="btn-modern btn-modern-outline">
                                <i class="fas fa-square"></i>
                                Tout désélectionner
                            </button>
                            <span id="selected-count" class="px-4 py-2 bg-primary-100 dark:bg-primary-900/30 text-primary-700 dark:text-primary-400 rounded-lg font-semibold">
                                0 sélectionné(s)
                            </span>
                        </div>
                        <div class="flex items-center gap-4">
                            <form method="POST" action="" id="delete-form" onsubmit="return confirmDelete();" class="inline">
                                <input type="hidden" name="action" value="delete_students">
                                <input type="hidden" name="student_ids" id="student-ids-input">
                                <button type="submit" id="delete-btn" disabled class="btn-modern bg-red-600 hover:bg-red-700 text-white">
                                    <i class="fas fa-trash-alt"></i>
                                    Supprimer sélectionné(s)
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Students Table -->
                <div class="modern-card overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-gray-50 dark:bg-gray-800">
                                <tr>
                                    <th class="px-4 py-3 text-left w-12">
                                        <input type="checkbox" id="select-all-checkbox" onchange="toggleAll(this)" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                                    </th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold">Matricule</th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold">Nom</th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold">Prénom</th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold">Formation</th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold">Niveau</th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold">Spécialité</th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold">Section</th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold">Groupe</th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                <?php if (empty($students)): ?>
                                    <tr>
                                        <td colspan="10" class="px-6 py-12 text-center">
                                            <div class="flex flex-col items-center gap-4">
                                                <i class="fas fa-user-slash text-4xl text-gray-300 dark:text-gray-600"></i>
                                                <p class="text-gray-500 dark:text-gray-400 font-semibold">Aucun étudiant trouvé</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach($students as $student): 
                                        $is_protected = in_array($student['groupe_id'], $protected_groups);
                                    ?>
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors <?php echo $is_protected ? 'bg-yellow-50 dark:bg-yellow-900/10' : ''; ?>">
                                        <td class="px-4 py-3">
                                            <?php if (!$is_protected): ?>
                                                <input type="checkbox" name="student_ids[]" value="<?php echo $student['id']; ?>" 
                                                       class="student-checkbox rounded border-gray-300 text-primary-600 focus:ring-primary-500" 
                                                       onchange="updateSelection()">
                                            <?php else: ?>
                                                <span class="text-yellow-600 dark:text-yellow-400" title="Protégé (M1/M2)">
                                                    <i class="fas fa-lock"></i>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="font-mono font-semibold text-sm"><?php echo htmlspecialchars($student['matricule']); ?></span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="font-semibold text-sm"><?php echo htmlspecialchars($student['nom']); ?></span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="text-sm"><?php echo htmlspecialchars($student['prenom']); ?></span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="px-2 py-1 bg-primary-100 dark:bg-primary-900/30 text-primary-700 dark:text-primary-400 rounded text-xs font-semibold">
                                                <?php echo htmlspecialchars($student['formation_nom']); ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="px-2 py-1 bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-400 rounded text-xs font-semibold">
                                                <?php echo htmlspecialchars($student['niveau_nom']); ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="px-2 py-1 bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400 rounded text-xs font-semibold">
                                                <?php echo htmlspecialchars($student['specialite_nom']); ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="px-2 py-1 bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400 rounded text-xs font-semibold">
                                                <?php echo htmlspecialchars($student['section_nom']); ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="px-2 py-1 bg-pink-100 dark:bg-pink-900/30 text-pink-700 dark:text-pink-400 rounded text-xs font-semibold">
                                                <?php echo htmlspecialchars($student['groupe_nom']); ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <form method="POST" action="" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cet étudiant ?');" class="inline">
                                                <input type="hidden" name="action" value="delete_student_single">
                                                <input type="hidden" name="student_id" value="<?php echo $student['id']; ?>">
                                                <button type="submit" class="btn-modern btn-modern-outline !bg-red-50 !text-red-600 !border-red-200 hover:!bg-red-100 !px-3 !py-1">
                                                    <i class="fas fa-trash-alt"></i>
                                                    Supprimer
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <script>
                // Student selection functions
                function selectAll() {
                    document.querySelectorAll('.student-checkbox').forEach(cb => cb.checked = true);
                    document.getElementById('select-all-checkbox').checked = true;
                    updateSelection();
                }

                function deselectAll() {
                    document.querySelectorAll('.student-checkbox').forEach(cb => cb.checked = false);
                    document.getElementById('select-all-checkbox').checked = false;
                    updateSelection();
                }

                function toggleAll(checkbox) {
                    document.querySelectorAll('.student-checkbox').forEach(cb => cb.checked = checkbox.checked);
                    updateSelection();
                }

                function updateSelection() {
                    const checkboxes = document.querySelectorAll('.student-checkbox:checked');
                    const count = checkboxes.length;
                    const countEl = document.getElementById('selected-count');
                    const deleteBtn = document.getElementById('delete-btn');
                    
                    if (countEl) countEl.textContent = count + ' sélectionné(s)';
                    if (deleteBtn) deleteBtn.disabled = count === 0;
                    
                    // Update hidden input with selected IDs
                    const ids = Array.from(checkboxes).map(cb => cb.value);
                    const inputEl = document.getElementById('student-ids-input');
                    if (inputEl) inputEl.value = JSON.stringify(ids);
                    
                    // Update select-all checkbox state
                    const allCheckboxes = document.querySelectorAll('.student-checkbox');
                    const selectAllCb = document.getElementById('select-all-checkbox');
                    if (selectAllCb && allCheckboxes.length > 0) {
                        const allChecked = Array.from(allCheckboxes).every(cb => cb.checked);
                        selectAllCb.checked = allChecked;
                    }
                }

                function confirmDelete() {
                    const checkboxes = document.querySelectorAll('.student-checkbox:checked');
                    const count = checkboxes.length;
                    if (count === 0) {
                        alert('Veuillez sélectionner au moins un étudiant à supprimer.');
                        return false;
                    }
                    return confirm(`Êtes-vous sûr de vouloir supprimer ${count} étudiant(s) ?\n\nNote: Les étudiants M1/M2 sont protégés et ne seront pas supprimés.`);
                }

                // Initialize selection on page load
                document.addEventListener('DOMContentLoaded', function() {
                    if (document.querySelector('.student-checkbox')) {
                        updateSelection();
                    }
                });
            </script>

        <?php elseif (!$selected_form_id): ?>
            <!-- SECTION 1: OVERVIEW DASHBOARD -->
            <div class="space-y-6">
                <!-- Stats Cards -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                    <!-- Formations Card -->
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-book-open text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-active">
                                <i class="fas fa-circle"></i> Actif
                            </span>
                        </div>
                        <h3 class="text-2xl font-bold mb-2"><?php echo $nb_formations; ?></h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Formations Actives</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex items-center text-sm">
                                <i class="fas fa-graduation-cap text-primary-500 mr-2"></i>
                                <span class="text-gray-600 dark:text-gray-400">Département <?php echo $profileData['departement_nom']; ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Specialités Card -->
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-accent to-emerald-500 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-layer-group text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-active">
                                <i class="fas fa-circle"></i> Actif
                            </span>
                        </div>
                        <h3 class="text-2xl font-bold mb-2"><?php echo $nb_specialites; ?></h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Spécialités</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex items-center text-sm">
                                <i class="fas fa-sitemap text-accent mr-2"></i>
                                <span class="text-gray-600 dark:text-gray-400">Programmes actifs</span>
                            </div>
                        </div>
                    </div>

                    <!-- Professeurs Card -->
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-secondary-500 to-purple-600 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-user-tie text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-active">
                                <i class="fas fa-circle"></i> Actif
                            </span>
                        </div>
                        <h3 class="text-xl font-bold mb-2"><?php echo $nb_profs; ?></h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Staff Enseignant</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex items-center text-sm">
                                <i class="fas fa-chalkboard-teacher text-secondary-500 mr-2"></i>
                                <span class="text-gray-600 dark:text-gray-400">Enseignants</span>
                            </div>
                        </div>
                    </div>

                    <!-- Étudiants Card -->
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-warning to-amber-500 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                                <i class="fas fa-users text-white text-xl"></i>
                            </div>
                            <span class="status-badge status-active">
                                <i class="fas fa-circle"></i> Actif
                            </span>
                        </div>
                        <h3 class="text-xl font-bold mb-2"><?php echo $nb_etudiants; ?></h3>
                        <p class="text-gray-600 dark:text-gray-400 text-sm">Étudiants Inscrits</p>
                        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex items-center text-sm">
                                <i class="fas fa-user-graduate text-warning mr-2"></i>
                                <span class="text-gray-600 dark:text-gray-400">Étudiants actifs</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Charts Section -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Chart Card -->
                    <div class="modern-card">
                        <h3 class="text-xl font-bold mb-6">Répartition des Étudiants par Niveau</h3>
                        <div class="h-64">
                            <canvas id="mainChart"></canvas>
                        </div>
                    </div>

                    <!-- Progress Stats -->
                    <div class="modern-card">
                        <h3 class="text-xl font-bold mb-6">Statistiques par Niveau</h3>
                        <div class="space-y-6">
                            <?php 
                            // Get student counts by niveau for this department
                            $stmt = $db->prepare("
                                SELECT 
                                    n.id,
                                    n.nom AS niveau_nom,
                                    COUNT(DISTINCT e.id) AS student_count
                                FROM niveaux n
                                JOIN specialites spec ON spec.niveau_id = n.id
                                JOIN sections sec ON sec.specialite_id = spec.id
                                JOIN groupes g ON g.section_id = sec.id
                                LEFT JOIN etudiants e ON e.groupe_id = g.id
                                JOIN formations f ON n.formation_id = f.id
                                WHERE f.departement_id = ?
                                GROUP BY n.id, n.nom
                                ORDER BY 
                                    CASE n.nom
                                        WHEN 'L1' THEN 1
                                        WHEN 'L2' THEN 2
                                        WHEN 'L3' THEN 3
                                        WHEN 'M1' THEN 4
                                        WHEN 'M2' THEN 5
                                        ELSE 6
                                    END
                            ");
                            $stmt->execute([$dept_id]);
                            $niveau_stats = $stmt->fetchAll();
                            
                            // Calculate total for percentage
                            $total_students = array_sum(array_column($niveau_stats, 'student_count'));
                            
                            foreach($niveau_stats as $ns): 
                                $percentage = $total_students > 0 ? round(($ns['student_count'] / $total_students) * 100) : 0;
                            ?>
                            <div>
                                <div class="flex items-center justify-between mb-2">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-lg bg-gray-100 dark:bg-gray-800 flex items-center justify-center">
                                            <i class="fas fa-users text-primary-600"></i>
                                        </div>
                                        <span class="font-semibold"><?php echo htmlspecialchars($ns['niveau_nom']); ?></span>
                                    </div>
                                    <span class="font-bold"><?php echo $percentage; ?>%</span>
                                </div>
                                <div class="w-full bg-gray-200 dark:bg-gray-700 h-2 rounded-full overflow-hidden">
                                    <div class="bg-gradient-to-r from-primary-500 to-primary-700 h-full" style="width: <?php echo $percentage; ?>%"></div>
                                </div>
                                <div class="text-sm text-gray-600 dark:text-gray-400 mt-1">
                                    <?php echo $ns['student_count']; ?> étudiant(s)
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="mt-8 grid grid-cols-2 md:grid-cols-4 gap-4">
                    <a href="?view=planning" class="btn-modern btn-modern-outline">
                        <i class="fas fa-calendar-check"></i>
                        <span>Voir Planning</span>
                    </a>
                    <a href="?view=professeurs" class="btn-modern btn-modern-outline">
                        <i class="fas fa-user-tie"></i>
                        <span>Gérer Profs</span>
                    </a>
                    <a href="?view=etudiants" class="btn-modern btn-modern-outline">
                        <i class="fas fa-users"></i>
                        <span>Gérer Étudiants</span>
                    </a>
                    <button onclick="location.reload()" class="btn-modern btn-modern-primary">
                        <i class="fas fa-redo"></i>
                        <span>Actualiser</span>
                    </button>
                </div>
            </div>

            <script>
                // Chart for Dept Distribution
                document.addEventListener('DOMContentLoaded', function() {
                    const chartElement = document.getElementById('mainChart');
                    if (chartElement) {
                        const ctx = chartElement.getContext('2d');
                        const isDark = document.documentElement.classList.contains('dark');
                        
                        <?php
                        // Prepare data for chart
                        $chart_labels = [];
                        $chart_data = [];
                        foreach($niveau_stats as $ns) {
                            $chart_labels[] = $ns['niveau_nom'];
                            $chart_data[] = (int)$ns['student_count'];
                        }
                        ?>
                        
                        new Chart(ctx, {
                            type: 'doughnut',
                            data: {
                                labels: <?php echo json_encode($chart_labels); ?>,
                                datasets: [{
                                    data: <?php echo json_encode($chart_data); ?>,
                                    backgroundColor: [
                                        '#6366f1', // Indigo
                                        '#10b981', // Emerald
                                        '#3b82f6', // Blue
                                        '#f59e0b', // Amber
                                        '#f43f5e'  // Rose
                                    ],
                                    borderWidth: 2,
                                    borderColor: isDark ? '#1e293b' : '#ffffff',
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: {
                                    legend: {
                                        position: 'bottom',
                                        labels: {
                                            padding: 20,
                                            color: isDark ? '#94a3b8' : '#475569',
                                        }
                                    }
                                }
                            }
                        });
                    }
                });
            </script>

        <?php elseif (!$selected_niv_id): ?>
            <!-- SECTION 2: FORMATION DRILLDOWN -> NIVEAUX -->
            <div class="space-y-6">
                <!-- Header -->
                <div class="modern-card">
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                        <div class="flex items-center gap-6">
                            <?php 
                            $stmt = $db->prepare("SELECT nom FROM formations WHERE id = ? AND departement_id = ?");
                            $stmt->execute([$selected_form_id, $dept_id]);
                            $formation_nom = $stmt->fetchColumn();
                            ?>
                            <div class="w-16 h-16 rounded-3xl bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center text-white shadow-lg">
                                <i class="fas fa-layer-group text-2xl"></i>
                            </div>
                            <div>
                                <h1 class="text-3xl font-bold"><?php echo $formation_nom; ?></h1>
                                <p class="text-gray-600 dark:text-gray-400">Gestion des niveaux académiques</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-4">
                            <button onclick="document.getElementById('add-niveau-modal').classList.remove('hidden')" class="btn-modern btn-modern-primary">
                                <i class="fas fa-plus"></i>
                                Ajouter Niveau
                            </button>
                            <form method="POST" action="" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cette formation ?');" class="inline">
                                <input type="hidden" name="action" value="delete_formation">
                                <input type="hidden" name="formation_id" value="<?php echo $selected_form_id; ?>">
                                <button type="submit" class="btn-modern bg-red-600 hover:bg-red-700 text-white">
                                    <i class="fas fa-trash-alt"></i>
                                    Supprimer Formation
                                </button>
                            </form>
                            <a href="chef_departement.php" class="btn-modern btn-modern-outline">
                                <i class="fas fa-arrow-left"></i>
                                Retour
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Add Niveau Modal -->
                <div id="add-niveau-modal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50">
                    <div class="modern-card max-w-md w-full mx-4">
                        <div class="flex items-center justify-between mb-6">
                            <h3 class="text-2xl font-bold">Ajouter Niveau</h3>
                            <button onclick="document.getElementById('add-niveau-modal').classList.add('hidden')" class="p-2 hover:bg-gray-100 dark:hover:bg-gray-800 rounded-lg">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="add_niveau">
                            <input type="hidden" name="formation_id" value="<?php echo $selected_form_id; ?>">
                            <div class="mb-6">
                                <label class="block text-sm font-semibold mb-2">Nom du Niveau</label>
                                <input type="text" name="niveau_nom" required class="w-full px-3 py-2 border border-gray-300 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800" placeholder="Ex: L1, L2, M1, etc.">
                            </div>
                            <div class="flex items-center gap-4">
                                <button type="submit" class="flex-1 btn-modern btn-modern-primary">
                                    Ajouter
                                </button>
                                <button type="button" onclick="document.getElementById('add-niveau-modal').classList.add('hidden')" class="btn-modern btn-modern-outline">
                                    Annuler
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Niveaux Grid -->
                <?php 
                    $stmt = $db->prepare("SELECT n.* FROM niveaux n JOIN formations f ON n.formation_id = f.id WHERE n.formation_id = ? AND f.departement_id = ? ORDER BY n.nom");
                    $stmt->execute([$selected_form_id, $dept_id]);
                    $niveaux = $stmt->fetchAll();
                ?>
                
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <?php foreach($niveaux as $n): 
                        $stmt_c = $db->prepare("SELECT COUNT(*) FROM specialites WHERE niveau_id = ?");
                        $stmt_c->execute([$n['id']]);
                        $sc = $stmt_c->fetchColumn();
                    ?>
                    <div class="modern-card group">
                        <div class="flex items-center justify-between mb-6">
                            <div class="flex items-center gap-4">
                                <div class="w-14 h-14 rounded-xl bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center text-white shadow-lg group-hover:scale-110 transition-transform">
                                    <i class="fas fa-layer-group text-xl"></i>
                                </div>
                                <div>
                                    <h3 class="text-2xl font-bold"><?php echo $n['nom']; ?></h3>
                                    <p class="text-gray-600 dark:text-gray-400"><?php echo $sc; ?> spécialités</p>
                                </div>
                            </div>
                            <form method="POST" action="" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer ce niveau ?');" class="inline">
                                <input type="hidden" name="action" value="delete_niveau">
                                <input type="hidden" name="niveau_id" value="<?php echo $n['id']; ?>">
                                <button type="submit" class="p-2 hover:bg-red-50 dark:hover:bg-red-900/20 text-red-600 dark:text-red-400 rounded-lg">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </form>
                        </div>
                        <div class="mt-4">
                            <a href="?form_id=<?php echo $selected_form_id; ?>&niv_id=<?php echo $n['id']; ?>" class="btn-modern btn-modern-outline w-full">
                                <span>Explorer</span>
                                <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

        <?php elseif (!$selected_spec_id): ?>
            <!-- SECTION 3: NIVEAU DRILLDOWN -> SPECIALITIES -->
            <div class="space-y-6">
                <!-- Header -->
                <div class="modern-card">
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                        <div class="flex items-center gap-6">
                            <?php 
                            $stmt = $db->prepare("SELECT n.nom FROM niveaux n WHERE n.id = ?");
                            $stmt->execute([$selected_niv_id]);
                            $niveau_nom = $stmt->fetchColumn();
                            ?>
                            <div class="w-16 h-16 rounded-3xl bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center text-white shadow-lg">
                                <i class="fas fa-award text-2xl"></i>
                            </div>
                            <div>
                                <h1 class="text-3xl font-bold"><?php echo $niveau_nom; ?></h1>
                                <p class="text-gray-600 dark:text-gray-400">Gestion des spécialités</p>
                            </div>
                        </div>
                        <a href="?form_id=<?php echo $selected_form_id; ?>" class="btn-modern btn-modern-outline">
                            <i class="fas fa-arrow-left"></i>
                            Retour aux Niveaux
                        </a>
                    </div>
                </div>

                <!-- Specialités Grid -->
                <?php 
                    $stmt = $db->prepare("SELECT s.* FROM specialites s JOIN niveaux n ON s.niveau_id = n.id JOIN formations f ON n.formation_id = f.id WHERE s.niveau_id = ? AND f.departement_id = ? ORDER BY s.nom");
                    $stmt->execute([$selected_niv_id, $dept_id]);
                    $specs = $stmt->fetchAll();
                ?>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <?php foreach($specs as $s): ?>
                    <div class="modern-card group">
                        <h3 class="text-2xl font-bold mb-6"><?php echo $s['nom']; ?></h3>
                        <div class="grid grid-cols-2 gap-4">
                            <a href="?form_id=<?php echo $selected_form_id; ?>&niv_id=<?php echo $selected_niv_id; ?>&spec_id=<?php echo $s['id']; ?>&view_type=modules" 
                               class="flex flex-col items-center justify-center p-6 bg-primary-50 dark:bg-primary-900/20 rounded-xl border border-primary-100 dark:border-primary-800 hover:bg-primary-100 dark:hover:bg-primary-800/50 transition-colors">
                                <i class="fas fa-book-open text-2xl text-primary-600 mb-3"></i>
                                <span class="text-sm font-semibold">Modules (UE)</span>
                            </a>
                            <a href="?form_id=<?php echo $selected_form_id; ?>&niv_id=<?php echo $selected_niv_id; ?>&spec_id=<?php echo $s['id']; ?>&view_type=structure" 
                               class="flex flex-col items-center justify-center p-6 bg-emerald-50 dark:bg-emerald-900/20 rounded-xl border border-emerald-100 dark:border-emerald-800 hover:bg-emerald-100 dark:hover:bg-emerald-800/50 transition-colors">
                                <i class="fas fa-sitemap text-2xl text-emerald-600 mb-3"></i>
                                <span class="text-sm font-semibold">Sections / Groupes</span>
                            </a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

        <?php else: ?>
            <!-- SECTION 4: FINAL DETAIL VIEW -->
            <?php 
                $view_type = $_GET['view_type'] ?? 'modules';
                $stmt = $db->prepare("SELECT s.* FROM specialites s JOIN niveaux n ON s.niveau_id = n.id JOIN formations f ON n.formation_id = f.id WHERE s.id = ? AND f.departement_id = ?");
                $stmt->execute([$selected_spec_id, $dept_id]);
                $spec_data = $stmt->fetch();
            ?>
            
            <?php if ($view_type === 'modules'): ?>
                <!-- MODULES VIEW -->
                <?php 
                    $stmt = $db->prepare("SELECT sem.* FROM semestres sem JOIN specialites spec ON sem.specialite_id = spec.id JOIN niveaux n ON spec.niveau_id = n.id JOIN formations f ON n.formation_id = f.id WHERE sem.specialite_id = ? AND f.departement_id = ? ORDER BY sem.nom");
                    $stmt->execute([$selected_spec_id, $dept_id]);
                    $semestres = $stmt->fetchAll();
                ?>
                <div class="space-y-6">
                    <!-- Header -->
                    <div class="modern-card">
                        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                            <div class="flex items-center gap-6">
                                <div class="w-16 h-16 rounded-3xl bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center text-white shadow-lg">
                                    <i class="fas fa-book text-2xl"></i>
                                </div>
                                <div>
                                    <h1 class="text-3xl font-bold"><?php echo $spec_data['nom']; ?></h1>
                                    <p class="text-gray-600 dark:text-gray-400">Gestion des Unités d'Enseignement</p>
                                </div>
                            </div>
                            <a href="?form_id=<?php echo $selected_form_id; ?>&niv_id=<?php echo $selected_niv_id; ?>" class="btn-modern btn-modern-outline">
                                <i class="fas fa-arrow-left"></i>
                                Retour
                            </a>
                        </div>
                    </div>

                    <!-- Semestres -->
                    <div class="space-y-8">
                        <?php foreach($semestres as $sem): 
                            $stmt = $db->prepare("SELECT * FROM modules WHERE semestre_id = ? ORDER BY nom");
                            $stmt->execute([$sem['id']]);
                            $mods = $stmt->fetchAll();
                        ?>
                        <div class="modern-card">
                            <div class="flex items-center gap-6 mb-8">
                                <div class="px-6 py-3 bg-primary-600 text-white rounded-xl font-bold text-lg">
                                    <?php echo $sem['nom']; ?>
                                </div>
                                <div class="flex-1 h-px bg-gray-200 dark:bg-gray-700"></div>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                                <?php foreach($mods as $m): ?>
                                <div class="p-6 border border-gray-200 dark:border-gray-700 rounded-xl hover:border-primary-500 transition-colors">
                                    <h4 class="font-bold text-lg mb-3"><?php echo $m['nom']; ?></h4>
                                    <div class="flex items-center justify-between text-sm text-gray-600 dark:text-gray-400">
                                        <span><?php echo $m['credits']; ?> crédits</span>
                                        <i class="fas fa-check-circle text-emerald-500"></i>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

            <?php elseif ($view_type === 'structure'): ?>
                <!-- SECTIONS & GROUPS VIEW -->
                <?php 
                    $stmt = $db->prepare("SELECT sec.* FROM sections sec JOIN specialites spec ON sec.specialite_id = spec.id JOIN niveaux n ON spec.niveau_id = n.id JOIN formations f ON n.formation_id = f.id WHERE sec.specialite_id = ? AND f.departement_id = ? ORDER BY sec.nom");
                    $stmt->execute([$selected_spec_id, $dept_id]);
                    $sections = $stmt->fetchAll();
                ?>
                <div class="space-y-6">
                    <!-- Header -->
                    <div class="modern-card">
                        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                            <div class="flex items-center gap-6">
                                <div class="w-16 h-16 rounded-3xl bg-gradient-to-br from-emerald-500 to-emerald-700 flex items-center justify-center text-white shadow-lg">
                                    <i class="fas fa-sitemap text-2xl"></i>
                                </div>
                                <div>
                                    <h1 class="text-3xl font-bold"><?php echo $spec_data['nom']; ?></h1>
                                    <p class="text-gray-600 dark:text-gray-400">Structure des Sections et Groupes</p>
                                </div>
                            </div>
                            <a href="?form_id=<?php echo $selected_form_id; ?>&niv_id=<?php echo $selected_niv_id; ?>" class="btn-modern btn-modern-outline">
                                <i class="fas fa-arrow-left"></i>
                                Retour
                            </a>
                        </div>
                    </div>

                    <!-- Sections Grid -->
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <?php foreach($sections as $sec): 
                            $stmt_g = $db->prepare("SELECT * FROM groupes WHERE section_id = ? ORDER BY nom");
                            $stmt_g->execute([$sec['id']]);
                            $groups = $stmt_g->fetchAll();
                        ?>
                        <div class="modern-card">
                            <div class="flex items-center justify-between mb-6">
                                <h3 class="text-xl font-bold text-primary-600"><?php echo $sec['nom']; ?></h3>
                                <span class="px-3 py-1 bg-primary-100 text-primary-700 rounded-full text-sm font-semibold">
                                    <?php echo count($groups); ?> groupes
                                </span>
                            </div>
                            <div class="space-y-3">
                                <?php foreach($groups as $g): ?>
                                <div class="flex items-center justify-between p-4 bg-gray-50 dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 hover:border-primary-500 transition-colors">
                                    <span class="font-semibold"><?php echo $g['nom']; ?></span>
                                    <i class="fas fa-users text-gray-400"></i>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Footer -->
    <footer class="mt-12 py-6 border-t border-gray-200 dark:border-gray-800">
        <div class="container mx-auto px-4">
            <div class="flex flex-col md:flex-row justify-between items-center">
                <div class="mb-4 md:mb-0">
                    <div class="flex items-center space-x-2">
                        <div class="w-8 h-8 rounded-lg bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center">
                            <i class="fas fa-graduation-cap text-white text-sm"></i>
                        </div>
                        <span class="font-bold">Faculté des Sciences - UMBB</span>
                    </div>
                    <p class="text-sm text-gray-600 dark:text-gray-400 mt-2">Dashboard Chef de Département © <?php echo date('Y'); ?></p>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="#" class="text-sm text-gray-600 dark:text-gray-400 hover:text-primary-600 dark:hover:text-primary-400 transition-colors">
                        <i class="fas fa-question-circle mr-1"></i> Aide
                    </a>
                    <a href="#" class="text-sm text-gray-600 dark:text-gray-400 hover:text-primary-600 dark:hover:text-primary-400 transition-colors">
                        <i class="fas fa-envelope mr-1"></i> Contact
                    </a>
                    <a href="#" class="text-sm text-gray-600 dark:text-gray-400 hover:text-primary-600 dark:hover:text-primary-400 transition-colors">
                        <i class="fas fa-shield-alt mr-1"></i> Confidentialité
                    </a>
                </div>
            </div>
        </div>
    </footer>

    <!-- JavaScript -->
    <script>
        // Theme toggle
        function toggleTheme() {
            const html = document.documentElement;
            const themeToggle = document.querySelector('.theme-toggle');
            
            if (html.classList.contains('dark')) {
                html.classList.remove('dark');
                localStorage.setItem('theme', 'light');
                themeToggle.classList.remove('active');
            } else {
                html.classList.add('dark');
                localStorage.setItem('theme', 'dark');
                themeToggle.classList.add('active');
            }
        }

        // Load saved theme
        document.addEventListener('DOMContentLoaded', function() {
            const savedTheme = localStorage.getItem('theme') || 'dark';
            const html = document.documentElement;
            const themeToggle = document.querySelector('.theme-toggle');
            
            if (savedTheme === 'dark') {
                html.classList.add('dark');
                themeToggle.classList.add('active');
            } else {
                html.classList.remove('dark');
                themeToggle.classList.remove('active');
            }
        });

        // Close modals on escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('[id$="-modal"]').forEach(modal => {
                    modal.classList.add('hidden');
                });
            }
        });
    </script>
</body>
</html>