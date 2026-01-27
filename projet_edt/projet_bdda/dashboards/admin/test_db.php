<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
echo "PHP is working. ";
require_once __DIR__ . '/../../classes/User.php';
echo "User.php included. ";
$db = Database::getInstance()->getConnection();
echo "Database connected. ";
if ($db) echo "Connection object: " . get_class($db);
?>
