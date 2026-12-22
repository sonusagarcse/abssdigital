<?php
// superadmin/gallery.php — Super Admin Portal Bridge (keeps /superadmin/gallery URL & sidebar)
require_once __DIR__ . '/includes/auth.php';
define('IS_SUPERADMIN_VIEW', true);
chdir(__DIR__ . '/../admin');
require __DIR__ . '/../admin/gallery.php';