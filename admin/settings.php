<?php
// admin/settings.php - Global Web Settings (2-Column Grid Redesign)
require_once 'includes/auth.php';

$msg = '';
$err = '';

// Handle Academic Session Add / Set Current
$tid = function_exists('current_tenant_id') ? current_tenant_id() : 1;
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_academic_session'])) {
    $sess_label = trim($_POST['new_session_label'] ?? '');
    if ($sess_label !== '') {
        $is_curr = isset($_POST['make_current_session']) ? 1 : 0;
        if ($is_curr) {
            $u0 = $conn->prepare("UPDATE academic_sessions SET is_current = 0 WHERE tenant_id = ?");
            $u0->bind_param("i", $tid);
            $u0->execute();
            $u0->close();
        }
        $ins_s = $conn->prepare("INSERT INTO academic_sessions (tenant_id, session_label, is_current) VALUES (?, ?, ?)");
        $ins_s->bind_param("isi", $tid, $sess_label, $is_curr);
        $ins_s->execute();
        $ins_s->close();
        $msg = "Academic Session '$sess_label' added!";
    }
}

// Handle Complete School & Principal Profile Save (Login Email is locked and cannot be changed)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['save_tenant_branding'])) {
    $b_school = trim($_POST['tenant_school_name'] ?? '');
    $b_branch = trim($_POST['tenant_branch_name'] ?? '');
    $b_phone = trim($_POST['tenant_phone'] ?? '');
    $b_addr = trim($_POST['tenant_address'] ?? '');
    $b_school_email = trim($_POST['tenant_school_email'] ?? '');

    $b_prin = trim($_POST['tenant_principal_name'] ?? '');
    $b_desig = trim($_POST['principal_designation'] ?? '');
    $b_prin_addr = trim($_POST['principal_address'] ?? '');
    $b_prin_mob = trim($_POST['principal_mobile'] ?? '');
    $b_prin_email = trim($_POST['principal_email'] ?? '');

    $cur_t = function_exists('get_active_tenant') ? get_active_tenant($conn, true) : [];
    $b_tag = $cur_t['tagline'] ?? '';
    $b_prim = !empty($cur_t['primary_color']) ? $cur_t['primary_color'] : '#7c3aed';
    $b_side = !empty($cur_t['sidebar_color']) ? $cur_t['sidebar_color'] : '#161d52';
    $logo_path = $cur_t['logo_path'] ?? 'assets/logo.png';
    $reg_cert_path = $cur_t['reg_certificate_path'] ?? '';
    $school_pan_path = $cur_t['school_pan_path'] ?? '';
    $school_passbook_path = $cur_t['school_passbook_path'] ?? '';
    $school_photos_path = $cur_t['school_photos_path'] ?? '';
    $prin_photo_path = $cur_t['principal_photo_path'] ?? '';
    $prin_aadhaar_path = $cur_t['principal_aadhaar_path'] ?? '';
    $prin_pan_path = $cur_t['principal_pan_path'] ?? '';

    $up_dirs = function_exists('tenant_upload_paths') ? tenant_upload_paths('profile', $tid) : ['abs' => __DIR__ . '/../uploads/site/', 'rel' => 'uploads/site/'];
    if (!is_dir($up_dirs['abs'])) @mkdir($up_dirs['abs'], 0755, true);

    $upload_map = [
        'tenant_logo' => ['var' => 'logo_path', 'exts' => ['jpg', 'jpeg', 'png', 'webp', 'svg']],
        'reg_certificate_file' => ['var' => 'reg_cert_path', 'exts' => ['jpg', 'jpeg', 'png', 'webp', 'pdf']],
        'school_pan_file' => ['var' => 'school_pan_path', 'exts' => ['jpg', 'jpeg', 'png', 'webp', 'pdf']],
        'school_passbook_file' => ['var' => 'school_passbook_path', 'exts' => ['jpg', 'jpeg', 'png', 'webp', 'pdf']],
        'school_photos_file' => ['var' => 'school_photos_path', 'exts' => ['jpg', 'jpeg', 'png', 'webp', 'pdf']],
        'principal_photo_file' => ['var' => 'prin_photo_path', 'exts' => ['jpg', 'jpeg', 'png', 'webp']],
        'principal_aadhaar_file' => ['var' => 'prin_aadhaar_path', 'exts' => ['jpg', 'jpeg', 'png', 'webp', 'pdf']],
        'principal_pan_file' => ['var' => 'prin_pan_path', 'exts' => ['jpg', 'jpeg', 'png', 'webp', 'pdf']],
    ];
    foreach ($upload_map as $f_key => $meta) {
        if (!empty($_FILES[$f_key]['name']) && $_FILES[$f_key]['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES[$f_key]['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $meta['exts'], true) && $_FILES[$f_key]['size'] <= 8 * 1024 * 1024) {
                $fname = $f_key . '_' . $tid . '_' . time() . '_' . random_int(10, 99) . '.' . $ext;
                if (move_uploaded_file($_FILES[$f_key]['tmp_name'], $up_dirs['abs'] . $fname)) {
                    ${$meta['var']} = $up_dirs['rel'] . $fname;
                }
            }
        }
    }

    if ($b_school !== '') {
        $ub = $conn->prepare("
            UPDATE saas_tenants SET
                school_name=?, branch_name=?, tagline=?, phone=?, address=?, school_email=?,
                principal_name=?, principal_designation=?, principal_address=?, principal_mobile=?, principal_email=?,
                primary_color=?, sidebar_color=?, logo_path=?,
                reg_certificate_path=?, school_pan_path=?, school_passbook_path=?, school_photos_path=?,
                principal_photo_path=?, principal_aadhaar_path=?, principal_pan_path=?
            WHERE id=?
        ");
        if ($ub) {
            $ub->bind_param(
                "sssssssssssssssssssssi",
                $b_school, $b_branch, $b_tag, $b_phone, $b_addr, $b_school_email,
                $b_prin, $b_desig, $b_prin_addr, $b_prin_mob, $b_prin_email,
                $b_prim, $b_side, $logo_path,
                $reg_cert_path, $school_pan_path, $school_passbook_path, $school_photos_path,
                $prin_photo_path, $prin_aadhaar_path, $prin_pan_path,
                $tid
            );
            $ub->execute();
            $ub->close();
        }
        if (function_exists('get_active_tenant')) get_active_tenant($conn, true);
        $msg = "Complete Branch & Principal Profile saved successfully! (Login email remains locked.)";
    }
}

// Handle Branch Razorpay Payment Gateway Save (Inside Branch Settings)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['save_branch_razorpay'])) {
    $cur_gw_t = function_exists('get_active_tenant') ? get_active_tenant($conn, true) : [];
    $use_global_gw_chk = (int)($cur_gw_t['use_global_gateway'] ?? 0);
    if ($use_global_gw_chk === 1) {
        $err = "This branch is configured to use the Global Platform Gateway managed by Super Admin.";
    } else {
        $key_id = trim((string)($_POST['razorpay_key_id'] ?? ''));
        $key_secret = trim((string)($_POST['razorpay_key_secret'] ?? ''));
        $webhook_secret = trim((string)($_POST['razorpay_webhook_secret'] ?? ''));
        saveSetting('active_payment_gateway', 'razorpay');
        saveSetting('razorpay_key_id', $key_id);
        saveSetting('razorpay_key_secret', $key_secret);
        saveSetting('razorpay_webhook_secret', $webhook_secret);
        if (function_exists('log_activity')) {
            log_activity('branch_razorpay_updated', "Updated branch Razorpay credentials for tenant #$tid");
        }
        $msg = "Branch Razorpay credentials saved successfully!";
    }
}

// Handle Form Submission (Branch-Only Settings)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['save_settings'])) {
    $platform_only_keys = [
        'active_payment_gateway', 'razorpay_key_id', 'razorpay_key_secret', 'razorpay_webhook_secret',
        'cashfree_env', 'cashfree_app_id', 'cashfree_secret_key',
        'smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_encryption',
        'firebase_project_id', 'firebase_sender_id', 'firebase_api_key', 'firebase_app_id',
        'firebase_vapid_key', 'firebase_service_account_json', 'fcm_api_secret',
        // Global Website / Portal keys managed by Super Admin only
        'contact_phone', 'contact_whatsapp', 'contact_map_iframe', 'contact_map_link',
        'contact_map_query', 'contact_address', 'contact_hours_weekday', 'contact_hours_sunday',
        'director_image_path', 'tuition_modes', 'extra_fees', 'plan_features',
        'fee_day_scholar', 'fee_hostler', 'fee_tuition'
    ];
    if (isset($_POST['settings']) && is_array($_POST['settings'])) {
        foreach ($_POST['settings'] as $key => $val) {
            if (in_array((string)$key, $platform_only_keys, true)) {
                continue;
            }
            saveSetting($key, $val);
        }
    }

    if (!$err) {
        $msg = "Branch settings saved successfully." . (isset($msg) ? ' ' . $msg : '');
        if (function_exists('log_activity')) {
            log_activity('settings_update', "Updated branch settings.");
        }
    }
}

// Resolve active branch email (saas_tenants.email -> fallback users.email)
$active_branch_info = function_exists('get_active_tenant') ? get_active_tenant($conn, true) : [];
$branch_email = trim((string)($active_branch_info['email'] ?? ''));
if ($branch_email === '' && !empty($_SESSION['admin_id'])) {
    $eu = $conn->prepare("SELECT email FROM users WHERE id = ? AND COALESCE(tenant_id, 1) = ? LIMIT 1");
    if ($eu) {
        $adm_id_tmp = (int)$_SESSION['admin_id'];
        $eu->bind_param("ii", $adm_id_tmp, $tid);
        $eu->execute();
        $er = $eu->get_result()->fetch_assoc();
        $branch_email = trim((string)($er['email'] ?? ''));
        $eu->close();
    }
}

// Handle Branch Password Change OTP Request (sent to Branch Email via global SMTP)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['send_verification_code'])) {
    if ($branch_email === '' || !filter_var($branch_email, FILTER_VALIDATE_EMAIL)) {
        $err = "No valid branch email is configured for this branch. Please ask the Super Admin to add an email address for this branch first.";
    } else {
        $code = random_int(100000, 999999);
        $_SESSION['admin_verification_code'] = (string)$code;
        $_SESSION['admin_verification_expiry'] = time() + 900; // 15 mins

        $branch_label = htmlspecialchars($active_branch_info['branch_name'] ?: ($active_branch_info['school_name'] ?? 'ABSS Branch'));
        $subject = "Branch Password Reset OTP - $branch_label";
        $html_body = "
            <div style='font-family:Segoe UI,Arial,sans-serif; max-width:520px; margin:0 auto; padding:24px; border:1px solid #e2e8f0; border-radius:14px; background:#ffffff;'>
                <h2 style='color:#161d52; margin:0 0 10px;'>Change Branch Password — OTP</h2>
                <p style='color:#475569; font-size:14px; margin:0 0 18px;'>Use the 6-digit verification code below to update the password for <strong>$branch_label</strong>:</p>
                <div style='background:#f5f3ff; border:2px dashed #7c3aed; border-radius:12px; padding:16px; text-align:center; font-size:28px; font-weight:800; letter-spacing:8px; color:#5b21b6; margin-bottom:18px;'>$code</div>
                <p style='color:#64748b; font-size:12px; margin:0;'>This OTP is valid for <strong>15 minutes</strong>. If you did not request this change, please ignore this email.</p>
            </div>";

        require_once __DIR__ . '/../includes/mail_helper.php';
        $sent = send_smtp_email($branch_email, $subject, $html_body);
        if ($sent) {
            $msg = "A 6-digit OTP verification code has been sent to branch email: <strong>" . htmlspecialchars($branch_email) . "</strong>.";
        } else {
            $err = "Failed to send OTP email to <strong>" . htmlspecialchars($branch_email) . "</strong>. Please verify global SMTP settings in Super Admin.";
            unset($_SESSION['admin_verification_code'], $_SESSION['admin_verification_expiry']);
        }
    }
}

// Handle Branch Password Update
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_admin_password'])) {
    $code = trim($_POST['verification_code'] ?? '');
    $new_pass = trim($_POST['new_password'] ?? '');
    
    if (isset($_SESSION['admin_verification_code']) && isset($_SESSION['admin_verification_expiry'])) {
        if (time() > $_SESSION['admin_verification_expiry']) {
            $err = "OTP has expired. Please request a new one.";
            unset($_SESSION['admin_verification_code'], $_SESSION['admin_verification_expiry']);
        } elseif (!hash_equals($_SESSION['admin_verification_code'], $code)) {
            $err = "Invalid OTP verification code.";
        } elseif (strlen($new_pass) < 6) {
            $err = "Password must be at least 6 characters long.";
        } else {
            $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
            $adm_id_upd = (int)$_SESSION['admin_id'];
            $update_stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ? AND COALESCE(tenant_id, 1) = ?");
            $update_stmt->bind_param("sii", $hashed, $adm_id_upd, $tid);
            if ($update_stmt->execute()) {
                $msg = "Branch password updated successfully.";
                unset($_SESSION['admin_verification_code'], $_SESSION['admin_verification_expiry']);
                if (function_exists('log_activity')) {
                    log_activity('branch_password_updated', "Updated branch admin password via OTP for tenant #$tid");
                }
            } else {
                $err = "Failed to update password.";
            }
            $update_stmt->close();
        }
    } else {
        $err = "No OTP verification code was requested.";
    }
}

// Fetch Settings
$settings = getAllSettings();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Branch Settings | ABSS Portal</title>
    <?php include 'includes/head_css.php'; ?>
    <style>
        .action-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 15px; }
        
        .settings-grid-2col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            align-items: start;
        }

        .settings-card { 
            background: #ffffff; 
            padding: 28px; 
            border-radius: var(--radius-lg); 
            box-shadow: 0 4px 20px rgba(0,0,0,0.02); 
            border: 1px solid #e2e8f0; 
            margin-bottom: 25px; 
            width: 100%;
        }

        .section-title { 
            color: var(--portal-dark); 
            font-weight: 800; 
            font-size: 1.05rem; 
            margin-bottom: 20px; 
            padding-bottom: 12px; 
            border-bottom: 2px solid #f1f5f9; 
            display: flex; 
            align-items: center; 
            justify-content: space-between; 
            flex-wrap: wrap;
            gap: 10px;
        }

        @media (max-width: 1024px) {
            .settings-grid-2col { grid-template-columns: 1fr; gap: 15px; }
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="action-bar">
            <div>
                <h1 style="margin:0 0 4px 0; font-size:1.8rem;">Branch Settings</h1>
                <p style="margin:0; color:#64748b;">Manage this branch's branding, academic sessions, late fine rules, and admin security password.</p>
            </div>
        </div>

        <?php if($msg): ?>
            <div style="background:#dcfce7; color:#15803d; padding:14px 20px; border-radius:var(--radius-md); margin-bottom:25px; font-weight:700; border:1px solid #bbf7d0;">
                <i class="fas fa-check-circle"></i> <?php echo $msg; ?>
            </div>
        <?php endif; ?>
        <?php if($err): ?>
            <div style="background:#fee2e2; color:#dc2626; padding:14px 20px; border-radius:var(--radius-md); margin-bottom:25px; font-weight:700; border:1px solid #fecaca;">
                <i class="fas fa-exclamation-circle"></i> <?php echo $err; ?>
            </div>
        <?php endif; ?>

        <?php
            $t_brand = function_exists('get_active_tenant') ? get_active_tenant($conn, true) : [];
            $t_sessions = function_exists('get_tenant_academic_sessions') ? get_tenant_academic_sessions($conn, $tid) : [];
        ?>
        <!-- Complete School & Principal Profile with Completion Percentage -->
        <?php
            $profile_checks = [
                'email' => trim((string)($t_brand['email'] ?? $branch_email)),
                'school_name' => trim((string)($t_brand['school_name'] ?? '')),
                'address' => trim((string)($t_brand['address'] ?? '')),
                'phone' => trim((string)($t_brand['phone'] ?? '')),
                'school_email' => trim((string)($t_brand['school_email'] ?? '')),
                'logo_path' => (trim((string)($t_brand['logo_path'] ?? '')) !== ''),
                'reg_certificate_path' => trim((string)($t_brand['reg_certificate_path'] ?? '')),
                'school_pan_path' => trim((string)($t_brand['school_pan_path'] ?? '')),
                'school_passbook_path' => trim((string)($t_brand['school_passbook_path'] ?? '')),
                'school_photos_path' => trim((string)($t_brand['school_photos_path'] ?? '')),
                'principal_name' => trim((string)($t_brand['principal_name'] ?? '')),
                'principal_designation' => trim((string)($t_brand['principal_designation'] ?? '')),
                'principal_address' => trim((string)($t_brand['principal_address'] ?? '')),
                'principal_mobile' => trim((string)($t_brand['principal_mobile'] ?? '')),
                'principal_email' => trim((string)($t_brand['principal_email'] ?? '')),
                'principal_photo_path' => trim((string)($t_brand['principal_photo_path'] ?? '')),
                'principal_aadhaar_path' => trim((string)($t_brand['principal_aadhaar_path'] ?? '')),
                'principal_pan_path' => trim((string)($t_brand['principal_pan_path'] ?? '')),
            ];
            $p_total = count($profile_checks);
            $p_done = 0;
            foreach ($profile_checks as $pv) {
                if ($pv === true || (is_string($pv) && $pv !== '')) $p_done++;
            }
            $p_pct = $p_total > 0 ? (int)round(($p_done / $p_total) * 100) : 0;
            $p_color = $p_pct >= 90 ? '#16a34a' : ($p_pct >= 50 ? '#d97706' : '#dc2626');
            $p_bg = $p_pct >= 90 ? '#dcfce7' : ($p_pct >= 50 ? '#fef3c7' : '#fee2e2');

            if (!function_exists('render_doc_link')) {
                function render_doc_link($path) {
                    $p = trim((string)$path);
                    if ($p === '') return '';
                    return '<div style="margin-top:5px;"><a href="../' . htmlspecialchars(ltrim($p, '/')) . '" target="_blank" style="display:inline-flex; align-items:center; gap:5px; font-size:0.74rem; font-weight:800; color:#15803d; background:#dcfce7; padding:3px 9px; border-radius:999px; text-decoration:none;"><i class="fas fa-check-circle"></i> Uploaded — View File</a></div>';
                }
            }
        ?>
        <div class="settings-card" style="border-left: 4px solid #7c3aed;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
                <h3 class="section-title" style="margin:0; border:none; padding:0;">
                    <span><i class="fas fa-school" style="color:#7c3aed;"></i> Complete Branch &amp; Principal Profile (Code: <?php echo htmlspecialchars($t_brand['school_code'] ?? 'ABSS-IMG'); ?>)</span>
                </h3>
                <span style="background:<?php echo $p_bg; ?>; color:<?php echo $p_color; ?>; padding:6px 14px; border-radius:999px; font-size:0.84rem; font-weight:800;">
                    <i class="fas fa-chart-pie"></i> <?php echo $p_pct; ?>% Complete (<?php echo $p_done; ?>/<?php echo $p_total; ?>)
                </span>
            </div>

            <!-- Profile Completion Progress Bar -->
            <div style="width:100%; height:10px; background:#e2e8f0; border-radius:999px; overflow:hidden; margin-bottom:20px;">
                <div style="width:<?php echo $p_pct; ?>%; height:100%; background:<?php echo $p_color; ?>; border-radius:999px; transition:width 0.35s ease;"></div>
            </div>

            <form action="" method="POST" enctype="multipart/form-data">
                <div style="font-size:0.82rem; font-weight:800; color:#4f46e5; text-transform:uppercase; letter-spacing:0.04em; margin-bottom:12px; padding-bottom:6px; border-bottom:1px solid #e2e8f0;">
                    <i class="fas fa-building"></i> 1. School / Branch Information &amp; Documents
                </div>

                <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
                    <div class="portal-input-group">
                        <label>Email Address (Login) <span style="color:#dc2626; font-size:0.68rem; font-weight:800;">(Locked)</span></label>
                        <input type="email" value="<?php echo htmlspecialchars($t_brand['email'] ?? $branch_email); ?>" readonly disabled style="background:#f1f5f9; color:#64748b; cursor:not-allowed;">
                    </div>
                    <div class="portal-input-group">
                        <label>School Name *</label>
                        <input type="text" name="tenant_school_name" value="<?php echo htmlspecialchars($t_brand['school_name'] ?? ''); ?>" required>
                    </div>
                    <div class="portal-input-group">
                        <label>Branch Name</label>
                        <input type="text" name="tenant_branch_name" value="<?php echo htmlspecialchars($t_brand['branch_name'] ?? 'Imamganj'); ?>">
                    </div>
                </div>

                <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
                    <div class="portal-input-group">
                        <label>School Help-Line Number</label>
                        <input type="text" name="tenant_phone" value="<?php echo htmlspecialchars($t_brand['phone'] ?? ''); ?>" placeholder="+91 XXXXXXXXXX">
                    </div>
                    <div class="portal-input-group">
                        <label>School Email Id</label>
                        <input type="email" name="tenant_school_email" value="<?php echo htmlspecialchars($t_brand['school_email'] ?? ''); ?>" placeholder="office@yourschool.in">
                    </div>
                    <div class="portal-input-group">
                        <label>School Address</label>
                        <input type="text" name="tenant_address" value="<?php echo htmlspecialchars($t_brand['address'] ?? ''); ?>" placeholder="Full school address">
                    </div>
                </div>

                <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
                    <div class="portal-input-group">
                        <label>School / Branch Logo</label>
                        <input type="file" name="tenant_logo" accept="image/*">
                        <?php echo render_doc_link($t_brand['logo_path'] ?? ''); ?>
                    </div>
                    <div class="portal-input-group">
                        <label>School Registration Certificate</label>
                        <input type="file" name="reg_certificate_file" accept="image/*,.pdf">
                        <?php echo render_doc_link($t_brand['reg_certificate_path'] ?? ''); ?>
                    </div>
                    <div class="portal-input-group">
                        <label>School Pan Card</label>
                        <input type="file" name="school_pan_file" accept="image/*,.pdf">
                        <?php echo render_doc_link($t_brand['school_pan_path'] ?? ''); ?>
                    </div>
                    <div class="portal-input-group">
                        <label>School Passbook</label>
                        <input type="file" name="school_passbook_file" accept="image/*,.pdf">
                        <?php echo render_doc_link($t_brand['school_passbook_path'] ?? ''); ?>
                    </div>
                    <div class="portal-input-group">
                        <label>School Photographs</label>
                        <input type="file" name="school_photos_file" accept="image/*,.pdf">
                        <?php echo render_doc_link($t_brand['school_photos_path'] ?? ''); ?>
                    </div>
                </div>

                <div style="font-size:0.82rem; font-weight:800; color:#4f46e5; text-transform:uppercase; letter-spacing:0.04em; margin:18px 0 12px; padding-bottom:6px; border-bottom:1px solid #e2e8f0;">
                    <i class="fas fa-user-tie"></i> 2. Principal / Director Profile &amp; KYC
                </div>

                <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
                    <div class="portal-input-group">
                        <label>Principal/Director Name</label>
                        <input type="text" name="tenant_principal_name" value="<?php echo htmlspecialchars($t_brand['principal_name'] ?? ''); ?>" placeholder="Full Name">
                    </div>
                    <div class="portal-input-group">
                        <label>Your Designation ?</label>
                        <select name="principal_designation" style="width:100%; padding:11px 13px; border:1.5px solid #cbd5e1; border-radius:10px; font-family:inherit; font-weight:600; background:#fff;">
                            <?php
                                $cur_desig = $t_brand['principal_designation'] ?? '';
                                $desig_opts = ['', 'Principal', 'Director', 'Founder / Chairman', 'Managing Director', 'Coordinator', 'Admin Head'];
                                foreach ($desig_opts as $opt):
                            ?>
                                <option value="<?php echo htmlspecialchars($opt); ?>" <?php echo ($cur_desig === $opt) ? 'selected' : ''; ?>>
                                    <?php echo $opt === '' ? '-- Select Designation --' : htmlspecialchars($opt); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="portal-input-group">
                        <label>Principal/Director Mobile Number</label>
                        <input type="text" name="principal_mobile" value="<?php echo htmlspecialchars($t_brand['principal_mobile'] ?? ''); ?>" placeholder="10-digit mobile">
                    </div>
                </div>

                <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
                    <div class="portal-input-group">
                        <label>Principal/Director Email Id</label>
                        <input type="email" name="principal_email" value="<?php echo htmlspecialchars($t_brand['principal_email'] ?? ''); ?>" placeholder="principal@yourschool.in">
                    </div>
                    <div class="portal-input-group">
                        <label>Principal/Director Address</label>
                        <input type="text" name="principal_address" value="<?php echo htmlspecialchars($t_brand['principal_address'] ?? ''); ?>" placeholder="Residential address">
                    </div>
                </div>

                <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
                    <div class="portal-input-group">
                        <label>Principal/Director Photo</label>
                        <input type="file" name="principal_photo_file" accept="image/*">
                        <?php echo render_doc_link($t_brand['principal_photo_path'] ?? ''); ?>
                    </div>
                    <div class="portal-input-group">
                        <label>Principal/Director Adhar Card</label>
                        <input type="file" name="principal_aadhaar_file" accept="image/*,.pdf">
                        <?php echo render_doc_link($t_brand['principal_aadhaar_path'] ?? ''); ?>
                    </div>
                    <div class="portal-input-group">
                        <label>Principal/Director Pan Card</label>
                        <input type="file" name="principal_pan_file" accept="image/*,.pdf">
                        <?php echo render_doc_link($t_brand['principal_pan_path'] ?? ''); ?>
                    </div>
                </div>

                <button type="submit" name="save_tenant_branding" class="btn-portal" style="margin-top:8px;"><i class="fas fa-save"></i> Save Complete Profile</button>
            </form>

            <hr style="border:none; border-top:1px solid #e2e8f0; margin:20px 0;">
            <form action="" method="POST" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                <strong style="font-size:0.85rem; color:#131943;"><i class="fas fa-calendar-alt" style="color:#6366f1;"></i> Academic Sessions:</strong>
                <?php foreach ($t_sessions as $ts): ?>
                    <span style="background:<?php echo !empty($ts['is_current']) ? '#ede9fe' : '#f1f5f9'; ?>; color:<?php echo !empty($ts['is_current']) ? '#6d28d9' : '#475569'; ?>; padding:4px 10px; border-radius:999px; font-size:0.78rem; font-weight:700;">
                        <?php echo htmlspecialchars($ts['session_label']); ?><?php echo !empty($ts['is_current']) ? ' (Active)' : ''; ?>
                    </span>
                <?php endforeach; ?>
                <input type="text" name="new_session_label" placeholder="e.g. 2028 - 29" style="padding:7px 12px; border:1.5px solid #cbd5e1; border-radius:10px; font-size:0.84rem;" required>
                <label style="font-size:0.8rem; font-weight:700; display:flex; align-items:center; gap:5px; margin:0;">
                    <input type="checkbox" name="make_current_session" value="1"> Set Current
                </label>
                <button type="submit" name="add_academic_session" class="btn-glass" style="padding:7px 14px; font-size:0.82rem;">+ Add Session</button>
            </form>
        </div>

        <!-- Branch Payment Gateway (Razorpay) -->
        <?php
            $use_global_gw_set = (int)($t_brand['use_global_gateway'] ?? 0);
            $gw_settings = getAllSettings(true);
            $gw_scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $gw_host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $gw_base = defined('APP_URL') ? rtrim(APP_URL, '/') : '/abss';
            $gw_webhook_url = $gw_scheme . '://' . $gw_host . $gw_base . '/api/razorpay_webhook.php';
        ?>
        <div id="branchGateway" class="settings-card" style="border-left: 4px solid #16a34a;">
            <h3 class="section-title" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                <span><i class="fas fa-credit-card" style="color:#16a34a;"></i> Branch Payment Gateway (Razorpay)</span>
                <?php if ($use_global_gw_set === 1): ?>
                    <span style="background:#ede9fe; color:#6d28d9; padding:4px 11px; border-radius:999px; font-size:0.74rem; font-weight:800;"><i class="fas fa-globe"></i> Using Global Gateway</span>
                <?php else: ?>
                    <span style="background:#dcfce7; color:#15803d; padding:4px 11px; border-radius:999px; font-size:0.74rem; font-weight:800;"><i class="fas fa-building"></i> Own Branch Razorpay</span>
                <?php endif; ?>
            </h3>

            <?php if ($use_global_gw_set === 1): ?>
                <p style="margin:0; color:#475569; font-size:0.9rem; line-height:1.55;">
                    The <strong>Super Admin</strong> has set this branch to use the centralized <strong>Global Payment Gateway</strong>. All student fee payments are processed automatically through the platform gateway. Contact Super Admin if you want to switch to your own Razorpay account.
                </p>
            <?php else: ?>
                <form action="" method="POST">
                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
                        <div class="portal-input-group">
                            <label>Razorpay Key ID</label>
                            <input type="text" name="razorpay_key_id" value="<?php echo htmlspecialchars($gw_settings['razorpay_key_id'] ?? ''); ?>" placeholder="rzp_live_xxxxxxxxxxxx">
                        </div>
                        <div class="portal-input-group">
                            <label>Razorpay Key Secret</label>
                            <input type="password" name="razorpay_key_secret" value="<?php echo htmlspecialchars($gw_settings['razorpay_key_secret'] ?? ''); ?>" placeholder="Enter Key Secret">
                        </div>
                        <div class="portal-input-group">
                            <label>Webhook Secret (Optional)</label>
                            <input type="password" name="razorpay_webhook_secret" value="<?php echo htmlspecialchars($gw_settings['razorpay_webhook_secret'] ?? ''); ?>" placeholder="Enter Webhook Secret">
                        </div>
                    </div>
                    <div style="font-size:0.78rem; color:#64748b; margin-bottom:14px;">
                        <strong>Webhook URL:</strong> <code><?php echo htmlspecialchars($gw_webhook_url); ?></code>
                    </div>
                    <button type="submit" name="save_branch_razorpay" class="btn-portal" style="background:linear-gradient(135deg,#16a34a,#047857);"><i class="fas fa-save"></i> Save Payment Gateway</button>
                </form>
            <?php endif; ?>
        </div>

        <form action="" method="POST" enctype="multipart/form-data">
            
            <!-- 2-COLUMN GRID LAYOUT -->
            <div class="settings-grid-2col">
                
                <!-- COLUMN 1: BRANCH SECURITY & INFO -->
                <div>
                    
                    <!-- Change Branch Password Card -->
                    <div class="settings-card">
                        <h3 class="section-title">
                            <span><i class="fas fa-key" style="color:#dc2626;"></i> Change Branch Password</span>
                        </h3>
                        <?php if ($branch_email !== ''): ?>
                            <p style="font-size: 0.85rem; color: #64748b; margin-bottom: 15px;">Send a 6-digit OTP to branch mail <strong><?php echo htmlspecialchars($branch_email); ?></strong> to update this branch's password.</p>
                        <?php else: ?>
                            <p style="font-size: 0.85rem; color: #dc2626; margin-bottom: 15px;"><i class="fas fa-exclamation-triangle"></i> No branch email configured yet. Ask Super Admin to add an email for this branch.</p>
                        <?php endif; ?>
                        
                        <?php if (!isset($_SESSION['admin_verification_code'])): ?>
                            <button type="submit" form="sendCodeForm" name="send_verification_code" class="btn-portal" style="width: auto; padding:10px 18px; font-size:0.88rem;" <?php echo $branch_email === '' ? 'disabled' : ''; ?>>
                                <i class="fas fa-paper-plane"></i> Send OTP to Branch Mail
                            </button>
                        <?php else: ?>
                            <div class="portal-form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                                <div class="portal-input-group" style="margin-bottom:0;">
                                    <label>6-Digit OTP</label>
                                    <input type="text" name="verification_code" placeholder="Enter OTP" maxlength="6" autocomplete="one-time-code">
                                </div>
                                <div class="portal-input-group" style="margin-bottom:0;">
                                    <label>New Branch Password</label>
                                    <input type="password" name="new_password" placeholder="Min 6 characters" minlength="6" autocomplete="new-password">
                                </div>
                            </div>
                            <div style="display:flex; gap: 10px; flex-wrap:wrap;">
                                <button type="submit" name="update_admin_password" class="btn-portal" style="width: auto; padding:10px 18px; font-size:0.88rem;">
                                    <i class="fas fa-save"></i> Update Branch Password
                                </button>
                                <button type="submit" form="sendCodeForm" name="send_verification_code" class="btn-glass" style="width: auto; padding:10px 16px; font-size:0.85rem;">
                                    <i class="fas fa-rotate-right"></i> Resend OTP
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- COLUMN 2: TUITION MODES, EXTRA FEES & PLAN FEATURES -->
                <div>
                    <!-- Late Fine System Management Settings -->
                    <div class="settings-card" style="border-left: 4px solid #ea580c;">
                        <h3 class="section-title">
                            <span><i class="fas fa-receipt" style="color:#ea580c;"></i> Late Fine System (विलंब शुल्क)</span>
                            <span style="font-size:0.75rem; background:<?php echo is_fine_system_enabled($settings) ? '#dcfce7' : '#fee2e2'; ?>; color:<?php echo is_fine_system_enabled($settings) ? '#166534' : '#991b1b'; ?>; padding:3px 10px; border-radius:50px; font-weight:800;">
                                <?php echo is_fine_system_enabled($settings) ? '● ACTIVE' : '○ DISABLED'; ?>
                            </span>
                        </h3>
                        <p style="font-size:0.82rem; color:#64748b; margin-top:-10px; margin-bottom:18px;">
                            Automatic fine calculation on monthly tuition bills unpaid past the grace deadline.
                        </p>

                        <!-- Row 1: System Toggle + Grace Days -->
                        <div class="portal-form-row" style="margin-bottom: 15px;">
                            <div class="portal-input-group" style="margin-bottom: 0;">
                                <label><i class="fas fa-toggle-on" style="color:#ea580c;"></i> Fine System Status</label>
                                <select name="settings[fine_system_enabled]">
                                    <option value="1" <?php echo is_fine_system_enabled($settings) ? 'selected' : ''; ?>>Enabled (Active)</option>
                                    <option value="0" <?php echo !is_fine_system_enabled($settings) ? 'selected' : ''; ?>>Disabled (Turn Off Fine)</option>
                                </select>
                            </div>
                            <div class="portal-input-group" style="margin-bottom: 0;">
                                <label><i class="fas fa-calendar-check" style="color:#2563eb;"></i> Grace Days (From 1st)</label>
                                <input type="number" name="settings[fine_grace_days]" value="<?php echo htmlspecialchars($settings['fine_grace_days'] ?? '5'); ?>" min="1" max="28" placeholder="5" required>
                                <small style="color:#64748b; font-size:0.72rem; display:block; margin-top:2px;">1st to Nth of month is fine-free</small>
                            </div>
                        </div>

                        <!-- Row 2: Rate Per Day + Fine Start Month -->
                        <div class="portal-form-row" style="margin-bottom: 18px;">
                            <div class="portal-input-group" style="margin-bottom: 0;">
                                <label><i class="fas fa-coins" style="color:#16a34a;"></i> Late Fine Rate Per Day (₹)</label>
                                <input type="number" name="settings[fine_rate_per_day]" value="<?php echo htmlspecialchars($settings['fine_rate_per_day'] ?? '5.00'); ?>" step="0.01" min="0" placeholder="5.00" required>
                                <small style="color:#64748b; font-size:0.72rem; display:block; margin-top:2px;">Charged per overdue day (e.g. ₹5/day)</small>
                            </div>
                            <div class="portal-input-group" style="margin-bottom: 0;">
                                <label><i class="fas fa-calendar-alt" style="color:#7c3aed;"></i> Fine Start Month <span style="background:#f5f3ff; color:#7c3aed; font-size:0.68rem; padding:1px 7px; border-radius:6px; font-weight:800; margin-left:4px;">NEW</span></label>
                                <input type="month" name="settings[fine_start_month]"
                                    value="<?php echo htmlspecialchars($settings['fine_start_month'] ?? ''); ?>"
                                    style="font-weight:700;"
                                    placeholder="YYYY-MM">
                                <small style="color:#64748b; font-size:0.72rem; display:block; margin-top:2px;">
                                    Fine counts <strong>only from this month onwards</strong>. Bills before this month = ₹0 fine. Leave blank for no restriction.
                                </small>
                            </div>
                        </div>

                        <!-- Divider: Escalating Fine Section -->
                        <div style="border-top: 2px dashed #fed7aa; padding-top: 18px; margin-top: 4px;">
                            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 14px; flex-wrap: wrap;">
                                <div style="background: linear-gradient(135deg, #ea580c, #dc2626); color: #fff; border-radius: 10px; padding: 8px 12px; font-size: 0.88rem; font-weight: 800; flex-shrink: 0;">
                                    <i class="fas fa-layer-group"></i> +₹Rate/mo
                                </div>
                                <div>
                                    <div style="font-weight: 800; color: #1e1b4b; font-size: 0.92rem;">Escalating Fine (Additive Stacking for Old Pending Bills)</div>
                                    <div style="font-size: 0.78rem; color: #64748b; font-weight: 600; margin-top: 2px;">
                                        If <strong>older bills remain unpaid</strong> in current month past grace day, daily rate increases by +₹Rate for each pending month (e.g. ₹5, ₹5+₹5, ₹5+₹5+₹5...).
                                    </div>
                                </div>
                                <!-- Tooltip -->
                                <div style="margin-left: auto; background: #fff7ed; border: 1px solid #fed7aa; border-radius: 10px; padding: 8px 12px; font-size: 0.76rem; color: #92400e; font-weight: 700; max-width: 240px; line-height: 1.5;">
                                    <i class="fas fa-info-circle"></i> <strong>Example (@ ₹5/day):</strong><br>
                                    • Current month bill → ₹5/day<br>
                                    • 1 month old unpaid → ₹10/day (5+5)<br>
                                    • 2 months old unpaid → ₹15/day (5+5+5)
                                </div>
                            </div>

                            <div class="portal-form-row">
                                <div class="portal-input-group" style="margin-bottom: 0;">
                                    <label><i class="fas fa-toggle-on" style="color:#dc2626;"></i> Escalation Status <span style="background:#fef2f2; color:#dc2626; font-size:0.68rem; padding:1px 7px; border-radius:6px; font-weight:800; margin-left:4px;">NEW</span></label>
                                    <select name="settings[fine_escalation_enabled]" id="escalationToggle" onchange="toggleEscalationMonth()">
                                        <option value="0" <?php echo !is_fine_escalation_enabled($settings) ? 'selected' : ''; ?>>Disabled (Flat Normal Rate)</option>
                                        <option value="1" <?php echo is_fine_escalation_enabled($settings) ? 'selected' : ''; ?>>Enabled (Stacking Rate for Old Bills)</option>
                                    </select>
                                    <small style="color:#64748b; font-size:0.72rem; display:block; margin-top:2px;">
                                        When enabled: pending bills from previous months accrue stacked daily fine after hitting the current month's grace day.
                                    </small>
                                </div>
                                <div class="portal-input-group" style="margin-bottom: 0;" id="escalationStartMonthWrap" <?php echo !is_fine_escalation_enabled($settings) ? 'style="display:none;"' : ''; ?>>
                                    <label><i class="fas fa-calendar-day" style="color:#dc2626;"></i> Escalation Applies From Month</label>
                                    <input type="month" name="settings[fine_escalation_start_month]"
                                        value="<?php echo htmlspecialchars($settings['fine_escalation_start_month'] ?? ''); ?>"
                                        style="font-weight:700;">
                                    <small style="color:#64748b; font-size:0.72rem; display:block; margin-top:2px;">
                                        Escalated rate only kicks in from this month onwards. Leave blank to apply immediately.
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>


                    <!-- Save All Settings CTA Button -->
                    <div style="margin-bottom: 30px;">
                        <button type="submit" name="save_settings" class="btn-portal w-100" style="padding: 16px; font-size: 1.1rem; border-radius: 16px;">
                            <i class="fas fa-save"></i> Save Branch Settings
                        </button>
                    </div>
                </div>

            </div>
        </form>

        <!-- Hidden Form for Password Code Trigger -->
        <form id="sendCodeForm" action="" method="POST" style="display:none;">
            <input type="hidden" name="send_verification_code" value="1">
        </form>

    </main>

    <script>
        // Toggle visibility of Escalation Start Month field
        function toggleEscalationMonth() {
            const toggle = document.getElementById('escalationToggle');
            const wrap   = document.getElementById('escalationStartMonthWrap');
            if (!toggle || !wrap) return;
            wrap.style.display = (toggle.value === '1') ? '' : 'none';
        }
    </script>
</body>
</html>
