<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'vice_doyen') {
    header("Location: ../../login-admin.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vice-Doyen - UMBB</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../../ui/theme.css">
    <style>
        body { padding: 22px; }
        .poppins { font-family: 'Poppins', sans-serif; }
        .panel { max-width: 900px; margin: 0 auto; }
        .head {
            padding: 22px 26px;
            background: radial-gradient(circle at top left, rgba(16,185,129,0.35), transparent 55%),
                        radial-gradient(circle at top right, rgba(124,58,237,0.35), transparent 55%),
                        linear-gradient(135deg, rgba(2,6,23,0.95), rgba(17,24,39,0.85));
            border-bottom: 1px solid rgba(255,255,255,0.10);
        }
        .body { padding: 26px; background: rgba(2,6,23,0.55); }
        .btn {
            border-radius: 999px;
            padding: 12px 16px;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        .btn-primary {
            background: linear-gradient(135deg, #7c3aed 0%, #8b5cf6 100%);
            color: white;
            box-shadow: 0 18px 45px rgba(124,58,237,0.35);
        }
        .btn-ghost {
            background: rgba(255,255,255,0.08);
            color: rgba(226,232,240,0.95);
            border: 1px solid rgba(255,255,255,0.12);
        }
    </style>
</head>
<body class="theme-violet">
    <div class="ui-panel panel">
        <div class="head">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-[11px] uppercase tracking-[0.18em] text-slate-300 poppins">Espace Administration</p>
                    <h1 class="text-2xl font-extrabold text-white poppins mt-1">Vice-Doyen</h1>
                    <p class="text-sm text-slate-300 mt-1">Tableau de bord (thème unifié violet/vert)</p>
                </div>
                <a href="../../logout.php" class="btn btn-ghost">
                    <i data-lucide="log-out" class="w-4 h-4"></i>
                    Déconnexion
                </a>
            </div>
        </div>
        <div class="body">
            <div class="ui-card p-5">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 rounded-2xl bg-white/10 border border-white/15 flex items-center justify-center">
                        <i data-lucide="layout-dashboard" class="w-6 h-6 text-emerald-300"></i>
                    </div>
                    <div>
                        <p class="text-white font-bold poppins">Bienvenue</p>
                        <p class="text-sm text-slate-300">Cette page était minimale. Elle est maintenant alignée avec le design global.</p>
                    </div>
                </div>
                <div class="mt-5 flex flex-wrap gap-3">
                    <a href="../admin/doyen.php" class="btn btn-primary">
                        <i data-lucide="arrow-right" class="w-4 h-4"></i>
                        Aller à la vue stratégique
                    </a>
                    <a href="../../index.php" class="btn btn-ghost">
                        <i data-lucide="home" class="w-4 h-4"></i>
                        Accueil
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>lucide.createIcons();</script>
</body>
</html>
