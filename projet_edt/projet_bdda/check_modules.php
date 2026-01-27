<?php
require_once 'classes/Database.php';

$db = Database::getInstance()->getConnection();

// Check how many modules exist per semester
echo "Modules per semester:\n\n";
$stmt = $db->query('
    SELECT 
        sem.nom as semester,
        n.nom as niveau,
        d.nom as dept,
        COUNT(m.id) as module_count,
        GROUP_CONCAT(m.nom ORDER BY m.nom SEPARATOR ", ") as modules
    FROM semestres sem
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    JOIN departements d ON f.departement_id = d.id
    LEFT JOIN modules m ON sem.id = m.semestre_id
    WHERE d.nom LIKE "%chimie%" OR d.nom LIKE "%physique%"
    GROUP BY sem.id
    ORDER BY d.nom, n.nom, sem.nom
    LIMIT 20
');

while ($row = $stmt->fetch()) {
    echo "{$row['dept']} - {$row['niveau']} - {$row['semester']}: {$row['module_count']} modules\n";
    if ($row['module_count'] > 0 && $row['module_count'] <= 5) {
        echo "  → {$row['modules']}\n";
    }
}

// Check how many exams were actually created
echo "\n\nExams created per semester:\n";
$stmt = $db->query('
    SELECT 
        sem.nom as semester,
        n.nom as niveau,
        d.nom as dept,
        COUNT(DISTINCT e.id) as exam_count
    FROM examens e
    JOIN modules m ON e.module_id = m.id
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    JOIN departements d ON f.departement_id = d.id
    WHERE d.nom LIKE "%chimie%" OR d.nom LIKE "%physique%"
    GROUP BY sem.id
    ORDER BY d.nom, n.nom, sem.nom
');

while ($row = $stmt->fetch()) {
    echo "{$row['dept']} - {$row['niveau']} - {$row['semester']}: {$row['exam_count']} exams created\n";
}
