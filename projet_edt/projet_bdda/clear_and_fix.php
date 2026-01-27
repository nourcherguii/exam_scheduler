<?php
require_once 'classes/Database.php';

$db = Database::getInstance()->getConnection();

echo "=== STEP 1: Delete all existing exams ===\n";
$stmt = $db->query('DELETE FROM examens');
echo "✓ Deleted all exams\n\n";

echo "=== STEP 2: Check module names ===\n";
$stmt = $db->query('
    SELECT 
        m.id,
        m.nom,
        d.nom as dept_nom,
        n.nom as niveau_nom
    FROM modules m
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    JOIN departements d ON f.departement_id = d.id
    WHERE m.nom NOT LIKE "%_@%"
    LIMIT 20
');

$need_rename = [];
while ($row = $stmt->fetch()) {
    $need_rename[] = $row;
    echo "Module {$row['id']}: {$row['nom']} ({$row['dept_nom']}, {$row['niveau_nom']}) - NEEDS RENAMING\n";
}

if (empty($need_rename)) {
    echo "\n✓ All modules already have correct names!\n";
} else {
    echo "\n=== STEP 3: Fix module names for ALL departments ===\n";
    
    $stmt = $db->prepare("
        UPDATE modules m
        JOIN semestres sem ON m.semestre_id = sem.id
        JOIN specialites spec ON sem.specialite_id = spec.id
        JOIN niveaux n ON spec.niveau_id = n.id
        JOIN formations f ON n.formation_id = f.id
        JOIN departements d ON f.departement_id = d.id
        SET m.nom = CONCAT(
            m.nom,
            '_@',
            COALESCE(d.code, UPPER(LEFT(d.nom, 4))),
            '_@',
            n.nom
        )
        WHERE m.nom NOT LIKE '%_@%'
    ");
    
    $stmt->execute();
    $updated = $stmt->rowCount();
    echo "✓ Updated {$updated} module names\n";
}

echo "\n=== STEP 4: Verify new names ===\n";
$stmt = $db->query('
    SELECT m.nom, d.nom as dept, n.nom as niveau
    FROM modules m
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    JOIN departements d ON f.departement_id = d.id
    LIMIT 10
');

echo "Sample module names:\n";
while ($row = $stmt->fetch()) {
    echo "  - {$row['nom']} ({$row['dept']}, {$row['niveau']})\n";
}

echo "\n✅ DONE! Now go to Responsable Examens dashboard and regenerate the schedule.\n";
