<?php
session_start();
echo "Session Data:<br>";
print_r($_SESSION);
require_once __DIR__ . '/../../classes/User.php';
if (isset($_SESSION['user_id'])) {
    $user = new AdminUser($_SESSION['user_id'], $_SESSION['email'], $_SESSION['role']);
    $profile = $user->getStaffProfileData();
    echo "<br><br>Profile Data:<br>";
    var_dump($profile);
}
?>
