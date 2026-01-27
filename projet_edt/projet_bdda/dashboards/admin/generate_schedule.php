<?php
session_start();
require_once __DIR__ . '/../../classes/Database.php';
require_once __DIR__ . '/../../classes/ExamScheduler.php';


// Check if user is logged in and is chef_departement
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'chef_departement') {
    header("Location: ../../login.php");
    exit;
}


$db = Database::getInstance()->getConnection();


// Get chef's department
$stmt = $db->prepare("
    SELECT cd.departement_id, d.nom as departement_nom
    FROM chefs_departement cd
    JOIN departements d ON cd.departement_id = d.id
    WHERE cd.account_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$chef = $stmt->fetch();


if (!$chef) {
    die("Error: Chef de département not found");
}


$dept_id = $chef['departement_id'];


// Handle form submission
$message = '';
$message_type = '';


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_schedule'])) {
    $specialite_id = intval($_POST['specialite_id']);
    $niveau_id = intval($_POST['niveau_id']);
    $semestre_id = intval($_POST['semestre_id']);
    $start_date = $_POST['start_date'] ?? null;
    
    // Verify specialty belongs to chef's department
    $stmt = $db->prepare("
        SELECT s.id FROM specialites s
        JOIN niveaux n ON s.niveau_id = n.id
        JOIN formations f ON n.formation_id = f.id
        WHERE s.id = ? AND f.departement_id = ?
    ");
    $stmt->execute([$specialite_id, $dept_id]);
    if (!$stmt->fetch()) {
        $message = "Erreur: Spécialité non trouvée dans votre département.";
        $message_type = "error";
    } else {
        try {
            $scheduler = new ExamScheduler();
            $result = $scheduler->generateSchedule($specialite_id, $niveau_id, $semestre_id, $start_date);
            
            if ($result['success']) {
                $message = "Planning généré avec succès! " . count($result['schedule']) . " examens planifiés.";
                $message_type = "success";
                $schedule_data = $result;
            } else {
                $message = "Erreur: " . ($result['message'] ?? "Impossible de générer le planning");
                $message_type = "error";
            }
        } catch (Exception $e) {
            $message = "Erreur: " . $e->getMessage();
            $message_type = "error";
        }
    }
}


// Get formations for this department
$stmt = $db->prepare("SELECT * FROM formations WHERE departement_id = ? ORDER BY nom");
$stmt->execute([$dept_id]);
$formations = $stmt->fetchAll();


?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Générer Planning - UMBB</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../../ui/theme.css">
    <style>
        body {
            font-family: 'Roboto', sans-serif;
            background: linear-gradient(135deg, #0b1120 0%, #312e81 40%, #6d28d9 100%);
            min-height: 100vh;
            padding: 22px;
            color: #e5e7eb;
        }
        .poppins { font-family: 'Poppins', sans-serif; }
        /* Keep legacy class name but re-map it so we remove any visual resemblance */
        .playfair { font-family: 'Poppins', sans-serif; letter-spacing: 0.02em; }

        .panel {
            width: 100%;
            max-width: 1180px;
            margin: 0 auto;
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
            font-weight: 700;
            font-size: 12px;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }
        .title { color: #fff; font-size: 26px; font-weight: 800; }
        .subtitle { color: rgba(226,232,240,0.85); font-size: 13px; margin-top: 2px; }
        .toplink {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: rgba(226,232,240,0.85);
            text-decoration: none;
            font-weight: 700;
            font-size: 13px;
            padding: 10px 12px;
            border-radius: 14px;
            border: 1px solid rgba(255,255,255,0.10);
            background: rgba(255,255,255,0.06);
        }
        .toplink:hover { background: rgba(255,255,255,0.10); }

        .alert {
            border-radius: 16px;
            padding: 12px 14px;
            margin-bottom: 16px;
            display: flex;
            gap: 10px;
            align-items: flex-start;
            font-size: 13px;
            font-weight: 650;
        }
        .alert.success {
            background: rgba(16,185,129,0.12);
            border: 1px solid rgba(16,185,129,0.35);
            color: #bbf7d0;
        }
        .alert.error {
            background: rgba(239,68,68,0.12);
            border: 1px solid rgba(239,68,68,0.35);
            color: #fecaca;
        }

        .card {
            background: rgba(255,255,255,0.06);
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 18px;
            padding: 18px;
        }
        .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
        @media (max-width: 900px) { .grid2 { grid-template-columns: 1fr; } }
        .field { margin-bottom: 14px; }
        .label {
            display: block;
            color: rgba(226,232,240,0.9);
            font-size: 12px;
            font-weight: 800;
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
        .control:focus {
            outline: none;
            border-color: rgba(16,185,129,0.9);
            box-shadow: 0 0 0 2px rgba(16,185,129,0.35);
        }
        .help { font-size: 12px; color: rgba(148,163,184,0.85); margin-top: 8px; }

        .btn {
            border: 0;
            border-radius: 999px;
            padding: 12px 16px;
            font-weight: 800;
            cursor: pointer;
            transition: transform 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            width: 100%;
            justify-content: center;
        }
        .btn-primary {
            background: linear-gradient(135deg, #7c3aed 0%, #8b5cf6 100%);
            color: white;
            box-shadow: 0 18px 45px rgba(124,58,237,0.35);
        }
        .btn-primary:hover { transform: translateY(-1px); box-shadow: 0 22px 60px rgba(124,58,237,0.45); }

        .kpi-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; }
        @media (max-width: 980px) { .kpi-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 520px) { .kpi-grid { grid-template-columns: 1fr; } }
        .kpi {
            background: rgba(2,6,23,0.55);
            border: 1px solid rgba(255,255,255,0.10);
            border-radius: 18px;
            padding: 16px;
        }
        .kpi .k { color: rgba(148,163,184,0.9); font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.12em; }
        .kpi .v { margin-top: 8px; font-size: 28px; font-weight: 900; color: #34d399; }

        .day-card {
            background: rgba(255,255,255,0.06);
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 18px;
            padding: 18px;
        }
        .day-title {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #fff;
            font-weight: 900;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            font-size: 12px;
            margin-bottom: 12px;
        }
        .dot { width: 10px; height: 10px; border-radius: 999px; background: linear-gradient(135deg, #10b981, #7c3aed); }
        table { width: 100%; border-collapse: collapse; }
        thead th {
            text-align: left;
            padding: 12px 10px;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            color: rgba(167,139,250,0.95);
            background: rgba(2,6,23,0.55);
            border-bottom: 1px solid rgba(255,255,255,0.10);
        }
        tbody td {
            padding: 12px 10px;
            border-bottom: 1px solid rgba(255,255,255,0.08);
            color: rgba(226,232,240,0.9);
            font-size: 13px;
        }
        tbody tr:hover td { background: rgba(255,255,255,0.04); }
    </style>
</head>
<body class="theme-violet">
    <div class="panel">
        <div class="panel-head">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <div class="badge mb-2">
                        <i data-lucide="building-2" class="w-4 h-4"></i>
                        <?php echo htmlspecialchars($chef['departement_nom']); ?>
                    </div>
                    <h1 class="title poppins">Génération du planning</h1>
                    <p class="subtitle">Sélectionnez la filière et lancez l’optimisation automatiquement.</p>
                </div>
                <a href="chef_departement.php" class="toplink">
                    <i data-lucide="arrow-left" class="w-4 h-4"></i>
                    Retour
                </a>
            </div>
        </div>

        <div class="panel-body">
            <?php if ($message): ?>
                <div class="alert <?php echo $message_type === 'success' ? 'success' : 'error'; ?>">
                    <i data-lucide="<?php echo $message_type === 'success' ? 'check-circle' : 'alert-circle'; ?>" class="w-5 h-5 mt-0.5 flex-shrink-0"></i>
                    <div><?php echo htmlspecialchars($message); ?></div>
                </div>
            <?php endif; ?>

            <div class="card mb-6">
                <form method="POST" action="">
                    <div class="grid2">
                        <div class="field">
                            <label class="label">Formation *</label>
                            <select id="formation_id" name="formation_id" required class="control">
                                <option value="">Sélectionner une formation</option>
                                <?php foreach($formations as $form): ?>
                                    <option value="<?php echo $form['id']; ?>"><?php echo htmlspecialchars($form['nom']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="label">Niveau *</label>
                            <select id="niveau_id" name="niveau_id" required class="control">
                                <option value="">Sélectionner d'abord une formation</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid2">
                        <div class="field">
                            <label class="label">Spécialité *</label>
                            <select id="specialite_id" name="specialite_id" required class="control">
                                <option value="">Sélectionner d'abord un niveau</option>
                            </select>
                        </div>
                        <div class="field">
                            <label class="label">Semestre *</label>
                            <select id="semestre_id" name="semestre_id" required class="control">
                                <option value="">Sélectionner d'abord une spécialité</option>
                            </select>
                        </div>
                    </div>

                    <div class="field">
                        <label class="label">Date de début (optionnel)</label>
                        <input type="date" name="start_date" value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>" class="control">
                        <p class="help">Par défaut: 7 jours à partir d'aujourd'hui.</p>
                    </div>

                    <button type="submit" name="generate_schedule" class="btn btn-primary">
                        <i data-lucide="sparkles" class="w-5 h-5"></i>
                        Générer le planning
                    </button>
                </form>
            </div>

            <!-- Results Section -->
            <?php if (isset($schedule_data) && $schedule_data['success']): ?>
                <div class="space-y-4">
                    <h2 class="text-xl font-extrabold text-white poppins flex items-center gap-2">
                        <span class="dot"></span>
                        Résultat
                    </h2>

                    <!-- Summary Cards -->
                    <div class="kpi-grid">
                        <div class="kpi">
                            <div class="k">Total examens</div>
                            <div class="v"><?php echo $schedule_data['summary']['total_exams']; ?></div>
                        </div>
                        <div class="kpi">
                            <div class="k">Jours</div>
                            <div class="v"><?php echo count($schedule_data['summary']['days']); ?></div>
                        </div>
                        <div class="kpi">
                            <div class="k">Groupes</div>
                            <div class="v"><?php echo count($schedule_data['summary']['groups']); ?></div>
                        </div>
                        <div class="kpi">
                            <div class="k">Professeurs</div>
                            <div class="v"><?php echo count($schedule_data['summary']['professeurs_used']); ?></div>
                        </div>
                    </div>

                    <!-- Schedule Tables by Day -->
                    <?php
                    $scheduler = new ExamScheduler();
                    $formatted = $scheduler->getFormattedSchedule($schedule_data['schedule']);
                    foreach ($formatted as $day):
                    ?>
                        <div class="day-card">
                            <div class="day-title">
                                <span class="dot"></span>
                                <?php echo strftime('%A %d %B %Y', strtotime($day['date'])); ?>
                            </div>
                            <div class="overflow-x-auto">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Heure</th>
                                            <th>Module</th>
                                            <th>Groupes</th>
                                            <th>Bâtiments</th>
                                            <th>Professeurs</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($day['exams'] as $exam): ?>
                                            <tr>
                                                <td style="font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', 'Courier New', monospace; font-weight: 800;">
                                                    <?php echo htmlspecialchars($exam['time']); ?>
                                                </td>
                                                <td style="font-weight: 800; color: #ffffff;">
                                                    <?php echo htmlspecialchars($exam['module']); ?>
                                                </td>
                                                <td><?php echo htmlspecialchars(implode(', ', $exam['groups'])); ?></td>
                                                <td style="color: rgba(148,163,184,0.95); font-size: 12px;"><?php echo htmlspecialchars(implode(', ', $exam['batiments'])); ?></td>
                                                <td style="color: rgba(148,163,184,0.95); font-size: 12px;"><?php echo htmlspecialchars(implode(' | ', $exam['professeurs'])); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    <script>
        // Dynamic dropdowns
        const formationSelect = document.getElementById('formation_id');
        const niveauSelect = document.getElementById('niveau_id');
        const specialiteSelect = document.getElementById('specialite_id');
        const semestreSelect = document.getElementById('semestre_id');

        formationSelect.addEventListener('change', function() {
            const formId = this.value;
            niveauSelect.innerHTML = '<option value="">Chargement...</option>';
            specialiteSelect.innerHTML = '<option value="">Sélectionner d\'abord un niveau</option>';
            semestreSelect.innerHTML = '<option value="">Sélectionner d\'abord une spécialité</option>';
            
            if (!formId) return;
            
            fetch(`get_niveaux.php?formation_id=${formId}`)
                .then(r => r.json())
                .then(data => {
                    niveauSelect.innerHTML = '<option value="">Sélectionner un niveau</option>';
                    data.forEach(niv => {
                        niveauSelect.innerHTML += `<option value="${niv.id}">${niv.nom}</option>`;
                    });
                });
        });

        niveauSelect.addEventListener('change', function() {
            const nivId = this.value;
            specialiteSelect.innerHTML = '<option value="">Chargement...</option>';
            semestreSelect.innerHTML = '<option value="">Sélectionner d\'abord une spécialité</option>';
            
            if (!nivId) return;
            
            fetch(`get_specialites.php?niveau_id=${nivId}`)
                .then(r => r.json())
                .then(data => {
                    specialiteSelect.innerHTML = '<option value="">Sélectionner une spécialité</option>';
                    data.forEach(spec => {
                        specialiteSelect.innerHTML += `<option value="${spec.id}">${spec.nom}</option>`;
                    });
                });
        });

        specialiteSelect.addEventListener('change', function() {
            const specId = this.value;
            semestreSelect.innerHTML = '<option value="">Chargement...</option>';
            
            if (!specId) return;
            
            fetch(`get_semestres.php?specialite_id=${specId}`)
                .then(r => r.json())
                .then(data => {
                    semestreSelect.innerHTML = '<option value="">Sélectionner un semestre</option>';
                    data.forEach(sem => {
                        semestreSelect.innerHTML += `<option value="${sem.id}">${sem.nom}</option>`;
                    });
                });
        });

        lucide.createIcons();
    </script>
</body>
</html>