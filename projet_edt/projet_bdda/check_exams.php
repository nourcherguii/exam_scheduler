<?php
require_once 'classes/Database.php';

$db = Database::getInstance()->getConnection();

$stmt = $db->query('
    SELECT e.id, e.module_id, e.date_heure, m.nom, m.semestre_id, sem.nom as sem_nom 
    FROM examens e 
    JOIN modules m ON e.module_id = m.id 
    JOIN semestres sem ON m.semestre_id = sem.id 
    WHERE e.id IN (680,684,688,692,696)
    ORDER BY e.date_heure
');

echo "Checking if these are duplicate exams or different modules:\n\n";
while($r = $stmt->fetch()) {
    echo "Exam {$r['id']}: Module {$r['module_id']} - {$r['nom']} (Semestre: {$r['sem_nom']}) at {$r['date_heure']}\n";
}
