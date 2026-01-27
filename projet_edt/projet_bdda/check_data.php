<?php
require_once __DIR__ . '/classes/Database.php';

$db = Database::getInstance()->getConnection();

// Check data for Informatique department (ID=1)
$stmt = $db->prepare("
    SELECT 
        n.nom as niveau,
        spec.nom as specialite,
        sem.nom as semestre,
        sem.id as semestre_id,
        (SELECT COUNT(*) FROM modules m WHERE m.semestre_id = sem.id) as modules_count,
        (SELECT COUNT(*) FROM groupes g 
         JOIN sections sec ON g.section_id = sec.id 
         WHERE sec.specialite_id = spec.id) as groups_count
    FROM semestres sem
    JOIN specialites spec ON sem.specialite_id = spec.id
    JOIN niveaux n ON spec.niveau_id = n.id
    JOIN formations f ON n.formation_id = f.id
    WHERE f.departement_id = 1
    ORDER BY n.nom, spec.nom, sem.nom
");
$stmt->execute();
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "\n";
echo str_repeat("=", 100) . "\n";
echo "DIAGNOSTIC: État des données pour le département Informatique\n";
echo str_repeat("=", 100) . "\n\n";

echo str_pad("Niveau", 8) . str_pad("Spécialité", 40) . str_pad("Semestre", 18) . str_pad("Modules", 10) . str_pad("Groupes", 10) . "État\n";
echo str_repeat("-", 100) . "\n";

$ready_count = 0;
$missing_data = 0;

foreach ($results as $r) {
    $has_modules = $r['modules_count'] > 0;
    $has_groups = $r['groups_count'] > 0;
    
    if ($has_modules && $has_groups) {
        $status = "✓ PRÊT";
        $ready_count++;
    } else {
        $status = "✗ MANQUE: ";
        if (!$has_modules && !$has_groups) {
            $status .= "Modules ET Groupes";
        } elseif (!$has_modules) {
            $status .= "Modules";
        } else {
            $status .= "Groupes";
        }
        $missing_data++;
    }
    
    echo str_pad($r['niveau'], 8) . 
         str_pad($r['specialite'], 40) . 
         str_pad($r['semestre'], 18) . 
         str_pad($r['modules_count'], 10) . 
         str_pad($r['groups_count'], 10) . 
         $status . "\n";
}

echo str_repeat("-", 100) . "\n";
echo "\nRÉSUMÉ:\n";
echo "  ✓ Semestres prêts: $ready_count\n";
echo "  ✗ Semestres incomplets: $missing_data\n";
echo "\nPour générer des examens, chaque semestre doit avoir:\n";
echo "  1. Des MODULES (table 'modules')\n";
echo "  2. Des GROUPES (table 'groupes' + 'sections')\n";
echo str_repeat("=", 100) . "\n\n";
