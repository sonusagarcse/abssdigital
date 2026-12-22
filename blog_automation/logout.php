<?php
// blog_automation/logout.php
require_once __DIR__ . '/../includes/security.php';

unset(
    $_SESSION['blog_auto_user_id'],
    $_SESSION['blog_auto_username'],
    $_SESSION['blog_auto_name']
);

$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$login_path = (strpos($host, 'localhost') !== false) ? '/abss/blog_automation/login' : '/blog_automation/login';
header("Location: $login_path");
exit();
?>
