<?php
require_once __DIR__ . '/classes/Database.php';

// Generate bcrypt hash for password "1234"
$password = '1234';
$hash = password_hash($password, PASSWORD_BCRYPT);

echo "Generated hash for password '1234':\n";
echo $hash . "\n\n";

// Verify the hash works
if (password_verify($password, $hash)) {
    echo "✓ Hash verification successful!\n\n";
} else {
    echo "✗ Hash verification failed!\n";
    exit(1);
}

// Update all accounts
$db = Database::getInstance()->getConnection();

try {
    $stmt = $db->prepare("UPDATE accounts SET password = ? WHERE is_active = 1");
    $stmt->execute([$hash]);
    
    $affected = $stmt->rowCount();
    echo "✓ Successfully updated $affected account(s) with password '1234'\n";
    echo "\nYou can now login with:\n";
    echo "- Any email/username from accounts table\n";
    echo "- Password: 1234\n";
    
} catch (Exception $e) {
    echo "✗ Error updating passwords: " . $e->getMessage() . "\n";
    exit(1);
}
