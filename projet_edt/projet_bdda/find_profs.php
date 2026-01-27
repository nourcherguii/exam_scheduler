<?php
require_once 'classes/Database.php';

$db = Database::getInstance()->getConnection();

// Find professors with surveillances
$stmt = $db->query('
    SELECT p.id, p.nom, p.prenom, a.email, COUNT(ep.id) as count 
    FROM professeurs p 
    LEFT JOIN examens_professeurs ep ON p.id = ep.professeur_id
    LEFT JOIN accounts a ON p.account_id = a.id
    GROUP BY p.id 
    HAVING count > 0 
    ORDER BY count DESC 
    LIMIT 10
');
$profs = $stmt->fetchAll();

echo "Professors with surveillances:\n";
foreach ($profs as $prof) {
    echo "Prof {$prof['id']}: {$prof['nom']} {$prof['prenom']} ({$prof['email']}) - {$prof['count']} surveillances\n";
}
