<?php
// superadmin/blog_categories.php — Super Admin Portal Bridge (keeps /superadmin/blog_categories URL & sidebar)
require_once __DIR__ . '/includes/auth.php';
define('IS_SUPERADMIN_VIEW', true);
chdir(__DIR__ . '/../admin');
require __DIR__ . '/../admin/blog_categories.php';