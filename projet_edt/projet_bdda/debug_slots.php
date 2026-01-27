<?php
require_once 'd:/htdocs/Porjet/classes/Database.php';

$db = Database::getInstance()->getConnection();

echo "=== EXAMS PER DAY/TIME ===\n";
$stmt = $db->query("
    SELECT DATE(date_heure) as exam_date, TIME(date_heure) as exam_time, COUNT(*) as exam_count
    FROM examens 
    GROUP BY DATE(date_heure), TIME(date_heure) 
    ORDER BY exam_date, exam_time 
    LIMIT 50
");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $row) {
    echo $row['exam_date'] . ' ' . $row['exam_time'] . ' -> ' . $row['exam_count'] . " exams\n";
}

echo "\n=== PROFESSOR SURVEILLANCE COUNTS ===\n";
$stmt = $db->query("
    SELECT p.id, p.nom, p.prenom, COUNT(DISTINCT e.id) as surv_count
    FROM professeurs p
    LEFT JOIN examens_professeurs ep ON p.id = ep.professeur_id
    LEFT JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
    LEFT JOIN examens e ON eg.examen_id = e.id
    WHERE p.departement_id = 1
    GROUP BY p.id
    ORDER BY surv_count DESC
    LIMIT 20
");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $row) {
    echo $row['nom'] . ' ' . $row['prenom'] . ' (ID:' . $row['id'] . ') -> ' . $row['surv_count'] . " surveillances\n";
}

echo "\n=== CHECK FOR DUPLICATE ASSIGNMENTS (same prof, same time) ===\n";
$stmt = $db->query("
    SELECT 
        p.id, p.nom, p.prenom, 
        e.date_heure,
        COUNT(DISTINCT eg.batiment_id) as room_count,
        GROUP_CONCAT(DISTINCT b.nom) as rooms
    FROM professeurs p
    JOIN examens_professeurs ep ON p.id = ep.professeur_id
    JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
    JOIN examens e ON eg.examen_id = e.id
    JOIN batiments b ON eg.batiment_id = b.id
    GROUP BY p.id, e.date_heure
    HAVING room_count > 1
    LIMIT 20
");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (empty($rows)) {
    echo "No duplicate assignments found!\n";
} else {
    foreach ($rows as $row) {
        echo "CONFLICT: " . $row['nom'] . ' ' . $row['prenom'] . ' at ' . $row['date_heure'] . ' in ' . $row['room_count'] . " rooms: " . $row['rooms'] . "\n";
    }
}
