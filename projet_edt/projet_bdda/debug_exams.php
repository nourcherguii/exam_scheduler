<?php
require_once __DIR__ . '/classes/Database.php';
$db = Database::getInstance()->getConnection();

// Check all exams on 2026-01-21 and their time slots
$stmt = $db->query("
    SELECT 
        e.id,
        m.nom as module,
        DATE(e.date_heure) as date,
        TIME(e.date_heure) as time,
        b.nom as batiment,
        b.type,
        GROUP_CONCAT(DISTINCT CONCAT(p.prenom, ' ', p.nom) SEPARATOR ', ') as profs
    FROM examens e
    JOIN modules m ON e.module_id = m.id
    JOIN examens_groupes eg ON e.id = eg.examen_id
    JOIN batiments b ON eg.batiment_id = b.id
    LEFT JOIN examens_professeurs ep ON eg.id = ep.examens_groupe_id
    LEFT JOIN professeurs p ON ep.professeur_id = p.id
    WHERE DATE(e.date_heure) = '2026-01-21'
    GROUP BY e.id, m.nom, e.date_heure, b.id, b.nom, b.type
    ORDER BY TIME(e.date_heure), e.id
");
$exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "=== EXAMS ON 2026-01-21 ===\n\n";
$current_time = '';
foreach ($exams as $exam) {
    if ($exam['time'] !== $current_time) {
        $current_time = $exam['time'];
        echo "\n--- TIME SLOT: {$current_time} ---\n";
    }
    echo "{$exam['module']} | {$exam['batiment']} ({$exam['type']}) | Profs: {$exam['profs']}\n";
}

// Count surveillances per professor
echo "\n\n=== PROFESSOR SURVEILLANCE COUNT (2026-01-21) ===\n";
$stmt = $db->query("
    SELECT 
        p.nom, p.prenom,
        COUNT(DISTINCT e.id) as surveillance_count
    FROM professeurs p
    JOIN examens_professeurs ep ON p.id = ep.professeur_id
    JOIN examens_groupes eg ON ep.examens_groupe_id = eg.id
    JOIN examens e ON eg.examen_id = e.id
    WHERE DATE(e.date_heure) = '2026-01-21'
    GROUP BY p.id, p.nom, p.prenom
    ORDER BY surveillance_count DESC
");
$profs = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($profs as $prof) {
    echo "{$prof['prenom']} {$prof['nom']}: {$prof['surveillance_count']} surveillances\n";
}
