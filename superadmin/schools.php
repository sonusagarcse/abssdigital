<?php
// superadmin/schools.php — Super Admin Portal Bridge (keeps /superadmin/schools URL & sidebar)
require_once __DIR__ . '/includes/auth.php';
define('IS_SUPERADMIN_VIEW', true);
chdir(__DIR__ . '/../admin');
require __DIR__ . '/../admin/schools.php';