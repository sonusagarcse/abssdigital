<?php
// blog_automation/includes/auth.php - Standalone Blog Automation Panel Gatekeeper
require_once __DIR__ . '/../../includes/security.php';
require_once __DIR__ . '/../../config/db.php';

$conn = getDB();

if (!isset($_SESSION['blog_auto_user_id']) || (int)$_SESSION['blog_auto_user_id'] <= 0) {
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $login_path = (strpos($host, 'localhost') !== false) ? '/abss/blog_automation/login' : '/blog_automation/login';
    header("Location: $login_path");
    exit();
}
?>
