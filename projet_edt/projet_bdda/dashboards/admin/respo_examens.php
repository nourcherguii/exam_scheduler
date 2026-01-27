<?php
require_once __DIR__ . '/../../classes/User.php';
session_start();

// Protection de la page
if (!isset($_SESSION['user_id']) || !isset($_SESSION['email']) || $_SESSION['role'] !== 'respo_examens') {
    header("Location: ../../login-admin.php");
    exit();
}

$user = new AdminUser($_SESSION['user_id'], $_SESSION['email'], $_SESSION['role']);
$profileData = $user->getStaffProfileData();

if (!$profileData) {
    die("Erreur : Profil non trouvé.");
}

$db = Database::getInstance()->getConnection();
$faculte_id = $profileData['faculte_id'];

// 1. Fetch Departments for the sidebar
$stmt = $db->prepare("SELECT * FROM departements WHERE faculte_id = ? ORDER BY nom");
$stmt->execute([$faculte_id]);
$departements = $stmt->fetchAll();

// 2. Global stats for the Faculty
// Dept count
$nb_depts = count($departements);

// Formations count
$stmt = $db->prepare("SELECT COUNT(f.id) FROM formations f JOIN departements d ON f.departement_id = d.id WHERE d.faculte_id = ?");
$stmt->execute([$faculte_id]);
$nb_formations = $stmt->fetchColumn();

// Professors count
$stmt = $db->prepare("SELECT COUNT(p.id) FROM professeurs p JOIN departements d ON p.departement_id = d.id WHERE d.faculte_id = ?");
$stmt->execute([$faculte_id]);
$nb_profs = $stmt->fetchColumn();

// Students count
$stmt = $db->prepare("
    SELECT COUNT(e.id) 
    FROM etudiants e
    JOIN groupes g ON e.groupe_id = g.id
    JOIN sections s ON g.section_id = s.id
    JOIN specialites spec ON s.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    JOIN departements d ON f.departement_id = d.id
    WHERE d.faculte_id = ?
");
$stmt->execute([$faculte_id]);
$nb_etudiants = $stmt->fetchColumn();

// Navigation logic (Drill-down)
$selected_dept_id = $_GET['dept_id'] ?? null;
$view = $_GET['view'] ?? 'overview'; 
$selected_form_id = $_GET['form_id'] ?? null;
$selected_niv_id = $_GET['niv_id'] ?? null;
$selected_spec_id = $_GET['spec_id'] ?? null;

// Dynamic Week Logic
$week_offset = isset($_GET['week_offset']) ? (int)$_GET['week_offset'] : 0;
$start_of_week = new DateTime();
$start_of_week->modify($week_offset . ' weeks');
// In Algeria/Local, we start on Saturday (6 in PHP's w, but let's calculate based on current date)
// Let's find the most recent Saturday
if ($start_of_week->format('w') != 6) {
    $start_of_week->modify('last saturday');
}
$end_of_week = clone $start_of_week;
$end_of_week->modify('+6 days');

$date_range_label = $start_of_week->format('d M') . ' - ' . $end_of_week->format('d M, Y');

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
    <title>Responsable Examens - FS UMBB</title>
    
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
    
    <!-- Lucide Icons -->
    <script src="https://unpkg.com/lucide@latest"></script>
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <!-- PDF Libraries -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    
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
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            min-height: 100vh;
            color: #f1f5f9;
        }
        
        /* Glassmorphism */
        .glass {
            background: rgba(30, 41, 59, 0.7);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        /* Modern cards */
        .modern-card {
            background: #1e293b;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.05);
        }
        
        .modern-card:hover {
            transform: translateY(-4px);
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
        
        /* Timetable */
        .timetable-grid {
            display: grid;
            grid-template-columns: 100px repeat(7, 1fr);
            gap: 1px;
            background: #334155;
            border-radius: 12px;
            overflow: hidden;
        }
        
        .timetable-cell {
            padding: 16px;
            background: #1e293b;
            min-height: 100px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        .timetable-header {
            background: var(--color-primary);
            color: white;
            font-weight: 600;
            text-align: center;
            padding: 16px;
        }
        
        .timetable-time {
            background: #334155;
            font-weight: 600;
            color: #cbd5e1;
            text-align: center;
        }
        
        .exam-slot {
            background: linear-gradient(135deg, var(--color-primary) 0%, var(--color-primary-dark) 100%);
            color: white;
            border-radius: 8px;
            padding: 12px;
            box-shadow: 0 4px 8px rgba(59, 130, 246, 0.2);
        }
        
        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        
        ::-webkit-scrollbar-track {
            background: #334155;
            border-radius: 4px;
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
            border: 3px solid #334155;
            border-top: 3px solid var(--color-primary);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Theme toggle */
        .theme-toggle {
            position: relative;
            width: 60px;
            height: 30px;
            background: #334155;
            border-radius: 15px;
            cursor: pointer;
            transition: all 0.3s ease;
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
        
        /* Department dropdown */
        .dept-dropdown-menu {
            position: absolute;
            left: 0;
            right: 0;
            margin-top: 8px;
            padding: 8px 0;
            background: #1e293b;
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.5);
            z-index: 50;
            max-height: 300px;
            overflow-y: auto;
        }
        
        .dept-item {
            display: flex;
            align-items: center;
            padding: 12px 16px;
            color: #cbd5e1;
            text-decoration: none;
            transition: all 0.2s ease;
        }
        
        .dept-item:hover {
            background: rgba(59, 130, 246, 0.1);
            color: white;
        }
        
        .dept-item.active {
            background: rgba(59, 130, 246, 0.2);
            color: var(--color-primary);
        }
        
        /* Exam item styles */
        .exam-item {
            background: linear-gradient(135deg, var(--color-primary) 0%, var(--color-primary-dark) 100%);
            color: white;
            border-radius: 8px;
            padding: 8px;
            margin: 2px;
            font-size: 11px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .exam-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 12px rgba(59, 130, 246, 0.3);
        }
    </style>
</head>
<body>
    <!-- Top Navigation -->
    <nav class="glass sticky top-0 z-50 border-b border-gray-800">
        <div class="container mx-auto px-4 py-3">
            <div class="flex items-center justify-between">
                <!-- Logo and Brand -->
                <div class="flex items-center space-x-4">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center shadow-lg">
                        <i class="fas fa-clipboard-check text-white text-xl"></i>
                    </div>
                    <div>
                        <h1 class="text-xl font-bold bg-gradient-to-r from-primary-600 to-secondary-500 bg-clip-text text-transparent">
                            FS UMBB
                        </h1>
                        <p class="text-xs text-gray-400 font-medium">Responsable Examens</p>
                    </div>
                </div>
                
                <!-- Right side: User profile and theme toggle -->
                <div class="flex items-center space-x-4">
                    <!-- Theme Toggle -->
                    <div class="flex items-center space-x-2">
                        <i class="fas fa-sun text-yellow-500 text-sm"></i>
                        <div class="theme-toggle active" onclick="toggleTheme()"></div>
                        <i class="fas fa-moon text-indigo-500 text-sm"></i>
                    </div>
                    
                    <!-- User Profile -->
                    <div class="relative group">
                        <button class="flex items-center space-x-3 p-2 rounded-xl hover:bg-gray-800 transition-colors">
                            <div class="w-10 h-10 rounded-full bg-gradient-to-br from-primary-500 to-secondary-500 flex items-center justify-center text-white font-bold shadow-lg">
                                <?php echo $shortcut; ?>
                            </div>
                            <div class="text-left hidden md:block">
                                <p class="font-semibold text-sm"><?php echo $profileData['prenom'] . ' ' . $profileData['nom']; ?></p>
                                <p class="text-xs text-gray-400">Responsable Examens</p>
                            </div>
                            <i class="fas fa-chevron-down text-gray-400 text-sm"></i>
                        </button>
                        
                        <!-- Dropdown Menu -->
                        <div class="absolute right-0 top-full mt-2 w-64 bg-gray-800 rounded-xl shadow-2xl border border-gray-700 invisible opacity-0 group-hover:visible group-hover:opacity-100 transition-all duration-200 z-50">
                            <div class="p-4 border-b border-gray-700">
                                <div class="flex items-center space-x-3">
                                    <div class="w-12 h-12 rounded-full bg-gradient-to-br from-primary-500 to-secondary-500 flex items-center justify-center text-white font-bold">
                                        <?php echo $shortcut; ?>
                                    </div>
                                    <div>
                                        <p class="font-bold"><?php echo $profileData['prenom'] . ' ' . $profileData['nom']; ?></p>
                                        <p class="text-sm text-gray-400"><?php echo $profileData['email']; ?></p>
                                    </div>
                                </div>
                            </div>
                            <div class="p-2">
                                <a href="#" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-700 transition-colors">
                                    <i class="fas fa-user-circle text-primary-500"></i>
                                    <span>Mon Profil</span>
                                </a>
                                <a href="#" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-700 transition-colors">
                                    <i class="fas fa-cog text-gray-500"></i>
                                    <span>Paramètres</span>
                                </a>
                                <a href="../../logout.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-red-900/20 text-red-400 transition-colors">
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
                    <p class="text-gray-400">Interface de gestion des examens de la faculté</p>
                </div>
                <div class="text-right">
                    <div class="inline-flex items-center px-4 py-2 rounded-full bg-gray-800 border border-gray-700">
                        <span class="text-sm font-semibold text-primary-300"><?php echo date('l d F Y'); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($view === 'overview'): ?>
            <!-- VIEW 1: FACULTY OVERVIEW -->
            <!-- Stats Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <!-- Total Departments Card -->
                <div class="modern-card group">
                    <div class="flex items-center justify-between mb-4">
                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                            <i class="fas fa-building text-white text-xl"></i>
                        </div>
                        <span class="status-badge status-active">
                            <i class="fas fa-circle"></i> Départements
                        </span>
                    </div>
                    <h3 class="text-2xl font-bold mb-2"><?php echo $nb_depts; ?></h3>
                    <p class="text-gray-400 text-sm">Départements actifs</p>
                    <div class="mt-4 pt-4 border-t border-gray-700">
                        <div class="flex items-center text-sm">
                            <i class="fas fa-university text-primary-500 mr-2"></i>
                            <span class="text-gray-400">Faculté des Sciences</span>
                        </div>
                    </div>
                </div>

                <!-- Formations Card -->
                <div class="modern-card group">
                    <div class="flex items-center justify-between mb-4">
                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-accent to-emerald-500 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                            <i class="fas fa-graduation-cap text-white text-xl"></i>
                        </div>
                        <span class="status-badge status-pending">
                            <i class="fas fa-circle"></i> Formations
                        </span>
                    </div>
                    <h3 class="text-2xl font-bold mb-2"><?php echo $nb_formations; ?></h3>
                    <p class="text-gray-400 text-sm">Programmes académiques</p>
                    <div class="mt-4 pt-4 border-t border-gray-700">
                        <div class="flex items-center text-sm">
                            <i class="fas fa-book text-accent mr-2"></i>
                            <span class="text-gray-400">Offres de formation</span>
                        </div>
                    </div>
                </div>

                <!-- Professors Card -->
                <div class="modern-card group">
                    <div class="flex items-center justify-between mb-4">
                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-secondary-500 to-purple-600 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                            <i class="fas fa-chalkboard-teacher text-white text-xl"></i>
                        </div>
                        <span class="status-badge status-completed">
                            <i class="fas fa-circle"></i> Personnel
                        </span>
                    </div>
                    <h3 class="text-2xl font-bold mb-2"><?php echo $nb_profs; ?></h3>
                    <p class="text-gray-400 text-sm">Enseignants & surveillants</p>
                    <div class="mt-4 pt-4 border-t border-gray-700">
                        <div class="flex items-center text-sm">
                            <i class="fas fa-user-tie text-secondary-500 mr-2"></i>
                            <span class="text-gray-400">Équipe pédagogique</span>
                        </div>
                    </div>
                </div>

                <!-- Students Card -->
                <div class="modern-card group">
                    <div class="flex items-center justify-between mb-4">
                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-warning to-amber-500 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                            <i class="fas fa-users text-white text-xl"></i>
                        </div>
                        <span class="status-badge status-active">
                            <i class="fas fa-circle"></i> Étudiants
                        </span>
                    </div>
                    <h3 class="text-2xl font-bold mb-2"><?php echo $nb_etudiants; ?></h3>
                    <p class="text-gray-400 text-sm">Effectif total</p>
                    <div class="mt-4 pt-4 border-t border-gray-700">
                        <div class="flex items-center text-sm">
                            <i class="fas fa-user-graduate text-warning mr-2"></i>
                            <span class="text-gray-400">Population étudiante</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Lower View: Charts -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mt-6">
                <div class="modern-card lg:col-span-2">
                    <h3 class="text-xl font-bold mb-6 flex items-center">
                        <i class="fas fa-chart-bar text-primary-500 mr-3"></i>
                        Répartition par Département
                    </h3>
                    <div class="space-y-6">
                        <?php foreach($departements as $d): 
                            $stmt = $db->prepare("SELECT COUNT(e.id) FROM etudiants e JOIN groupes g ON e.groupe_id = g.id JOIN sections s ON g.section_id = s.id JOIN specialites spec ON s.specialite_id = spec.id JOIN niveaux n ON spec.niveau_id = n.id JOIN formations f ON n.formation_id = f.id WHERE f.departement_id = ?");
                            $stmt->execute([$d['id']]);
                            $d_count = $stmt->fetchColumn();
                            $percent = $nb_etudiants > 0 ? ($d_count / $nb_etudiants) * 100 : 0;
                        ?>
                        <div class="relative">
                            <div class="flex justify-between items-end mb-2">
                                <span class="font-bold text-gray-200"><?php echo $d['nom']; ?></span>
                                <span class="text-xs font-bold bg-primary-500/20 text-primary-300 px-3 py-1 rounded-full"><?php echo $d_count; ?> étudiants</span>
                            </div>
                            <div class="w-full bg-gray-700 h-3 rounded-full overflow-hidden">
                                <div class="bg-gradient-to-r from-primary-500 to-primary-700 h-full rounded-full" style="width: <?php echo $percent; ?>%"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="modern-card">
                    <h3 class="text-xl font-bold mb-6 flex items-center">
                        <i class="fas fa-pie-chart text-secondary-500 mr-3"></i>
                        Vue d'Ensemble
                    </h3>
                    <canvas id="deptDistribution"></canvas>
                </div>
            </div>

            <!-- Quick Access to Departments -->
            <div class="modern-card mt-6">
                <h3 class="text-xl font-bold mb-6 flex items-center">
                    <i class="fas fa-door-open text-accent mr-3"></i>
                    Accès Rapide aux Départements
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <?php foreach($departements as $d): ?>
                    <a href="?dept_id=<?php echo $d['id']; ?>&view=planification" class="group p-4 bg-gray-800 border border-gray-700 rounded-xl hover:border-primary-500 transition-all flex items-center gap-4">
                        <div class="w-12 h-12 rounded-lg bg-gradient-to-br from-primary-500/20 to-primary-700/20 flex items-center justify-center group-hover:from-primary-500/30 group-hover:to-primary-700/30 transition-all">
                            <i class="fas fa-building text-primary-400"></i>
                        </div>
                        <div class="flex-1">
                            <h4 class="font-bold text-gray-200 group-hover:text-white transition-colors"><?php echo $d['nom']; ?></h4>
                            <p class="text-sm text-gray-400">Gérer les examens</p>
                        </div>
                        <i class="fas fa-chevron-right text-gray-500 group-hover:text-primary-400 transition-colors"></i>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>

        <?php elseif ($view === 'planification' || $selected_dept_id): ?>
            <!-- VIEW: TIMETABLE CALENDAR -->
            <?php 
                $title = "Planification Globale";
                $dept_name = "";
                if($selected_dept_id) {
                    $stmt = $db->prepare("SELECT nom FROM departements WHERE id = ?");
                    $stmt->execute([$selected_dept_id]);
                    $dept_name = $stmt->fetchColumn();
                    $title = "Calendrier : " . $dept_name;
                }
                
                // Get filter options if department selected
                $filter_formations = [];
                if ($selected_dept_id) {
                    $stmt = $db->prepare("SELECT * FROM formations WHERE departement_id = ? ORDER BY nom");
                    $stmt->execute([$selected_dept_id]);
                    $filter_formations = $stmt->fetchAll();
                }
            ?>
            
            <!-- Timetable Header -->
            <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
                <div>
                    <h1 class="text-2xl font-bold mb-2 flex items-center">
                        <i class="fas fa-calendar-alt text-primary-500 mr-3"></i>
                        <?php echo $title; ?>
                    </h1>
                    <p class="text-gray-400" id="semester-info">Semaine du <?php echo $date_range_label; ?></p>
                </div>
                
                <div class="flex items-center space-x-3 mt-4 md:mt-0">
                    <div id="week-nav" class="flex items-center bg-gray-800 rounded-xl p-1">
                        <button onclick="changeWeek(-1)" class="btn-modern btn-modern-outline !p-2 !rounded-lg">
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <span class="px-4 py-2 font-semibold text-sm" id="current-week-label">Semaine</span>
                        <button onclick="changeWeek(1)" class="btn-modern btn-modern-outline !p-2 !rounded-lg">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                    
                    <button onclick="refreshSchedule()" class="btn-modern btn-modern-primary !p-3">
                        <i class="fas fa-sync-alt"></i>
                    </button>
                </div>
            </div>

            <!-- Action Buttons -->
            <?php if ($selected_dept_id): ?>
            <div class="bg-gradient-to-r from-primary-600 to-primary-800 rounded-xl p-6 shadow-lg border border-primary-500/30 mb-6">
                <div class="flex flex-col md:flex-row md:items-center justify-between">
                    <div class="mb-4 md:mb-0">
                        <h3 class="text-white font-bold text-xl mb-1">Actions de Planification</h3>
                        <p class="text-primary-200 text-sm">Gérer le planning d'examens du département</p>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <button onclick="openGenerateModal(<?php echo $selected_dept_id; ?>, '<?php echo htmlspecialchars($dept_name ?? '', ENT_QUOTES); ?>')" class="btn-modern bg-white text-primary-600 hover:bg-gray-100 flex items-center gap-2">
                            <i class="fas fa-calendar-plus"></i>
                            Générer Planning
                        </button>
                        <div class="relative">
                            <button onclick="toggleClearDropdown()" class="btn-modern bg-gradient-to-r from-red-600 to-red-700 hover:from-red-700 hover:to-red-800 text-white flex items-center gap-2">
                                <i class="fas fa-trash-alt"></i>
                                Effacer Planning
                                <i class="fas fa-chevron-down ml-1" id="clear-arrow"></i>
                            </button>
                            <div id="clear-menu" class="hidden absolute right-0 mt-2 w-64 bg-gray-800 rounded-xl shadow-2xl border border-gray-700 overflow-hidden z-50">
                                <button onclick="clearAllPlanning()" class="w-full text-left px-4 py-3 hover:bg-red-900/30 text-red-300 font-bold text-sm flex items-center gap-2 border-b border-gray-700">
                                    <i class="fas fa-trash"></i>
                                    Effacer tout
                                </button>
                                <button onclick="clearByNiveau()" class="w-full text-left px-4 py-3 hover:bg-red-900/20 text-red-200 font-medium text-sm flex items-center gap-2 border-b border-gray-700">
                                    <i class="fas fa-layer-group"></i>
                                    Effacer par Niveau
                                </button>
                                <button onclick="clearBySpecialite()" class="w-full text-left px-4 py-3 hover:bg-red-900/20 text-red-200 font-medium text-sm flex items-center gap-2 border-b border-gray-700">
                                    <i class="fas fa-book-open"></i>
                                    Effacer par Spécialité
                                </button>
                                <button onclick="clearBySemestre()" class="w-full text-left px-4 py-3 hover:bg-red-900/20 text-red-200 font-medium text-sm flex items-center gap-2">
                                    <i class="fas fa-calendar"></i>
                                    Effacer par Semestre
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Filters -->
            <?php if ($selected_dept_id): ?>
            <div class="modern-card mb-6">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-filter text-primary-500"></i>
                        <span class="font-bold text-gray-200">Filtres</span>
                    </div>
                    <button onclick="exportToPDF()" id="export-pdf-btn" class="btn-modern bg-red-600 hover:bg-red-700 text-white flex items-center gap-2">
                        <i class="fas fa-file-pdf"></i>
                        Exporter PDF
                    </button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-400 mb-2">Formation</label>
                        <select id="filter-formation" onchange="updateFilters(); updateNiveauOptions();" class="w-full px-3 py-2 bg-gray-800 border border-gray-700 rounded-lg text-sm text-gray-200 focus:border-primary-500 focus:ring-primary-500/20 transition-all">
                            <option value="">Toutes</option>
                            <?php foreach($filter_formations as $f): ?>
                                <option value="<?php echo $f['id']; ?>"><?php echo htmlspecialchars($f['nom']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-400 mb-2">Niveau</label>
                        <select id="filter-niveau" onchange="updateFilters(); updateSpecialiteOptions();" class="w-full px-3 py-2 bg-gray-800 border border-gray-700 rounded-lg text-sm text-gray-200 focus:border-primary-500 focus:ring-primary-500/20 transition-all">
                            <option value="">Tous</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-400 mb-2">Spécialité</label>
                        <select id="filter-specialite" onchange="updateFilters()" class="w-full px-3 py-2 bg-gray-800 border border-gray-700 rounded-lg text-sm text-gray-200 focus:border-primary-500 focus:ring-primary-500/20 transition-all">
                            <option value="">Toutes</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-400 mb-2">Vue</label>
                        <select id="filter-view" onchange="updateView()" class="w-full px-3 py-2 bg-gray-800 border border-gray-700 rounded-lg text-sm text-gray-200 focus:border-primary-500 focus:ring-primary-500/20 transition-all">
                            <option value="tree">Vue Arborescente</option>
                            <option value="calendar">Vue Calendrier</option>
                        </select>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Timetable Container -->
            <div id="calendar-view" class="modern-card hidden">
                <!-- Calendar content will be loaded here -->
            </div>

            <!-- Tree View -->
            <div id="tree-view" class="modern-card">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-xl font-bold text-gray-200 mb-0 flex items-center">
                        <i class="fas fa-sitemap text-primary-500 mr-3"></i>
                        Planning par Formation
                    </h3>
                </div>
                <div id="tree-container" class="space-y-4">
                    <div class="text-center py-8 text-gray-500">
                        <div class="loading-spinner mx-auto mb-2"></div>
                        <p>Chargement...</p>
                    </div>
                </div>
            </div>

        <?php elseif (!$selected_form_id && $selected_dept_id): ?>
            <!-- VIEW 2: FORMATIONS FOR THE DEPT -->
            <div class="modern-card text-center mb-6">
                <h2 class="text-2xl font-bold mb-2 bg-gradient-to-r from-primary-600 to-secondary-500 bg-clip-text text-transparent">
                    Formations du Département
                </h2>
                <p class="text-gray-400">Sélectionnez une formation pour continuer</p>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 max-w-4xl mx-auto">
                <?php 
                    $stmt = $db->prepare("SELECT * FROM formations WHERE departement_id = ? ORDER BY nom");
                    $stmt->execute([$selected_dept_id]);
                    $de_forms = $stmt->fetchAll();
                    foreach($de_forms as $f):
                ?>
                <a href="?dept_id=<?php echo $selected_dept_id; ?>&form_id=<?php echo $f['id']; ?>" 
                   class="group modern-card flex items-center gap-6 hover:border-primary-500 transition-all">
                    <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-primary-500/20 to-primary-700/20 flex items-center justify-center group-hover:from-primary-500/30 group-hover:to-primary-700/30 transition-all">
                        <i class="fas fa-book-open text-primary-400 text-2xl"></i>
                    </div>
                    <div class="flex-1">
                        <h4 class="text-xl font-bold text-gray-200 group-hover:text-white transition-colors"><?php echo $f['nom']; ?></h4>
                        <p class="text-sm text-gray-400 mt-1">Voir les niveaux</p>
                    </div>
                    <i class="fas fa-chevron-right text-gray-500 group-hover:text-primary-400 transition-colors text-xl"></i>
                </a>
                <?php endforeach; ?>
            </div>

        <?php elseif (!$selected_niv_id): ?>
            <!-- VIEW 3: NIVEAUX -->
            <div class="modern-card text-center mb-6">
                <h2 class="text-2xl font-bold mb-2 bg-gradient-to-r from-primary-600 to-secondary-500 bg-clip-text text-transparent">
                    Niveaux Académiques
                </h2>
                <p class="text-gray-400">Sélectionnez un niveau pour continuer</p>
            </div>
            
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php 
                    $stmt = $db->prepare("SELECT * FROM niveaux WHERE formation_id = ? ORDER BY nom");
                    $stmt->execute([$selected_form_id]);
                    $niveaux = $stmt->fetchAll();
                    foreach($niveaux as $n):
                ?>
                <a href="?dept_id=<?php echo $selected_dept_id; ?>&form_id=<?php echo $selected_form_id; ?>&niv_id=<?php echo $n['id']; ?>" 
                   class="group modern-card text-center hover:border-primary-500 transition-all">
                    <div class="text-6xl font-bold text-gray-300 group-hover:text-primary-400 transition-colors mb-4"><?php echo $n['nom']; ?></div>
                    <div class="mt-6">
                        <div class="inline-flex items-center px-6 py-3 bg-primary-500 text-white rounded-full font-bold group-hover:bg-primary-600 transition-all">
                            <span>Ouvrir</span>
                            <i class="fas fa-arrow-right ml-2"></i>
                        </div>
                    </div>
                </a>
                <?php endforeach; ?>
            </div>

        <?php elseif (!$selected_spec_id): ?>
            <!-- VIEW 4: SPECIALITIES -->
            <div class="modern-card text-center mb-6">
                <h2 class="text-2xl font-bold mb-2 bg-gradient-to-r from-primary-600 to-secondary-500 bg-clip-text text-transparent">
                    Spécialités Disponibles
                </h2>
                <p class="text-gray-400">Sélectionnez une spécialité pour continuer</p>
            </div>
            
            <div class="max-w-4xl mx-auto space-y-4">
                <?php 
                    $stmt = $db->prepare("SELECT * FROM specialites WHERE niveau_id = ? ORDER BY nom");
                    $stmt->execute([$selected_niv_id]);
                    $specs = $stmt->fetchAll();
                    foreach($specs as $s):
                ?>
                <a href="?dept_id=<?php echo $selected_dept_id; ?>&form_id=<?php echo $selected_form_id; ?>&niv_id=<?php echo $selected_niv_id; ?>&spec_id=<?php echo $s['id']; ?>" 
                   class="group modern-card flex items-center justify-between hover:border-primary-500 transition-all">
                    <div class="flex items-center gap-6">
                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-primary-500/20 to-primary-700/20 flex items-center justify-center group-hover:from-primary-500/30 group-hover:to-primary-700/30 transition-all">
                            <i class="fas fa-layer-group text-primary-400 text-xl"></i>
                        </div>
                        <span class="text-lg font-bold text-gray-200 group-hover:text-white transition-colors"><?php echo $s['nom']; ?></span>
                    </div>
                    <i class="fas fa-chevron-right text-gray-500 group-hover:text-primary-400 transition-colors group-hover:translate-x-2 text-xl"></i>
                </a>
                <?php endforeach; ?>
            </div>

        <?php else: ?>
            <!-- VIEW 5: SEMESTRES & MODULES -->
            <?php 
                $stmt = $db->prepare("SELECT * FROM specialites WHERE id = ?");
                $stmt->execute([$selected_spec_id]);
                $spec_data = $stmt->fetch();

                $stmt = $db->prepare("SELECT * FROM semestres WHERE specialite_id = ? ORDER BY nom");
                $stmt->execute([$selected_spec_id]);
                $semestres = $stmt->fetchAll();
            ?>
            
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h1 class="text-3xl font-bold text-gray-200 mb-2"><?php echo $spec_data['nom']; ?></h1>
                    <p class="text-primary-400 font-bold text-sm">Périmètre Pédagogique</p>
                </div>
                <a href="?dept_id=<?php echo $selected_dept_id; ?>&form_id=<?php echo $selected_form_id; ?>&niv_id=<?php echo $selected_niv_id; ?>" class="btn-modern bg-gray-800 border border-gray-700 text-gray-200 hover:bg-gray-700 flex items-center gap-2">
                    <i class="fas fa-arrow-left"></i>
                    <span>RETOUR</span>
                </a>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <?php foreach($semestres as $sem): 
                    $stmt = $db->prepare("SELECT * FROM modules WHERE semestre_id = ? ORDER BY nom");
                    $stmt->execute([$sem['id']]);
                    $mods = $stmt->fetchAll();
                ?>
                <div class="modern-card border-2 border-gray-700 overflow-hidden">
                    <div class="bg-gradient-to-r from-gray-800 to-gray-900 p-6 flex items-center justify-between border-b border-gray-700">
                        <span class="text-xl font-bold text-white"><?php echo $sem['nom']; ?></span>
                        <div class="text-primary-400 font-bold text-sm bg-primary-500/20 px-4 py-2 rounded-full border border-primary-500/30">
                            <?php echo count($mods); ?> Unités
                        </div>
                    </div>
                    <div class="p-6">
                        <div class="space-y-3">
                            <?php foreach($mods as $m): ?>
                            <div class="flex items-center justify-between p-4 bg-gray-800/50 border border-gray-700 rounded-xl hover:bg-gray-800 transition-colors">
                                <div class="flex items-center gap-4">
                                    <div class="w-10 h-10 bg-gray-900 rounded-xl shadow-sm border border-gray-700 flex items-center justify-center text-gray-400">
                                        <i class="fas fa-book"></i>
                                    </div>
                                    <span class="font-bold text-gray-200 text-sm"><?php echo $m['nom']; ?></span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold bg-gray-900 text-gray-300 px-3 py-1 rounded-lg border border-gray-700"><?php echo $m['credits']; ?> CRD</span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </div>

    <!-- Generate Schedule Modal -->
    <div id="generate-modal" class="hidden fixed inset-0 bg-black/70 flex items-center justify-center z-50 p-4">
        <div class="bg-gray-800 rounded-2xl p-8 border border-gray-700 shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-2xl font-bold text-white">Générer Planning</h3>
                <button onclick="closeGenerateModal()" class="text-gray-400 hover:text-white transition-colors">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <form id="generate-form" onsubmit="generateSchedule(event)">
                <input type="hidden" id="modal-dept-id" name="dept_id">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-bold text-gray-300 mb-2">Département</label>
                        <input type="text" id="modal-dept-name" readonly class="w-full px-4 py-3 bg-gray-900 border border-gray-700 rounded-xl text-gray-200">
                    </div>
                    
                    <div class="bg-blue-900/30 border border-blue-700/50 rounded-xl p-4">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-info-circle text-blue-400 mt-1"></i>
                            <div>
                                <p class="text-sm font-bold text-blue-300 mb-1">Sélection du périmètre</p>
                                <p class="text-xs text-blue-200">Vous pouvez soit sélectionner directement un ou plusieurs semestres, soit naviguer par formation → niveau → spécialité.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Direct Semester Selection -->
                    <div class="bg-gradient-to-r from-primary-900/20 to-primary-800/20 border border-primary-700/50 rounded-xl p-4">
                        <label class="block text-sm font-bold text-primary-300 mb-3 flex items-center gap-2">
                            <i class="fas fa-bolt"></i>
                            Sélection Rapide par Semestre
                        </label>
                        
                        <!-- Quick Select Pair/Impair -->
                        <div class="flex items-center gap-3">
                            <button type="button" onclick="selectSemestresByType('impair')" id="btn-impair" class="flex-1 px-6 py-4 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl font-bold hover:from-blue-700 hover:to-blue-800 transition-all flex items-center justify-center gap-3 shadow-lg border-2 border-blue-500/30">
                                <i class="fas fa-calendar-week"></i>
                                <div class="text-left">
                                    <div class="text-sm">Semestres Impairs</div>
                                    <div class="text-xs opacity-90">S1, S3, S5</div>
                                </div>
                            </button>
                            <button type="button" onclick="selectSemestresByType('pair')" id="btn-pair" class="flex-1 px-6 py-4 bg-gradient-to-r from-purple-600 to-purple-700 text-white rounded-xl font-bold hover:from-purple-700 hover:to-purple-800 transition-all flex items-center justify-center gap-3 shadow-lg border-2 border-purple-500/30">
                                <i class="fas fa-calendar-check"></i>
                                <div class="text-left">
                                    <div class="text-sm">Semestres Pairs</div>
                                    <div class="text-xs opacity-90">S2, S4, S6</div>
                                </div>
                            </button>
                        </div>
                        <div id="selection-info" class="mt-3 text-center text-sm font-bold text-primary-300 hidden">
                            <i class="fas fa-check-circle mr-1"></i>
                            <span id="selection-count">0</span> semestre(s) sélectionné(s)
                        </div>
                        
                        <!-- Hidden select for data storage -->
                        <select id="modal-direct-semestre" multiple class="hidden">
                            <option value="">Chargement...</option>
                        </select>
                    </div>

                    <div class="text-center text-gray-500 font-bold text-sm">OU</div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-bold text-gray-300 mb-2">Formation</label>
                            <select id="modal-formation" name="formation_id" class="w-full px-4 py-3 bg-gray-900 border border-gray-700 rounded-xl text-gray-200 focus:border-primary-500 focus:ring-primary-500/20 transition-all" onchange="loadModalNiveaux()">
                                <option value="">Toutes</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-gray-300 mb-2">Niveau</label>
                            <select id="modal-niveau" name="niveau_id" class="w-full px-4 py-3 bg-gray-900 border border-gray-700 rounded-xl text-gray-200 focus:border-primary-500 focus:ring-primary-500/20 transition-all" onchange="loadModalSpecialites()">
                                <option value="">Tous</option>
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="block text-sm font-bold text-gray-300 mb-2">Spécialité</label>
                            <select id="modal-specialite" name="specialite_id" class="w-full px-4 py-3 bg-gray-900 border border-gray-700 rounded-xl text-gray-200 focus:border-primary-500 focus:ring-primary-500/20 transition-all" onchange="loadModalSemestres()">
                                <option value="">Toutes</option>
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="block text-sm font-bold text-gray-300 mb-2">Semestre (par spécialité)</label>
                            <select id="modal-semestre" name="semestre_id" class="w-full px-4 py-3 bg-gray-900 border border-gray-700 rounded-xl text-gray-200 focus:border-primary-500 focus:ring-primary-500/20 transition-all">
                                <option value="">Tous</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-gray-300 mb-2">Date de début (optionnel)</label>
                        <input type="date" name="start_date" id="modal-start-date" value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>" class="w-full px-4 py-3 bg-gray-900 border border-gray-700 rounded-xl text-gray-200 focus:border-primary-500 focus:ring-primary-500/20 transition-all">
                        <p class="text-xs text-gray-500 mt-1">Par défaut: 7 jours à partir d'aujourd'hui</p>
                    </div>
                </div>
                <div class="flex items-center gap-4 mt-6">
                    <button type="submit" class="flex-1 btn-modern bg-gradient-to-r from-primary-600 to-primary-700 hover:from-primary-700 hover:to-primary-800 text-white flex items-center justify-center gap-2">
                        <i class="fas fa-calendar-plus"></i>
                        <span id="modal-submit-text">Générer Planning</span>
                    </button>
                    <button type="button" onclick="closeGenerateModal()" class="btn-modern bg-gray-700 hover:bg-gray-600 text-gray-200">
                        Annuler
                    </button>
                </div>
            </form>
            
            <!-- Loading Overlay -->
            <div id="loading-overlay" class="hidden absolute inset-0 bg-gray-900/95 flex flex-col items-center justify-center rounded-2xl z-50">
                <div class="loading-spinner mb-6"></div>
                <p class="text-xl font-bold text-white mb-2">Génération du planning en cours...</p>
                <div id="loading-status" class="text-sm font-bold text-primary-300 mb-4 text-center min-h-[24px]">
                    Préparation...
                </div>
                <div class="w-64 bg-gray-700 rounded-full h-2 overflow-hidden mb-2">
                    <div id="loading-progress" class="bg-primary-600 h-full rounded-full transition-all duration-300" style="width: 0%"></div>
                </div>
                <p id="loading-detail" class="text-xs text-gray-400 text-center min-h-[16px]">Initialisation du processus de génération</p>
            </div>
        </div>
    </div>

    <!-- Success/Error Message -->
    <div id="message-toast" class="hidden fixed top-4 right-4 bg-gray-800 rounded-xl shadow-2xl border border-gray-700 p-6 z-50 max-w-md">
        <div class="flex items-center gap-4">
            <div id="message-icon" class="w-12 h-12 rounded-full flex items-center justify-center">
                <i class="fas fa-check-circle text-2xl"></i>
            </div>
            <div class="flex-1">
                <p id="message-text" class="font-bold"></p>
            </div>
            <button onclick="closeMessage()" class="text-gray-400 hover:text-white">
                <i class="fas fa-times"></i>
            </button>
        </div>
    </div>

    <!-- Delete Selection Modal -->
    <div id="delete-modal" class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-50 p-4">
        <div class="bg-gray-800 rounded-2xl p-8 border border-gray-700 shadow-2xl max-w-xl w-full">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-red-900/30 rounded-2xl flex items-center justify-center border border-red-700/50">
                        <i class="fas fa-trash-alt text-red-400 text-xl"></i>
                    </div>
                    <h3 id="delete-modal-title" class="text-2xl font-bold text-white">Effacer Planning</h3>
                </div>
                <button onclick="closeDeleteModal()" class="text-gray-400 hover:text-white transition-colors">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <p id="delete-modal-description" class="text-gray-300 mb-6"></p>
            
            <div class="space-y-3 mb-6" id="delete-options-container">
                <!-- Options will be inserted here dynamically -->
            </div>
            
            <div class="flex items-center gap-4">
                <button onclick="confirmDelete()" class="flex-1 btn-modern bg-gradient-to-r from-red-600 to-red-700 hover:from-red-700 hover:to-red-800 text-white flex items-center justify-center gap-2">
                    <i class="fas fa-trash"></i>
                    Confirmer la suppression
                </button>
                <button onclick="closeDeleteModal()" class="btn-modern bg-gray-700 hover:bg-gray-600 text-gray-200">
                    Annuler
                </button>
            </div>
        </div>
    </div>

    <!-- Confirmation Modal -->
    <div id="confirm-modal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-60 p-4">
        <div class="bg-gray-800 rounded-2xl p-6 max-w-lg w-full border border-gray-700 shadow-2xl">
            <div class="flex items-start gap-4">
                <div class="w-12 h-12 bg-primary-900/30 rounded-lg flex items-center justify-center text-primary-400 border border-primary-700/50">
                    <i class="fas fa-question-circle text-xl"></i>
                </div>
                <div class="flex-1">
                    <h4 class="text-lg font-bold text-white mb-2">Confirmation requise</h4>
                    <p id="confirm-modal-message" class="text-sm text-gray-300 mb-4"></p>
                    <div class="flex items-center gap-3 justify-end">
                        <button onclick="closeConfirmModal()" class="btn-modern bg-gray-700 hover:bg-gray-600 text-gray-200">
                            Annuler
                        </button>
                        <button id="confirm-modal-yes" onclick="confirmModalAction()" class="btn-modern bg-gradient-to-r from-primary-600 to-primary-700 hover:from-primary-700 hover:to-primary-800 text-white">
                            Confirmer
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Exam Detail Modal -->
    <div id="exam-detail-modal" class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-50 p-4" onclick="closeExamDetailOnOutside(event)">
        <div class="bg-gray-800 rounded-2xl p-8 border border-gray-700 shadow-2xl max-w-3xl w-full max-h-[90vh] flex flex-col" onclick="event.stopPropagation()">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-2xl font-bold text-white">Détails de l'Examen</h3>
                <button onclick="closeExamDetail()" class="text-gray-400 hover:text-white transition-colors">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div id="exam-detail-content" class="space-y-4 overflow-y-auto flex-1">
                <!-- Content will be inserted dynamically -->
            </div>
            <div class="mt-6 text-center">
                <button onclick="closeExamDetail()" class="btn-modern bg-gray-700 hover:bg-gray-600 text-gray-200">
                    Fermer
                </button>
            </div>
        </div>
    </div>

    <script>
        lucide.createIcons();
        let currentDeptId = <?php echo $selected_dept_id ?: 'null'; ?>;
        let currentWeekStart = '<?php echo $start_of_week->format('Y-m-d'); ?>';
        let currentWeekEnd = '<?php echo $end_of_week->format('Y-m-d'); ?>';
        let currentView = 'tree';
        let currentFilters = {
            formation_id: '',
            niveau_id: '',
            specialite_id: ''
        };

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
            
            <?php if ($selected_dept_id): ?>
            // Initialize view - default to tree
            const viewSelect = document.getElementById('filter-view');
            if (viewSelect) {
                viewSelect.value = 'tree';
            }
            // Hide calendar view by default
            const calendarView = document.getElementById('calendar-view');
            if (calendarView) {
                calendarView.classList.add('hidden');
            }
            // Show tree view by default
            const treeView = document.getElementById('tree-view');
            if (treeView) {
                treeView.classList.remove('hidden');
            }
            // Load tree view by default
            updateView();
            
            // If a formation is pre-selected, load its niveaux
            const formationSelect = document.getElementById('filter-formation');
            if (formationSelect && formationSelect.value) {
                updateNiveauOptions();
            }
            <?php endif; ?>
        });

        // Clear planning dropdown toggle
        function toggleClearDropdown() {
            const menu = document.getElementById('clear-menu');
            const arrow = document.getElementById('clear-arrow');
            menu.classList.toggle('hidden');
            arrow.classList.toggle('rotate-180');
        }
        
        // Close clear dropdown when clicking outside
        window.addEventListener('click', function(e) {
            const clearDropdown = document.getElementById('clear-dropdown');
            const clearMenu = document.getElementById('clear-menu');
            const clearArrow = document.getElementById('clear-arrow');
            if (clearDropdown && !clearDropdown.contains(e.target)) {
                clearMenu?.classList.add('hidden');
                clearArrow?.classList.remove('rotate-180');
            }
        });
        
        // Clear all planning
        function clearAllPlanning() {
            openConfirmModal('clear_all', 'Êtes-vous sûr de vouloir effacer TOUT le planning du département? Cette action est irréversible!', { dept_id: currentDeptId });
        }
        
        // Clear by niveau
        function clearByNiveau() {
            fetch(`get_niveaux.php?formation_id=&dept_id=${currentDeptId}`)
                .then(r => r.json())
                .then(niveaux => {
                    if (niveaux.length === 0) {
                        showMessage('error', 'Aucun niveau trouvé pour ce département');
                        return;
                    }
                    openDeleteModal('niveau', niveaux, 'Sélectionnez le niveau dont vous souhaitez effacer le planning');
                })
                .catch(err => {
                    showMessage('error', 'Erreur lors du chargement des niveaux');
                });
        }
        
        // Clear by specialite
        function clearBySpecialite() {
            fetch(`get_specialites.php?niveau_id=&dept_id=${currentDeptId}`)
                .then(r => r.json())
                .then(specialites => {
                    if (specialites.length === 0) {
                        showMessage('error', 'Aucune spécialité trouvée pour ce département');
                        return;
                    }
                    openDeleteModal('specialite', specialites, 'Sélectionnez la spécialité dont vous souhaitez effacer le planning');
                })
                .catch(err => {
                    showMessage('error', 'Erreur lors du chargement des spécialités');
                });
        }
        
        // Clear by semestre
        function clearBySemestre() {
            fetch(`get_semestres.php?specialite_id=&dept_id=${currentDeptId}`)
                .then(r => r.json())
                .then(semestres => {
                    if (semestres.length === 0) {
                        showMessage('error', 'Aucun semestre trouvé pour ce département');
                        return;
                    }
                    openDeleteModal('semestre', semestres, 'Sélectionnez le semestre dont vous souhaitez effacer le planning');
                })
                .catch(err => {
                    showMessage('error', 'Erreur lors du chargement des semestres');
                });
        }

        // Generate Schedule Modal
        function openGenerateModal(deptId, deptName) {
            document.getElementById('modal-dept-id').value = deptId;
            document.getElementById('modal-dept-name').value = deptName;
            document.getElementById('generate-modal').classList.remove('hidden');
            
            // Load formations for this department
            fetch(`get_formations.php?dept_id=${deptId}`)
                .then(r => r.json())
                .then(data => {
                    const select = document.getElementById('modal-formation');
                    select.innerHTML = '<option value="">Toutes</option>';
                    data.forEach(f => {
                        select.innerHTML += `<option value="${f.id}">${f.nom}</option>`;
                    });
                });
            
            // Load all semesters directly for quick selection
            fetch(`get_semestres.php?dept_id=${deptId}`)
                .then(r => r.json())
                .then(data => {
                    const select = document.getElementById('modal-direct-semestre');
                    select.innerHTML = '';
                    data.forEach(s => {
                        const displayName = s.nom.length > 50 ? s.nom.substring(0, 47) + '...' : s.nom;
                        select.innerHTML += `<option value="${s.id}" data-semestre-nom="${s.nom}" title="${s.nom}">${displayName}</option>`;
                    });
                });
        }

        // Select semesters by type (pair/impair)
        function selectSemestresByType(type) {
            const select = document.getElementById('modal-direct-semestre');
            const options = select.options;
            const btnImpair = document.getElementById('btn-impair');
            const btnPair = document.getElementById('btn-pair');
            const selectionInfo = document.getElementById('selection-info');
            const selectionCount = document.getElementById('selection-count');
            
            // Clear current selection and reset button styles
            for (let i = 0; i < options.length; i++) {
                options[i].selected = false;
            }
            btnImpair.classList.remove('ring-4', 'ring-blue-500/30');
            btnPair.classList.remove('ring-4', 'ring-purple-500/30');
            
            let count = 0;
            
            // Select based on type
            for (let i = 0; i < options.length; i++) {
                const semestreNom = options[i].getAttribute('data-semestre-nom') || options[i].text;
                
                // Extract semester number (S1, S2, S3, etc.)
                const match = semestreNom.match(/[Ss](?:emestre)?\s*(\d+)|(\d+)(?:er|ème)?\s*[Ss](?:emestre)?/);
                
                if (match) {
                    const semestreNum = parseInt(match[1] || match[2]);
                    
                    if (type === 'impair' && semestreNum % 2 === 1) {
                        // Odd semesters: 1, 3, 5
                        options[i].selected = true;
                        count++;
                    } else if (type === 'pair' && semestreNum % 2 === 0) {
                        // Even semesters: 2, 4, 6
                        options[i].selected = true;
                        count++;
                    }
                }
            }
            
            // Highlight selected button
            if (type === 'impair') {
                btnImpair.classList.add('ring-4', 'ring-blue-500/30');
            } else {
                btnPair.classList.add('ring-4', 'ring-purple-500/30');
            }
            
            // Show selection count
            selectionCount.textContent = count;
            selectionInfo.classList.remove('hidden');
        }

        function closeGenerateModal() {
            document.getElementById('generate-modal').classList.add('hidden');
            document.getElementById('loading-overlay').classList.add('hidden');
            document.getElementById('generate-form').reset();
            // Reset all dropdowns
            document.getElementById('modal-formation').innerHTML = '<option value="">Toutes</option>';
            document.getElementById('modal-niveau').innerHTML = '<option value="">Tous</option>';
            document.getElementById('modal-specialite').innerHTML = '<option value="">Toutes</option>';
            document.getElementById('modal-semestre').innerHTML = '<option value="">Tous</option>';
        }
        
        // Load niveaux based on selected formation
        function loadModalNiveaux() {
            const formationId = document.getElementById('modal-formation').value;
            const niveauSelect = document.getElementById('modal-niveau');
            const specialiteSelect = document.getElementById('modal-specialite');
            const semestreSelect = document.getElementById('modal-semestre');
            
            // Reset dependent dropdowns
            specialiteSelect.innerHTML = '<option value="">Toutes</option>';
            semestreSelect.innerHTML = '<option value="">Tous</option>';
            
            if (!formationId) {
                niveauSelect.innerHTML = '<option value="">Tous</option>';
                updateModalSubmitText();
                return;
            }
            
            niveauSelect.innerHTML = '<option value="">Chargement...</option>';
            
            fetch(`get_niveaux.php?formation_id=${formationId}`)
                .then(r => r.json())
                .then(data => {
                    niveauSelect.innerHTML = '<option value="">Tous</option>';
                    data.forEach(n => {
                        niveauSelect.innerHTML += `<option value="${n.id}">${n.nom}</option>`;
                    });
                    updateModalSubmitText();
                });
        }
        
        // Load specialites based on selected niveau
        function loadModalSpecialites() {
            const niveauId = document.getElementById('modal-niveau').value;
            const specialiteSelect = document.getElementById('modal-specialite');
            const semestreSelect = document.getElementById('modal-semestre');
            
            // Reset dependent dropdown
            semestreSelect.innerHTML = '<option value="">Tous</option>';
            
            if (!niveauId) {
                specialiteSelect.innerHTML = '<option value="">Toutes</option>';
                updateModalSubmitText();
                return;
            }
            
            specialiteSelect.innerHTML = '<option value="">Chargement...</option>';
            
            fetch(`get_specialites.php?niveau_id=${niveauId}`)
                .then(r => r.json())
                .then(data => {
                    specialiteSelect.innerHTML = '<option value="">Toutes</option>';
                    data.forEach(s => {
                        specialiteSelect.innerHTML += `<option value="${s.id}">${s.nom}</option>`;
                    });
                    updateModalSubmitText();
                });
        }
        
        // Load semestres based on selected specialite
        function loadModalSemestres() {
            const specialiteId = document.getElementById('modal-specialite').value;
            const semestreSelect = document.getElementById('modal-semestre');
            
            if (!specialiteId) {
                semestreSelect.innerHTML = '<option value="">Tous</option>';
                updateModalSubmitText();
                return;
            }
            
            semestreSelect.innerHTML = '<option value="">Chargement...</option>';
            
            fetch(`get_semestres.php?specialite_id=${specialiteId}`)
                .then(r => r.json())
                .then(data => {
                    semestreSelect.innerHTML = '<option value="">Tous</option>';
                    data.forEach(s => {
                        semestreSelect.innerHTML += `<option value="${s.id}">${s.nom}</option>`;
                    });
                    updateModalSubmitText();
                });
        }
        
        // Update submit button text based on selection
        function updateModalSubmitText() {
            const formation = document.getElementById('modal-formation').value;
            const niveau = document.getElementById('modal-niveau').value;
            const specialite = document.getElementById('modal-specialite').value;
            const semestre = document.getElementById('modal-semestre').value;
            const submitText = document.getElementById('modal-submit-text');
            
            if (semestre) {
                submitText.textContent = 'Générer pour le semestre';
            } else if (specialite) {
                submitText.textContent = 'Générer pour la spécialité';
            } else if (niveau) {
                submitText.textContent = 'Générer pour le niveau';
            } else if (formation) {
                submitText.textContent = 'Générer pour la formation';
            } else {
                submitText.textContent = 'Générer pour tout le département';
            }
        }

        function generateSchedule(e) {
            e.preventDefault();
            const formData = new FormData(e.target);
            
            // Check if direct semester selection is used
            const directSemestres = Array.from(document.getElementById('modal-direct-semestre').selectedOptions).map(opt => opt.value);
            
            // Check what scope is selected
            const formation = document.getElementById('modal-formation').value;
            const niveau = document.getElementById('modal-niveau').value;
            const specialite = document.getElementById('modal-specialite').value;
            const semestre = document.getElementById('modal-semestre').value;
            
            let scopeText = 'tout le département';
            
            if (directSemestres.length > 0) {
                // Add selected semesters to form data
                directSemestres.forEach(sId => {
                    formData.append('semestre_ids[]', sId);
                });
                scopeText = `${directSemestres.length} semestre(s) sélectionné(s)`;
            } else if (semestre) {
                scopeText = 'le semestre sélectionné';
            } else if (specialite) {
                scopeText = 'la spécialité sélectionnée';
            } else if (niveau) {
                scopeText = 'le niveau sélectionné';
            } else if (formation) {
                scopeText = 'la formation sélectionnée';
            }
            
            // Open modern confirmation modal and store form data for later submit
            window.pendingGenerateFormData = formData;
            openConfirmModal('generate_schedule', `Générer le planning pour ${scopeText}?`);
        }

        // Delete modal management
        let deleteModalData = { type: '', selectedId: null };

        // Confirmation modal state
        let pendingConfirm = null; // { action: string, payload: object }
        window.pendingGenerateFormData = null; // store FormData for deferred generate

        // Specialty color mapping
        const specialtyColors = {};
        const colorPalette = [
            { bg: 'rgb(59, 130, 246)', text: 'white' }, // blue
            { bg: 'rgb(168, 85, 247)', text: 'white' }, // purple
            { bg: 'rgb(239, 68, 68)', text: 'white' }, // red
            { bg: 'rgb(34, 197, 94)', text: 'white' }, // green
            { bg: 'rgb(251, 191, 36)', text: 'black' }, // amber
            { bg: 'rgb(20, 184, 166)', text: 'white' }, // teal
            { bg: 'rgb(249, 115, 22)', text: 'white' }, // orange
            { bg: 'rgb(236, 72, 153)', text: 'white' }, // pink
            { bg: 'rgb(14, 165, 233)', text: 'white' }, // sky
            { bg: 'rgb(192, 132, 252)', text: 'white' } // violet
        ];
        
        // Pre-assign colors based on specialty IDs (sorted) for consistency
        let sortedSpecialtyIds = [];
        let colorIndex = 0;

        function initializeSpecialtyColors(exams) {
            // Collect unique specialty IDs
            const uniqueSpecIds = [...new Set(exams.map(e => e.specialite_id))];
            // Sort by ID for consistent assignment
            sortedSpecialtyIds = uniqueSpecIds.sort((a, b) => a - b);
            // Assign colors
            sortedSpecialtyIds.forEach((specId, idx) => {
                specialtyColors[specId] = colorPalette[idx % colorPalette.length];
            });
        }

        function getSpecialtyColor(specialiteId) {
            if (!specialtyColors[specialiteId]) {
                // Fallback for new specialties
                specialtyColors[specialiteId] = colorPalette[Object.keys(specialtyColors).length % colorPalette.length];
            }
            return specialtyColors[specialiteId];
        }

        function showExamDetail(examData) {
            const modal = document.getElementById('exam-detail-modal');
            const content = document.getElementById('exam-detail-content');
            
            const colors = getSpecialtyColor(examData.specialite_id);
            
            // Deduplicate groups by ID
            const uniqueGroups = [];
            const seenGroupIds = new Set();
            examData.groups.forEach(g => {
                if (!seenGroupIds.has(g.id)) {
                    seenGroupIds.add(g.id);
                    uniqueGroups.push(g);
                }
            });
            
            // Group by room (batiment)
            const groupsByRoom = {};
            uniqueGroups.forEach(g => {
                const roomKey = g.batiment_id || 'no_room';
                if (!groupsByRoom[roomKey]) {
                    groupsByRoom[roomKey] = {
                        batiment_nom: g.batiment_nom || 'Non assignée',
                        batiment_type: g.batiment_type || 'salle',
                        groups: []
                    };
                }
                groupsByRoom[roomKey].groups.push(g);
            });
            
            content.innerHTML = `
                <div class="bg-gradient-to-r from-gray-900 to-gray-800 rounded-2xl p-6 border border-gray-700">
                    <div class="grid grid-cols-2 gap-6">
                        <div>
                            <p class="text-xs font-bold text-gray-400 mb-1">Module</p>
                            <p class="text-lg font-bold text-white">${examData.module_nom}</p>
                        </div>
                        <div>
                            <p class="text-xs font-bold text-gray-400 mb-1">Spécialité</p>
                            <p class="text-sm font-bold text-gray-200">${examData.specialite_nom}</p>
                        </div>
                        <div>
                            <p class="text-xs font-bold text-gray-400 mb-1">Date & Heure</p>
                            <p class="text-sm font-bold text-gray-200">${new Date(examData.datetime).toLocaleDateString('fr-FR')} • ${examData.time_slot}</p>
                        </div>
                        <div>
                            <p class="text-xs font-bold text-gray-400 mb-1">Niveau</p>
                            <p class="text-sm font-bold text-gray-200">${examData.niveau_nom}</p>
                        </div>
                    </div>
                </div>

                <div class="bg-gray-800 rounded-2xl p-6 border border-gray-700">
                    <h4 class="text-sm font-bold text-white mb-4 flex items-center gap-2">
                        <i class="fas fa-users"></i>
                        Groupes par Salle
                    </h4>
                    <div class="space-y-4">
                        ${Object.values(groupsByRoom).map(room => `
                            <div class="rounded-xl border-2" style="background: ${colors.bg}40; border-color: ${colors.bg}">
                                <div class="px-4 py-3 font-bold text-sm flex items-center justify-between" style="color: ${colors.text}; background: ${colors.bg}">
                                    <div class="flex items-center gap-2">
                                        <i class="fas fa-map-marker-alt"></i>
                                        ${room.batiment_nom} (${room.batiment_type === 'amphi' ? 'Amphi' : 'Salle'})
                                    </div>
                                    <div class="text-xs bg-white/20 px-2 py-1 rounded-full" style="color: ${colors.text}">
                                        ${room.groups.length} groupe(s)
                                    </div>
                                </div>
                                <div class="p-4 space-y-2">
                                    ${room.groups.map(g => `
                                        <div class="flex items-center justify-between p-3 bg-gray-900 rounded-lg border border-gray-700">
                                            <div class="flex-1">
                                                <p class="font-bold text-sm text-white">${g.nom}</p>
                                                <p class="text-xs text-gray-400 mt-1">Section: ${g.section_nom || 'N/A'}</p>
                                            </div>
                                            <div class="w-8 h-8 rounded-full flex items-center justify-center" style="background: ${colors.bg}">
                                                <i class="fas fa-check" style="color: ${colors.text}"></i>
                                            </div>
                                        </div>
                                    `).join('')}
                                </div>
                            </div>
                        `).join('')}
                    </div>
                </div>

                ${examData.professeurs_by_batiment && Object.keys(examData.professeurs_by_batiment).length > 0 ? `
                <div class="bg-gray-800 rounded-2xl p-6 border border-gray-700">
                    <h4 class="text-sm font-bold text-white mb-4 flex items-center gap-2">
                        <i class="fas fa-user-check"></i>
                        Surveillants par Salle
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        ${Object.entries(examData.professeurs_by_batiment).map(([batId, profs]) => {
                            const roomInfo = examData.groups.find(g => g.batiment_id == batId);
                            const roomName = roomInfo?.batiment_nom || 'Salle inconnue';
                            const roomType = roomInfo?.batiment_type || 'salle';
                            return `
                                <div class="rounded-xl border-2 border-blue-700 overflow-hidden bg-blue-900/20">
                                    <div class="px-4 py-2 bg-blue-700 text-white font-bold text-xs flex items-center gap-2">
                                        <i class="fas fa-map-marker-alt"></i>
                                        ${roomName} (${roomType === 'amphi' ? 'Amphi' : 'Salle'})
                                    </div>
                                    <div class="p-3 space-y-2">
                                        ${profs.map(p => `
                                            <div class="flex items-center gap-2 px-3 py-2 bg-gray-900 rounded-lg border border-blue-800">
                                                <i class="fas fa-user text-blue-400"></i>
                                                <span class="text-sm font-bold text-white">${p.nom} ${p.prenom}</span>
                                            </div>
                                        `).join('')}
                                    </div>
                                </div>
                            `;
                        }).join('')}
                    </div>
                </div>
                ` : ''}
            `;
            
            modal.classList.remove('hidden');
        }

        function closeExamDetail() {
            document.getElementById('exam-detail-modal').classList.add('hidden');
        }

        function closeExamDetailOnOutside(event) {
            if (event.target.id === 'exam-detail-modal') {
                closeExamDetail();
            }
        }

        function openConfirmModal(action, message, payload = null) {
            pendingConfirm = { action: action, payload: payload || {} };
            
            // Hide generate modal if it's open to prevent z-index conflicts
            const generateModal = document.getElementById('generate-modal');
            if (generateModal && !generateModal.classList.contains('hidden')) {
                generateModal.style.opacity = '0';
                generateModal.style.pointerEvents = 'none';
                pendingConfirm.hadGenerateModalOpen = true;
            }
            
            document.getElementById('confirm-modal-message').textContent = message;
            document.getElementById('confirm-modal').classList.remove('hidden');
            // focus confirm button for accessibility
            setTimeout(() => document.getElementById('confirm-modal-yes').focus(), 50);
        }

        function closeConfirmModal() {
            // Restore generate modal if it was hidden
            if (pendingConfirm && pendingConfirm.hadGenerateModalOpen) {
                const generateModal = document.getElementById('generate-modal');
                if (generateModal) {
                    generateModal.style.opacity = '1';
                    generateModal.style.pointerEvents = 'auto';
                }
            }
            
            pendingConfirm = null;
            document.getElementById('confirm-modal').classList.add('hidden');
        }

        async function confirmModalAction() {
            if (!pendingConfirm) return closeConfirmModal();
            const action = pendingConfirm.action;
            const payload = pendingConfirm.payload || {};
            
            // Close confirmation modal first
            closeConfirmModal();

            try {
                if (action === 'generate_schedule') {
                    // Show loading AFTER confirmation
                    const loadingEl = document.getElementById('loading-overlay');
                    const statusEl = document.getElementById('loading-status');
                    const progressEl = document.getElementById('loading-progress');
                    const detailEl = document.getElementById('loading-detail');
                    
                    loadingEl.classList.remove('hidden');
                    statusEl.textContent = 'Initialisation...';
                    progressEl.style.width = '0%';
                    detailEl.textContent = 'Préparation de la génération du planning';
                    
                    // submit stored FormData
                    if (!window.pendingGenerateFormData) {
                        showMessage('error', 'Aucune donnée de génération trouvée');
                        loadingEl.classList.add('hidden');
                        return;
                    }
                    await sendGenerateRequest(window.pendingGenerateFormData);
                    window.pendingGenerateFormData = null;
                } else if (action === 'clear_all') {
                    await sendClearRequest({ action: 'clear_all', dept_id: payload.dept_id });
                } else if (action === 'clear_scope') {
                    // payload contains action and ids
                    await sendClearRequest(payload);
                }
            } catch (err) {
                showMessage('error', 'Erreur: ' + (err.message || err));
            } finally {
                closeConfirmModal();
            }
        }

        function sendGenerateRequest(formData) {
            return new Promise((resolve, reject) => {
                const loadingEl = document.getElementById('loading-overlay');
                const statusEl = document.getElementById('loading-status');
                const progressEl = document.getElementById('loading-progress');
                const detailEl = document.getElementById('loading-detail');
                
                // Start timer
                const startTime = Date.now();
                
                // Simulate progress updates
                const niveaux = ['L1', 'L2', 'L3', 'M1', 'M2'];
                let currentNiveau = 0;
                
                // Start progress simulation after a brief delay
                setTimeout(() => {
                    const progressInterval = setInterval(() => {
                        if (currentNiveau < niveaux.length) {
                            statusEl.textContent = `Génération du niveau ${niveaux[currentNiveau]}...`;
                            detailEl.textContent = `Planification des examens et attribution des salles`;
                            progressEl.style.width = `${((currentNiveau + 1) / niveaux.length) * 90}%`;
                            currentNiveau++;
                        }
                    }, 600);
                    
                    // Store interval for cleanup
                    window.currentProgressInterval = progressInterval;
                }, 100);
                
                
                fetch('generate_dept_schedule.php', {
                    method: 'POST',
                    body: formData
                })
                .then(r => r.json())
                .then(data => {
                    // Calculate elapsed time
                    const endTime = Date.now();
                    const elapsedSeconds = ((endTime - startTime) / 1000).toFixed(1);
                    
                    if (window.currentProgressInterval) {
                        clearInterval(window.currentProgressInterval);
                    }
                    progressEl.style.width = '100%';
                    statusEl.textContent = 'Finalisation...';
                    detailEl.textContent = 'Chargement des résultats...';
                    
                    setTimeout(() => {
                        loadingEl.classList.add('hidden');
                        closeGenerateModal();

                        if (data.success) {
                            let message = `Planning généré avec succès!\n`;
                            message += `• ⏱️ Temps: ${elapsedSeconds}s\n`;
                            message += `• ${data.total_semestres} semestre(s) traité(s)\n`;
                            message += `• ${data.total_exams} examen(s) planifié(s)\n`;
                            message += `• ${data.total_inserted} examen(s) inséré(s)`;
                            if (data.errors && data.errors.length > 0) {
                                message += `\n\n⚠️ ${data.errors.length} erreur(s) rencontrée(s)`;
                            }
                            showMessage('success', message);
                            
                            // Log results with skipped semesters highlighted
                            if (data.results && data.results.length > 0) {
                                const skipped = data.results.filter(r => r.skipped);
                                const processed = data.results.filter(r => !r.skipped);
                                
                                console.log('\n' + '='.repeat(80));
                                console.log('📊 RAPPORT DE GÉNÉRATION DU PLANNING');
                                console.log('='.repeat(80));
                                
                                if (processed.length > 0) {
                                    console.log('%c✅ SEMESTRES TRAITÉS (' + processed.length + ')', 'background: #166534; color: white; font-weight: bold; padding: 4px 8px; font-size: 14px;');
                                    processed.forEach(s => {
                                        console.log(`  📚 ${s.niveau} ${s.specialite} - ${s.semestre}: ${s.exams_count} examen(s)`);
                                    });
                                    console.log('');
                                }
                                
                                if (skipped.length > 0) {
                                    console.log('%c⚠️ SEMESTRES IGNORÉS (' + skipped.length + ')', 'background: #92400e; color: white; font-weight: bold; padding: 4px 8px; font-size: 14px;');
                                    skipped.forEach(s => {
                                        console.log(`  ❌ ${s.niveau} ${s.specialite} - ${s.semestre}:`);
                                        console.log(`     ${s.reason}`);
                                    });
                                    console.log('');
                                    console.log('%c💡 RECOMMANDATIONS', 'background: #1e3a8a; color: white; font-weight: bold; padding: 4px 8px;');
                                    console.log('  Pour générer des examens, vous devez avoir:');
                                    console.log('  1️⃣ Des MODULES créés pour le semestre');
                                    console.log('  2️⃣ Des GROUPES créés pour la spécialité');
                                    console.log('  3️⃣ Des SECTIONS liées aux groupes');
                                    console.log('  ');
                                    console.log('  Vérifiez votre base de données:');
                                    console.log('  - Table "modules" pour les modules');
                                    console.log('  - Table "groupes" pour les groupes');
                                    console.log('  - Table "sections" pour les sections');
                                    console.log('');
                                }
                                
                                console.log('='.repeat(80));
                                console.log('Détails complets:', data.results);
                                console.log('='.repeat(80) + '\n');
                            }
                            if (data.errors && data.errors.length > 0) console.log('Erreurs:', data.errors);
                            if (currentDeptId) {
                                setTimeout(() => {
                                    if (currentView === 'tree') loadTreeView(); else loadSchedule();
                                }, 1000);
                            }
                            resolve(data);
                        } else {
                            // Show conflicts if they exist
                            let errorMessage = data.message || 'Erreur lors de la génération';
                            if (data.conflicts && data.conflicts.length > 0) {
                                errorMessage += '\n\n🚨 CONFLITS DE SALLES DÉTECTÉS:\n';
                                data.conflicts.forEach(c => {
                                    const dt = new Date(c.date_heure);
                                    errorMessage += `\n• ${c.batiment_nom}: ${c.exam_count} examens simultanés`;
                                    errorMessage += `\n  (${dt.toLocaleDateString('fr-FR')} ${dt.toLocaleTimeString('fr-FR', {hour: '2-digit', minute: '2-digit'})})`;
                                });
                                errorMessage += '\n\n⚠️ Veuillez effacer le planning et régénérer.';
                            }
                            if (data.errors && data.errors.length > 0) {
                                console.error('Erreurs détaillées:', data.errors);
                            }
                            showMessage('error', errorMessage);
                            reject(new Error(data.message || 'Erreur lors de la génération'));
                        }
                    }, 500);
                })
                .catch(err => {
                    if (window.currentProgressInterval) {
                        clearInterval(window.currentProgressInterval);
                    }
                    loadingEl.classList.add('hidden');
                    showMessage('error', 'Erreur: ' + err.message);
                    reject(err);
                });
            });
        }

        function sendClearRequest(payload) {
            return new Promise((resolve, reject) => {
                const formData = new FormData();
                formData.append('action', payload.action);
                formData.append('dept_id', payload.dept_id);
                // append any specific id (niveau_id, specialite_id, semestre_id)
                if (payload.niveau_id) formData.append('niveau_id', payload.niveau_id);
                if (payload.specialite_id) formData.append('specialite_id', payload.specialite_id);
                if (payload.semestre_id) formData.append('semestre_id', payload.semestre_id);

                fetch('clear_schedule.php', {
                    method: 'POST',
                    body: formData
                })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        showMessage('success', `${data.deleted_count} examen(s) supprimé(s)`);
                        if (currentDeptId) {
                            if (currentView === 'tree') loadTreeView(); else loadSchedule();
                        }
                        resolve(data);
                    } else {
                        showMessage('error', data.message || 'Erreur lors de la suppression');
                        reject(new Error(data.message || 'Erreur lors de la suppression'));
                    }
                })
                .catch(err => {
                    showMessage('error', 'Erreur: ' + err.message);
                    reject(err);
                });
            });
        }
        
        function openDeleteModal(type, items, description) {
            deleteModalData.type = type;
            deleteModalData.selectedId = null;
            
            const modal = document.getElementById('delete-modal');
            const title = document.getElementById('delete-modal-title');
            const desc = document.getElementById('delete-modal-description');
            const container = document.getElementById('delete-options-container');
            
            // Set title
            const titles = {
                'niveau': 'Effacer par Niveau',
                'specialite': 'Effacer par Spécialité',
                'semestre': 'Effacer par Semestre'
            };
            title.textContent = titles[type] || 'Effacer Planning';
            desc.textContent = description;
            
            // Build options
            container.innerHTML = items.map(item => {
                const displayName = item.nom.length > 60 ? item.nom.substring(0, 57) + '...' : item.nom;
                return `
                <label class="flex items-center gap-4 p-4 bg-gray-900 hover:bg-red-900/30 border border-gray-700 hover:border-red-700 rounded-xl cursor-pointer transition-all group">
                    <input type="radio" name="delete-option" value="${item.id}" 
                           onchange="deleteModalData.selectedId = ${item.id}"
                           class="w-5 h-5 text-red-600 focus:ring-red-500 cursor-pointer">
                    <div class="flex-1">
                        <span class="font-bold text-gray-200 group-hover:text-white transition-colors" title="${item.nom}">${displayName}</span>
                    </div>
                    <div class="w-8 h-8 bg-gray-800 group-hover:bg-red-900/50 rounded-lg flex items-center justify-center transition-colors">
                        <i class="fas fa-chevron-right text-gray-500 group-hover:text-red-400"></i>
                    </div>
                </label>
            `}).join('');
            
            modal.classList.remove('hidden');
        }
        
        function closeDeleteModal() {
            document.getElementById('delete-modal').classList.add('hidden');
            deleteModalData = { type: '', selectedId: null };
        }
        
        function confirmDelete() {
            if (!deleteModalData.selectedId) {
                showMessage('error', 'Veuillez sélectionner un élément');
                return;
            }
            
            const confirmMessages = {
                'niveau': 'Êtes-vous sûr de vouloir effacer le planning pour ce niveau?',
                'specialite': 'Êtes-vous sûr de vouloir effacer le planning pour cette spécialité?',
                'semestre': 'Êtes-vous sûr de vouloir effacer le planning pour ce semestre?'
            };
            // Open confirmation modal and pass payload
            const msg = confirmMessages[deleteModalData.type] || 'Confirmer la suppression?';
            const payload = {
                action: `clear_${deleteModalData.type}`,
                dept_id: currentDeptId,
            };
            payload[`${deleteModalData.type}_id`] = deleteModalData.selectedId;
            closeDeleteModal();
            openConfirmModal('clear_scope', msg, payload);
        }
        
        function showMessage(type, message) {
            const toast = document.getElementById('message-toast');
            const icon = document.getElementById('message-icon');
            const text = document.getElementById('message-text');
            
            icon.className = 'w-12 h-12 rounded-full flex items-center justify-center ' + 
                (type === 'success' ? 'bg-green-900/30 text-green-400 border border-green-700/50' : 'bg-red-900/30 text-red-400 border border-red-700/50');
            icon.innerHTML = type === 'success' 
                ? '<i class="fas fa-check-circle text-2xl"></i>'
                : '<i class="fas fa-exclamation-circle text-2xl"></i>';
            text.textContent = message;
            text.className = type === 'success' ? 'font-bold text-green-300' : 'font-bold text-red-300';
            
            toast.classList.remove('hidden');
            
            setTimeout(() => closeMessage(), 5000);
        }

        function closeMessage() {
            document.getElementById('message-toast').classList.add('hidden');
        }

        // Load and display schedule
        function loadSchedule() {
            if (!currentDeptId) return;
            
            const params = new URLSearchParams({
                dept_id: currentDeptId,
                start_date: currentWeekStart,
                end_date: currentWeekEnd,
                ...currentFilters
            });
            
            fetch(`get_dept_schedule_data.php?${params}`)
                .then(r => r.json())
                .then(exams => {
                    renderSchedule(exams);
                });
        }

        function renderSchedule(exams) {
            // Initialize specialty colors if not done yet
            if (Object.keys(specialtyColors).length === 0 && exams.length > 0) {
                initializeSpecialtyColors(exams);
            }
            
            const calendarView = document.getElementById('calendar-view');
            if (!calendarView) return;
            
            calendarView.innerHTML = '';
            
            // Create timetable grid
            const days = ['Samedi', 'Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi'];
            const slots = [
                {time: '08:00-09:30', label: '08:00 - 09:30'},
                {time: '09:40-11:10', label: '09:40 - 11:10'},
                {time: '11:20-12:50', label: '11:20 - 12:50'},
                {time: '13:00-14:30', label: '13:00 - 14:30'},
                {time: '14:40-16:10', label: '14:40 - 16:10'}
            ];
            
            let html = `<div class="timetable-grid">`;
            
            // Header row
            html += `<div class="timetable-header">&nbsp;</div>`;
            const startDate = new Date(currentWeekStart);
            
            days.forEach(day => {
                const dateLabel = startDate.toLocaleDateString('fr-FR', {day: '2-digit', month: 'short'});
                html += `
                    <div class="timetable-header">
                        <div class="font-bold">${day}</div>
                        <div class="text-sm opacity-90">${dateLabel}</div>
                    </div>
                `;
                startDate.setDate(startDate.getDate() + 1);
            });
            
            // Reset start date
            startDate.setTime(new Date(currentWeekStart).getTime());
            
            // Time slots
            slots.forEach(slot => {
                html += `<div class="timetable-time">${slot.label}</div>`;
                
                const cellDate = new Date(currentWeekStart);
                for (let d = 0; d < 7; d++) {
                    const dateStr = cellDate.toISOString().split('T')[0];
                    const timeKey = slot.time.split('-')[0].trim();
                    
                    // Find exams for this slot
                    const slotExams = exams.filter(exam => 
                        exam.date === dateStr && exam.time_slot === timeKey
                    );
                    
                    if (slotExams.length > 0) {
                        let examHtml = '';
                        slotExams.forEach(exam => {
                            const colors = getSpecialtyColor(exam.specialite_id);
                            const moduleName = exam.module_nom.length > 15 ? exam.module_nom.substring(0, 15) + '...' : exam.module_nom;
                            examHtml += `
                                <div class="exam-item mb-1 cursor-pointer" style="background: ${colors.bg}; color: ${colors.text}" onclick="showExamDetail(${JSON.stringify(exam).replace(/"/g, '&quot;')})">
                                    <div class="font-bold text-xs">${moduleName}</div>
                                    <div class="text-xs opacity-90">${exam.specialite_nom.substring(0, 12)}</div>
                                </div>
                            `;
                        });
                        
                        html += `<div class="timetable-cell">${examHtml}</div>`;
                    } else {
                        html += `<div class="timetable-cell text-center">
                            <span class="text-gray-500 text-sm">Libre</span>
                        </div>`;
                    }
                    
                    cellDate.setDate(cellDate.getDate() + 1);
                }
            });
            
            html += `</div>`;
            calendarView.innerHTML = html;
        }

        function updateFilters() {
            currentFilters.formation_id = document.getElementById('filter-formation')?.value || '';
            currentFilters.niveau_id = document.getElementById('filter-niveau')?.value || '';
            currentFilters.specialite_id = document.getElementById('filter-specialite')?.value || '';
            
            if (currentDeptId) {
                if (currentView === 'tree') {
                    loadTreeView();
                } else {
                    loadSchedule();
                }
            }
        }

        function updateNiveauOptions() {
            const formationId = document.getElementById('filter-formation')?.value;
            const niveauSelect = document.getElementById('filter-niveau');
            if (!niveauSelect) return;
            
            if (!formationId) {
                niveauSelect.innerHTML = '<option value="">Tous</option>';
                // Also clear specialite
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
                    // Clear specialite when niveau changes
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
            const calendarView = document.getElementById('calendar-view');
            
            if (currentView === 'tree') {
                if (treeView) {
                    treeView.classList.remove('hidden');
                }
                if (calendarView) {
                    calendarView.classList.add('hidden');
                }
                if (currentDeptId) {
                    loadTreeView();
                }
            } else {
                if (treeView) {
                    treeView.classList.add('hidden');
                }
                if (calendarView) {
                    calendarView.classList.remove('hidden');
                }
                if (currentDeptId) {
                    loadSchedule();
                }
            }
        }

        // Load tree view
        function loadTreeView() {
            if (!currentDeptId) return;
            
            const container = document.getElementById('tree-container');
            if (container) {
                container.innerHTML = '<div class="text-center py-8 text-gray-500"><div class="loading-spinner mx-auto mb-2"></div><p>Chargement...</p></div>';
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
                    // Initialize colors
                    if (Object.keys(specialtyColors).length === 0 && exams.length > 0) {
                        initializeSpecialtyColors(exams);
                    }
                    renderTreeView(exams);
                })
                .catch(err => {
                    console.error('Error loading tree view:', err);
                    if (container) {
                        container.innerHTML = '<p class="text-center py-8 text-red-400">Erreur lors du chargement</p>';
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
            
            // Organize exams by formation -> niveau -> specialite -> semestre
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
                    <div class="border border-gray-700 rounded-xl overflow-hidden mb-4">
                        <div class="bg-gradient-to-r from-primary-700 to-primary-800 p-4 font-bold text-lg cursor-pointer flex items-center justify-between" onclick="toggleNode('form-${formId}')">
                            <div class="flex items-center gap-3">
                                <i class="fas fa-chevron-right" id="form-${formId}-icon" class="transform transition-transform"></i>
                                <span>${form.nom}</span>
                            </div>
                            <span class="text-sm font-bold bg-white/20 px-3 py-1 rounded-full">${totalExams} examen(s)</span>
                        </div>
                        <div id="form-${formId}" class="hidden">
                            ${Object.keys(form.niveaux).map(nivId => {
                                const niv = form.niveaux[nivId];
                                const nivExams = Object.values(niv.specialites).reduce((sum, spec) => sum + spec.exams.length, 0);
                                return `
                                    <div class="bg-blue-900/20 border-b border-blue-800/30">
                                        <div class="p-4 font-bold text-blue-300 cursor-pointer flex items-center justify-between" onclick="toggleNode('niv-${nivId}')">
                                            <div class="flex items-center gap-3 pl-8">
                                                <i class="fas fa-chevron-right" id="niv-${nivId}-icon" class="transform transition-transform"></i>
                                                <span>${niv.nom}</span>
                                            </div>
                                            <span class="text-xs font-bold bg-blue-700/30 text-blue-300 px-2 py-1 rounded-full">${nivExams} examen(s)</span>
                                        </div>
                                        <div id="niv-${nivId}" class="hidden">
                                            ${Object.keys(niv.specialites).map(specId => {
                                                const spec = niv.specialites[specId];
                                                const totalExams = spec.exams.length;
                                                return `
                                                    <div class="bg-purple-900/20 border-b border-purple-800/30">
                                                        <div class="p-4 font-semibold text-purple-300 cursor-pointer flex items-center justify-between" onclick="toggleNode('spec-${specId}')">
                                                            <div class="flex items-center gap-3 pl-16">
                                                                <i class="fas fa-chevron-right" id="spec-${specId}-icon" class="transform transition-transform"></i>
                                                                <span>${spec.nom}</span>
                                                            </div>
                                                            <span class="text-xs font-bold bg-purple-700/30 text-purple-300 px-2 py-1 rounded-full">${totalExams} examen(s)</span>
                                                        </div>
                                                        <div id="spec-${specId}" class="hidden">
                                                            <div class="p-4 pl-24 space-y-3">
                                                                ${spec.exams.map(exam => {
                                                                    const date = new Date(exam.datetime);
                                                                    const dateStr = date.toLocaleDateString('fr-FR', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
                                                                    const timeStr = exam.time_slot;
                                                                    const groups = exam.groups.map(g => g.nom).join(', ');
                                                                    const batiments = exam.groups.map(g => g.batiment_nom).join(', ');
                                                                    const profs = exam.professeurs.map(p => p.nom_complet || `${p.nom} ${p.prenom}`).join(', ') || 'Non assigné';
                                                                    return `
                                                                        <div class="bg-gray-800 border border-gray-700 rounded-lg p-4 hover:shadow-md transition-all">
                                                                            <div class="flex items-start justify-between mb-3">
                                                                                <div class="flex-1">
                                                                                    <h5 class="font-bold text-white text-lg mb-1">${exam.module_nom}</h5>
                                                                                    <p class="text-sm text-gray-400 mb-1"><i class="fas fa-calendar mr-1"></i> ${dateStr}</p>
                                                                                    <p class="text-sm text-gray-400"><i class="fas fa-clock mr-1"></i> ${timeStr}</p>
                                                                                </div>
                                                                                <span class="bg-green-900/30 text-green-300 px-3 py-1 rounded-full text-xs font-bold ml-4 border border-green-700/50">${exam.duree_minutes || 90} min</span>
                                                                            </div>
                                                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
                                                                                <div>
                                                                                    <p class="font-bold text-gray-300 mb-1"><i class="fas fa-users mr-1"></i> Groupes:</p>
                                                                                    <p class="text-gray-400">${groups}</p>
                                                                                </div>
                                                                                <div>
                                                                                    <p class="font-bold text-gray-300 mb-1"><i class="fas fa-building mr-1"></i> Bâtiments:</p>
                                                                                    <p class="text-gray-400">${batiments}</p>
                                                                                </div>
                                                                                <div class="md:col-span-2">
                                                                                    <p class="font-bold text-gray-300 mb-1"><i class="fas fa-user-check mr-1"></i> Professeurs:</p>
                                                                                    <p class="text-gray-400">${profs}</p>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                    `;
                                                                }).join('')}
                                                            </div>
                                                        </div>
                                                    </div>
                                                `;
                                            }).join('')}
                                        </div>
                                    </div>
                                `;
                            }).join('')}
                        </div>
                    </div>
                `;
            });
            
            container.innerHTML = html || '<p class="text-gray-500 text-center py-8">Aucun examen planifié</p>';
        }

        function toggleNode(nodeId) {
            const node = document.getElementById(nodeId);
            const icon = document.getElementById(nodeId + '-icon');
            if (node) {
                node.classList.toggle('hidden');
                if (icon) {
                    icon.classList.toggle('rotate-90');
                }
            }
        }

        async function exportToPDF() {
            if (!window.jspdf || !window.html2canvas) {
                alert('Bibliothèques PDF non chargées. Veuillez recharger la page.');
                return;
            }
            
            // Get the calendar view (timetable grid)
            const calendarView = document.getElementById('calendar-view');
            if (!calendarView) {
                alert('Erreur: élément non trouvé.');
                return;
            }

            // Check if hidden and temporarily show it
            const wasHidden = calendarView.classList.contains('hidden');
            if (wasHidden) {
                calendarView.classList.remove('hidden');
            }

            // Show loading message
            const loadingDiv = document.createElement('div');
            loadingDiv.className = 'fixed inset-0 bg-black/70 backdrop-blur-sm flex items-center justify-center z-[99999]';
            loadingDiv.innerHTML = `
                <div class="bg-gray-800 rounded-lg shadow-2xl p-8 max-w-md w-full mx-4 border border-gray-700">
                    <div class="text-center">
                        <div class="loading-spinner mx-auto mb-4"></div>
                        <h3 class="text-xl font-bold text-white mb-2">Génération du PDF...</h3>
                        <p class="text-sm text-gray-400">Capture en cours...</p>
                    </div>
                </div>
            `;
            document.body.appendChild(loadingDiv);

            try {
                // Get department name
                const pageTitle = document.querySelector('h1')?.textContent || '';
                let deptName = 'Département';
                if (pageTitle.includes(':')) {
                    deptName = pageTitle.split(':')[1]?.trim() || 'Département';
                }

                const { jsPDF } = window.jspdf;
                
                // Wait for rendering
                await new Promise(resolve => setTimeout(resolve, 300));
                
                // Capture the calendar view
                const canvas = await html2canvas(calendarView, {
                    scale: 2,
                    useCORS: true,
                    logging: false,
                    backgroundColor: '#0f172a',
                    allowTaint: true,
                    foreignObjectRendering: false
                });
                
                // Hide again if it was hidden
                if (wasHidden) {
                    calendarView.classList.add('hidden');
                }
                
                // Calculate dimensions for landscape A4
                const imgWidth = canvas.width;
                const imgHeight = canvas.height;
                const pdfWidth = 297;
                const pdfHeight = (imgHeight * pdfWidth) / imgWidth;
                
                const imgData = canvas.toDataURL('image/png');
                
                // Create PDF
                const doc = new jsPDF('l', 'mm', 'a4');
                
                if (pdfHeight <= 210) {
                    // Fits on one page
                    doc.addImage(imgData, 'PNG', 0, 0, pdfWidth, pdfHeight);
                } else {
                    // Multiple pages needed
                    const pageHeight = 210;
                    let heightLeft = pdfHeight;
                    let position = 0;
                    
                    // First page
                    doc.addImage(imgData, 'PNG', 0, 0, pdfWidth, pdfHeight);
                    heightLeft -= pageHeight;
                    
                    // Additional pages
                    while (heightLeft > 0) {
                        position = heightLeft - pdfHeight;
                        doc.addPage();
                        doc.addImage(imgData, 'PNG', 0, position, pdfWidth, pdfHeight);
                        heightLeft -= pageHeight;
                    }
                }

                // Save
                const filename = `planning_${deptName.replace(/[^a-zA-Z0-9]/g, '_')}_${new Date().getTime()}.pdf`;
                doc.save(filename);
                
                // Remove loading
                document.body.removeChild(loadingDiv);
                
            } catch (err) {
                console.error('Error generating PDF:', err);
                document.body.removeChild(loadingDiv);
                if (wasHidden) calendarView.classList.add('hidden');
                alert('Erreur lors de la génération du PDF: ' + err.message);
            }
        }

        // Week navigation functions
        function changeWeek(offset) {
            const current = new Date(currentWeekStart);
            current.setDate(current.getDate() + (offset * 7));
            const newWeekStart = current.toISOString().split('T')[0];
            
            currentWeekStart = newWeekStart;
            if (currentView === 'tree') {
                loadTreeView();
            } else {
                loadSchedule();
            }
        }

        function refreshSchedule() {
            const container = document.getElementById('tree-container');
            if (container) {
                container.innerHTML = `
                    <div class="text-center py-12">
                        <div class="loading-spinner mx-auto mb-4"></div>
                        <p class="text-gray-400">Actualisation du planning...</p>
                    </div>
                `;
            }
            if (currentView === 'tree') {
                loadTreeView();
            } else {
                loadSchedule();
            }
        }
    </script>
</body>
</html>