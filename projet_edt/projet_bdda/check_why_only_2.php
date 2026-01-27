<?php
require_once 'classes/Database.php';

$db = Database::getInstance()->getConnection();

// Check professor 120's (Fares) exams
$stmt = $db->query("
    SELECT p.id, p.nom, p.prenom, a.email
    FROM professeurs p
    JOIN accounts a ON p.account_id = a.id
    WHERE p.nom LIKE '%fares%' OR p.prenom LIKE '%fares%'
    LIMIT 1
");
$prof = $stmt->fetch();

if (!$prof) {
    echo "Professor Fares not found!\n";
    exit;
}

echo "Professor: {$prof['nom']} {$prof['prenom']} (ID: {$prof['id']})\n";
echo "Email: {$prof['email']}\n\n";

// Check their surveillances
$stmt = $db->prepare("
    SELECT 
        DATE(e.date_heure) as date,
        TIME(e.date_heure) as time,
        m.nom as module,
        COUNT(DISTINCT e.id) as exam_count
    FROM examens_professeurs ep
    JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
    JOIN examens e ON eg.examen_id = e.id
    JOIN modules m ON e.module_id = m.id
    WHERE ep.professeur_id = ?
    GROUP BY DATE(e.date_heure), TIME(e.date_heure), m.nom
    ORDER BY e.date_heure
");
$stmt->execute([$prof['id']]);
$surveillances = $stmt->fetchAll();

echo "Surveillances:\n";
foreach ($surveillances as $s) {
    echo "{$s['date']} {$s['time']}: {$s['module']}\n";
}

echo "\nTotal: " . count($surveillances) . " surveillances\n\n";

// Check how many modules were scheduled for Informatique
echo "=== Checking Informatique department schedule ===\n";
$stmt = $db->query("
    SELECT 
        DATE(e.date_heure) as date,
        COUNT(DISTINCT e.id) as exams_scheduled
    FROM examens e
    JOIN modules m ON e.module_id = m.id
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    JOIN departements d ON f.departement_id = d.id
    WHERE d.nom LIKE '%informatique%'
    GROUP BY DATE(e.date_heure)
    ORDER BY date
");

echo "Informatique exams scheduled per day:\n";
while ($row = $stmt->fetch()) {
    echo "{$row['date']}: {$row['exams_scheduled']} exams\n";
}

// Check total available modules
$stmt = $db->query("
    SELECT COUNT(*) as total
    FROM modules m
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    JOIN departements d ON f.departement_id = d.id
    WHERE d.nom LIKE '%informatique%'
    AND sem.nom = 'Semestre 1'
");
$total = $stmt->fetch();

echo "\nTotal modules in Informatique Semestre 1: {$total['total']}\n";
