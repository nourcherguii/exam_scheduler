<?php
require_once 'classes/Database.php';

$db = Database::getInstance()->getConnection();

// Find professors with most surveillances per day
echo "Professors with most surveillances PER DAY:\n\n";
$stmt = $db->query('
    SELECT 
        p.id,
        p.nom,
        p.prenom,
        DATE(e.date_heure) as date,
        COUNT(DISTINCT e.id) as exams_this_day,
        GROUP_CONCAT(DISTINCT TIME(e.date_heure) ORDER BY e.date_heure SEPARATOR ", ") as times
    FROM professeurs p
    JOIN examens_professeurs ep ON p.id = ep.professeur_id
    JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
    JOIN examens e ON eg.examen_id = e.id
    GROUP BY p.id, DATE(e.date_heure)
    HAVING exams_this_day >= 2
    ORDER BY exams_this_day DESC, date
    LIMIT 10
');

$found = false;
while ($row = $stmt->fetch()) {
    $found = true;
    echo "Prof {$row['id']}: {$row['nom']} {$row['prenom']}\n";
    echo "  {$row['date']}: {$row['exams_this_day']} exams at times: {$row['times']}\n\n";
}

if (!$found) {
    echo "NO professors have more than 1 exam on the same day!\n\n";
}

// Check total distribution
echo "Total exams per professor:\n";
$stmt = $db->query('
    SELECT 
        p.id,
        p.nom,
        p.prenom,
        COUNT(DISTINCT e.id) as total_exams
    FROM professeurs p
    JOIN examens_professeurs ep ON p.id = ep.professeur_id
    JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
    JOIN examens e ON eg.examen_id = e.id
    GROUP BY p.id
    ORDER BY total_exams DESC
    LIMIT 10
');

while ($row = $stmt->fetch()) {
    echo "{$row['nom']} {$row['prenom']}: {$row['total_exams']} exams total\n";
}
