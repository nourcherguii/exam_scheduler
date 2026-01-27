<?php
require_once __DIR__ . '/classes/Database.php';
$db = Database::getInstance()->getConnection();

// Check which semesters/specialites are scheduled on 2026-01-21
$stmt = $db->query("
    SELECT DISTINCT
        TIME(e.date_heure) as time,
        m.nom as module,
        s.nom as semestre,
        sp.nom as specialite,
        n.nom as niveau
    FROM examens e
    JOIN modules m ON e.module_id = m.id
    JOIN semestres s ON m.semestre_id = s.id
    JOIN specialites sp ON s.specialite_id = sp.id
    JOIN niveaux n ON sp.niveau_id = n.id
    WHERE DATE(e.date_heure) = '2026-01-21'
    ORDER BY TIME(e.date_heure), s.id
");
$exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "=== WHICH SEMESTERS ARE AT EACH TIME SLOT ===\n\n";
$current_time = '';
foreach ($exams as $exam) {
    if ($exam['time'] !== $current_time) {
        $current_time = $exam['time'];
        echo "\n--- {$current_time} ---\n";
    }
    echo "{$exam['module']} | {$exam['semestre']} | {$exam['specialite']} | {$exam['niveau']}\n";
}

// Check which professors are from which department
echo "\n\n=== PROFESSORS BY DEPARTMENT ===\n";
$stmt = $db->query("
    SELECT p.nom, p.prenom, d.nom as dept
    FROM professeurs p
    JOIN departements d ON p.departement_id = d.id
    ORDER BY d.nom, p.nom
    LIMIT 50
");
$profs = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($profs as $prof) {
    echo "{$prof['dept']}: {$prof['prenom']} {$prof['nom']}\n";
}
