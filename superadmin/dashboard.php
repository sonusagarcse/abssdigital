<?php
// superadmin/dashboard.php - Multi-Tenant School SaaS Control Console
require_once 'includes/auth.php';

$msg = '';
$err = '';

// Handle 1-Click Switch / Manage School Dashboard
$lifecycle = get_saas_lifecycle_config($conn);
if (function_exists('sync_saas_tenant_lifecycle')) {
    sync_saas_tenant_lifecycle($conn);
}

// Save SaaS Trial, Activation Fee & Auto-Delete Policy
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_lifecycle_policy'])) {
    $t_days = max(1, (int)($_POST['saas_trial_days'] ?? 5));
    $act_amt = max(1, (float)($_POST['saas_activation_amount'] ?? 4999));
    $del_days = max(1, (int)($_POST['saas_delete_after_days'] ?? 15));
    savePlatformSetting('saas_trial_days', (string)$t_days, $conn);
    savePlatformSetting('saas_activation_amount', (string)$act_amt, $conn);
    savePlatformSetting('saas_delete_after_days', (string)$del_days, $conn);
    $lifecycle = get_saas_lifecycle_config($conn);
    $msg = "Trial & Billing Policy updated: {$t_days}-Day Demo Trial | ₹" . number_format($act_amt) . " Activation | Auto-Delete after {$del_days} days on hold.";
}

// Approve Pending School for X-Day Demo Trial
if (isset($_GET['approve_trial']) && is_numeric($_GET['approve_trial'])) {
    $tid_a = (int)$_GET['approve_trial'];
    if ($tid_a > 1) {
        $t_days = (int)$lifecycle['trial_days'];
        $t_end = date('Y-m-d', strtotime("+{$t_days} days"));
        $st_a = $conn->prepare("UPDATE saas_tenants SET subscription_status = 'trial', trial_ends_at = ?, approved_at = NOW(), hold_started_at = NULL WHERE id = ?");
        if ($st_a) {
            $st_a->bind_param("si", $t_end, $tid_a);
            $st_a->execute();
            $st_a->close();
            $msg = "School #$tid_a approved for {$t_days}-Day Demo Trial (ends " . date('d M Y', strtotime($t_end)) . ").";
        }
    }
}

// Archive Contact & Delete Unpaid / Trial Account
if (isset($_GET['archive_delete']) && is_numeric($_GET['archive_delete'])) {
    $tid_d = (int)$_GET['archive_delete'];
    if ($tid_d > 1 && function_exists('delete_saas_tenant_completely')) {
        if (delete_saas_tenant_completely($conn, $tid_d, 'Deleted by Super Admin (contact preserved)')) {
            $msg = "School #$tid_d deleted along with all workspace data. Contact details archived in Archived Contacts.";
        } else {
            $err = "Could not delete school #$tid_d.";
        }
    }
}

if (isset($_GET['open_tenant']) && is_numeric($_GET['open_tenant'])) {
    $target_tid = (int)$_GET['open_tenant'];
    $chk = $conn->prepare("SELECT id, school_name FROM saas_tenants WHERE id = ? LIMIT 1");
    $chk->bind_param("i", $target_tid);
    $chk->execute();
    $t_row = $chk->get_result()->fetch_assoc();
    $chk->close();

    if ($t_row) {
        // Bind to first admin user of that tenant (or preserve superadmin id so back-link shows in sidebar)
        $u_q = $conn->prepare("SELECT id, username, role, full_name FROM users WHERE COALESCE(tenant_id, 1) = ? ORDER BY id ASC LIMIT 1");
        $u_q->bind_param("i", $target_tid);
        $u_q->execute();
        $u_row = $u_q->get_result()->fetch_assoc();
        $u_q->close();

        $_SESSION['tenant_id'] = $target_tid;
        $_SESSION['admin_id'] = $u_row ? (int)$u_row['id'] : 1;
        $_SESSION['username'] = $u_row ? $u_row['username'] : 'superadmin';
        $_SESSION['admin_role'] = $u_row['role'] ?? 'principal';
        $_SESSION['admin_name'] = $u_row['full_name'] ?? ($_SESSION['super_admin_name'] ?? 'Principal');
        unset($_SESSION['active_session_id']);

        header("Location: ../branch/dashboard");
        exit();
    }
}

// Handle Toggle Tenant Status
if (isset($_GET['toggle_status']) && is_numeric($_GET['toggle_status'])) {
    $tid_t = (int)$_GET['toggle_status'];
    $new_st = in_array($_GET['to'] ?? '', ['active', 'trial', 'hold', 'pending', 'suspended', 'expired'], true) ? $_GET['to'] : 'active';
    if ($tid_t === 1 && in_array($new_st, ['suspended', 'hold', 'pending', 'expired'], true)) {
        $err = "Primary Imamganj branch cannot be suspended or put on hold.";
    } else {
        if ($new_st === 'hold') {
            $st_u = $conn->prepare("UPDATE saas_tenants SET subscription_status = 'hold', hold_started_at = COALESCE(hold_started_at, CURDATE()) WHERE id = ?");
            $st_u->bind_param("i", $tid_t);
        } elseif ($new_st === 'active') {
            $st_u = $conn->prepare("UPDATE saas_tenants SET subscription_status = 'active', hold_started_at = NULL, paid_at = COALESCE(paid_at, NOW()) WHERE id = ?");
            $st_u->bind_param("i", $tid_t);
        } else {
            $st_u = $conn->prepare("UPDATE saas_tenants SET subscription_status = ? WHERE id = ?");
            $st_u->bind_param("si", $new_st, $tid_t);
        }
        $st_u->execute();
        $st_u->close();
        $msg = "School status updated to " . strtoupper($new_st) . ".";
    }
}

// Handle Add New School / Branch
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_school'])) {
    $res = provision_new_saas_tenant($conn, [
        'school_name' => $_POST['school_name'] ?? '',
        'branch_name' => $_POST['branch_name'] ?? 'Main Branch',
        'school_code' => $_POST['school_code'] ?? '',
        'principal_name' => $_POST['principal_name'] ?? 'Principal',
        'tagline' => $_POST['tagline'] ?? 'Strong Foundation | Competitive Preparation | Holistic Development',
        'email' => $_POST['email'] ?? '',
        'phone' => $_POST['phone'] ?? '',
        'address' => $_POST['address'] ?? '',
        'plan_id' => 1,
        'subscription_status' => $_POST['subscription_status'] ?? 'active',
        'admin_username' => $_POST['admin_username'] ?? '',
        'admin_password' => $_POST['admin_password'] ?? '',
    ]);
    if ($res['success']) {
        $msg = $res['message'] . " Code: <strong>" . htmlspecialchars($res['school_code']) . "</strong> | URL: <code>/s/" . htmlspecialchars($res['slug']) . "/branch</code>";
    } else {
        $err = $res['message'];
    }
}

$tenants = $conn->query("
    SELECT t.*,
           (SELECT COUNT(*) FROM students s WHERE COALESCE(s.tenant_id, 1) = t.id AND s.status = 'active') AS active_students,
           (SELECT COUNT(*) FROM teachers tc WHERE COALESCE(tc.tenant_id, 1) = t.id AND tc.status = 'active') AS active_teachers,
           (SELECT COALESCE(SUM(fp.amount), 0) FROM fee_payments fp WHERE COALESCE(fp.tenant_id, 1) = t.id) AS total_collected
    FROM saas_tenants t
    ORDER BY t.id ASC
")->fetch_all(MYSQLI_ASSOC);

$total_schools = count($tenants);
$active_schools = 0;
$pending_approvals = 0;
$hold_schools = 0;
$platform_students = 0;
foreach ($tenants as $tn) {
    if (in_array($tn['subscription_status'], ['active', 'trial'], true)) $active_schools++;
    if ($tn['subscription_status'] === 'pending') $pending_approvals++;
    if ($tn['subscription_status'] === 'hold') $hold_schools++;
    $platform_students += (int)$tn['active_students'];
}
$base_app_url = defined('APP_URL') ? rtrim(APP_URL, '/') : '/abss';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Super Admin SaaS Console | ABSS Multi-School Platform</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <style>
        .panel { background: #fff; border-radius: 20px; border: 1px solid #e5eaf5; padding: 24px; box-shadow: 0 10px 26px rgba(15,23,66,0.05); }
        .panel table { width: 100%; border-collapse: collapse; }
        .panel th { text-align: left; padding: 12px 14px; font-size: 0.76rem; text-transform: uppercase; color: #64748b; background: #f8fafd; border-bottom: 2px solid #e6ebf5; }
        .panel td { padding: 14px; border-bottom: 1px solid #f1f5f9; font-size: 0.9rem; font-weight: 600; vertical-align: middle; }
        .btn-v { background: linear-gradient(90deg, #8b5cf6, #6366f1); color: #fff; border: none; padding: 10px 18px; border-radius: 11px; font-weight: 700; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 7px; font-size: 0.88rem; }
        .badge { padding: 4px 10px; border-radius: 999px; font-size: 0.72rem; font-weight: 800; text-transform: uppercase; display: inline-block; }
        .st-active { background: #dcfce7; color: #15803d; }
        .st-trial { background: #dbeafe; color: #1d4ed8; }
        .st-pending { background: #fef3c7; color: #b45309; }
        .st-hold { background: #ffedd5; color: #c2410c; }
        .st-suspended, .st-expired { background: #fee2e2; color: #dc2626; }
        .policy-bar { background: #fff; border: 1px solid #e5eaf5; border-radius: 18px; padding: 18px 22px; margin-bottom: 20px; box-shadow: 0 8px 22px rgba(15,23,66,0.04); }
        .policy-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; align-items: end; }
        @media (max-width: 900px) { .policy-grid { grid-template-columns: 1fr 1fr; } }
        @media (max-width: 520px) { .policy-grid { grid-template-columns: 1fr; } }
        .modal { display: none; position: fixed; inset: 0; background: rgba(15,23,66,0.55); backdrop-filter: blur(5px); z-index: 9999; align-items: center; justify-content: center; padding: 16px; }
        .modal-card { background: #fff; border-radius: 22px; padding: 26px; width: 100%; max-width: 600px; max-height: 92vh; overflow-y: auto; }
        .fg { margin-bottom: 13px; }
        .fg label { display: block; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; color: #334155; margin-bottom: 5px; }
        .fg input, .fg select { width: 100%; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-family: inherit; font-weight: 600; }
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
                        <h1>Schools &amp; Branches Directory</h1>
                        <p>Provision new schools, manage plans &amp; control global platform infrastructure</p>
                    </div>
                </div>
                <div class="sa-topbar-right">
                    <button class="sa-btn sa-btn-primary" onclick="document.getElementById('newSchoolModal').style.display='flex'">
                        <i class="fas fa-plus"></i> Add School / Branch
                    </button>
                    <div class="sa-user-pill">
                        <span class="sa-user-avatar"><i class="fas fa-crown"></i></span>
                        <span><?php echo htmlspecialchars($_SESSION['super_admin_name'] ?? 'Super Admin'); ?></span>
                    </div>
                </div>
            </div>

            <div class="sa-hero-banner">
                <div>
                    <h2>Welcome Back, <?php echo htmlspecialchars($_SESSION['super_admin_name'] ?? 'Platform Owner'); ?></h2>
                    <p>Manage multi-tenant schools, global Razorpay/Cashfree gateways, SMTP, Firebase push &amp; security from one place.</p>
                </div>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <a href="payment_gateway" class="sa-btn sa-btn-outline sa-btn-sm"><i class="fas fa-credit-card"></i> Payment Gateways</a>
                    <a href="platform_settings" class="sa-btn sa-btn-outline sa-btn-sm"><i class="fas fa-server"></i> SMTP &amp; Firebase</a>
                </div>
            </div>

            <?php if ($msg): ?>
                <div class="sa-alert sa-alert-success"><?php echo $msg; ?></div>
            <?php endif; ?>
            <?php if ($err): ?>
                <div class="sa-alert sa-alert-error"><?php echo htmlspecialchars($err); ?></div>
            <?php endif; ?>

            <div class="sa-kpi-grid">
                <div class="sa-kpi-card sa-kpi-lavender">
                    <div class="sa-kpi-icon"><i class="fas fa-school"></i></div>
                    <div>
                        <div class="sa-kpi-label">Total Schools / Branches</div>
                        <div class="sa-kpi-val"><?php echo $total_schools; ?></div>
                    </div>
                </div>
                <div class="sa-kpi-card sa-kpi-emerald">
                    <div class="sa-kpi-icon"><i class="fas fa-check-circle"></i></div>
                    <div>
                        <div class="sa-kpi-label">Active Workspaces</div>
                        <div class="sa-kpi-val"><?php echo $active_schools; ?></div>
                    </div>
                </div>
                <div class="sa-kpi-card sa-kpi-sky">
                    <div class="sa-kpi-icon"><i class="fas fa-users"></i></div>
                    <div>
                        <div class="sa-kpi-label">Total Students (All)</div>
                        <div class="sa-kpi-val"><?php echo number_format($platform_students); ?></div>
                    </div>
                </div>
                <div class="sa-kpi-card sa-kpi-amber">
                    <div class="sa-kpi-icon"><i class="fas fa-hourglass-half"></i></div>
                    <div>
                        <div class="sa-kpi-label">Pending / On Hold</div>
                        <div class="sa-kpi-val"><?php echo $pending_approvals; ?> / <?php echo $hold_schools; ?></div>
                    </div>
                </div>
            </div>

        <div class="policy-bar">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:12px;">
                <strong style="color:#131943; font-size:0.98rem;"><i class="fas fa-sliders-h" style="color:#7c3aed;"></i> Demo Trial, Payment &amp; Auto-Delete Policy</strong>
                <a href="archived_contacts" style="font-size:0.82rem; font-weight:800; color:#6d28d9; text-decoration:none;"><i class="fas fa-address-book"></i> View Archived Contacts &rarr;</a>
            </div>
            <form method="POST" class="policy-grid">
                <div class="fg" style="margin:0;">
                    <label>Demo Trial Duration (Days)</label>
                    <input type="number" name="saas_trial_days" min="1" max="90" value="<?php echo (int)$lifecycle['trial_days']; ?>" required>
                </div>
                <div class="fg" style="margin:0;">
                    <label>Activation Amount (&#8377;)</label>
                    <input type="number" name="saas_activation_amount" min="1" step="1" value="<?php echo (int)$lifecycle['activation_amount']; ?>" required>
                </div>
                <div class="fg" style="margin:0;">
                    <label>Delete Hold Account After (Days)</label>
                    <input type="number" name="saas_delete_after_days" min="1" max="365" value="<?php echo (int)$lifecycle['delete_after_days']; ?>" required>
                </div>
                <div>
                    <button type="submit" name="save_lifecycle_policy" class="btn-v" style="width:100%; justify-content:center; padding:11px 16px;">
                        <i class="fas fa-save"></i> Save Policy
                    </button>
                </div>
            </form>
        </div>

        <div class="panel" style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>School &amp; Branch</th>
                        <th>Code &amp; Route</th>
                        <th>Strength</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tenants as $t): ?>
                    <tr>
                        <td>
                            <strong style="color:#131943; font-size:0.98rem;"><?php echo htmlspecialchars($t['school_name']); ?></strong>
                            <div style="font-size:0.78rem; color:#6d28d9;"><?php echo htmlspecialchars($t['branch_name']); ?> Branch &bull; <?php echo htmlspecialchars($t['principal_name']); ?></div>
                            <?php if (!empty($t['phone']) || !empty($t['email'])): ?>
                                <div style="font-size:0.74rem; color:#475569; margin-top:2px;">
                                    <?php if (!empty($t['phone'])): ?><i class="fas fa-phone"></i> <?php echo htmlspecialchars($t['phone']); ?> &nbsp;<?php endif; ?>
                                    <?php if (!empty($t['email'])): ?><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($t['email']); ?><?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <code style="background:#ede9fe; color:#6d28d9; padding:3px 8px; border-radius:6px; font-weight:800;"><?php echo htmlspecialchars($t['school_code']); ?></code>
                            <div style="font-size:0.75rem; color:#64748b; margin-top:4px;">/s/<?php echo htmlspecialchars($t['slug']); ?>/admin/login</div>
                        </td>
                        <td>
                            <div><?php echo (int)$t['active_students']; ?> Students</div>
                            <small style="color:#64748b;"><?php echo (int)$t['active_teachers']; ?> Teachers</small>
                        </td>
                        <td>
                            <span class="badge st-<?php echo htmlspecialchars($t['subscription_status']); ?>">
                                <?php echo htmlspecialchars($t['subscription_status']); ?>
                            </span>
                            <?php if ($t['subscription_status'] === 'trial' && !empty($t['trial_ends_at'])): ?>
                                <div style="font-size:0.72rem; color:#1d4ed8; margin-top:4px;">Ends: <?php echo date('d M Y', strtotime($t['trial_ends_at'])); ?></div>
                            <?php elseif ($t['subscription_status'] === 'hold'):
                                $hb = $t['hold_started_at'] ?: ($t['trial_ends_at'] ?: date('Y-m-d', strtotime($t['created_at'])));
                                $dd = date('d M Y', strtotime($hb . ' +' . (int)$lifecycle['delete_after_days'] . ' days'));
                            ?>
                                <div style="font-size:0.72rem; color:#c2410c; margin-top:4px;">Deletes: <?php echo $dd; ?></div>
                            <?php elseif ($t['subscription_status'] === 'pending'): ?>
                                <div style="font-size:0.72rem; color:#b45309; margin-top:4px;">Awaiting Approval</div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                <a href="?open_tenant=<?php echo (int)$t['id']; ?>" class="btn-v" style="padding:7px 12px; font-size:0.78rem;">
                                    <i class="fas fa-external-link-alt"></i> Open Dashboard
                                </a>
                                <?php if ((int)$t['id'] !== 1): ?>
                                    <?php if ($t['subscription_status'] === 'pending'): ?>
                                        <a href="?approve_trial=<?php echo (int)$t['id']; ?>" style="padding:7px 10px; border-radius:8px; background:#dbeafe; color:#1d4ed8; text-decoration:none; font-size:0.78rem; font-weight:800;">
                                            <i class="fas fa-check"></i> Approve <?php echo (int)$lifecycle['trial_days']; ?>d Trial
                                        </a>
                                        <a href="?toggle_status=<?php echo (int)$t['id']; ?>&to=active" style="padding:7px 10px; border-radius:8px; background:#dcfce7; color:#15803d; text-decoration:none; font-size:0.78rem; font-weight:700;">Activate Paid</a>
                                    <?php elseif ($t['subscription_status'] === 'trial'): ?>
                                        <a href="?toggle_status=<?php echo (int)$t['id']; ?>&to=active" style="padding:7px 10px; border-radius:8px; background:#dcfce7; color:#15803d; text-decoration:none; font-size:0.78rem; font-weight:700;">Mark Paid</a>
                                        <a href="?toggle_status=<?php echo (int)$t['id']; ?>&to=hold" style="padding:7px 10px; border-radius:8px; background:#ffedd5; color:#c2410c; text-decoration:none; font-size:0.78rem; font-weight:700;">Hold</a>
                                    <?php elseif ($t['subscription_status'] === 'hold'): ?>
                                        <a href="?toggle_status=<?php echo (int)$t['id']; ?>&to=active" style="padding:7px 10px; border-radius:8px; background:#dcfce7; color:#15803d; text-decoration:none; font-size:0.78rem; font-weight:700;">Mark Paid</a>
                                        <a href="?approve_trial=<?php echo (int)$t['id']; ?>" style="padding:7px 10px; border-radius:8px; background:#dbeafe; color:#1d4ed8; text-decoration:none; font-size:0.78rem; font-weight:700;">Re-Trial</a>
                                        <a href="?archive_delete=<?php echo (int)$t['id']; ?>" onclick="return confirm('Delete this workspace and all its data? Contact details will be saved in Archived Contacts.');" style="padding:7px 10px; border-radius:8px; background:#fee2e2; color:#dc2626; text-decoration:none; font-size:0.78rem; font-weight:700;">Delete</a>
                                    <?php elseif ($t['subscription_status'] !== 'suspended'): ?>
                                        <a href="?toggle_status=<?php echo (int)$t['id']; ?>&to=hold" style="padding:7px 10px; border-radius:8px; background:#ffedd5; color:#c2410c; text-decoration:none; font-size:0.78rem; font-weight:700;">Hold</a>
                                        <a href="?toggle_status=<?php echo (int)$t['id']; ?>&to=suspended" style="padding:7px 10px; border-radius:8px; background:#fee2e2; color:#dc2626; text-decoration:none; font-size:0.78rem; font-weight:700;">Suspend</a>
                                    <?php else: ?>
                                        <a href="?toggle_status=<?php echo (int)$t['id']; ?>&to=active" style="padding:7px 10px; border-radius:8px; background:#dcfce7; color:#15803d; text-decoration:none; font-size:0.78rem; font-weight:700;">Activate</a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>

    <!-- Add New School / Branch Modal -->
    <div class="modal" id="newSchoolModal">
        <div class="modal-card">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 style="margin:0; font-size:1.25rem; color:#131943;"><i class="fas fa-plus-circle" style="color:#7c3aed;"></i> Provision New School / Branch</h2>
                <button type="button" onclick="document.getElementById('newSchoolModal').style.display='none'" style="background:#f1f5f9; border:none; width:32px; height:32px; border-radius:50%; cursor:pointer;">&times;</button>
            </div>
            <form method="POST">
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                    <div class="fg"><label>School Name *</label><input type="text" name="school_name" required placeholder="e.g. ABSS Public School"></div>
                    <div class="fg"><label>Branch / City *</label><input type="text" name="branch_name" required placeholder="e.g. Gaya / Sherghati"></div>
                    <div class="fg"><label>School Code (Optional)</label><input type="text" name="school_code" placeholder="Auto e.g. ABSS-GYA"></div>
                    <div class="fg"><label>Principal Name</label><input type="text" name="principal_name" placeholder="e.g. Rajesh Sir"></div>
                    <div class="fg"><label>Status</label>
                        <select name="subscription_status">
                            <option value="active">Active (Paid)</option>
                            <option value="trial">Demo Trial (<?php echo (int)$lifecycle['trial_days']; ?> Days)</option>
                            <option value="pending">Pending Approval</option>
                            <option value="suspended">Suspended</option>
                        </select>
                    </div>
                    <div class="fg"><label>Admin Username *</label><input type="text" name="admin_username" required placeholder="e.g. gayabranch_admin"></div>
                    <div class="fg"><label>Admin Password *</label><input type="password" name="admin_password" required placeholder="Min 6 characters"></div>
                </div>
                <div class="fg"><label>Email</label><input type="email" name="email" placeholder="branch@school.in"></div>
                <div style="display:flex; gap:10px; margin-top:10px;">
                    <button type="submit" name="create_school" class="btn-v" style="flex:1; justify-content:center;">Create School Dashboard</button>
                    <button type="button" onclick="document.getElementById('newSchoolModal').style.display='none'" style="padding:10px 18px; border-radius:11px; border:1px solid #cbd5e1; background:#fff; font-weight:700; cursor:pointer;">Cancel</button>
                </div>
            </form>
        </div>
    </div>
    </main>
    </div>
</body>
</html>
