<?php
// register_school.php - Public Multi-Tenant School / Branch Self-Registration & Instant Provisioning
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/config/db.php';

$conn = getDB();
$err = '';
$created = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_school_submit'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch. Please refresh and try again.";
    } else {
        $res = provision_new_saas_tenant($conn, [
            'school_name' => $_POST['school_name'] ?? '',
            'branch_name' => $_POST['branch_name'] ?? 'Main Campus',
            'principal_name' => $_POST['principal_name'] ?? 'Principal',
            'email' => $_POST['email'] ?? '',
            'phone' => $_POST['phone'] ?? '',
            'address' => $_POST['address'] ?? '',
            'state_code' => $_POST['state_code'] ?? 'BR',
            'plan_id' => 1,
            'subscription_status' => 'pending',
            'admin_username' => $_POST['admin_username'] ?? '',
            'admin_password' => $_POST['admin_password'] ?? '',
        ]);
        if ($res['success']) {
            $created = $res;
        } else {
            $err = $res['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Launch Your School Dashboard | ABSS Multi-School SaaS</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; font-family: 'Outfit', sans-serif; }
        body {
            margin: 0; min-height: 100vh; padding: 28px 16px; display: flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, #161d52 0%, #1d2666 55%, #2b237a 100%);
        }
        .box { background: #fff; border-radius: 26px; padding: 34px; width: 100%; max-width: 680px; box-shadow: 0 30px 70px rgba(5,10,40,0.45); }
        .fg { margin-bottom: 14px; }
        .fg label { display: block; font-size: 0.76rem; font-weight: 800; text-transform: uppercase; color: #334155; margin-bottom: 5px; }
        .fg input, .fg select { width: 100%; padding: 11px 13px; border: 1.5px solid #cbd5e1; border-radius: 11px; font-size: 0.94rem; font-weight: 600; background: #f8fafc; }
        .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .btn-v { width: 100%; padding: 14px; border: none; border-radius: 12px; font-weight: 800; font-size: 1rem; color: #fff; background: linear-gradient(90deg, #7c3aed, #6366f1); cursor: pointer; box-shadow: 0 10px 25px rgba(124,58,237,0.35); }
        @media (max-width: 600px) { .grid2 { grid-template-columns: 1fr; } .box { padding: 24px 18px; } }
    </style>
</head>
<body>
    <div class="box">
        <?php if ($created):
            $trial_days_cfg = function_exists('get_saas_lifecycle_config') ? get_saas_lifecycle_config($conn)['trial_days'] : 5;
        ?>
            <div style="text-align:center; padding:14px 8px;">
                <div style="width:68px; height:68px; margin:0 auto 14px; border-radius:50%; background:#fef3c7; color:#d97706; display:flex; align-items:center; justify-content:center; font-size:2rem;">
                    <i class="fas fa-clock"></i>
                </div>
                <h1 style="margin:0 0 8px; color:#131943;">Registration Submitted!</h1>
                <p style="color:#475569; margin:0 0 18px;">Your school registration is <strong>waiting for Admin Approval</strong>. Once our team speaks with you and approves your request, your <strong><?php echo (int)$trial_days_cfg; ?>-Day Full Demo Trial</strong> will be activated.</p>
                <div style="background:#f5f0ff; border:1px solid #ddd6fe; border-radius:14px; padding:16px; text-align:left; margin-bottom:20px;">
                    <div><strong>Request Reference:</strong> <code><?php echo htmlspecialchars($created['school_code']); ?></code></div>
                    <div style="margin-top:6px;"><strong>Branch Code:</strong> <span style="color:#6d28d9; font-weight:700;">Will be generated (e.g. ABSS-BR001) upon Admin approval</span></div>
                    <div style="margin-top:6px;"><strong>Workspace URL:</strong> <code>/s/<?php echo htmlspecialchars($created['slug']); ?>/branch</code></div>
                    <div style="margin-top:6px;"><strong>Status:</strong> <span style="background:#fef3c7; color:#b45309; padding:2px 9px; border-radius:999px; font-size:0.78rem; font-weight:800;">WAITING FOR APPROVAL</span></div>
                </div>
                <a href="admin/login" class="btn-v" style="display:inline-block; text-decoration:none; text-align:center;">
                    Check Status / Sign In &rarr;
                </a>
            </div>
        <?php else: ?>
            <div style="text-align:center; margin-bottom:22px;">
                <span style="background:#ede9fe; color:#6d28d9; padding:5px 14px; border-radius:999px; font-size:0.75rem; font-weight:800; text-transform:uppercase;">Multi-School SaaS Onboarding</span>
                <h1 style="margin:10px 0 4px; color:#131943; font-size:1.65rem;">Create Your School / Branch Portal</h1>
                <p style="margin:0; color:#64748b; font-size:0.9rem;">Get a dedicated dashboard with Students, Academics, Fees, Hostel &amp; Mobile App support.</p>
            </div>

            <?php if ($err): ?>
                <div style="background:#fef2f2; border:1px solid #fecaca; color:#991b1b; padding:11px 14px; border-radius:10px; font-weight:700; margin-bottom:16px;"><?php echo htmlspecialchars($err); ?></div>
            <?php endif; ?>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <div class="grid2">
                    <div class="fg"><label>School / Academy Name *</label><input type="text" name="school_name" required placeholder="e.g. Sunrise Public School"></div>
                    <div class="fg"><label>Branch / City *</label><input type="text" name="branch_name" required placeholder="e.g. Gaya Branch"></div>
                    <div class="fg"><label>State *</label>
                        <select name="state_code" required>
                            <option value="BR" selected>Bihar (BR)</option>
                            <option value="JH">Jharkhand (JH)</option>
                            <option value="UP">Uttar Pradesh (UP)</option>
                            <option value="WB">West Bengal (WB)</option>
                            <option value="DL">Delhi (DL)</option>
                            <option value="MH">Maharashtra (MH)</option>
                            <option value="MP">Madhya Pradesh (MP)</option>
                            <option value="RJ">Rajasthan (RJ)</option>
                            <option value="HR">Haryana (HR)</option>
                            <option value="PB">Punjab (PB)</option>
                            <option value="OD">Odisha (OD)</option>
                            <option value="CG">Chhattisgarh (CG)</option>
                            <option value="AS">Assam (AS)</option>
                            <option value="UK">Uttarakhand (UK)</option>
                            <option value="KA">Karnataka (KA)</option>
                            <option value="TN">Tamil Nadu (TN)</option>
                            <option value="GJ">Gujarat (GJ)</option>
                            <option value="TG">Telangana (TG)</option>
                            <option value="AP">Andhra Pradesh (AP)</option>
                            <option value="KL">Kerala (KL)</option>
                        </select>
                    </div>
                    <div class="fg"><label>Principal Name *</label><input type="text" name="principal_name" required placeholder="e.g. Dr. R. Sharma"></div>
                    <div class="fg"><label>Contact Mobile *</label><input type="text" name="phone" required placeholder="10-digit mobile"></div>
                    <div class="fg"><label>Official Email</label><input type="email" name="email" placeholder="info@yourschool.in"></div>
                    <div class="fg"><label>Create School Login Username *</label><input type="text" name="admin_username" required placeholder="e.g. sunrise_admin"></div>
                    <div class="fg"><label>Create Password *</label><input type="password" name="admin_password" required minlength="6" placeholder="Min 6 characters"></div>
                </div>
                <div class="fg"><label>Campus Address</label><input type="text" name="address" placeholder="Full school address"></div>
                <button type="submit" name="register_school_submit" class="btn-v">Launch School Workspace &rarr;</button>
            </form>

            <div style="text-align:center; margin-top:16px; font-size:0.84rem; color:#64748b;">
                Already registered? <a href="admin/login" style="color:#6d28d9; font-weight:800; text-decoration:none;">Sign In Here</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
