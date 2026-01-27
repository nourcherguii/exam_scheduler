<?php
require_once __DIR__ . '/classes/Database.php';

$db = Database::getInstance()->getConnection();

// Summary by type
$stmt = $db->query("SELECT type, COUNT(*) as count, SUM(capacite) as total_capacity FROM batiments GROUP BY type");
echo "\n";
echo str_repeat("=", 80) . "\n";
echo "BÂTIMENTS DISPONIBLES\n";
echo str_repeat("=", 80) . "\n\n";

foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    echo str_pad(strtoupper($r['type']), 15) . 
         str_pad($r['count'] . ' bâtiment(s)', 20) . 
         'Capacité totale: ' . $r['total_capacity'] . " places\n";
}

// Details
echo "\n" . str_repeat("-", 80) . "\n";
echo "DÉTAILS:\n";
echo str_repeat("-", 80) . "\n";
echo str_pad("Nom", 35) . str_pad("Type", 15) . "Capacité\n";
echo str_repeat("-", 80) . "\n";

$stmt2 = $db->query("SELECT nom, type, capacite FROM batiments ORDER BY type, capacite DESC");
foreach($stmt2->fetchAll(PDO::FETCH_ASSOC) as $b) {
    echo str_pad($b['nom'], 35) . 
         str_pad("(" . $b['type'] . ")", 15) . 
         $b['capacite'] . " places\n";
}

echo str_repeat("=", 80) . "\n\n";
