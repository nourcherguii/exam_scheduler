<?php
/**
 * Script pour importer la base de données umbb_examens.sql
 * 
 * INSTRUCTIONS D'UTILISATION:
 * 1. Assurez-vous que MySQL/MariaDB est installé et en cours d'exécution
 * 2. Modifiez les paramètres de connexion ci-dessous si nécessaire
 * 3. Ouvrez ce fichier dans votre navigateur: http://localhost/projet_bdda/import_database.php
 * 4. Ou exécutez-le via la ligne de commande: php import_database.php
 */

// Configuration de la base de données
$host = 'sql201.infinityfree.com';
$user = 'if0_41006682';
$pass = 'nadanourroum';
$database = 'if0_41006682_projet_bdd_db';
$sql_file = 'umbb_examens.sql';

// Fonction pour afficher les messages
function displayMessage($message, $type = 'info') {
    $colors = [
        'success' => 'green',
        'error' => 'red',
        'info' => 'blue',
        'warning' => 'yellow'
    ];
    $color = $colors[$type] ?? 'blue';
    echo "<div style='padding: 15px; margin: 10px 0; background: {$color}20; border-left: 4px solid {$color}; color: {$color}; border-radius: 4px;'>";
    echo "<strong>" . strtoupper($type) . ":</strong> $message";
    echo "</div>";
}

// Vérifier si le fichier SQL existe
if (!file_exists($sql_file)) {
    displayMessage("Le fichier SQL n'existe pas: $sql_file", 'error');
    die();
}

// Connexion à MySQL
try {
    $pdo = new PDO("mysql:host=$host", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    displayMessage("Connexion à MySQL réussie", 'success');
} catch (PDOException $e) {
    displayMessage("Erreur de connexion: " . $e->getMessage(), 'error');
    die();
}

// Créer la base de données si elle n'existe pas
try {
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    displayMessage("Base de données '$database' créée ou déjà existante", 'success');
} catch (PDOException $e) {
    displayMessage("Erreur lors de la création de la base de données: " . $e->getMessage(), 'error');
    die();
}

// Sélectionner la base de données
try {
    $pdo->exec("USE `$database`");
    displayMessage("Base de données '$database' sélectionnée", 'success');
} catch (PDOException $e) {
    displayMessage("Erreur lors de la sélection de la base de données: " . $e->getMessage(), 'error');
    die();
}

// Lire le fichier SQL
$sql = file_get_contents($sql_file);
if ($sql === false) {
    displayMessage("Impossible de lire le fichier SQL", 'error');
    die();
}

// Supprimer les commentaires et les lignes vides pour optimiser
$sql = preg_replace('/--.*$/m', '', $sql);
$sql = preg_replace('/\/\*.*?\*\//s', '', $sql);

// Diviser en requêtes individuelles
$queries = array_filter(
    array_map('trim', explode(';', $sql)),
    function($query) {
        return !empty($query) && strlen($query) > 10;
    }
);

displayMessage("Nombre de requêtes à exécuter: " . count($queries), 'info');

// Exécuter les requêtes
$success_count = 0;
$error_count = 0;
$errors = [];

try {
    $pdo->beginTransaction();
    
    foreach ($queries as $index => $query) {
        try {
            $pdo->exec($query);
            $success_count++;
            
            // Afficher la progression tous les 100 requêtes
            if (($index + 1) % 100 == 0) {
                displayMessage("Progression: " . ($index + 1) . " / " . count($queries) . " requêtes exécutées", 'info');
            }
        } catch (PDOException $e) {
            $error_count++;
            $errors[] = "Requête #" . ($index + 1) . ": " . $e->getMessage();
            
            // Continuer même en cas d'erreur (certaines erreurs peuvent être normales)
            if (strpos($e->getMessage(), 'already exists') === false && 
                strpos($e->getMessage(), 'Duplicate entry') === false) {
                // Afficher seulement les erreurs importantes
                if ($error_count <= 10) {
                    displayMessage("Erreur requête #" . ($index + 1) . ": " . $e->getMessage(), 'warning');
                }
            }
        }
    }
    
    $pdo->commit();
    
    displayMessage("Import terminé avec succès!", 'success');
    displayMessage("Requêtes réussies: $success_count", 'success');
    
    if ($error_count > 0) {
        displayMessage("Requêtes avec erreurs (peuvent être normales): $error_count", 'warning');
    }
    
    // Vérifier les tables créées
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    displayMessage("Tables créées: " . count($tables) . " (" . implode(', ', $tables) . ")", 'info');
    
} catch (PDOException $e) {
    $pdo->rollBack();
    displayMessage("Erreur critique lors de l'import: " . $e->getMessage(), 'error');
}

// Afficher un résumé final
echo "<hr style='margin: 20px 0;'>";
echo "<h2 style='color: #1e3a8a;'>Résumé de l'importation</h2>";
echo "<p><strong>Fichier SQL:</strong> $sql_file</p>";
echo "<p><strong>Base de données:</strong> $database</p>";
echo "<p><strong>Requêtes exécutées:</strong> $success_count</p>";
echo "<p><strong>Erreurs:</strong> $error_count</p>";
echo "<p><strong>Tables créées:</strong> " . count($tables ?? []) . "</p>";

if (isset($tables) && count($tables) > 0) {
    echo "<h3 style='color: #1e3a8a; margin-top: 20px;'>Tables disponibles:</h3>";
    echo "<ul>";
    foreach ($tables as $table) {
        $count = $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        echo "<li><strong>$table</strong>: $count enregistrements</li>";
    }
    echo "</ul>";
}

echo "<hr style='margin: 20px 0;'>";
echo "<p style='color: green; font-weight: bold;'>✅ L'importation est terminée! Vous pouvez maintenant utiliser l'application.</p>";
echo "<p><a href='index.php' style='display: inline-block; padding: 10px 20px; background: #1e3a8a; color: white; text-decoration: none; border-radius: 5px; margin-top: 10px;'>Aller à la page d'accueil</a></p>";

?>
