<?php
// superadmin/platform_settings.php — Global SMTP Email & Firebase FCM Infrastructure (Super Admin Only)
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/tenant_helper.php';
require_once __DIR__ . '/../config/firebase.php';

$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_platform_settings'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_msg = "Security token expired. Please refresh and try again.";
    } else {
        // 1. Optional Firebase service-account.json upload
        if (!empty($_FILES['service_account_json']['name']) && $_FILES['service_account_json']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['service_account_json']['name'], PATHINFO_EXTENSION));
            if ($ext !== 'json') {
                $error_msg = "Service account file must be a .json file.";
            } else {
                $raw_json = @file_get_contents($_FILES['service_account_json']['tmp_name']);
                $parsed = json_decode((string)$raw_json, true);
                if (!$parsed || empty($parsed['project_id']) || empty($parsed['private_key']) || empty($parsed['client_email'])) {
                    $error_msg = "Invalid Firebase service-account.json (missing project_id, private_key, or client_email).";
                } else {
                    @file_put_contents(__DIR__ . '/../config/service-account.json', $raw_json);
                    savePlatformSetting('firebase_service_account_json', $raw_json, $conn);
                    savePlatformSetting('firebase_project_id', trim((string)$parsed['project_id']), $conn);
                }
            }
        }

        if ($error_msg === '') {
            $allowed_keys = [
                'firebase_project_id',
                'firebase_sender_id',
                'firebase_api_key',
                'firebase_app_id',
                'firebase_vapid_key',
                'fcm_api_secret',
                'smtp_host',
                'smtp_port',
                'smtp_username',
                'smtp_password',
                'smtp_encryption',
            ];
            if (!empty($_POST['settings']) && is_array($_POST['settings'])) {
                foreach ($allowed_keys as $k) {
                    if (array_key_exists($k, $_POST['settings'])) {
                        $val = trim((string)$_POST['settings'][$k]);
                        if ($k === 'smtp_encryption' && !in_array($val, ['tls', 'ssl', 'none'], true)) {
                            $val = 'tls';
                        }
                        savePlatformSetting($k, $val, $conn);
                    }
                }
            }
            $success_msg = "Platform SMTP & Firebase settings saved and applied to all branches!";
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_smtp_btn'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_msg = "Security token expired.";
    } else {
        $test_to = trim($_POST['test_email'] ?? '');
        if (!filter_var($test_to, FILTER_VALIDATE_EMAIL)) {
            $error_msg = "Please enter a valid recipient email address for the test.";
        } else {
            require_once __DIR__ . '/../includes/mail_helper.php';
            $sent = send_smtp_email($test_to, 'ABSS SaaS Platform — SMTP Test', '<p>Your global platform SMTP email configuration is working properly.</p>');
            if ($sent) {
                $success_msg = "Test email dispatched successfully to " . htmlspecialchars($test_to) . ".";
            } else {
                $error_msg = "Test email dispatch failed. Please verify SMTP host, port, encryption, username, and password.";
            }
        }
    }
}

$settings = getPlatformSettings($conn);
$saData = function_exists('getFirebaseServiceAccountData') ? getFirebaseServiceAccountData() : null;
$fcm_configured = !empty($saData['private_key']) && !empty($saData['client_email']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>SMTP &amp; Firebase | Super Admin Console</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <style>
        .fg { margin-bottom: 14px; }
        .sa-fcm-status {
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 0.82rem;
            font-weight: 700;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
    </style>
</head>
<body>
    <div class="sa-layout">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <main class="sa-main">
            <div class="sa-topbar">
                <div class="sa-topbar-left">
                    <button type="button" class="sa-menu-btn" onclick="toggleSaSidebar()"><i class="fas fa-bars"></i></button>
                    <div class="sa-page-heading">
                        <h1>Global SMTP &amp; Firebase Push</h1>
                        <p>Manage centralized mail server and Firebase HTTP v1 credentials for all school branches</p>
                    </div>
                </div>
                <div class="sa-topbar-right">
                    <div class="sa-user-pill">
                        <span class="sa-user-avatar"><i class="fas fa-crown"></i></span>
                        <span><?php echo htmlspecialchars($_SESSION['super_admin_name'] ?? 'Super Admin'); ?></span>
                    </div>
                </div>
            </div>

            <?php if ($success_msg): ?>
                <div class="sa-alert sa-alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="sa-alert sa-alert-error"><i class="fas fa-circle-exclamation"></i> <?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(get_csrf_token()); ?>">

                <div class="sa-grid-2">
                    <!-- SMTP Email Configuration -->
                    <div class="sa-card">
                        <div class="sa-card-header">
                            <h2 class="sa-card-title"><i class="fas fa-envelope-open-text" style="color:#6366f1;"></i> Global SMTP Email Server</h2>
                        </div>
                        <div class="sa-grid-2">
                            <div class="fg">
                                <label class="sa-label">SMTP Host</label>
                                <input class="sa-input" type="text" name="settings[smtp_host]" value="<?php echo htmlspecialchars($settings['smtp_host'] ?? ''); ?>" placeholder="smtp.gmail.com">
                            </div>
                            <div class="fg">
                                <label class="sa-label">SMTP Port</label>
                                <input class="sa-input" type="number" name="settings[smtp_port]" value="<?php echo htmlspecialchars($settings['smtp_port'] ?? '587'); ?>" placeholder="587">
                            </div>
                        </div>
                        <div class="sa-grid-2">
                            <div class="fg">
                                <label class="sa-label">SMTP Username / Email</label>
                                <input class="sa-input" type="text" name="settings[smtp_username]" value="<?php echo htmlspecialchars($settings['smtp_username'] ?? ''); ?>" placeholder="noreply@yourdomain.com" autocomplete="off">
                            </div>
                            <div class="fg">
                                <label class="sa-label">SMTP Password / App Password</label>
                                <input class="sa-input" type="password" name="settings[smtp_password]" value="<?php echo htmlspecialchars($settings['smtp_password'] ?? ''); ?>" placeholder="••••••••" autocomplete="off">
                            </div>
                        </div>
                        <div class="fg">
                            <label class="sa-label">Encryption Protocol</label>
                            <select class="sa-select" name="settings[smtp_encryption]">
                                <option value="tls" <?php echo (($settings['smtp_encryption'] ?? 'tls') === 'tls') ? 'selected' : ''; ?>>TLS (Recommended, Port 587)</option>
                                <option value="ssl" <?php echo (($settings['smtp_encryption'] ?? '') === 'ssl') ? 'selected' : ''; ?>>SSL (Port 465)</option>
                                <option value="none" <?php echo (($settings['smtp_encryption'] ?? '') === 'none') ? 'selected' : ''; ?>>None</option>
                            </select>
                        </div>
                    </div>

                    <!-- Firebase Push Notifications -->
                    <div class="sa-card">
                        <div class="sa-card-header">
                            <h2 class="sa-card-title"><i class="fas fa-bell" style="color:#ea580c;"></i> Firebase FCM Push Engine (HTTP v1)</h2>
                        </div>

                        <div class="sa-fcm-status" style="<?php echo $fcm_configured ? 'background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46;' : 'background:#fef3c7; border:1px solid #fde68a; color:#92400e;'; ?>">
                            <span>
                                <i class="fas <?php echo $fcm_configured ? 'fa-check-circle' : 'fa-triangle-exclamation'; ?>"></i>
                                <?php echo $fcm_configured ? 'Service Account Connected: ' . htmlspecialchars($saData['client_email']) : 'Service Account JSON not uploaded yet'; ?>
                            </span>
                            <span class="sa-pill <?php echo $fcm_configured ? 'sa-pill-green' : 'sa-pill-amber'; ?>">
                                <?php echo $fcm_configured ? 'READY' : 'SETUP NEEDED'; ?>
                            </span>
                        </div>

                        <div class="fg">
                            <label class="sa-label">Upload Firebase <code>service-account.json</code></label>
                            <input class="sa-input" type="file" name="service_account_json" accept=".json,application/json">
                        </div>

                        <div class="sa-grid-2">
                            <div class="fg">
                                <label class="sa-label">Firebase Project ID</label>
                                <input class="sa-input" type="text" name="settings[firebase_project_id]" value="<?php echo htmlspecialchars($settings['firebase_project_id'] ?? ($saData['project_id'] ?? '')); ?>" placeholder="your-firebase-project-id">
                            </div>
                            <div class="fg">
                                <label class="sa-label">Messaging Sender ID</label>
                                <input class="sa-input" type="text" name="settings[firebase_sender_id]" value="<?php echo htmlspecialchars($settings['firebase_sender_id'] ?? ''); ?>" placeholder="123456789012">
                            </div>
                        </div>

                        <div class="sa-grid-2">
                            <div class="fg">
                                <label class="sa-label">Web API Key</label>
                                <input class="sa-input" type="text" name="settings[firebase_api_key]" value="<?php echo htmlspecialchars($settings['firebase_api_key'] ?? ''); ?>" placeholder="AIzaSy...">
                            </div>
                            <div class="fg">
                                <label class="sa-label">Firebase Web App ID</label>
                                <input class="sa-input" type="text" name="settings[firebase_app_id]" value="<?php echo htmlspecialchars($settings['firebase_app_id'] ?? ''); ?>" placeholder="1:123456:web:...">
                            </div>
                        </div>

                        <div class="sa-grid-2">
                            <div class="fg">
                                <label class="sa-label">Web Push VAPID Key</label>
                                <input class="sa-input" type="text" name="settings[firebase_vapid_key]" value="<?php echo htmlspecialchars($settings['firebase_vapid_key'] ?? ''); ?>" placeholder="Public VAPID Key">
                            </div>
                            <div class="fg">
                                <label class="sa-label">Internal FCM Dispatch Secret</label>
                                <input class="sa-input" type="password" name="settings[fcm_api_secret]" value="<?php echo htmlspecialchars($settings['fcm_api_secret'] ?? ''); ?>" placeholder="Shared secret for internal FCM calls" autocomplete="off">
                            </div>
                        </div>
                    </div>
                </div>

                <div style="display:flex; justify-content:flex-end; margin-bottom:22px;">
                    <button type="submit" name="save_platform_settings" class="sa-btn sa-btn-primary">
                        <i class="fas fa-save"></i> Save SMTP &amp; Firebase Settings
                    </button>
                </div>
            </form>

            <!-- Quick SMTP Diagnostic Test -->
            <div class="sa-card">
                <div class="sa-card-header">
                    <h2 class="sa-card-title"><i class="fas fa-paper-plane" style="color:#0ea5e9;"></i> Test Global SMTP Delivery</h2>
                </div>
                <form method="POST" style="display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end;">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(get_csrf_token()); ?>">
                    <div style="flex:1; min-width:240px;">
                        <label class="sa-label" for="test_email">Recipient Email</label>
                        <input class="sa-input" type="email" id="test_email" name="test_email" placeholder="admin@yourschool.in" required>
                    </div>
                    <button type="submit" name="test_smtp_btn" class="sa-btn sa-btn-outline">
                        <i class="fas fa-paper-plane"></i> Send Test Email
                    </button>
                </form>
            </div>
        </main>
    </div>
</body>
</html>
