<?php
// blog_automation/login.php - Standalone Blog Automation Panel Login
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../config/db.php';

$conn = getDB();

if (isset($_SESSION['blog_auto_user_id']) && (int)$_SESSION['blog_auto_user_id'] > 0) {
    header("Location: ./");
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        die("CSRF Token Validation Failed. Please refresh and try again.");
    }

    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($username) || empty($password)) {
        $error = "Please enter both username and password.";
    } else {
        $stmt = $conn->prepare("SELECT id, username, password_hash, full_name FROM blog_automation_users WHERE username = ? LIMIT 1");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['blog_auto_user_id'] = (int)$user['id'];
            $_SESSION['blog_auto_username'] = $user['username'];
            $_SESSION['blog_auto_name'] = $user['full_name'];

            $u_stmt = $conn->prepare("UPDATE blog_automation_users SET last_login = NOW() WHERE id = ?");
            $u_stmt->bind_param("i", $user['id']);
            $u_stmt->execute();
            $u_stmt->close();

            log_activity('blog_automation_login', "Blog Automation login by " . $user['username']);
            header("Location: ./");
            exit();
        } else {
            $error = "Invalid username or password.";
            log_activity('blog_automation_login_failed', "Failed Blog Automation login attempt for: $username");
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Blog Automation Login | ABSS Studio</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/logo.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --portal-blue: #2563eb; --portal-dark: #0f172a; }
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Outfit', sans-serif; }
        body { background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 50%, #1e40af 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px; }
        .login-card { background: #ffffff; border-radius: 26px; padding: 36px 30px; width: 100%; max-width: 440px; box-shadow: 0 25px 60px rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.2); }
        .logo-header { text-align: center; margin-bottom: 25px; }
        .logo-header img { height: 56px; margin-bottom: 12px; }
        .logo-header h2 { color: var(--portal-dark); font-size: 1.5rem; font-weight: 900; }
        .role-badge { display: inline-flex; align-items: center; gap: 6px; background: #f3e8ff; color: #7c3aed; padding: 5px 14px; border-radius: 50px; font-size: 0.76rem; font-weight: 800; text-transform: uppercase; margin-top: 8px; letter-spacing: 0.05em; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-size: 0.8rem; font-weight: 800; color: #334155; margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.04em; }
        .input-wrapper { position: relative; }
        .input-wrapper i.input-icon { position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 1rem; pointer-events: none; }
        .form-control { width: 100%; padding: 14px 44px 14px 44px; border: 2px solid #e2e8f0; border-radius: 14px; font-size: 1rem; outline: none; transition: 0.25s; color: #0f172a; font-weight: 600; }
        .form-control:focus { border-color: var(--portal-blue); box-shadow: 0 0 0 4px rgba(37,99,235,0.12); }
        .toggle-password-btn { position: absolute; right: 14px; top: 50%; transform: translateY(-50%); background: none; border: none; color: #94a3b8; font-size: 1.1rem; cursor: pointer; padding: 6px; }
        .btn-login { width: 100%; background: linear-gradient(135deg, #2563eb 0%, #7c3aed 100%); color: white; padding: 15px; border: none; border-radius: 14px; font-weight: 800; font-size: 1rem; cursor: pointer; transition: 0.25s; margin-top: 8px; box-shadow: 0 8px 20px rgba(37, 99, 235, 0.3); display: flex; align-items: center; justify-content: center; gap: 8px; }
        .btn-login:hover { transform: translateY(-2px); box-shadow: 0 12px 26px rgba(124, 58, 237, 0.4); }
        .alert-danger { background: #fef2f2; color: #991b1b; padding: 12px 16px; border-radius: 12px; font-size: 0.88rem; font-weight: 700; margin-bottom: 20px; border: 1px solid #fecaca; display: flex; align-items: center; gap: 8px; }
        .back-links { margin-top: 22px; border-top: 1px solid #f1f5f9; padding-top: 16px; text-align: center; font-size: 0.85rem; color: #64748b; font-weight: 600; }
        .back-links a { color: var(--portal-blue); text-decoration: none; font-weight: 800; }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="logo-header">
            <img src="../assets/logo.png" alt="ABSS Logo">
            <h2>ABSS Blog Panel</h2>
            <div class="role-badge"><i class="fas fa-pen-nib"></i> Blog Access Login</div>
        </div>

        <?php if ($error): ?>
            <div class="alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?= generate_csrf_token(); ?>">

            <div class="form-group">
                <label>Username</label>
                <div class="input-wrapper">
                    <i class="fas fa-user input-icon"></i>
                    <input type="text" name="username" class="form-control" placeholder="Enter username" required autofocus>
                </div>
            </div>

            <div class="form-group">
                <label>Password</label>
                <div class="input-wrapper">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" name="password" id="loginPassword" class="form-control" placeholder="Enter password" required>
                    <button type="button" class="toggle-password-btn" onclick="togglePass()" aria-label="Show Password">
                        <i class="fas fa-eye" id="eyeIcon"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn-login">
                <i class="fas fa-sign-in-alt"></i> Open Blog Studio
            </button>
        </form>

        <div class="back-links">
            <a href="../blog"><i class="fas fa-newspaper"></i> View Public Blog</a>
            <span style="margin: 0 8px; color: #cbd5e1;">|</span>
            <a href="../index.php"><i class="fas fa-home"></i> Main Website</a>
        </div>
    </div>

    <script>
        function togglePass() {
            var inp = document.getElementById('loginPassword');
            var icon = document.getElementById('eyeIcon');
            if (inp.type === 'password') {
                inp.type = 'text';
                icon.className = 'fas fa-eye-slash';
            } else {
                inp.type = 'password';
                icon.className = 'fas fa-eye';
            }
        }
    </script>
</body>
</html>
