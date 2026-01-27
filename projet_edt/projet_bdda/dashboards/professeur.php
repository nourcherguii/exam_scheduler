<?php
session_start();
require_once '../classes/Database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'professeur') {
    header("Location: ../login-professeur.php");
    exit();
}

$db = Database::getInstance()->getConnection();
$stmt = $db->prepare("SELECT * FROM professeurs WHERE account_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$profile) {
    die("Profil introuvable.");
}

$shortcut = strtoupper(substr($profile['prenom'], 0, 1) . substr($profile['nom'], 0, 1));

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
    <title>Portail Enseignant - FS UMBB</title>
    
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
        
        /* Timetable */
        .timetable-grid {
            display: grid;
            grid-template-columns: 100px repeat(7, 1fr);
            gap: 1px;
            background: #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
        }
        
        .dark .timetable-grid {
            background: #334155;
        }
        
        .timetable-cell {
            padding: 16px;
            background: white;
            min-height: 100px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        .dark .timetable-cell {
            background: #1e293b;
        }
        
        .timetable-header {
            background: var(--color-primary);
            color: white;
            font-weight: 600;
            text-align: center;
            padding: 16px;
        }
        
        .timetable-time {
            background: #f1f5f9;
            font-weight: 600;
            color: #475569;
            text-align: center;
        }
        
        .dark .timetable-time {
            background: #334155;
            color: #cbd5e1;
        }
        
        .surveillance-slot {
            background: linear-gradient(135deg, var(--color-accent) 0%, #0d9488 100%);
            color: white;
            border-radius: 8px;
            padding: 12px;
            box-shadow: 0 4px 8px rgba(16, 185, 129, 0.2);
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
                        <i class="fas fa-chalkboard-teacher text-white text-xl"></i>
                    </div>
                    <div>
                        <h1 class="text-xl font-bold bg-gradient-to-r from-primary-600 to-secondary-500 bg-clip-text text-transparent">
                            FS UMBB
                        </h1>
                        <p class="text-xs text-gray-600 dark:text-gray-400 font-medium">Portail Enseignant</p>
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
                                <p class="font-semibold text-sm"><?php echo htmlspecialchars($profile['prenom'] . ' ' . $profile['nom']); ?></p>
                                <p class="text-xs text-gray-600 dark:text-gray-400"><?php echo htmlspecialchars($profile['grade'] ?? 'Enseignant'); ?></p>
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
                                        <p class="font-bold"><?php echo htmlspecialchars($profile['prenom'] . ' ' . $profile['nom']); ?></p>
                                        <p class="text-sm text-gray-600 dark:text-gray-400"><?php echo htmlspecialchars($profile['grade'] ?? 'Enseignant'); ?></p>
                                    </div>
                                </div>
                            </div>
                            <div class="p-2">
                                <a href="#" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                                    <i class="fas fa-user-circle text-primary-500"></i>
                                    <span>Mon Profil</span>
                                </a>
                                <a href="#" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                                    <i class="fas fa-cog text-gray-500"></i>
                                    <span>Paramètres</span>
                                </a>
                                <a href="#" onclick="downloadConvocation()" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-blue-50 dark:hover:bg-blue-900/20 text-blue-600 dark:text-blue-400 transition-colors">
                                    <i class="fas fa-download"></i>
                                    <span>Télécharger Convocation</span>
                                </a>
                                <a href="../logout.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-red-50 dark:hover:bg-red-900/20 text-red-600 dark:text-red-400 transition-colors">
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
                    <h1 class="text-3xl font-bold mb-2"><?php echo $greeting; ?>, <span class="bg-gradient-to-r from-primary-600 to-secondary-500 bg-clip-text text-transparent"><?php echo htmlspecialchars($profile['prenom']); ?>!</span></h1>
                    <p class="text-gray-600 dark:text-gray-400">Voici votre espace de gestion des surveillances d'examens</p>
                </div>
                <div class="text-right">
                    <div class="inline-flex items-center px-4 py-2 rounded-full bg-gradient-to-r from-primary-50 to-secondary-50 dark:from-gray-800 dark:to-gray-800 border border-primary-200 dark:border-gray-700">
                        <span class="text-sm font-semibold text-primary-700 dark:text-primary-300"><?php echo date('l d F Y'); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            <!-- Total Surveillances Card -->
            <div class="modern-card group">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                        <i class="fas fa-eye text-white text-xl"></i>
                    </div>
                    <span class="status-badge status-active">
                        <i class="fas fa-circle"></i> Actif
                    </span>
                </div>
                <h3 class="text-2xl font-bold mb-2" id="total-surveillances">--</h3>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Surveillances programmées</p>
                <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                    <div class="flex items-center text-sm">
                        <i class="fas fa-calendar-check text-primary-500 mr-2"></i>
                        <span class="text-gray-600 dark:text-gray-400" id="session-info">Session: <?php echo date('Y'); ?></span>
                    </div>
                </div>
            </div>

            <!-- Date Range Card -->
            <div class="modern-card group">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-accent to-emerald-500 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                        <i class="fas fa-calendar-range text-white text-xl"></i>
                    </div>
                    <span class="status-badge status-pending">
                        <i class="fas fa-circle"></i> Période
                    </span>
                </div>
                <h3 class="text-lg font-bold mb-2" id="date-range">--</h3>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Période des examens</p>
                <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                    <div class="flex items-center text-sm">
                        <i class="fas fa-clock text-accent mr-2"></i>
                        <span class="text-gray-600 dark:text-gray-400" id="exam-period">--</span>
                    </div>
                </div>
            </div>

            <!-- Grade Info Card -->
            <div class="modern-card group">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-secondary-500 to-purple-600 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                        <i class="fas fa-award text-white text-xl"></i>
                    </div>
                    <span class="status-badge status-completed">
                        <i class="fas fa-circle"></i> Grade
                    </span>
                </div>
                <h3 class="text-xl font-bold mb-2"><?php echo htmlspecialchars($profile['grade'] ?? 'Non spécifié'); ?></h3>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Statut enseignant</p>
                <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                    <div class="flex items-center text-sm">
                        <i class="fas fa-user-tie text-secondary-500 mr-2"></i>
                        <span class="text-gray-600 dark:text-gray-400">Département</span>
                    </div>
                </div>
            </div>

            <!-- Next Surveillance Card -->
            <div class="modern-card group">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-warning to-amber-500 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                        <i class="fas fa-binoculars text-white text-xl"></i>
                    </div>
                    <span class="status-badge status-pending">
                        <i class="fas fa-circle"></i> Prochaine
                    </span>
                </div>
                <h3 class="text-lg font-bold mb-2" id="next-surveillance">--</h3>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Prochaine surveillance</p>
                <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                    <div class="flex items-center text-sm">
                        <i class="fas fa-hourglass-half text-warning mr-2"></i>
                        <span class="text-gray-600 dark:text-gray-400" id="next-surveillance-date">--</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Timetable Section -->
        <div class="modern-card">
            <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
                <div>
                    <h2 class="text-2xl font-bold mb-2 flex items-center">
                        <i class="fas fa-calendar-alt text-primary-500 mr-3"></i>
                        Mon Planning de Surveillance
                    </h2>
                    <p class="text-gray-600 dark:text-gray-400" id="info-text">Chargement des informations...</p>
                </div>
                
                <div class="flex items-center space-x-3 mt-4 md:mt-0">
                    <div id="week-nav" style="display: none;" class="flex items-center bg-gray-100 dark:bg-gray-800 rounded-xl p-1">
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
                    
                    <button onclick="downloadConvocation()" class="btn-modern btn-modern-secondary !p-3">
                        <i class="fas fa-download"></i>
                    </button>
                </div>
            </div>

            <!-- Timetable Container -->
            <div id="schedule-container">
                <div class="text-center py-12">
                    <div class="loading-spinner mx-auto mb-4"></div>
                    <p class="text-gray-600 dark:text-gray-400">Chargement de votre planning de surveillance...</p>
                </div>
            </div>
            
            <!-- Legend -->
            <div class="mt-6 pt-6 border-t border-gray-100 dark:border-gray-700">
                <div class="flex flex-wrap items-center gap-4">
                    <div class="flex items-center">
                        <div class="w-3 h-3 rounded-full bg-accent mr-2"></div>
                        <span class="text-sm text-gray-600 dark:text-gray-400">Surveillance</span>
                    </div>
                    <div class="flex items-center">
                        <div class="w-3 h-3 rounded-full bg-gray-300 dark:bg-gray-600 mr-2"></div>
                        <span class="text-sm text-gray-600 dark:text-gray-400">Disponible</span>
                    </div>
                    <div class="flex items-center">
                        <div class="w-3 h-3 rounded-full bg-warning mr-2"></div>
                        <span class="text-sm text-gray-600 dark:text-gray-400">Surveillance multiple</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="mt-8 grid grid-cols-2 md:grid-cols-4 gap-4">
            <button class="btn-modern btn-modern-outline" onclick="downloadConvocation()">
                <i class="fas fa-file-pdf"></i>
                <span>Convocation PDF</span>
            </button>
            <button class="btn-modern btn-modern-outline">
                <i class="fas fa-print"></i>
                <span>Imprimer Planning</span>
            </button>
            <button class="btn-modern btn-modern-outline">
                <i class="fas fa-question-circle"></i>
                <span>Aide & Support</span>
            </button>
            <button onclick="location.reload()" class="btn-modern btn-modern-primary">
                <i class="fas fa-redo"></i>
                <span>Actualiser</span>
            </button>
        </div>
    </div>

    <!-- Footer -->
    <footer class="mt-12 py-6 border-t border-gray-200 dark:border-gray-800">
        <div class="container mx-auto px-4">
            <div class="flex flex-col md:flex-row justify-between items-center">
                <div class="mb-4 md:mb-0">
                    <div class="flex items-center space-x-2">
                        <div class="w-8 h-8 rounded-lg bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center">
                            <i class="fas fa-chalkboard-teacher text-white text-sm"></i>
                        </div>
                        <span class="font-bold">Portail Enseignant - FS UMBB</span>
                    </div>
                    <p class="text-sm text-gray-600 dark:text-gray-400 mt-2">© <?php echo date('Y'); ?> - Tous droits réservés</p>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="#" class="text-sm text-gray-600 dark:text-gray-400 hover:text-primary-600 dark:hover:text-primary-400 transition-colors">
                        <i class="fas fa-envelope mr-1"></i> Contact
                    </a>
                    <a href="#" class="text-sm text-gray-600 dark:text-gray-400 hover:text-primary-600 dark:hover:text-primary-400 transition-colors">
                        <i class="fas fa-shield-alt mr-1"></i> Confidentialité
                    </a>
                    <a href="#" class="text-sm text-gray-600 dark:text-gray-400 hover:text-primary-600 dark:hover:text-primary-400 transition-colors">
                        <i class="fas fa-info-circle mr-1"></i> À propos
                    </a>
                </div>
            </div>
        </div>
    </footer>

    <!-- JavaScript -->
    <script>
        // Surveillance Schedule Variables
        let allSurveillances = [];
        let currentWeekStart = null;
        let dateRange = null;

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
            
            // Load schedule
            loadSchedule();
        });

        // Load professor schedule
        async function loadSchedule() {
            try {
                console.log('Chargement du planning de surveillance...');
                const response = await fetch('get_professor_schedule.php');
                
                if (!response.ok) {
                    console.error('Erreur serveur:', response.status);
                    showEmptyState('Erreur de connexion au serveur');
                    return;
                }
                
                let data;
                try {
                    const text = await response.text();
                    console.log('Réponse brute:', text.substring(0, 200));
                    data = JSON.parse(text);
                } catch (parseError) {
                    console.error('Erreur JSON:', parseError);
                    showEmptyState('Erreur de format de données');
                    return;
                }
                
                console.log('Données reçues:', data);
                
                if (!data.success) {
                    console.log('API échec:', data.message);
                    showEmptyState(data.message || 'Aucune surveillance programmée');
                    return;
                }
                
                allSurveillances = data.surveillances || [];
                dateRange = data.dateRange;
                
                console.log('Surveillances chargées:', allSurveillances.length);
                
                if (data.dateRange) {
                    const start = new Date(dateRange.start);
                    const end = new Date(dateRange.end);
                    document.getElementById('date-range').textContent = 
                        start.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' }) + 
                        ' - ' + 
                        end.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });
                    
                    document.getElementById('exam-period').textContent = 
                        'Du ' + start.toLocaleDateString('fr-FR') + ' au ' + end.toLocaleDateString('fr-FR');
                }
                
                if (allSurveillances.length === 0) {
                    showEmptyState('Aucune surveillance programmée pour le moment');
                    return;
                }
                
                // Sort surveillances by date
                allSurveillances.sort((a, b) => new Date(a.date) - new Date(b.date));
                
                const firstSurvDate = new Date(allSurveillances[0].date);
                currentWeekStart = getWeekStart(firstSurvDate);
                
                document.getElementById('week-nav').style.display = 'flex';
                document.getElementById('info-text').textContent = allSurveillances.length + ' surveillance(s) programmée(s)';
                
                renderSchedule();
                updateKPIs();
                
            } catch (error) {
                console.error('Erreur:', error);
                showEmptyState('Erreur: ' + error.message);
            }
        }

        function getWeekStart(date) {
            const d = new Date(date);
            const day = d.getDay();
            const daysToGoBack = day === 6 ? 0 : (day + 1);
            d.setDate(d.getDate() - daysToGoBack);
            d.setHours(0, 0, 0, 0);
            console.log('Début de semaine:', d.toISOString().split('T')[0]);
            return d.toISOString().split('T')[0];
        }

        function changeWeek(offset) {
            const current = new Date(currentWeekStart);
            current.setDate(current.getDate() + (offset * 7));
            const newWeekStart = current.toISOString().split('T')[0];
            
            if (dateRange && newWeekStart >= dateRange.start && newWeekStart <= dateRange.end) {
                currentWeekStart = newWeekStart;
                renderSchedule();
            }
        }

        function refreshSchedule() {
            const container = document.getElementById('schedule-container');
            container.innerHTML = `
                <div class="text-center py-12">
                    <div class="loading-spinner mx-auto mb-4"></div>
                    <p class="text-gray-600 dark:text-gray-400">Actualisation du planning...</p>
                </div>
            `;
            loadSchedule();
        }

        function downloadConvocation() {
            // This would typically generate a PDF convocation
            alert('Fonctionnalité de téléchargement de convocation en cours de développement.');
            // In a real application, you would call an API endpoint that generates a PDF
            // window.open('generate_convocation.php', '_blank');
        }

        function renderSchedule() {
            const container = document.getElementById('schedule-container');
            const weekDate = new Date(currentWeekStart);
            const weekEnd = new Date(weekDate);
            weekEnd.setDate(weekDate.getDate() + 6);
            
            document.getElementById('current-week-label').textContent = 
                `${weekDate.toLocaleDateString('fr-FR', {day: '2-digit', month: 'short'})} - ${weekEnd.toLocaleDateString('fr-FR', {day: '2-digit', month: 'short', year: 'numeric'})}`;
            
            const days = ['Samedi', 'Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi'];
            const slots = [
                {time: '08:00-09:30', label: '08:00 - 09:30'},
                {time: '09:40-11:10', label: '09:40 - 11:10'},
                {time: '11:20-12:50', label: '11:20 - 12:50'},
                {time: '13:00-14:30', label: '13:00 - 14:30'},
                {time: '14:40-16:10', label: '14:40 - 16:10'}
            ];
            
            const schedule = {};
            const currentDate = new Date(currentWeekStart);
            
            for (let d = 0; d < 7; d++) {
                const dateStr = currentDate.toISOString().split('T')[0];
                schedule[dateStr] = {};
                slots.forEach(slot => {
                    schedule[dateStr][slot.time.split('-')[0].trim()] = [];
                });
                currentDate.setDate(currentDate.getDate() + 1);
            }
            
            // Get today's date for highlighting
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            const todayStr = today.toISOString().split('T')[0];
            
            allSurveillances.forEach(surveillance => {
                const date = surveillance.date;
                const time = surveillance.time_slot;
                if (schedule[date] && schedule[date].hasOwnProperty(time)) {
                    schedule[date][time].push(surveillance);
                }
            });
            
            let html = `<div class="timetable-grid">`;
            
            // Header row
            html += `<div class="timetable-header">&nbsp;</div>`;
            const headerDate = new Date(currentWeekStart);
            days.forEach(day => {
                const dateLabel = headerDate.toLocaleDateString('fr-FR', {day: '2-digit', month: 'short'});
                const isToday = headerDate.toISOString().split('T')[0] === todayStr;
                html += `
                    <div class="timetable-header ${isToday ? '!bg-warning' : ''}">
                        <div class="font-bold">${day}</div>
                        <div class="text-sm opacity-90">${dateLabel}</div>
                    </div>
                `;
                headerDate.setDate(headerDate.getDate() + 1);
            });
            
            // Time slots
            slots.forEach(slot => {
                html += `<div class="timetable-time">${slot.label}</div>`;
                
                const cellDate = new Date(currentWeekStart);
                for (let d = 0; d < 7; d++) {
                    const dateStr = cellDate.toISOString().split('T')[0];
                    const timeKey = slot.time.split('-')[0].trim();
                    const surveillances = schedule[dateStr][timeKey];
                    
                    if (surveillances.length > 0) {
                        const isMultiple = surveillances.length > 1;
                        html += `
                            <div class="timetable-cell ${isMultiple ? 'surveillance-slot !bg-gradient-to-br from-warning to-amber-500' : 'surveillance-slot'}">
                                ${surveillances.map((surv, index) => `
                                    <div class="${index > 0 ? 'mt-3 pt-3 border-t border-white/30' : ''}">
                                        <div class="font-bold mb-1 text-sm">${surv.module_nom}</div>
                                        <div class="text-xs opacity-90 mb-1">
                                            <i class="fas fa-map-marker-alt mr-1"></i>
                                            ${surv.batiment_nom || 'Salle à définir'}
                                        </div>
                                        <div class="text-xs opacity-90">
                                            <i class="fas fa-users mr-1"></i>
                                            ${surv.groupe_nom || 'Groupe'}
                                        </div>
                                    </div>
                                `).join('')}
                            </div>
                        `;
                    } else {
                        html += `<div class="timetable-cell text-center">
                            <span class="text-gray-400 dark:text-gray-500 text-sm">Disponible</span>
                        </div>`;
                    }
                    
                    cellDate.setDate(cellDate.getDate() + 1);
                }
            });
            
            html += `</div>`;
            container.innerHTML = html;
        }

        function updateKPIs() {
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            const todayStr = today.toISOString().split('T')[0];
            
            const upcomingSurveillances = allSurveillances.filter(s => s.date >= todayStr);
            
            let nextSurveillanceText = 'Aucune';
            let nextSurveillanceDateText = '--';
            
            if (upcomingSurveillances.length > 0) {
                const nextSurv = upcomingSurveillances[0];
                const date = new Date(nextSurv.date);
                nextSurveillanceText = nextSurv.module_nom;
                nextSurveillanceDateText = date.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' });
            }
            
            console.log('KPIs - Total:', allSurveillances.length, 'Next:', nextSurveillanceText);
            
            document.getElementById('total-surveillances').textContent = allSurveillances.length;
            document.getElementById('next-surveillance').textContent = nextSurveillanceText;
            document.getElementById('next-surveillance-date').textContent = nextSurveillanceDateText;
        }

        function showEmptyState(message = 'Aucune surveillance programmée pour le moment') {
            document.getElementById('schedule-container').innerHTML = `
                <div class="text-center py-12">
                    <div class="w-16 h-16 rounded-full bg-gradient-to-br from-gray-200 to-gray-300 dark:from-gray-700 dark:to-gray-800 flex items-center justify-center mx-auto mb-4">
                        <i class="fas fa-calendar-times text-gray-500 dark:text-gray-400 text-2xl"></i>
                    </div>
                    <h4 class="text-lg font-semibold mb-2">${message}</h4>
                    <p class="text-gray-600 dark:text-gray-400 max-w-md mx-auto">
                        Votre planning de surveillance apparaîtra ici une fois les examens programmés par le département.
                    </p>
                    <button onclick="refreshSchedule()" class="btn-modern btn-modern-primary mt-6">
                        <i class="fas fa-sync-alt mr-2"></i>
                        Actualiser
                    </button>
                </div>
            `;
        }

        function showScheduleView() {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    </script>
</body>
</html>