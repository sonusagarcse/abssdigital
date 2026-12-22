<?php
// superadmin/logout.php - Sign out Platform Owner independently
require_once __DIR__ . '/../includes/security.php';
unset($_SESSION['super_admin_id'], $_SESSION['super_admin_name']);
if (empty($_SESSION['admin_id']) && empty($_SESSION['teacher_id']) && empty($_SESSION['parent_id'])) {
    session_unset();
    session_destroy();
}
header("Location: login");
exit();
