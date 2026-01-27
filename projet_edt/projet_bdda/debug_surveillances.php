<?php
require_once 'classes/Database.php';

$db = Database::getInstance()->getConnection();

// Use professor 120 who has surveillances
$prof_id = 120;

echo "Professor ID: $prof_id\n\n";

// Check examens_professeurs entries for this professor
$stmt = $db->prepare('
    SELECT 
        ep.id as ep_id,
        ep.examens_groupe_id,
        ep.professeur_id,
        eg.examen_id,
        eg.groupe_id,
        eg.batiment_id,
        DATE(e.date_heure) as date,
        TIME(e.date_heure) as time,
        m.nom as module_nom,
        b.nom as batiment_nom
    FROM examens_professeurs ep
    JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
    JOIN examens e ON eg.examen_id = e.id
    JOIN modules m ON e.module_id = m.id
    JOIN batiments b ON eg.batiment_id = b.id
    WHERE ep.professeur_id = ?
    ORDER BY e.date_heure
');
$stmt->execute([$prof_id]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Total surveillance entries in examens_professeurs: " . count($rows) . "\n\n";

// Group by date to see daily count
$by_date = [];
foreach ($rows as $row) {
    $date = $row['date'];
    if (!isset($by_date[$date])) {
        $by_date[$date] = [];
    }
    $by_date[$date][] = $row;
}

echo "Surveillances per day:\n";
foreach ($by_date as $date => $items) {
    echo "\n$date: " . count($items) . " surveillances\n";
    foreach ($items as $item) {
        echo "  - EP_ID:{$item['ep_id']}, Exam:{$item['examen_id']}, Time:{$item['time']}, Module:{$item['module_nom']}, Room:{$item['batiment_nom']}, Group:{$item['groupe_id']}\n";
    }
}

// Check distinct exams
echo "\n\nDistinct exams this professor supervises:\n";
$stmt = $db->prepare('
    SELECT DISTINCT
        e.id as examen_id,
        DATE(e.date_heure) as date,
        TIME(e.date_heure) as time,
        m.nom as module_nom,
        COUNT(DISTINCT eg.id) as num_groupe_assignments
    FROM examens_professeurs ep
    JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
    JOIN examens e ON eg.examen_id = e.id
    JOIN modules m ON e.module_id = m.id
    WHERE ep.professeur_id = ?
    GROUP BY e.id
    ORDER BY e.date_heure
');
$stmt->execute([$prof_id]);
$distinct_exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Distinct exams: " . count($distinct_exams) . "\n";
foreach ($distinct_exams as $exam) {
    echo "  - Exam {$exam['examen_id']}: {$exam['date']} {$exam['time']} - {$exam['module_nom']} ({$exam['num_groupe_assignments']} group assignments)\n";
}
