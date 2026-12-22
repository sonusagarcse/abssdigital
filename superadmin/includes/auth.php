<?php
// superadmin/includes/auth.php - Platform Owner Authorization Guard
require_once __DIR__ . '/../../includes/security.php';
require_once __DIR__ . '/../../config/db.php';

$conn = getDB();

if (empty($_SESSION['super_admin_id']) || (int)$_SESSION['super_admin_id'] <= 0) {
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $base = (strpos($host, 'localhost') !== false) ? '/abss' : '';
    header("Location: $base/superadmin/login");
    exit();
}
