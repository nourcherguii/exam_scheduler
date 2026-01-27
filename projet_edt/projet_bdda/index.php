<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Système de Planification des Examens - UMBB</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700;900&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Roboto', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #e8ecf1 100%);
        }
        .poppins {
            font-family: 'Poppins', sans-serif;
        }
        .sidebar {
            background: linear-gradient(180deg, #6d28d9 0%, #7c3aed 50%, #8b5cf6 100%);
            box-shadow: 4px 0 20px rgba(109, 40, 217, 0.3);
        }
        .main-content {
            margin-left: 280px;
            transition: margin-left 0.3s ease;
        }
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
            }
            .sidebar.open {
                transform: translateX(0);
            }
            .main-content {
                margin-left: 0;
            }
        }
        .card-material {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .card-material:hover {
            box-shadow: 0 8px 24px rgba(124, 58, 237, 0.2);
            transform: translateY(-4px);
        }
        .btn-primary {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
            transform: translateY(-2px);
        }
        .btn-secondary {
            background: linear-gradient(135deg, #7c3aed 0%, #8b5cf6 100%);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(124, 58, 237, 0.3);
        }
        .btn-secondary:hover {
            background: linear-gradient(135deg, #6d28d9 0%, #7c3aed 100%);
            box-shadow: 0 6px 20px rgba(124, 58, 237, 0.4);
            transform: translateY(-2px);
        }
        .dept-card {
            background: white;
            border-left: 5px solid;
            border-radius: 12px;
            padding: 24px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        .dept-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, transparent, currentColor, transparent);
            transform: translateX(-100%);
            transition: transform 0.5s ease;
        }
        .dept-card:hover::before {
            transform: translateX(100%);
        }
        .dept-card.informatique {
            border-left-color: #3b82f6;
        }
        .dept-card.math {
            border-left-color: #8b5cf6;
        }
        .dept-card.physique {
            border-left-color: #06b6d4;
        }
        .dept-card.medecine {
            border-left-color: #ef4444;
        }
        .dept-card.snv {
            border-left-color: #10b981;
        }
        .dept-card:hover {
            transform: translateX(8px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15);
        }
        @keyframes slideInLeft {
            from {
                opacity: 0;
                transform: translateX(-50px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }
        @keyframes slideInRight {
            from {
                opacity: 0;
                transform: translateX(50px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }
        @keyframes fadeInScale {
            from {
                opacity: 0;
                transform: scale(0.9);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }
        .animate-slide-left {
            animation: slideInLeft 0.6s ease-out forwards;
        }
        .animate-slide-right {
            animation: slideInRight 0.6s ease-out forwards;
        }
        .animate-fade-scale {
            animation: fadeInScale 0.5s ease-out forwards;
        }
        .delay-100 { animation-delay: 0.1s; opacity: 0; }
        .delay-200 { animation-delay: 0.2s; opacity: 0; }
        .delay-300 { animation-delay: 0.3s; opacity: 0; }
        .delay-400 { animation-delay: 0.4s; opacity: 0; }
        .hero-bg {
            background: linear-gradient(135deg, #7c3aed 0%, #8b5cf6 50%, #a78bfa 100%);
            position: relative;
            overflow: hidden;
        }
        .hero-bg::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(16, 185, 129, 0.1) 0%, transparent 70%);
            animation: rotate 20s linear infinite;
        }
        @keyframes rotate {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        .feature-box {
            background: linear-gradient(135deg, #f9fafb 0%, #f3f4f6 100%);
            border: 2px solid #e5e7eb;
            border-radius: 16px;
            padding: 32px;
            text-align: center;
            transition: all 0.3s ease;
        }
        .feature-box:hover {
            border-color: #10b981;
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
            transform: translateY(-8px);
        }
        .icon-wrapper {
            width: 80px;
            height: 80px;
            margin: 0 auto 20px;
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 36px;
        }
        .icon-wrapper.purple {
            background: linear-gradient(135deg, #7c3aed 0%, #8b5cf6 100%);
            color: white;
        }
        .icon-wrapper.green {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }
        .icon-wrapper.cyan {
            background: linear-gradient(135deg, #06b6d4 0%, #0891b2 100%);
            color: white;
        }
    </style>
</head>
<body>
    <!-- Sidebar Navigation -->
    <aside class="sidebar fixed left-0 top-0 h-full w-64 z-50">
        <div class="p-6">
            <div class="flex items-center gap-3 mb-8">
                <div class="w-12 h-12 bg-white rounded-lg flex items-center justify-center shadow-lg">
                    <img src="logo_fs.png" alt="Logo" class="w-10 h-10 object-contain">
                </div>
                <div>
                    <h1 class="text-white font-bold text-sm poppins">UMBB</h1>
                    <p class="text-purple-200 text-xs">Faculté des Sciences</p>
                </div>
            </div>
            <nav class="space-y-2">
                <a href="#accueil" class="flex items-center gap-3 px-4 py-3 text-white rounded-lg hover:bg-white/20 transition-colors">
                    <i data-lucide="home" class="w-5 h-5"></i>
                    <span class="font-medium">Accueil</span>
                </a>
                <a href="#fonctionnalites" class="flex items-center gap-3 px-4 py-3 text-white rounded-lg hover:bg-white/20 transition-colors">
                    <i data-lucide="zap" class="w-5 h-5"></i>
                    <span class="font-medium">Fonctionnalités</span>
                </a>
                <a href="#departements" class="flex items-center gap-3 px-4 py-3 text-white rounded-lg hover:bg-white/20 transition-colors">
                    <i data-lucide="building-2" class="w-5 h-5"></i>
                    <span class="font-medium">Départements</span>
                </a>
                <a href="login-admin.php" class="flex items-center gap-3 px-4 py-3 text-white rounded-lg hover:bg-white/20 transition-colors">
                    <i data-lucide="shield" class="w-5 h-5"></i>
                    <span class="font-medium">Administration</span>
                </a>
            </nav>
        </div>
        <div class="absolute bottom-6 left-6 right-6">
            <a href="#departements" class="block w-full btn-primary text-center">
                <i data-lucide="log-in" class="w-4 h-4 inline mr-2"></i>
                Se connecter
            </a>
        </div>
    </aside>

    <!-- Mobile Menu Button -->
    <button id="mobile-menu-btn" class="lg:hidden fixed top-4 left-4 z-50 bg-purple-600 text-white p-3 rounded-lg shadow-lg">
        <i data-lucide="menu" class="w-6 h-6"></i>
    </button>

    <!-- Main Content -->
    <main class="main-content min-h-screen">
        <!-- Hero Section -->
        <section id="accueil" class="hero-bg text-white py-24 px-6 relative">
            <div class="max-w-6xl mx-auto relative z-10">
                <div class="text-center animate-fade-scale">
                    <div class="inline-block px-4 py-2 bg-white/20 backdrop-blur-sm rounded-full mb-6 animate-slide-left delay-100">
                        <span class="text-sm font-semibold">Système Intelligent de Planification</span>
                    </div>
                    <h1 class="text-5xl md:text-7xl font-black poppins mb-6 animate-slide-left delay-200">
                        Planification des<br>
                        <span class="text-green-300">Examens Universitaires</span>
                    </h1>
                    <p class="text-xl md:text-2xl text-purple-100 mb-10 max-w-3xl mx-auto animate-slide-left delay-300">
                        Solution moderne et efficace pour gérer et optimiser la planification des examens à l'Université de Boumerdès
                    </p>
                    <div class="flex flex-wrap justify-center gap-4 animate-slide-left delay-400">
                        <a href="#departements" class="btn-primary">
                            <i data-lucide="arrow-right" class="w-5 h-5 inline mr-2"></i>
                            Accéder au système
                        </a>
                        <a href="#fonctionnalites" class="btn-secondary">
                            <i data-lucide="info" class="w-5 h-5 inline mr-2"></i>
                            Découvrir les fonctionnalités
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <!-- Features Section -->
        <section id="fonctionnalites" class="py-20 px-6 bg-white">
            <div class="max-w-6xl mx-auto">
                <div class="text-center mb-16 animate-fade-scale">
                    <h2 class="text-4xl md:text-5xl font-black poppins text-gray-900 mb-4">
                        Fonctionnalités <span class="text-purple-600">Principales</span>
                    </h2>
                    <p class="text-lg text-gray-600 max-w-2xl mx-auto">
                        Des outils puissants pour une gestion optimale des examens
                    </p>
                </div>
                <div class="grid md:grid-cols-3 gap-8">
                    <div class="feature-box animate-slide-right delay-100">
                        <div class="icon-wrapper purple">
                            <i data-lucide="cpu" class="w-10 h-10"></i>
                        </div>
                        <h3 class="text-2xl font-bold text-gray-900 mb-3 poppins">Planification Automatique</h3>
                        <p class="text-gray-600 leading-relaxed">
                            Algorithmes avancés pour générer automatiquement les emplois du temps sans conflits
                        </p>
                    </div>
                    <div class="feature-box animate-slide-right delay-200">
                        <div class="icon-wrapper green">
                            <i data-lucide="check-circle" class="w-10 h-10"></i>
                        </div>
                        <h3 class="text-2xl font-bold text-gray-900 mb-3 poppins">Gestion des Conflits</h3>
                        <p class="text-gray-600 leading-relaxed">
                            Détection et résolution automatique des conflits de planning en temps réel
                        </p>
                    </div>
                    <div class="feature-box animate-slide-right delay-300">
                        <div class="icon-wrapper cyan">
                            <i data-lucide="trending-up" class="w-10 h-10"></i>
                        </div>
                        <h3 class="text-2xl font-bold text-gray-900 mb-3 poppins">Optimisation Continue</h3>
                        <p class="text-gray-600 leading-relaxed">
                            Amélioration constante de l'efficacité et de l'utilisation des ressources
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Departments Section -->
        <section id="departements" class="py-20 px-6 bg-gradient-to-b from-gray-50 to-white">
            <div class="max-w-6xl mx-auto">
                <div class="text-center mb-16 animate-fade-scale">
                    <h2 class="text-4xl md:text-5xl font-black poppins text-gray-900 mb-4">
                        Accès par <span class="text-green-600">Département</span>
                    </h2>
                    <p class="text-lg text-gray-600 max-w-2xl mx-auto">
                        Sélectionnez votre département pour accéder à votre espace
                    </p>
                </div>
                <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <!-- Informatique -->
                    <div class="dept-card informatique animate-slide-left delay-100">
                        <div class="flex items-center gap-4 mb-4">
                            <div class="w-16 h-16 bg-blue-100 rounded-xl flex items-center justify-center">
                                <i data-lucide="code" class="w-8 h-8 text-blue-600"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-gray-900 poppins">Informatique</h3>
                                <p class="text-sm text-gray-500">Technologie</p>
                            </div>
                        </div>
                        <p class="text-gray-600 mb-6 text-sm leading-relaxed">
                            Département spécialisé en génie logiciel et systèmes d'information
                        </p>
                        <div class="flex gap-2">
                            <a href="login-etudiant.php" class="flex-1 btn-primary text-sm py-2 text-center">
                                Étudiants
                            </a>
                            <a href="login-professeur.php" class="flex-1 btn-secondary text-sm py-2 text-center">
                                Professeurs
                            </a>
                        </div>
                    </div>

                    <!-- Mathématiques -->
                    <div class="dept-card math animate-slide-left delay-200">
                        <div class="flex items-center gap-4 mb-4">
                            <div class="w-16 h-16 bg-purple-100 rounded-xl flex items-center justify-center">
                                <i data-lucide="function" class="w-8 h-8 text-purple-600"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-gray-900 poppins">Mathématiques</h3>
                                <p class="text-sm text-gray-500">Analyse</p>
                            </div>
                        </div>
                        <p class="text-gray-600 mb-6 text-sm leading-relaxed">
                            Excellence en mathématiques fondamentales et appliquées
                        </p>
                        <div class="flex gap-2">
                            <a href="login-etudiant.php" class="flex-1 btn-primary text-sm py-2 text-center">
                                Étudiants
                            </a>
                            <a href="login-professeur.php" class="flex-1 btn-secondary text-sm py-2 text-center">
                                Professeurs
                            </a>
                        </div>
                    </div>

                    <!-- Physique -->
                    <div class="dept-card physique animate-slide-left delay-300">
                        <div class="flex items-center gap-4 mb-4">
                            <div class="w-16 h-16 bg-cyan-100 rounded-xl flex items-center justify-center">
                                <i data-lucide="atom" class="w-8 h-8 text-cyan-600"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-gray-900 poppins">Physique</h3>
                                <p class="text-sm text-gray-500">Sciences</p>
                            </div>
                        </div>
                        <p class="text-gray-600 mb-6 text-sm leading-relaxed">
                            Étude approfondie des lois de l'univers et de la matière
                        </p>
                        <div class="flex gap-2">
                            <a href="login-etudiant.php" class="flex-1 btn-primary text-sm py-2 text-center">
                                Étudiants
                            </a>
                            <a href="login-professeur.php" class="flex-1 btn-secondary text-sm py-2 text-center">
                                Professeurs
                            </a>
                        </div>
                    </div>

                    <!-- Médecine -->
                    <div class="dept-card medecine animate-slide-left delay-100">
                        <div class="flex items-center gap-4 mb-4">
                            <div class="w-16 h-16 bg-red-100 rounded-xl flex items-center justify-center">
                                <i data-lucide="heart-pulse" class="w-8 h-8 text-red-600"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-gray-900 poppins">Médecine</h3>
                                <p class="text-sm text-gray-500">Santé</p>
                            </div>
                        </div>
                        <p class="text-gray-600 mb-6 text-sm leading-relaxed">
                            Formation des futurs praticiens de santé
                        </p>
                        <div class="flex gap-2">
                            <a href="login-etudiant.php" class="flex-1 btn-primary text-sm py-2 text-center">
                                Étudiants
                            </a>
                            <a href="login-professeur.php" class="flex-1 btn-secondary text-sm py-2 text-center">
                                Professeurs
                            </a>
                        </div>
                    </div>

                    <!-- SNV -->
                    <div class="dept-card snv animate-slide-left delay-200">
                        <div class="flex items-center gap-4 mb-4">
                            <div class="w-16 h-16 bg-green-100 rounded-xl flex items-center justify-center">
                                <i data-lucide="leaf" class="w-8 h-8 text-green-600"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-gray-900 poppins">SNV</h3>
                                <p class="text-sm text-gray-500">Biologie</p>
                            </div>
                        </div>
                        <p class="text-gray-600 mb-6 text-sm leading-relaxed">
                            Sciences biologiques et biotechnologies
                        </p>
                        <div class="flex gap-2">
                            <a href="login-etudiant.php" class="flex-1 btn-primary text-sm py-2 text-center">
                                Étudiants
                            </a>
                            <a href="login-professeur.php" class="flex-1 btn-secondary text-sm py-2 text-center">
                                Professeurs
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Footer -->
        <footer class="bg-gray-900 text-white py-12 px-6">
            <div class="max-w-6xl mx-auto text-center">
                <div class="mb-6">
                    <div class="inline-block w-16 h-16 bg-gradient-to-br from-purple-500 to-green-500 rounded-2xl flex items-center justify-center mb-4">
                        <span class="text-2xl font-black poppins">U</span>
                    </div>
                    <h3 class="text-2xl font-bold poppins mb-2">Université de Boumerdès</h3>
                    <p class="text-gray-400">Faculté des Sciences</p>
                </div>
                <p class="text-gray-500 text-sm">
                    © <?php echo date('Y'); ?> Tous droits réservés
                </p>
            </div>
        </footer>
    </main>

    <script src="js/theme.js"></script>
    <script>
        lucide.createIcons();
        
        // Mobile menu toggle
        const mobileMenuBtn = document.getElementById('mobile-menu-btn');
        const sidebar = document.querySelector('.sidebar');
        
        if (mobileMenuBtn) {
            mobileMenuBtn.addEventListener('click', () => {
                sidebar.classList.toggle('open');
            });
        }
        
        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', (e) => {
            if (window.innerWidth < 768 && sidebar.classList.contains('open')) {
                if (!sidebar.contains(e.target) && !mobileMenuBtn.contains(e.target)) {
                    sidebar.classList.remove('open');
                }
            }
        });
        
        // Smooth scroll
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    if (window.innerWidth < 768) {
                        sidebar.classList.remove('open');
                    }
                }
            });
        });
    </script>
</body>
</html>
