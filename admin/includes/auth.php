<?php
// admin/includes/auth.php - Strict Admin Session Authorization Gatekeeper

// When invoked from Counselor or Super Admin module bridge, session & permissions are already validated
if (defined('IS_COUNSELOR_VIEW') || defined('IS_SUPERADMIN_VIEW')) {
    return;
}

require_once __DIR__ . '/../../includes/security.php';
require_once __DIR__ . '/../../includes/auth_helper.php';
require_once __DIR__ . '/../../config/db.php';

$conn = getDB();

// 1. Auto-restore admin session from persistent cookie if available
verify_and_restore_admin_session();

// 2. STRICT GATEKEEPER: Admin panel is exclusively for Administrator or Super Admin accounts
if ((!isset($_SESSION['admin_id']) || (int)$_SESSION['admin_id'] <= 0) && empty($_SESSION['super_admin_id'])) {
    // If a counselor is logged in, redirect them strictly to their own Counselor Panel
    if (isset($_SESSION['counselor_id']) && (int)$_SESSION['counselor_id'] > 0) {
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $counselor_path = (strpos($host, 'localhost') !== false) ? '/abss/counselor/dashboard.php' : '/counselor/dashboard.php';
        header("Location: $counselor_path");
        exit();
    }

    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $login_path = (strpos($host, 'localhost') !== false) ? '/abss/admin/login' : '/admin/login';
    header("Location: $login_path");
    exit();
}

// 3. Multi-Tenant SaaS Lifecycle Gate (Approval -> Demo Trial -> Hold & Pay -> Auto-Delete)
$current_tid = (int)($_SESSION['tenant_id'] ?? 1);
if ($current_tid > 1 && function_exists('sync_saas_tenant_lifecycle')) {
    sync_saas_tenant_lifecycle($conn, $current_tid);
}

$cur_script = basename($_SERVER['PHP_SELF']);
$allowed_status_scripts = ['account_status.php', 'verify_saas_payment.php', 'logout.php'];
if ($current_tid > 1 && empty($_SESSION['super_admin_id']) && !in_array($cur_script, $allowed_status_scripts, true)) {
    if (function_exists('get_saas_table_exists') && get_saas_table_exists($conn, 'saas_tenants')) {
        $st_q = $conn->prepare("SELECT subscription_status FROM saas_tenants WHERE id = ? LIMIT 1");
        if ($st_q) {
            $st_q->bind_param("i", $current_tid);
            $st_q->execute();
            $st_row = $st_q->get_result()->fetch_assoc();
            $st_q->close();

            if (!$st_row) {
                session_destroy();
                $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $login_path = (strpos($host, 'localhost') !== false) ? '/abss/admin/login?deleted=1' : '/admin/login?deleted=1';
                header("Location: $login_path");
                exit();
            }

            if (in_array($st_row['subscription_status'], ['pending', 'hold', 'suspended', 'expired'], true)) {
                $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $status_path = (strpos($host, 'localhost') !== false) ? '/abss/branch/account_status' : '/branch/account_status';
                header("Location: $status_path");
                exit();
            }
        }
    }
}
?>
