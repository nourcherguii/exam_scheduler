<?php
require_once 'classes/Database.php';

$db = Database::getInstance()->getConnection();

// Check when the exams were created
$stmt = $db->query('
    SELECT 
        DATE(e.date_heure) as exam_date,
        sem.nom as semestre,
        n.nom as niveau,
        COUNT(*) as exam_count,
        GROUP_CONCAT(DISTINCT m.nom ORDER BY m.nom SEPARATOR ", ") as modules
    FROM examens e
    JOIN modules m ON e.module_id = m.id
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    WHERE DATE(e.date_heure) >= "2026-01-21"
    GROUP BY DATE(e.date_heure), sem.nom, n.nom
    ORDER BY exam_date, n.nom, sem.nom
    LIMIT 20
');

echo "Current exam schedule by date, niveau, and semester:\n\n";
while ($row = $stmt->fetch()) {
    echo "{$row['exam_date']} | {$row['niveau']} {$row['semestre']}: {$row['exam_count']} exams\n";
}

// Check how many professors are being used
echo "\n\nProfessors and their total surveillances:\n";
$stmt = $db->query('
    SELECT 
        p.id,
        p.nom,
        p.prenom,
        COUNT(DISTINCT e.id) as total_exams,
        GROUP_CONCAT(DISTINCT DATE(e.date_heure) ORDER BY e.date_heure SEPARATOR ", ") as dates
    FROM professeurs p
    JOIN examens_professeurs ep ON p.id = ep.professeur_id
    JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
    JOIN examens e ON eg.examen_id = e.id
    GROUP BY p.id
    ORDER BY total_exams DESC
    LIMIT 10
');

while ($row = $stmt->fetch()) {
    echo "{$row['nom']} {$row['prenom']}: {$row['total_exams']} exams on dates: {$row['dates']}\n";
}
