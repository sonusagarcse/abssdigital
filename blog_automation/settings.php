<?php
// blog_automation/settings.php - Manage Blog Panel Login Credentials
require_once 'includes/auth.php';

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_credentials'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch.";
    } else {
        $uid = (int)$_SESSION['blog_auto_user_id'];
        $new_username = trim($_POST['username'] ?? '');
        $new_name = trim($_POST['full_name'] ?? 'ABSS Blog Manager');
        $current_pass = trim($_POST['current_password'] ?? '');
        $new_pass = trim($_POST['new_password'] ?? '');

        $u_stmt = $conn->prepare("SELECT password_hash FROM blog_automation_users WHERE id = ?");
        $u_stmt->bind_param("i", $uid);
        $u_stmt->execute();
        $row = $u_stmt->get_result()->fetch_assoc();
        $u_stmt->close();

        if (!$row || !password_verify($current_pass, $row['password_hash'])) {
            $err = "Current password is incorrect.";
        } elseif (empty($new_username)) {
            $err = "Username cannot be empty.";
        } else {
            if (!empty($new_pass)) {
                if (strlen($new_pass) < 6) {
                    $err = "New password must be at least 6 characters.";
                } else {
                    $new_hash = password_hash($new_pass, PASSWORD_DEFAULT);
                    $upd = $conn->prepare("UPDATE blog_automation_users SET username = ?, full_name = ?, password_hash = ? WHERE id = ?");
                    $upd->bind_param("sssi", $new_username, $new_name, $new_hash, $uid);
                    $upd->execute();
                    $upd->close();
                    $msg = "Username and password updated successfully!";
                }
            } else {
                $upd = $conn->prepare("UPDATE blog_automation_users SET username = ?, full_name = ? WHERE id = ?");
                $upd->bind_param("ssi", $new_username, $new_name, $uid);
                $upd->execute();
                $upd->close();
                $msg = "Profile & username updated successfully!";
            }

            if (empty($err)) {
                $_SESSION['blog_auto_username'] = $new_username;
                $_SESSION['blog_auto_name'] = $new_name;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Credentials | ABSS Blog Panel</title>
    <?php include __DIR__ . '/../admin/includes/head_css.php'; ?>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <header style="margin-bottom: 26px;">
            <h1 style="margin:0 0 4px 0;">Account Credentials</h1>
            <p style="margin:0; color:#64748b;">Update your Blog Panel login username and password.</p>
        </header>

        <?php if ($msg): ?>
            <div style="background:#f0fdf4; border:1px solid #86efac; color:#166534; padding:14px 20px; border-radius:14px; margin-bottom:22px; font-weight:700; max-width:560px;">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($msg); ?>
            </div>
        <?php endif; ?>
        <?php if ($err): ?>
            <div style="background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; padding:14px 20px; border-radius:14px; margin-bottom:22px; font-weight:700; max-width:560px;">
                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($err); ?>
            </div>
        <?php endif; ?>

        <div style="background:#fff; border-radius:24px; padding:28px; border:1px solid #e2e8f0; box-shadow:0 8px 25px rgba(15,23,42,0.03); max-width:560px;">
            <h2 style="margin:0 0 18px 0; font-size:1.15rem;"><i class="fas fa-user-lock" style="color:#2563eb;"></i> Update Login Credentials</h2>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">

                <div class="portal-input-group" style="margin-bottom:15px;">
                    <label>Display Name</label>
                    <input type="text" name="full_name" value="<?php echo htmlspecialchars($_SESSION['blog_auto_name'] ?? 'ABSS Blog Manager'); ?>" required>
                </div>

                <div class="portal-input-group" style="margin-bottom:15px;">
                    <label>Login Username</label>
                    <input type="text" name="username" value="<?php echo htmlspecialchars($_SESSION['blog_auto_username'] ?? 'blogadmin'); ?>" required>
                </div>

                <div class="portal-input-group" style="margin-bottom:15px;">
                    <label>Current Password <span style="color:#ef4444;">*</span></label>
                    <input type="password" name="current_password" placeholder="Enter current password to confirm" required>
                </div>

                <div class="portal-input-group" style="margin-bottom:20px;">
                    <label>New Password <small style="color:#64748b; font-weight:500;">(optional, leave blank to keep current)</small></label>
                    <input type="password" name="new_password" placeholder="Min 6 characters">
                </div>

                <button type="submit" name="update_credentials" class="btn-portal w-100" style="width:100%; justify-content:center;">
                    <i class="fas fa-save"></i> Update Credentials
                </button>
            </form>
        </div>
    </main>
</body>
</html>
