<?php
require_once 'classes/Database.php';

$db = Database::getInstance()->getConnection();

// Check professor 120's surveillances
$stmt = $db->prepare('
    SELECT 
        DATE(e.date_heure) as date,
        COUNT(DISTINCT e.id) as num_exams,
        GROUP_CONCAT(DISTINCT m.nom ORDER BY TIME(e.date_heure) SEPARATOR " | ") as modules
    FROM examens_professeurs ep
    JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
    JOIN examens e ON eg.examen_id = e.id
    JOIN modules m ON e.module_id = m.id
    WHERE ep.professeur_id = 120
    GROUP BY DATE(e.date_heure)
    ORDER BY date
');
$stmt->execute();
$days = $stmt->fetchAll();

echo "Professor 120 surveillances per day:\n\n";
foreach ($days as $day) {
    echo "{$day['date']}: {$day['num_exams']} exam(s)\n";
    echo "  Modules: {$day['modules']}\n\n";
}

// Check total unique exams
$stmt = $db->prepare('
    SELECT COUNT(DISTINCT e.id) as total
    FROM examens_professeurs ep
    JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
    JOIN examens e ON eg.examen_id = e.id
    WHERE ep.professeur_id = 120
');
$stmt->execute();
$total = $stmt->fetch();
echo "Total unique exams: {$total['total']}\n";
