<?php
// superadmin/syllabus.php — Super Admin Syllabus Manager Bridge
require_once __DIR__ . '/includes/auth.php';
define('IS_SUPERADMIN_VIEW', true);
chdir(__DIR__ . '/../admin');
require __DIR__ . '/../admin/syllabus.php';
