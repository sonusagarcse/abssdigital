<?php
// superadmin/login.php — Dedicated Super Admin Sign In (Isolated from Branch Login)
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../config/db.php';

$conn = getDB();

if (!empty($_SESSION['super_admin_id'])) {
    header("Location: dashboard");
    exit();
}

// Check if at least one Super Admin exists
$sa_count = 0;
try {
    $res = $conn->query("SELECT COUNT(*) AS cnt FROM saas_super_admins");
    if ($res) {
        $sa_count = (int)($res->fetch_assoc()['cnt'] ?? 0);
    }
} catch (Throwable $e) {
    $sa_count = 0;
}

$is_setup = ($sa_count === 0);
$error = '';
$username_val = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = "Security token expired. Please refresh and try again.";
    } elseif ($is_setup) {
        $full_name = trim($_POST['full_name'] ?? 'Platform Owner');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || strlen($password) < 6) {
            $error = "Username is required and password must be at least 6 characters.";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO saas_super_admins (username, email, password, full_name, is_active) VALUES (?, ?, ?, ?, 1)");
            if ($stmt) {
                $stmt->bind_param("ssss", $username, $email, $hash, $full_name);
                if ($stmt->execute()) {
                    $_SESSION['super_admin_id'] = (int)$conn->insert_id;
                    $_SESSION['super_admin_name'] = $full_name;
                    session_regenerate_id(true);
                    header("Location: dashboard");
                    exit();
                }
                $stmt->close();
            }
            $error = "Unable to initialize Super Admin account.";
        }
    } else {
        $username_val = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        if ($username_val === '' || $password === '') {
            $error = "Please enter both username/email and password.";
        } else {
            $stmt = $conn->prepare("SELECT id, name, username, password FROM saas_super_admins WHERE LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?) LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("ss", $username_val, $username_val);
                $stmt->execute();
                $sa_row = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($sa_row && password_verify($password, $sa_row['password'])) {
                    session_regenerate_id(false);
                    $_SESSION['super_admin_id'] = (int)$sa_row['id'];
                    $_SESSION['super_admin_name'] = $sa_row['name'] ?: $sa_row['username'];
                    header("Location: dashboard");
                    exit();
                }
            }
            $error = "Invalid Super Admin credentials. Please verify and try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $is_setup ? 'Initialize Super Admin' : 'Super Admin Sign In'; ?> | ABSS SaaS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Plus Jakarta Sans', sans-serif;
            background:
                radial-gradient(circle at 15% 20%, rgba(139, 92, 246, 0.28), transparent 42%),
                radial-gradient(circle at 85% 80%, rgba(234, 179, 8, 0.14), transparent 45%),
                linear-gradient(155deg, #0d1233 0%, #151c4d 48%, #241d63 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .login-card {
            width: 100%;
            max-width: 430px;
            background: #fff;
            border-radius: 22px;
            padding: 36px 32px 28px;
            box-shadow: 0 28px 64px rgba(8, 12, 38, 0.45);
        }
        .brand-wrap { text-align: center; margin-bottom: 24px; }
        .crown-badge {
            width: 62px; height: 62px; margin: 0 auto 12px; border-radius: 16px;
            background: linear-gradient(135deg, #7c3aed 0%, #4f46e5 100%);
            color: #fff; display: flex; align-items: center; justify-content: center; font-size: 1.55rem;
            box-shadow: 0 12px 24px rgba(124, 58, 237, 0.32);
        }
        .pill {
            display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px;
            border-radius: 999px; background: #f3e8ff; color: #6d28d9;
            font-size: 0.72rem; font-weight: 800; text-transform: uppercase; margin-bottom: 10px;
        }
        h1 { margin: 0 0 6px; font-size: 1.45rem; font-weight: 800; color: #161d52; }
        p { margin: 0; font-size: 0.85rem; color: #64748b; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-size: 0.8rem; font-weight: 700; color: #334155; margin-bottom: 6px; }
        .input-wrap { position: relative; }
        .input-wrap i.left-ico { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 0.9rem; }
        .form-group input {
            width: 100%; padding: 12px 42px 12px 40px; border: 1.5px solid #e2e8f0; border-radius: 12px;
            font-size: 0.92rem; font-family: inherit; outline: none; background: #f8fafc;
        }
        .form-group input.plain { padding-left: 14px; padding-right: 14px; }
        .form-group input:focus { border-color: #7c3aed; background: #fff; box-shadow: 0 0 0 4px rgba(124,58,237,0.12); }
        .toggle-pass {
            position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
            background: none; border: none; color: #94a3b8; cursor: pointer; padding: 4px;
        }
        .err {
            background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c;
            padding: 10px 14px; border-radius: 10px; font-size: 0.84rem; font-weight: 600; margin-bottom: 16px;
            display: flex; align-items: center; gap: 8px;
        }
        .btn {
            width: 100%; padding: 13px; border: none; border-radius: 12px; cursor: pointer;
            background: linear-gradient(135deg, #8b5cf6 0%, #6366f1 100%); color: #fff;
            font-family: inherit; font-size: 0.95rem; font-weight: 700;
            display: flex; align-items: center; justify-content: center; gap: 8px;
            box-shadow: 0 10px 22px rgba(99, 102, 241, 0.3);
        }
        .card-footer {
            margin-top: 20px; padding-top: 16px; border-top: 1px solid #f1f5f9;
            display: flex; justify-content: space-between; align-items: center; font-size: 0.82rem; font-weight: 700;
        }
        .card-footer a { color: #6d28d9; text-decoration: none; }
        .card-footer a.muted { color: #64748b; }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="brand-wrap">
            <div class="crown-badge"><i class="fas fa-crown"></i></div>
            <span class="pill"><i class="fas fa-shield-halved"></i> Platform Owner Console</span>
            <h1><?php echo $is_setup ? 'Initialize Super Admin' : 'Super Admin Sign In'; ?></h1>
            <p><?php echo $is_setup ? 'Create the master platform owner account' : 'Manage all branches, approvals, trials &amp; global settings'; ?></p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="err"><i class="fas fa-circle-exclamation"></i><span><?php echo htmlspecialchars($error); ?></span></div>
        <?php endif; ?>

        <form method="POST" autocomplete="on">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(get_csrf_token()); ?>">
            <?php if ($is_setup): ?>
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="full_name" class="plain" placeholder="Platform Owner" required>
                </div>
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username" class="plain" placeholder="e.g. superadmin" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" class="plain" placeholder="owner@example.com" required>
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" class="plain" minlength="6" placeholder="Min 6 characters" required>
                </div>
                <button type="submit" class="btn">Create Super Admin Account <i class="fas fa-arrow-right"></i></button>
            <?php else: ?>
                <div class="form-group">
                    <label for="sa_username">Username or Email</label>
                    <div class="input-wrap">
                        <i class="fas fa-user-shield left-ico"></i>
                        <input type="text" id="sa_username" name="username" value="<?php echo htmlspecialchars($username_val); ?>" placeholder="Enter super admin username or email" required autofocus>
                    </div>
                </div>
                <div class="form-group">
                    <label for="sa_password">Password</label>
                    <div class="input-wrap">
                        <i class="fas fa-lock left-ico"></i>
                        <input type="password" id="sa_password" name="password" placeholder="Enter your password" required>
                        <button type="button" class="toggle-pass" onclick="toggleSaPass()" aria-label="Show or hide password">
                            <i class="fas fa-eye" id="saPassEye"></i>
                        </button>
                    </div>
                </div>
                <button type="submit" class="btn">Sign In to Super Admin <i class="fas fa-arrow-right"></i></button>
            <?php endif; ?>
        </form>

        <div class="card-footer">
            <a href="../admin/login"><i class="fas fa-school"></i> Branch / School Login</a>
            <a href="../index" class="muted"><i class="fas fa-house"></i> Website</a>
        </div>
    </div>

    <script>
        function toggleSaPass() {
            var input = document.getElementById('sa_password');
            var eye = document.getElementById('saPassEye');
            if (!input || !eye) return;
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
