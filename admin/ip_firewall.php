<?php
// admin/ip_firewall.php — Moved to Super Admin Platform Panel
require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['super_admin_id'])) {
    header("Location: ../superadmin/ip_firewall");
} else {
    header("Location: ../branch/dashboard");
}
exit();
