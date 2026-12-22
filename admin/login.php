<?php
// admin/login.php — Dedicated School / Branch Admin Login (Isolated from Super Admin)
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_helper.php';

$conn = getDB();

// Restore Remember-Me session for branch admins if not signed in
if (empty($_SESSION['admin_id']) && function_exists('verify_and_restore_admin_session')) {
    verify_and_restore_admin_session();
}

// Already authenticated as branch admin
if (!empty($_SESSION['admin_id'])) {
    header("Location: ../branch/dashboard");
    exit();
}

$error = !empty($_GET['deleted']) ? 'This school workspace was deleted after the unpaid hold period expired. Contact support for assistance.' : '';
$username_val = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $username_val = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = !empty($_POST['remember']);

    if (!validate_csrf_token($csrf)) {
        $error = "Security session expired. Please refresh and try again.";
    } elseif ($username_val === '' || $password === '') {
        $error = "Please enter both username and password.";
    } else {
        $res = authenticate_admin($username_val, $password, $remember, null);
        if (!empty($res['success'])) {
            $redir = $res['redirect'] ?? '../branch/dashboard';
            if ($redir === 'dashboard' || $redir === 'dashboard.php') {
                $redir = '../branch/dashboard';
            }
            header("Location: " . $redir);
            exit();
        }
        $error = $res['error'] ?? 'Invalid branch username or password.';
    }
}

$settings = function_exists('getAllSettings') ? getAllSettings() : [];
$site_name = $settings['site_name'] ?? 'ABSS Portal';
$logo_path = !empty($settings['site_logo']) ? '../' . ltrim($settings['site_logo'], '/') : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In | <?php echo htmlspecialchars($site_name); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background:
                radial-gradient(circle at 12% 18%, rgba(139, 92, 246, 0.22), transparent 42%),
                radial-gradient(circle at 88% 82%, rgba(37, 99, 235, 0.18), transparent 45%),
                linear-gradient(155deg, #101540 0%, #172059 48%, #252270 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            color: #0f172a;
        }
        .login-card {
            width: 100%;
            max-width: 420px;
            background: #ffffff;
            border-radius: 22px;
            padding: 36px 32px 30px;
            box-shadow: 0 28px 64px rgba(8, 12, 38, 0.42);
            border: 1px solid rgba(255, 255, 255, 0.15);
        }
        .brand-wrap {
            text-align: center;
            margin-bottom: 26px;
        }
        .brand-badge {
            width: 62px;
            height: 62px;
            margin: 0 auto 14px;
            border-radius: 16px;
            background: linear-gradient(135deg, #172059 0%, #6d4aff 100%);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.55rem;
            box-shadow: 0 10px 24px rgba(109, 74, 255, 0.28);
            overflow: hidden;
        }
        .brand-badge img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            background: #fff;
            padding: 4px;
        }
        .brand-wrap h1 {
            margin: 0 0 6px;
            font-size: 1.45rem;
            font-weight: 800;
            color: #161d52;
            letter-spacing: -0.02em;
        }
        .brand-wrap p {
            margin: 0;
            font-size: 0.86rem;
            color: #64748b;
            font-weight: 500;
        }
        .alert-error {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #b91c1c;
            padding: 11px 14px;
            border-radius: 12px;
            font-size: 0.85rem;
            font-weight: 600;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            gap: 9px;
        }
        .form-group {
            margin-bottom: 16px;
        }
        .form-group label {
            display: block;
            font-size: 0.8rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 7px;
        }
        .input-wrap {
            position: relative;
        }
        .input-wrap i.left-ico {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.92rem;
            pointer-events: none;
        }
        .input-wrap input {
            width: 100%;
            padding: 12px 42px 12px 40px;
            border: 1.5px solid #e2e8f0;
            border-radius: 12px;
            font-size: 0.93rem;
            font-family: inherit;
            color: #0f172a;
            background: #f8fafc;
            transition: border-color 0.2s, background 0.2s, box-shadow 0.2s;
            outline: none;
        }
        .input-wrap input:focus {
            border-color: #7c3aed;
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.12);
        }
        .toggle-pass {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #64748b;
            cursor: pointer;
            padding: 4px 6px;
            font-size: 0.92rem;
        }
        .row-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 6px 0 20px;
            font-size: 0.83rem;
        }
        .remember-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #475569;
            font-weight: 600;
            cursor: pointer;
        }
        .remember-label input {
            accent-color: #6d4aff;
            width: 16px;
            height: 16px;
        }
        .btn-submit {
            width: 100%;
            padding: 13px 18px;
            border: none;
            border-radius: 12px;
            background: linear-gradient(135deg, #8b5cf6 0%, #6366f1 100%);
            color: #ffffff;
            font-family: inherit;
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 10px 24px rgba(109, 74, 255, 0.30);
            transition: transform 0.15s, box-shadow 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .btn-submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 14px 28px rgba(109, 74, 255, 0.38);
        }
        .card-footer {
            margin-top: 22px;
            padding-top: 16px;
            border-top: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        .card-footer a {
            color: #6366f1;
            text-decoration: none;
        }
        .card-footer a:hover {
            text-decoration: underline;
        }
        .card-footer a.muted {
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="brand-wrap">
            <div class="brand-badge">
                <?php if ($logo_path && file_exists(__DIR__ . '/' . $logo_path)): ?>
                    <img src="<?php echo htmlspecialchars($logo_path); ?>" alt="Logo">
                <?php else: ?>
                    <i class="fas fa-graduation-cap"></i>
                <?php endif; ?>
            </div>
            <h1>School / Branch Sign In</h1>
            <p>Sign in to your School or Branch Dashboard</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert-error">
                <i class="fas fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" autocomplete="on">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(get_csrf_token()); ?>">

            <div class="form-group">
                <label for="username">Username or Email</label>
                <div class="input-wrap">
                    <i class="fas fa-user left-ico"></i>
                    <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($username_val); ?>" placeholder="Enter username or email" required autofocus>
                </div>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <div class="input-wrap">
                    <i class="fas fa-lock left-ico"></i>
                    <input type="password" id="password" name="password" placeholder="Enter your password" required>
                    <button type="button" class="toggle-pass" onclick="togglePass()" aria-label="Show or hide password">
                        <i class="fas fa-eye" id="passEye"></i>
                    </button>
                </div>
            </div>

            <div class="row-meta">
                <label class="remember-label">
                    <input type="checkbox" name="remember" value="1" checked>
                    Keep me signed in
                </label>
            </div>

            <button type="submit" class="btn-submit">
                <span>Sign In</span>
                <i class="fas fa-arrow-right"></i>
            </button>
        </form>

        <div class="card-footer">
            <a href="../register_school"><i class="fas fa-plus-circle"></i> Register New School</a>
            <a href="../superadmin/login" class="muted"><i class="fas fa-crown"></i> Super Admin</a>
        </div>
    </div>

    <script>
        function togglePass() {
            var input = document.getElementById('password');
            var eye = document.getElementById('passEye');
            if (input.type === 'password') {
                input.type = 'text';
                eye.classList.remove('fa-eye');
                eye.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                eye.classList.remove('fa-eye-slash');
                eye.classList.add('fa-eye');
            }
        }
    </script>
</body>
</html>
