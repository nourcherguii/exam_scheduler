<?php
require_once __DIR__ . '/../../classes/User.php';
session_start();

// Protection
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'chef_departement') {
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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = trim($_POST['nom']);
    $prenom = trim($_POST['prenom']);
    $email = trim($_POST['email']);
    $grade = trim($_POST['grade']);
    $password = trim($_POST['password']);
    
    try {
        $db->beginTransaction();
        
        // Check if email already exists
        $stmt = $db->prepare("SELECT id FROM accounts WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            throw new Exception("Cet email existe déjà.");
        }
        
        // Create account
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->prepare("INSERT INTO accounts (email, password, role) VALUES (?, ?, 'professeur')");
        $stmt->execute([$email, $hashed_password]);
        $account_id = $db->lastInsertId();
        
        // Create professor
        $stmt = $db->prepare("INSERT INTO professeurs (account_id, nom, prenom, grade, departement_id) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$account_id, $nom, $prenom, $grade, $dept_id]);
        
        $db->commit();
        $_SESSION['success_message'] = "Professeur ajouté avec succès.";
        header("Location: chef_departement.php?view=professeurs");
        exit();
        
    } catch (Exception $e) {
        $db->rollBack();
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajouter Professeur - UMBB</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../../ui/theme.css">
    <style>
        body {
            font-family: 'Roboto', sans-serif;
            background: linear-gradient(135deg, #111827 0%, #312e81 45%, #6d28d9 100%);
            min-height: 100vh;
            padding: 22px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .poppins { font-family: 'Poppins', sans-serif; }
        .panel {
            width: 100%;
            max-width: 860px;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 26px;
            box-shadow: 0 30px 80px rgba(0,0,0,0.55);
            overflow: hidden;
            backdrop-filter: blur(18px);
        }
        .panel-head {
            padding: 22px 26px;
            background: radial-gradient(circle at top left, rgba(16,185,129,0.35), transparent 55%),
                        radial-gradient(circle at top right, rgba(124,58,237,0.35), transparent 55%),
                        linear-gradient(135deg, rgba(2,6,23,0.95), rgba(17,24,39,0.85));
            border-bottom: 1px solid rgba(255, 255, 255, 0.10);
        }
        .panel-body { padding: 26px; background: rgba(2, 6, 23, 0.55); }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            border-radius: 999px;
            background: rgba(124,58,237,0.14);
            border: 1px solid rgba(124,58,237,0.28);
            color: #ddd6fe;
            font-weight: 700;
            font-size: 12px;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }
        .title { color: #fff; font-size: 24px; font-weight: 700; }
        .subtitle { color: rgba(226,232,240,0.85); font-size: 13px; margin-top: 2px; }
        .icon-square {
            width: 46px; height: 46px;
            border-radius: 14px;
            display: grid; place-items: center;
            background: linear-gradient(135deg, #7c3aed 0%, #8b5cf6 100%);
            box-shadow: 0 16px 35px rgba(124,58,237,0.35);
            color: white;
        }
        .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
        @media (max-width: 760px) { .grid2 { grid-template-columns: 1fr; } }
        .field { margin-bottom: 14px; }
        .label {
            display: block;
            color: rgba(226,232,240,0.9);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            margin-bottom: 8px;
        }
        .control {
            width: 100%;
            border-radius: 14px;
            border: 1px solid rgba(148,163,184,0.22);
            background: rgba(2, 6, 23, 0.75);
            color: #e5e7eb;
            padding: 14px 14px;
            font-size: 14px;
            transition: all 0.2s ease;
        }
        .control::placeholder { color: rgba(148,163,184,0.7); }
        .control:focus {
            outline: none;
            border-color: rgba(16,185,129,0.9);
            box-shadow: 0 0 0 2px rgba(16,185,129,0.35);
        }
        .help { font-size: 12px; color: rgba(148,163,184,0.85); margin-top: 8px; }
        .actions { display: flex; gap: 12px; margin-top: 18px; flex-wrap: wrap; }
        .btn {
            border: 0;
            border-radius: 999px;
            padding: 12px 16px;
            font-weight: 700;
            cursor: pointer;
            transition: transform 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        .btn-primary {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            box-shadow: 0 18px 45px rgba(16,185,129,0.35);
        }
        .btn-primary:hover { transform: translateY(-1px); box-shadow: 0 22px 60px rgba(16,185,129,0.45); }
        .btn-ghost {
            background: rgba(255,255,255,0.08);
            color: rgba(226,232,240,0.95);
            border: 1px solid rgba(255,255,255,0.12);
        }
        .btn-ghost:hover { transform: translateY(-1px); background: rgba(255,255,255,0.11); }
        .alert {
            border-radius: 16px;
            padding: 12px 14px;
            margin-bottom: 16px;
            display: flex;
            gap: 10px;
            align-items: flex-start;
            background: rgba(239,68,68,0.12);
            border: 1px solid rgba(239,68,68,0.35);
            color: #fecaca;
            font-size: 13px;
            font-weight: 600;
        }
        .toplink {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: rgba(226,232,240,0.8);
            text-decoration: none;
            font-weight: 600;
            font-size: 13px;
            padding: 8px 10px;
            border-radius: 12px;
            border: 1px solid rgba(255,255,255,0.10);
            background: rgba(255,255,255,0.06);
        }
        .toplink:hover { background: rgba(255,255,255,0.10); }
    </style>
</head>
<body class="theme-violet">
    <div class="panel">
        <div class="panel-head">
            <div class="flex items-start justify-between gap-4">
                <div class="flex items-center gap-4">
                    <div class="icon-square">
                        <i data-lucide="user-plus" class="w-6 h-6"></i>
                    </div>
                    <div>
                        <div class="badge mb-2">
                            <i data-lucide="building-2" class="w-4 h-4"></i>
                            <?php echo htmlspecialchars($profileData['departement_nom']); ?>
                        </div>
                        <h1 class="title poppins">Nouveau Professeur</h1>
                        <p class="subtitle">Création de compte + affectation au département</p>
                    </div>
                </div>
                <a class="toplink" href="chef_departement.php?view=professeurs">
                    <i data-lucide="arrow-left" class="w-4 h-4"></i>
                    Retour
                </a>
            </div>
        </div>

        <div class="panel-body">
            <?php if (isset($error)): ?>
                <div class="alert">
                    <i data-lucide="alert-triangle" class="w-5 h-5 mt-0.5 flex-shrink-0"></i>
                    <div><?php echo htmlspecialchars($error); ?></div>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="grid2">
                    <div class="field">
                        <label class="label">Nom *</label>
                        <input type="text" name="nom" required class="control" placeholder="Nom">
                    </div>
                    <div class="field">
                        <label class="label">Prénom *</label>
                        <input type="text" name="prenom" required class="control" placeholder="Prénom">
                    </div>
                </div>

                <div class="field">
                    <label class="label">Email *</label>
                    <input type="email" name="email" required class="control" placeholder="exemple@univ-boumerdes.dz">
                </div>

                <div class="field">
                    <label class="label">Grade *</label>
                    <select name="grade" required class="control">
                        <option value="">Sélectionner un grade</option>
                        <option value="Professeur">Professeur</option>
                        <option value="Maître de Conférences A">Maître de Conférences A</option>
                        <option value="Maître de Conférences B">Maître de Conférences B</option>
                        <option value="Maître Assistant A">Maître Assistant A</option>
                        <option value="Maître Assistant B">Maître Assistant B</option>
                        <option value="Assistant">Assistant</option>
                        <option value="Docteur">Docteur</option>
                    </select>
                </div>

                <div class="field">
                    <label class="label">Mot de passe *</label>
                    <input type="password" name="password" required minlength="6" class="control" placeholder="Minimum 6 caractères">
                    <p class="help">Le professeur pourra changer son mot de passe après connexion.</p>
                </div>

                <div class="actions">
                    <button type="submit" class="btn btn-primary">
                        <i data-lucide="check" class="w-5 h-5"></i>
                        Enregistrer
                    </button>
                    <a href="chef_departement.php?view=professeurs" class="btn btn-ghost">
                        <i data-lucide="x" class="w-5 h-5"></i>
                        Annuler
                    </a>
                </div>
            </form>
        </div>
    </div>

    <script>
        lucide.createIcons();
    </script>
</body>
</html>