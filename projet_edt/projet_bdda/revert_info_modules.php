<?php
require_once 'classes/Database.php';

$db = Database::getInstance()->getConnection();

echo "=== STEP 1: Revert Informatique module names ===\n";
$stmt = $db->prepare("
    UPDATE modules m
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    JOIN departements d ON f.departement_id = d.id
    SET m.nom = SUBSTRING_INDEX(m.nom, '_@INFO_@', 1)
    WHERE d.nom LIKE '%informatique%'
    AND m.nom LIKE '%_@INFO_@%'
");

$stmt->execute();
$updated = $stmt->rowCount();
echo "✓ Reverted $updated Informatique module names\n\n";

echo "=== STEP 2: Check sample module names ===\n";
$stmt = $db->query("
    SELECT m.nom, d.nom as dept, n.nom as niveau
    FROM modules m
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    JOIN departements d ON f.departement_id = d.id
    WHERE d.nom LIKE '%informatique%'
    LIMIT 5
");

echo "Informatique modules (reverted):\n";
while ($row = $stmt->fetch()) {
    echo "  - {$row['nom']} ({$row['niveau']})\n";
}

$stmt = $db->query("
    SELECT m.nom, d.nom as dept, n.nom as niveau
    FROM modules m
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    JOIN departements d ON f.departement_id = d.id
    WHERE d.nom LIKE '%chimie%'
    LIMIT 5
");

echo "\nChimie modules (keep suffix):\n";
while ($row = $stmt->fetch()) {
    echo "  - {$row['nom']} ({$row['niveau']})\n";
}

echo "\n=== STEP 3: Delete all exams to regenerate ===\n";
$stmt = $db->query('DELETE FROM examens');
echo "✓ Deleted all exams\n\n";

echo "✅ DONE! Now regenerate the schedule.\n";
