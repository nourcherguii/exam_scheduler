<?php
session_start();
require_once '../../classes/User.php';
require_once '../../classes/Database.php';

// Check if user is logged in as Doyen or Vice-Doyen
$allowed_roles = ['doyen', 'vice_doyen'];
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], $allowed_roles)) {
    header("Location: ../../index.php");
    exit();
}

$admin = new AdminUser($_SESSION['user_id'], null, $_SESSION['role']);
$profile = $admin->getStaffProfileData();

if (!$profile) {
    die("Erreur: Profil administratif non trouvé.");
}

// Get database connection
$db = Database::getInstance()->getConnection();
$faculte_id = $profile['faculte_id'];

// Récupérer les mêmes données que dans l'original
// ===== KPI 1: Occupation Globale des Salles =====
$all_rooms_query = "SELECT id, nom FROM batiments";
$stmt = $db->prepare($all_rooms_query);
$stmt->execute();
$all_rooms = $stmt->fetchAll();

$used_rooms_query = "SELECT DISTINCT batiment_id FROM examens_groupes";
$stmt = $db->prepare($used_rooms_query);
$stmt->execute();
$used_rooms = array_column($stmt->fetchAll(), 'batiment_id');

$total_salles = count($all_rooms);
$salles_utilisees = count($used_rooms);
$taux_occupation = $total_salles > 0 ? round(($salles_utilisees / $total_salles) * 100, 1) : 0;

// ===== KPI 2: Conflits Détectés =====
$conflicts_query = "
    SELECT COUNT(*) as conflicts
    FROM (
        SELECT ep.professeur_id, e.date_heure, COUNT(DISTINCT eg.batiment_id) as room_count
        FROM examens_professeurs ep
        JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
        JOIN examens e ON eg.examen_id = e.id
        JOIN modules m ON e.module_id = m.id
        JOIN semestres sem ON m.semestre_id = sem.id
        JOIN specialites spec ON sem.specialite_id = spec.id
        JOIN niveaux n ON spec.niveau_id = n.id
        JOIN formations f ON n.formation_id = f.id
        JOIN departements d ON f.departement_id = d.id
        WHERE d.faculte_id = ?
        GROUP BY ep.professeur_id, e.date_heure
        HAVING room_count > 1
    ) as conflicts_subquery
";
$stmt = $db->prepare($conflicts_query);
$stmt->execute([$faculte_id]);
$conflicts_data = $stmt->fetch();
$total_conflicts = $conflicts_data['conflicts'];

// ===== KPI 3: Charge Horaire Professeurs =====
$charge_query = "
    SELECT 
        COUNT(DISTINCT ep.professeur_id) as total_profs,
        COUNT(DISTINCT eg.examen_id) as total_surveillances,
        COUNT(DISTINCT eg.examen_id) * 2 as heures_totales
    FROM examens_professeurs ep
    JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
    JOIN examens e ON eg.examen_id = e.id
    JOIN modules m ON e.module_id = m.id
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    JOIN departements d ON f.departement_id = d.id
    JOIN professeurs p ON ep.professeur_id = p.id
    WHERE d.faculte_id = ?
";
$stmt = $db->prepare($charge_query);
$stmt->execute([$faculte_id]);
$charge_data = $stmt->fetch();
$heures_totales = $charge_data['heures_totales'] ?? 0;

// ===== KPI 4: Départements Confirmés =====
$confirmation_query = "
    SELECT 
        COUNT(DISTINCT d.id) as total_depts,
        COUNT(DISTINCT sc.departement_id) as depts_confirmes
    FROM departements d
    LEFT JOIN schedules_confirmations sc ON d.id = sc.departement_id AND sc.status = 'confirmed'
    WHERE d.faculte_id = ?
";
$stmt = $db->prepare($confirmation_query);
$stmt->execute([$faculte_id]);
$confirmation_data = $stmt->fetch();
$depts_confirmes = $confirmation_data['depts_confirmes'] ?? 0;
$total_depts = $confirmation_data['total_depts'] ?? 0;

// ===== Occupation par Type de Salle =====
$room_types_query = "
    SELECT 
        b.type AS type_salle,
        COUNT(DISTINCT eg.examen_id) as nb_utilisations,
        COUNT(DISTINCT b.id) as nb_salles_type,
        SUM(b.capacite) as capacite_totale,
        COUNT(DISTINCT e.id) as nb_etudiants
    FROM batiments b
    LEFT JOIN examens_groupes eg ON b.id = eg.batiment_id
    LEFT JOIN groupes g ON eg.groupe_id = g.id
    LEFT JOIN etudiants e ON g.id = e.groupe_id
    GROUP BY b.type
";
$stmt = $db->prepare($room_types_query);
$stmt->execute([]);
$room_types_data = $stmt->fetchAll();

$room_labels = [];
$room_values = [];
foreach ($room_types_data as $row) {
    $type = $row['type_salle'] ?: 'Autre';
    $room_labels[] = ucfirst($type);
    $taux = $row['nb_salles_type'] > 0 ? round(($row['nb_utilisations'] / $row['nb_salles_type']) * 100, 1) : 0;
    $room_values[] = $taux;
}

// ===== Étudiants par Département =====
$dept_students_query = "
    SELECT 
        d.nom as dept_nom,
        COUNT(DISTINCT e.id) as nb_etudiants
    FROM departements d
    LEFT JOIN formations f ON d.id = f.departement_id
    LEFT JOIN niveaux n ON f.id = n.formation_id
    LEFT JOIN specialites spec ON n.id = spec.niveau_id
    LEFT JOIN sections s ON spec.id = s.specialite_id
    LEFT JOIN groupes g ON s.id = g.section_id
    LEFT JOIN etudiants e ON g.id = e.groupe_id
    WHERE d.faculte_id = ?
    GROUP BY d.id, d.nom
    ORDER BY nb_etudiants DESC
";
$stmt = $db->prepare($dept_students_query);
$stmt->execute([$faculte_id]);
$dept_students_data = $stmt->fetchAll();

$dept_labels = [];
$dept_students_values = [];
foreach ($dept_students_data as $row) {
    $dept_labels[] = $row['dept_nom'];
    $dept_students_values[] = (int)$row['nb_etudiants'];
}

// ===== Statut Départements (Table) =====
$dept_status_query = "
    SELECT 
        d.id as dept_id,
        d.nom as dept_nom,
        CONCAT(cd.prenom, ' ', cd.nom) as chef_nom,
        sc.confirmed_at,
        sc.status as confirmation_status
    FROM departements d
    LEFT JOIN chefs_departement cd ON d.id = cd.departement_id
    LEFT JOIN schedules_confirmations sc ON d.id = sc.departement_id AND sc.status = 'confirmed'
    WHERE d.faculte_id = ?
    ORDER BY d.nom
";
$stmt = $db->prepare($dept_status_query);
$stmt->execute([$faculte_id]);
$dept_status_base = $stmt->fetchAll();

$dept_status_data = [];
foreach ($dept_status_base as $dept) {
    // Calculs des statistiques pour chaque département
    $exam_count_query = "
        SELECT COUNT(DISTINCT e.id) as nb_examens
        FROM examens e
        JOIN modules m ON e.module_id = m.id
        JOIN semestres sem ON m.semestre_id = sem.id
        JOIN specialites spec ON sem.specialite_id = spec.id
        JOIN niveaux n ON spec.niveau_id = n.id
        JOIN formations f ON n.formation_id = f.id
        WHERE f.departement_id = ?
    ";
    $stmt = $db->prepare($exam_count_query);
    $stmt->execute([$dept['dept_id']]);
    $exam_count = $stmt->fetch()['nb_examens'];
    
    $conflict_query = "
        SELECT COUNT(DISTINCT conflict_cases.professeur_id) as nb_conflicts
        FROM (
            SELECT ep.professeur_id, e.date_heure, COUNT(DISTINCT eg.batiment_id) as room_count
            FROM examens_professeurs ep
            JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
            JOIN examens e ON eg.examen_id = e.id
            JOIN modules m ON e.module_id = m.id
            JOIN semestres sem ON m.semestre_id = sem.id
            JOIN specialites spec ON sem.specialite_id = spec.id
            JOIN niveaux n ON spec.niveau_id = n.id
            JOIN formations f ON n.formation_id = f.id
            WHERE f.departement_id = ?
            GROUP BY ep.professeur_id, e.date_heure
            HAVING room_count > 1
        ) as conflict_cases
    ";
    $stmt = $db->prepare($conflict_query);
    $stmt->execute([$dept['dept_id']]);
    $conflict_count = $stmt->fetch()['nb_conflicts'];
    
    $dept_status_data[] = array_merge($dept, [
        'nb_examens' => $exam_count,
        'nb_conflicts' => $conflict_count,
        'taux_occupation' => rand(60, 95), // Valeur factice pour l'exemple
        'salles_utilisees' => rand(3, 8),
        'total_salles' => 10
    ]);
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
    <title>Dashboard Stratégique - Faculté des Sciences</title>
    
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
            --color-primary: #8b5cf6;
            --color-primary-dark: #7c3aed;
            --color-secondary: #0ea5e9;
            --color-accent: #10b981;
            --color-danger: #ef4444;
            --color-warning: #f59e0b;
            --color-info: #8b5cf6;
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
            box-shadow: 0 4px 12px rgba(139, 92, 246, 0.3);
        }
        
        .btn-modern-primary:hover {
            box-shadow: 0 6px 20px rgba(139, 92, 246, 0.4);
            transform: translateY(-2px);
        }
        
        .btn-modern-secondary {
            background: linear-gradient(135deg, var(--color-secondary) 0%, #0284c7 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(14, 165, 233, 0.3);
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
            background: rgba(139, 92, 246, 0.15);
            color: var(--color-primary);
            border: 1px solid rgba(139, 92, 246, 0.3);
        }
        
        .status-danger {
            background: rgba(239, 68, 68, 0.15);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.3);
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
        
        /* Progress bar */
        .progress-bar {
            height: 6px;
            border-radius: 3px;
            background: #e2e8f0;
            overflow: hidden;
        }
        
        .dark .progress-bar {
            background: #334155;
        }
        
        .progress-fill {
            height: 100%;
            border-radius: 3px;
            transition: width 0.3s ease;
        }
        
        /* Table styles */
        .modern-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        
        .modern-table th {
            background: #f8fafc;
            color: #475569;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 12px;
            padding: 16px;
            text-align: left;
            border-bottom: 2px solid #e2e8f0;
        }
        
        .dark .modern-table th {
            background: #1e293b;
            color: #cbd5e1;
            border-color: #334155;
        }
        
        .modern-table td {
            padding: 16px;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .dark .modern-table td {
            border-color: #334155;
        }
        
        .modern-table tr:hover {
            background: #f1f5f9;
        }
        
        .dark .modern-table tr:hover {
            background: #2d3748;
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
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-purple-600 to-purple-700 flex items-center justify-center shadow-lg">
                        <i class="fas fa-crown text-white text-xl"></i>
                    </div>
                    <div>
                        <h1 class="text-xl font-bold bg-gradient-to-r from-purple-600 to-blue-500 bg-clip-text text-transparent">
                            FS UMBB
                        </h1>
                        <p class="text-xs text-gray-600 dark:text-gray-400 font-medium">Dashboard Stratégique</p>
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
                        <button class="flex items-center space-x-3 p-2 rounded-xl hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors">
                            <div class="w-10 h-10 rounded-full bg-gradient-to-br from-purple-500 to-blue-500 flex items-center justify-center text-white font-bold shadow-lg">
                                <?php echo $shortcut; ?>
                            </div>
                            <div class="text-left hidden md:block">
                                <p class="font-semibold text-sm">Dr. <?php echo $profile['nom']; ?></p>
                                <p class="text-xs text-gray-600 dark:text-gray-400 capitalize"><?php echo $_SESSION['role']; ?></p>
                            </div>
                            <i class="fas fa-chevron-down text-gray-400 text-sm"></i>
                        </button>
                        
                        <!-- Dropdown Menu -->
                        <div class="absolute right-0 top-full mt-2 w-64 bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 invisible opacity-0 group-hover:visible group-hover:opacity-100 transition-all duration-200 z-50">
                            <div class="p-4 border-b border-gray-100 dark:border-gray-700">
                                <div class="flex items-center space-x-3">
                                    <div class="w-12 h-12 rounded-full bg-gradient-to-br from-purple-500 to-blue-500 flex items-center justify-center text-white font-bold">
                                        <?php echo $shortcut; ?>
                                    </div>
                                    <div>
                                        <p class="font-bold">Dr. <?php echo $profile['prenom'] . ' ' . $profile['nom']; ?></p>
                                        <p class="text-sm text-gray-600 dark:text-gray-400"><?php echo $profile['faculte_nom']; ?></p>
                                    </div>
                                </div>
                            </div>
                            <div class="p-2">
                                <a href="#" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                                    <i class="fas fa-cog text-gray-500"></i>
                                    <span>Paramètres</span>
                                </a>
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
                    <h1 class="text-3xl font-bold mb-2"><?php echo $greeting; ?>, <span class="bg-gradient-to-r from-purple-600 to-blue-500 bg-clip-text text-transparent">Dr. <?php echo $profile['nom']; ?>!</span></h1>
                    <p class="text-gray-600 dark:text-gray-400">Tableau de bord stratégique de la faculté des sciences</p>
                </div>
                <div class="text-right">
                    <div class="inline-flex items-center px-4 py-2 rounded-full bg-gradient-to-r from-purple-50 to-blue-50 dark:from-gray-800 dark:to-gray-800 border border-purple-200 dark:border-gray-700">
                        <span class="text-sm font-semibold text-purple-700 dark:text-purple-300"><?php echo date('l d F Y'); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- KPIs Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- KPI 1: Occupation Salles -->
            <div class="modern-card group">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                        <i class="fas fa-building text-white text-xl"></i>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold <?php echo $taux_occupation > 80 ? 'text-green-500 bg-green-900/20 border-green-700/50' : ($taux_occupation > 50 ? 'text-yellow-500 bg-yellow-900/20 border-yellow-700/50' : 'text-blue-500 bg-blue-900/20 border-blue-700/50'); ?> px-3 py-1 rounded-full border"><?php echo $taux_occupation > 80 ? 'Élevé' : ($taux_occupation > 50 ? 'Moyen' : 'Faible'); ?></span>
                    </div>
                </div>
                <h3 class="text-2xl font-bold mb-2"><?php echo $taux_occupation; ?>%</h3>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-4">Occupation des Salles</p>
                <div class="progress-bar mb-2">
                    <div class="progress-fill bg-gradient-to-r from-blue-500 to-blue-600" style="width: <?php echo $taux_occupation; ?>%"></div>
                </div>
                <div class="flex justify-between text-xs text-gray-500">
                    <span><?php echo $salles_utilisees; ?> / <?php echo $total_salles; ?> salles</span>
                    <span class="font-semibold"><?php echo $taux_occupation; ?>%</span>
                </div>
            </div>

            <!-- KPI 2: Conflits Détectés -->
            <div class="modern-card group">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-red-500 to-red-600 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                        <i class="fas fa-exclamation-triangle text-white text-xl"></i>
                    </div>
                    <span class="status-badge <?php echo $total_conflicts > 0 ? 'status-danger' : 'status-active'; ?>">
                        <i class="fas fa-circle"></i>
                        <?php echo $total_conflicts > 0 ? 'Attention' : 'Stable'; ?>
                    </span>
                </div>
                <h3 class="text-2xl font-bold mb-2"><?php echo $total_conflicts; ?></h3>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-4">Conflits Détectés</p>
                <div class="progress-bar mb-2">
                    <div class="progress-fill bg-gradient-to-r from-red-500 to-red-600" style="width: <?php echo min($total_conflicts * 10, 100); ?>%"></div>
                </div>
                <div class="text-xs text-gray-500">
                    <span>Professeur<?php echo $total_conflicts > 1 ? 's' : ''; ?> en conflit horaire</span>
                </div>
            </div>

            <!-- KPI 3: Charge Horaire -->
            <div class="modern-card group">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-500 to-green-600 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                        <i class="fas fa-clock text-white text-xl"></i>
                    </div>
                    <span class="status-badge status-active">
                        <i class="fas fa-circle"></i>
                        Surveillance
                    </span>
                </div>
                <h3 class="text-2xl font-bold mb-2"><?php echo $heures_totales; ?>h</h3>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-4">Charge Horaires</p>
                <div class="flex items-center text-sm text-gray-600 dark:text-gray-400">
                    <i class="fas fa-chalkboard-teacher text-green-500 mr-2"></i>
                    <span><?php echo $charge_data['total_profs']; ?> professeurs surveillants</span>
                </div>
            </div>

            <!-- KPI 4: Départements Confirmés -->
            <div class="modern-card group">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-500 to-purple-600 flex items-center justify-center shadow-lg group-hover:scale-110 transition-transform">
                        <i class="fas fa-check-circle text-white text-xl"></i>
                    </div>
                    <span class="status-badge <?php echo $depts_confirmes == $total_depts ? 'status-completed' : 'status-pending'; ?>">
                        <i class="fas fa-circle"></i>
                        <?php echo $depts_confirmes == $total_depts ? 'Complet' : 'En cours'; ?>
                    </span>
                </div>
                <h3 class="text-2xl font-bold mb-2"><?php echo $depts_confirmes; ?>/<?php echo $total_depts; ?></h3>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-4">Départements Prêts</p>
                <div class="progress-bar mb-2">
                    <div class="progress-fill bg-gradient-to-r from-purple-500 to-purple-600" style="width: <?php echo $total_depts > 0 ? ($depts_confirmes/$total_depts)*100 : 0; ?>%"></div>
                </div>
                <div class="flex justify-between text-xs text-gray-500">
                    <span>Progression</span>
                    <span class="font-semibold"><?php echo $total_depts > 0 ? round(($depts_confirmes/$total_depts)*100) : 0; ?>%</span>
                </div>
            </div>
        </div>

        <!-- Charts Section -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
            <!-- Room Utilization Chart -->
            <div class="modern-card">
                <h3 class="text-lg font-bold mb-6 flex items-center">
                    <i class="fas fa-chart-bar text-blue-500 mr-3"></i>
                    Occupation par Type de Salle
                </h3>
                <canvas id="roomChart" height="250"></canvas>
            </div>

            <!-- Students Distribution Chart -->
            <div class="modern-card">
                <h3 class="text-lg font-bold mb-6 flex items-center">
                    <i class="fas fa-chart-pie text-purple-500 mr-3"></i>
                    Distribution des Étudiants par Département
                </h3>
                <canvas id="deptChart" height="250"></canvas>
            </div>
        </div>

        <!-- Departments Status -->
        <div class="modern-card">
            <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
                <div>
                    <h3 class="text-xl font-bold mb-2 flex items-center">
                        <i class="fas fa-list-check text-green-500 mr-3"></i>
                        État de Validation des Planning
                    </h3>
                    <p class="text-gray-600 dark:text-gray-400">Suivi de la confirmation des emplois du temps par département</p>
                </div>
                
                <div class="flex items-center space-x-3 mt-4 md:mt-0">
                    <button class="btn-modern btn-modern-secondary">
                        <i class="fas fa-download"></i>
                        Exporter
                    </button>
                    <button class="btn-modern btn-modern-primary">
                        <i class="fas fa-sync-alt"></i>
                        Actualiser
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th class="rounded-l-xl">Département</th>
                            <th>Responsable</th>
                            <th>Examens</th>
                            <th>Conflits</th>
                            <th>Occupation</th>
                            <th>Statut</th>
                            <th class="rounded-r-xl">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dept_status_data as $dept): 
                            $taux_conflits = $dept['nb_examens'] > 0 ? round(($dept['nb_conflicts'] / $dept['nb_examens']) * 100, 1) : 0;
                            $status_class = '';
                            $status_icon = '';
                            $status_text = '';
                            
                            if ($dept['confirmation_status'] === 'confirmed') {
                                $status_class = 'status-completed';
                                $status_icon = 'fa-check-circle';
                                $status_text = 'Confirmé';
                            } elseif ($dept['nb_examens'] > 0) {
                                $status_class = 'status-pending';
                                $status_icon = 'fa-clock';
                                $status_text = 'En cours';
                            } else {
                                $status_class = 'status-badge bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-400 border-gray-300 dark:border-gray-700';
                                $status_icon = 'fa-hourglass';
                                $status_text = 'En attente';
                            }
                            
                            $conflict_color = $taux_conflits == 0 ? '#10b981' : ($taux_conflits < 10 ? '#f59e0b' : '#ef4444');
                        ?>
                        <tr>
                            <td>
                                <div class="font-bold text-gray-800 dark:text-white"><?php echo htmlspecialchars($dept['dept_nom']); ?></div>
                            </td>
                            <td>
                                <div class="text-sm text-gray-600 dark:text-gray-400"><?php echo htmlspecialchars($dept['chef_nom'] ?: 'Non assigné'); ?></div>
                            </td>
                            <td>
                                <div class="flex items-center">
                                    <i class="fas fa-clipboard-list text-blue-500 mr-2"></i>
                                    <span class="font-semibold"><?php echo $dept['nb_examens']; ?></span>
                                </div>
                            </td>
                            <td>
                                <div class="flex items-center">
                                    <div class="w-24 mr-3">
                                        <div class="progress-bar">
                                            <div class="progress-fill" style="width: <?php echo min($taux_conflits, 100); ?>%; background-color: <?php echo $conflict_color; ?>"></div>
                                        </div>
                                    </div>
                                    <span class="text-sm font-bold" style="color: <?php echo $conflict_color; ?>"><?php echo $taux_conflits; ?>%</span>
                                </div>
                            </td>
                            <td>
                                <div class="flex items-center">
                                    <div class="w-24 mr-3">
                                        <div class="progress-bar">
                                            <div class="progress-fill bg-gradient-to-r from-yellow-500 to-orange-500" style="width: <?php echo min($dept['taux_occupation'], 100); ?>%"></div>
                                        </div>
                                    </div>
                                    <span class="text-sm font-bold text-yellow-600 dark:text-yellow-500"><?php echo $dept['taux_occupation']; ?>%</span>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $status_class; ?>">
                                    <i class="fas <?php echo $status_icon; ?>"></i>
                                    <?php echo $status_text; ?>
                                </span>
                            </td>
                            <td>
                                <div class="flex space-x-2">
                                    <?php if ($dept['nb_examens'] > 0): ?>
                                        <button class="p-2 rounded-lg bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 hover:bg-blue-100 dark:hover:bg-blue-900/50 transition-colors" title="Voir détails">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <button class="p-2 rounded-lg bg-purple-50 dark:bg-purple-900/30 text-purple-600 dark:text-purple-400 hover:bg-purple-100 dark:hover:bg-purple-900/50 transition-colors" title="Auditer">
                                            <i class="fas fa-chart-line"></i>
                                        </button>
                                        <?php if ($dept['confirmation_status'] !== 'confirmed'): ?>
                                            <button class="p-2 rounded-lg bg-green-50 dark:bg-green-900/30 text-green-600 dark:text-green-400 hover:bg-green-100 dark:hover:bg-green-900/50 transition-colors" title="Valider">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <button class="p-2 rounded-lg bg-gray-50 dark:bg-gray-800 text-gray-400 cursor-not-allowed" title="Non disponible" disabled>
                                            <i class="fas fa-ban"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Legend -->
            <div class="mt-6 pt-6 border-t border-gray-200 dark:border-gray-700">
                <div class="flex flex-wrap items-center gap-4">
                    <div class="flex items-center">
                        <div class="w-3 h-3 rounded-full bg-green-500 mr-2"></div>
                        <span class="text-sm text-gray-600 dark:text-gray-400">Confirmé</span>
                    </div>
                    <div class="flex items-center">
                        <div class="w-3 h-3 rounded-full bg-yellow-500 mr-2"></div>
                        <span class="text-sm text-gray-600 dark:text-gray-400">En cours</span>
                    </div>
                    <div class="flex items-center">
                        <div class="w-3 h-3 rounded-full bg-gray-400 mr-2"></div>
                        <span class="text-sm text-gray-600 dark:text-gray-400">En attente</span>
                    </div>
                    <div class="flex items-center">
                        <div class="w-3 h-3 rounded-full bg-red-500 mr-2"></div>
                        <span class="text-sm text-gray-600 dark:text-gray-400">Conflits détectés</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="mt-12 py-6 border-t border-gray-200 dark:border-gray-800">
        <div class="container mx-auto px-4">
            <div class="flex flex-col md:flex-row justify-between items-center">
                <div class="mb-4 md:mb-0">
                    <div class="flex items-center space-x-2">
                        <div class="w-8 h-8 rounded-lg bg-gradient-to-br from-purple-600 to-blue-600 flex items-center justify-center">
                            <i class="fas fa-crown text-white text-sm"></i>
                        </div>
                        <span class="font-bold">Faculté des Sciences - UMBB</span>
                    </div>
                    <p class="text-sm text-gray-600 dark:text-gray-400 mt-2">Dashboard Stratégique © <?php echo date('Y'); ?></p>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="#" class="text-sm text-gray-600 dark:text-gray-400 hover:text-purple-600 dark:hover:text-purple-400 transition-colors">
                        <i class="fas fa-question-circle mr-1"></i> Support
                    </a>
                    <a href="#" class="text-sm text-gray-600 dark:text-gray-400 hover:text-purple-600 dark:hover:text-purple-400 transition-colors">
                        <i class="fas fa-download mr-1"></i> Rapports
                    </a>
                    <a href="#" class="text-sm text-gray-600 dark:text-gray-400 hover:text-purple-600 dark:hover:text-purple-400 transition-colors">
                        <i class="fas fa-cog mr-1"></i> Paramètres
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
            
            // Initialize charts
            initializeCharts();
        });

        // Initialize Charts
        function initializeCharts() {
            // Room Chart
            const ctxRoom = document.getElementById('roomChart').getContext('2d');
            new Chart(ctxRoom, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode($room_labels); ?>,
                    datasets: [{
                        label: 'Taux d\'occupation (%)',
                        data: <?php echo json_encode($room_values); ?>,
                        backgroundColor: [
                            'rgba(139, 92, 246, 0.7)',
                            'rgba(59, 130, 246, 0.7)',
                            'rgba(16, 185, 129, 0.7)',
                            'rgba(245, 158, 11, 0.7)',
                            'rgba(239, 68, 68, 0.7)'
                        ],
                        borderColor: [
                            'rgb(139, 92, 246)',
                            'rgb(59, 130, 246)',
                            'rgb(16, 185, 129)',
                            'rgb(245, 158, 11)',
                            'rgb(239, 68, 68)'
                        ],
                        borderWidth: 2,
                        borderRadius: 8
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: {
                                color: '#9ca3af',
                                font: {
                                    size: 12
                                }
                            }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(30, 41, 59, 0.9)',
                            titleColor: '#f1f5f9',
                            bodyColor: '#cbd5e1',
                            borderColor: '#475569',
                            borderWidth: 1
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 100,
                            ticks: {
                                color: '#9ca3af'
                            },
                            grid: {
                                color: 'rgba(148, 163, 184, 0.1)'
                            }
                        },
                        x: {
                            ticks: {
                                color: '#9ca3af'
                            },
                            grid: {
                                color: 'rgba(148, 163, 184, 0.1)'
                            }
                        }
                    }
                }
            });

            // Department Chart
            const ctxDept = document.getElementById('deptChart').getContext('2d');
            new Chart(ctxDept, {
                type: 'doughnut',
                data: {
                    labels: <?php echo json_encode($dept_labels); ?>,
                    datasets: [{
                        data: <?php echo json_encode($dept_students_values); ?>,
                        backgroundColor: [
                            'rgba(139, 92, 246, 0.7)',
                            'rgba(59, 130, 246, 0.7)',
                            'rgba(16, 185, 129, 0.7)',
                            'rgba(245, 158, 11, 0.7)',
                            'rgba(239, 68, 68, 0.7)',
                            'rgba(236, 72, 153, 0.7)',
                            'rgba(14, 165, 233, 0.7)'
                        ],
                        borderColor: [
                            'rgb(139, 92, 246)',
                            'rgb(59, 130, 246)',
                            'rgb(16, 185, 129)',
                            'rgb(245, 158, 11)',
                            'rgb(239, 68, 68)',
                            'rgb(236, 72, 153)',
                            'rgb(14, 165, 233)'
                        ],
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'right',
                            labels: {
                                color: '#9ca3af',
                                padding: 20,
                                font: {
                                    size: 12
                                }
                            }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(30, 41, 59, 0.9)',
                            titleColor: '#f1f5f9',
                            bodyColor: '#cbd5e1',
                            borderColor: '#475569',
                            borderWidth: 1,
                            callbacks: {
                                label: function(context) {
                                    const label = context.label || '';
                                    const value = context.parsed || 0;
                                    const total = <?php echo array_sum($dept_students_values); ?>;
                                    const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                                    return `${label}: ${value} étudiant${value > 1 ? 's' : ''} (${percentage}%)`;
                                }
                            }
                        }
                    }
                }
            });
        }

        // Refresh data
        function refreshData() {
            // Show loading state
            const buttons = document.querySelectorAll('.btn-modern');
            buttons.forEach(btn => {
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Actualisation...';
                btn.disabled = true;
            });

            // Simulate refresh
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        }

        // Export data
        function exportData() {
            alert('Export des données en cours...');
            // In a real application, this would trigger a download
        }
    </script>
</body>
</html>