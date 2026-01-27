<?php
require_once 'classes/Database.php';

$db = Database::getInstance()->getConnection();

// Update module names to include department and niveau
// Format: ModuleName_@DEPTCODE_@NIVEAU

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
    WHERE d.nom LIKE '%chimie%' 
       OR d.nom LIKE '%physique%'
       AND m.nom NOT LIKE '%_@%'  -- Don't update already updated modules
");

$stmt->execute();
$updated = $stmt->rowCount();

echo "✓ Updated $updated module names\n";
echo "Format: ModuleName_@DEPTCODE_@NIVEAU\n\n";

// Show sample results
$stmt = $db->query("
    SELECT DISTINCT m.nom, d.nom as dept_nom, n.nom as niveau_nom
    FROM modules m
    JOIN semestres sem ON m.semestre_id = sem.id
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    JOIN departements d ON f.departement_id = d.id
    WHERE (d.nom LIKE '%chimie%' OR d.nom LIKE '%physique%')
    AND m.nom LIKE '%_@%'
    LIMIT 10
");

echo "Sample updated modules:\n";
while ($row = $stmt->fetch()) {
    echo "  - {$row['nom']} ({$row['dept_nom']}, {$row['niveau_nom']})\n";
}
