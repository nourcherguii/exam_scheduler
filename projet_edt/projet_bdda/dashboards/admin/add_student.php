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

// Get formations, niveaux, specialites, sections, groupes for this department
$stmt = $db->prepare("SELECT * FROM formations WHERE departement_id = ? ORDER BY nom");
$stmt->execute([$dept_id]);
$formations = $stmt->fetchAll();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $matricule = trim($_POST['matricule']);
    $nom = trim($_POST['nom']);
    $prenom = trim($_POST['prenom']);
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);
    $groupe_id = intval($_POST['groupe_id']);
    $date_naissance = $_POST['date_naissance'] ?? null;
    
    try {
        $db->beginTransaction();
        
        // Check if email already exists
        $stmt = $db->prepare("SELECT id FROM accounts WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            throw new Exception("Cet email existe déjà.");
        }
        
        // Check if matricule already exists
        $stmt = $db->prepare("SELECT id FROM etudiants WHERE matricule = ?");
        $stmt->execute([$matricule]);
        if ($stmt->fetch()) {
            throw new Exception("Ce matricule existe déjà.");
        }
        
        // Verify groupe belongs to this department
        $stmt = $db->prepare("
            SELECT g.id 
            FROM groupes g
            JOIN sections s ON g.section_id = s.id
            JOIN specialites spec ON s.specialite_id = spec.id
            JOIN niveaux n ON spec.niveau_id = n.id
            JOIN formations f ON n.formation_id = f.id
            WHERE g.id = ? AND f.departement_id = ?
        ");
        $stmt->execute([$groupe_id, $dept_id]);
        if (!$stmt->fetch()) {
            throw new Exception("Groupe invalide.");
        }
        
        // Create account
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->prepare("INSERT INTO accounts (email, password, role) VALUES (?, ?, 'etudiant')");
        $stmt->execute([$email, $hashed_password]);
        $account_id = $db->lastInsertId();
        
        // Create student
        $stmt = $db->prepare("INSERT INTO etudiants (account_id, matricule, nom, prenom, groupe_id, date_naissance) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$account_id, $matricule, $nom, $prenom, $groupe_id, $date_naissance]);
        
        $db->commit();
        $_SESSION['success_message'] = "Étudiant ajouté avec succès.";
        header("Location: chef_departement.php");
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
    <title>Ajouter Étudiant - UMBB</title>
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
            max-width: 980px;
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
            background: rgba(16,185,129,0.12);
            border: 1px solid rgba(16,185,129,0.25);
            color: #bbf7d0;
            font-weight: 600;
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
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            box-shadow: 0 16px 35px rgba(16,185,129,0.35);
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
        select.control { padding-right: 36px; }
        .control:disabled {
            opacity: 0.55;
            cursor: not-allowed;
            border-color: rgba(148,163,184,0.14);
        }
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
            background: linear-gradient(135deg, #7c3aed 0%, #8b5cf6 100%);
            color: white;
            box-shadow: 0 18px 45px rgba(124,58,237,0.35);
        }
        .btn-primary:hover { transform: translateY(-1px); box-shadow: 0 22px 60px rgba(124,58,237,0.45); }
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
                        <h1 class="title poppins">Nouvel Étudiant</h1>
                        <p class="subtitle">Création de compte + rattachement au groupe (sans modifier le backend)</p>
                    </div>
                </div>
                <a class="toplink" href="chef_departement.php">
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
                        <label class="label">Matricule *</label>
                        <input type="text" name="matricule" required class="control" placeholder="Ex: 201234567">
                    </div>
                    <div class="field">
                        <label class="label">Date de naissance</label>
                        <input type="date" name="date_naissance" class="control">
                    </div>
                </div>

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
                    <input type="email" name="email" required class="control" placeholder="etudiant@univ-boumerdes.dz">
                </div>

                <div class="field">
                    <label class="label">Mot de passe *</label>
                    <input type="password" name="password" required minlength="6" class="control" placeholder="Minimum 6 caractères">
                </div>

                <div class="grid2">
                    <div class="field">
                        <label class="label">Formation *</label>
                        <select id="formation_select" onchange="loadNiveaux()" class="control">
                            <option value="">Sélectionner une formation</option>
                            <?php foreach ($formations as $form): ?>
                                <option value="<?php echo $form['id']; ?>"><?php echo htmlspecialchars($form['nom']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label class="label">Niveau *</label>
                        <select id="niveau_select" onchange="loadSpecialites()" disabled class="control">
                            <option value="">Sélectionner un niveau</option>
                        </select>
                    </div>
                </div>

                <div class="grid2">
                    <div class="field">
                        <label class="label">Spécialité *</label>
                        <select id="specialite_select" onchange="loadSections()" disabled class="control">
                            <option value="">Sélectionner une spécialité</option>
                        </select>
                    </div>
                    <div class="field">
                        <label class="label">Section *</label>
                        <select id="section_select" onchange="loadGroupes()" disabled class="control">
                            <option value="">Sélectionner une section</option>
                        </select>
                    </div>
                </div>

                <div class="field">
                    <label class="label">Groupe *</label>
                    <select name="groupe_id" id="groupe_select" required disabled class="control">
                        <option value="">Sélectionner un groupe</option>
                    </select>
                </div>

                <div class="actions">
                    <button type="submit" class="btn btn-primary">
                        <i data-lucide="check" class="w-5 h-5"></i>
                        Enregistrer
                    </button>
                    <a href="chef_departement.php" class="btn btn-ghost">
                        <i data-lucide="x" class="w-5 h-5"></i>
                        Annuler
                    </a>
                </div>
            </form>
        </div>
    </div>

    <script>
        lucide.createIcons();

        function loadNiveaux() {
            const formationId = document.getElementById('formation_select').value;
            const niveauSelect = document.getElementById('niveau_select');
            const specialiteSelect = document.getElementById('specialite_select');
            const sectionSelect = document.getElementById('section_select');
            const groupeSelect = document.getElementById('groupe_select');
            
            // Reset dependent selects
            specialiteSelect.innerHTML = '<option value="">-- Sélectionner une spécialité --</option>';
            specialiteSelect.disabled = true;
            sectionSelect.innerHTML = '<option value="">-- Sélectionner une section --</option>';
            sectionSelect.disabled = true;
            groupeSelect.innerHTML = '<option value="">-- Sélectionner un groupe --</option>';
            groupeSelect.disabled = true;
            
            if (!formationId) {
                niveauSelect.innerHTML = '<option value="">-- Sélectionner un niveau --</option>';
                niveauSelect.disabled = true;
                return;
            }
            
            niveauSelect.disabled = false;
            niveauSelect.innerHTML = '<option value="">Chargement...</option>';
            
            fetch(`get_niveaux.php?formation_id=${formationId}`)
                .then(r => r.json())
                .then(data => {
                    niveauSelect.innerHTML = '<option value="">-- Sélectionner un niveau --</option>';
                    data.forEach(n => {
                        niveauSelect.innerHTML += `<option value="${n.id}">${n.nom}</option>`;
                    });
                });
        }

        function loadSpecialites() {
            const niveauId = document.getElementById('niveau_select').value;
            const specialiteSelect = document.getElementById('specialite_select');
            const sectionSelect = document.getElementById('section_select');
            const groupeSelect = document.getElementById('groupe_select');
            
            sectionSelect.innerHTML = '<option value="">-- Sélectionner une section --</option>';
            sectionSelect.disabled = true;
            groupeSelect.innerHTML = '<option value="">-- Sélectionner un groupe --</option>';
            groupeSelect.disabled = true;
            
            if (!niveauId) {
                specialiteSelect.innerHTML = '<option value="">-- Sélectionner une spécialité --</option>';
                specialiteSelect.disabled = true;
                return;
            }
            
            specialiteSelect.disabled = false;
            specialiteSelect.innerHTML = '<option value="">Chargement...</option>';
            
            fetch(`get_specialites.php?niveau_id=${niveauId}`)
                .then(r => r.json())
                .then(data => {
                    specialiteSelect.innerHTML = '<option value="">-- Sélectionner une spécialité --</option>';
                    data.forEach(s => {
                        specialiteSelect.innerHTML += `<option value="${s.id}">${s.nom}</option>`;
                    });
                });
        }

        function loadSections() {
            const specialiteId = document.getElementById('specialite_select').value;
            const sectionSelect = document.getElementById('section_select');
            const groupeSelect = document.getElementById('groupe_select');
            
            groupeSelect.innerHTML = '<option value="">-- Sélectionner un groupe --</option>';
            groupeSelect.disabled = true;
            
            if (!specialiteId) {
                sectionSelect.innerHTML = '<option value="">-- Sélectionner une section --</option>';
                sectionSelect.disabled = true;
                return;
            }
            
            sectionSelect.disabled = false;
            sectionSelect.innerHTML = '<option value="">Chargement...</option>';
            
            fetch(`get_sections.php?specialite_id=${specialiteId}`)
                .then(r => r.json())
                .then(data => {
                    sectionSelect.innerHTML = '<option value="">-- Sélectionner une section --</option>';
                    data.forEach(s => {
                        sectionSelect.innerHTML += `<option value="${s.id}">${s.nom}</option>`;
                    });
                });
        }

        function loadGroupes() {
            const sectionId = document.getElementById('section_select').value;
            const groupeSelect = document.getElementById('groupe_select');
            
            if (!sectionId) {
                groupeSelect.innerHTML = '<option value="">-- Sélectionner un groupe --</option>';
                groupeSelect.disabled = true;
                return;
            }
            
            groupeSelect.disabled = false;
            groupeSelect.innerHTML = '<option value="">Chargement...</option>';
            
            fetch(`get_groupes.php?section_id=${sectionId}`)
                .then(r => r.json())
                .then(data => {
                    groupeSelect.innerHTML = '<option value="">-- Sélectionner un groupe --</option>';
                    data.forEach(g => {
                        groupeSelect.innerHTML += `<option value="${g.id}">${g.nom}</option>`;
                    });
                });
        }
    </script>
</body>
</html>