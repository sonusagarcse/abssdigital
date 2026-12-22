<?php
// admin/unpaid_deposits.php - Separate Audit for Unpaid Security Deposit, Registration Fee, Admission Fee & Advance Amount
require_once 'includes/auth.php';

$msg = '';
$err = '';
$settings = getAllSettings();
$default_reg = (float)($settings['registration_fee'] ?? 100);
$default_adm = (float)($settings['admission_fee'] ?? 2000);
$default_sec = (float)($settings['security_amount'] ?? ($settings['res_fee'] ?? 5000));

// Handle Quick Update / Collection of One-Time Fees & Advance
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_deposit_update'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch. Please refresh and try again.";
    } else {
        $sid = (int)($_POST['student_id'] ?? 0);
        $new_sec = max(0, (float)($_POST['security_amount'] ?? 0));
        $new_reg = max(0, (float)($_POST['registration_fee'] ?? 0));
        $new_adm = max(0, (float)($_POST['admission_fee'] ?? 0));
        $new_adv = max(0, (float)($_POST['advance_amount'] ?? 0));
        $pay_method = trim($_POST['payment_method'] ?? 'Cash');
        $log_receipt = isset($_POST['log_in_ledger']);

        if ($sid > 0) {
            $old_q = $conn->prepare("SELECT name, security_amount, registration_fee, admission_fee, advance_amount FROM students WHERE id = ? LIMIT 1");
            $old_q->bind_param("i", $sid);
            $old_q->execute();
            $old = $old_q->get_result()->fetch_assoc();
            $old_q->close();

            if ($old) {
                $upd = $conn->prepare("UPDATE students SET security_amount = ?, registration_fee = ?, admission_fee = ?, advance_amount = ? WHERE id = ?");
                $upd->bind_param("ddddi", $new_sec, $new_reg, $new_adm, $new_adv, $sid);
                if ($upd->execute()) {
                    // Calculate delta if newly collected to optionally record in fee_payments ledger
                    $delta = max(0, $new_sec - (float)$old['security_amount'])
                           + max(0, $new_reg - (float)$old['registration_fee'])
                           + max(0, $new_adm - (float)$old['admission_fee'])
                           + max(0, $new_adv - (float)$old['advance_amount']);

                    if ($log_receipt && $delta > 0) {
                        $parts = [];
                        if ($new_sec > (float)$old['security_amount']) $parts[] = "Security: ₹" . number_format($new_sec - (float)$old['security_amount'], 0);
                        if ($new_reg > (float)$old['registration_fee']) $parts[] = "Reg: ₹" . number_format($new_reg - (float)$old['registration_fee'], 0);
                        if ($new_adm > (float)$old['admission_fee']) $parts[] = "Adm: ₹" . number_format($new_adm - (float)$old['admission_fee'], 0);
                        if ($new_adv > (float)$old['advance_amount']) $parts[] = "Adv: ₹" . number_format($new_adv - (float)$old['advance_amount'], 0);
                        $remarks = "One-Time/Deposit Collection (" . implode(', ', $parts) . ")";
                        $today = date('Y-m-d');
                        $tid_ud = function_exists('current_tenant_id') ? current_tenant_id() : 1;
                        $p_stmt = $conn->prepare("INSERT INTO fee_payments (tenant_id, student_id, amount, payment_date, payment_method, remarks) VALUES (?, ?, ?, ?, ?, ?)");
                        $p_stmt->bind_param("iidsss", $tid_ud, $sid, $delta, $today, $pay_method, $remarks);
                        $p_stmt->execute();
                        $p_stmt->close();
                    }

                    log_activity('deposit_fee_updated', "Updated deposits/one-time fees for " . $old['name'] . " (Sec: ₹$new_sec, Reg: ₹$new_reg, Adm: ₹$new_adm, Adv: ₹$new_adv)");
                    $msg = "Updated deposits & one-time fees for " . $old['name'] . "!";
                } else {
                    $err = "Failed to update student record.";
                }
                $upd->close();
            }
        }
    }
}

$tid_ud = function_exists('current_tenant_id') ? current_tenant_id() : 1;
// Fetch Summary Metrics
$sum_res = $conn->query("SELECT 
    COUNT(*) AS total_active,
    SUM(security_amount <= 0) AS unpaid_sec,
    SUM(registration_fee <= 0) AS unpaid_reg,
    SUM(admission_fee <= 0) AS unpaid_adm,
    SUM(advance_amount <= 0) AS zero_adv,
    COALESCE(SUM(security_amount), 0) AS total_sec,
    COALESCE(SUM(registration_fee), 0) AS total_reg,
    COALESCE(SUM(admission_fee), 0) AS total_adm,
    COALESCE(SUM(advance_amount), 0) AS total_adv
    FROM students WHERE status = 'active' AND COALESCE(tenant_id, 1) = $tid_ud");
$summary = $sum_res ? $sum_res->fetch_assoc() : [];

// Filter Params
$filter_head = trim($_GET['head'] ?? 'any_unpaid');
$filter_class = trim($_GET['class'] ?? 'all');
$filter_mode = trim($_GET['mode'] ?? 'all');
$search_q = trim($_GET['q'] ?? '');

$where = "s.status = 'active' AND COALESCE(s.tenant_id, 1) = $tid_ud";
$types = "";
$params = [];

if ($filter_head === 'security') {
    $where .= " AND s.security_amount <= 0";
} elseif ($filter_head === 'registration') {
    $where .= " AND s.registration_fee <= 0";
} elseif ($filter_head === 'admission') {
    $where .= " AND s.admission_fee <= 0";
} elseif ($filter_head === 'advance') {
    $where .= " AND s.advance_amount <= 0";
} elseif ($filter_head === 'any_unpaid') {
    $where .= " AND (s.security_amount <= 0 OR s.registration_fee <= 0 OR s.admission_fee <= 0 OR s.advance_amount <= 0)";
}

if ($filter_class !== 'all' && !empty($filter_class)) {
    $where .= " AND s.class_admitted = ?";
    $types .= "s";
    $params[] = $filter_class;
}
if ($filter_mode !== 'all' && !empty($filter_mode)) {
    $where .= " AND LOWER(s.scholar_mode) LIKE ?";
    $types .= "s";
    $params[] = '%' . strtolower($filter_mode) . '%';
}
if (!empty($search_q)) {
    $where .= " AND (s.name LIKE ? OR s.reg_no LIKE ? OR p.parent_name LIKE ? OR COALESCE(p.phone, s.phone) LIKE ?)";
    $like = "%$search_q%";
    $types .= "ssss";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql = "SELECT s.id, s.name, s.reg_no, s.class_admitted, s.scholar_mode, s.security_amount, s.registration_fee, s.admission_fee, s.advance_amount,
        COALESCE(p.parent_name, 'Parent') AS parent_name, COALESCE(p.phone, s.phone, '') AS phone
        FROM students s
        LEFT JOIN parents p ON s.parent_id = p.id
        WHERE $where
        ORDER BY s.name ASC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Distinct classes for dropdown
$classes_res = $conn->query("SELECT DISTINCT class_admitted FROM students WHERE status = 'active' AND class_admitted IS NOT NULL AND class_admitted != '' ORDER BY class_admitted ASC");
$classes_list = [];
if ($classes_res) {
    while ($c = $classes_res->fetch_assoc()) $classes_list[] = $c['class_admitted'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Unpaid Deposits &amp; One-Time Fees | ABSS Admin</title>
    <?php include 'includes/head_css.php'; ?>
    <style>
        .main-content {
            margin-left: var(--sidebar-width, 280px);
            width: calc(100% - var(--sidebar-width, 280px));
            padding: 24px 26px 60px;
            box-sizing: border-box;
        }
        @media (max-width: 992px) {
            .main-content { margin-left: 0 !important; width: 100% !important; padding: 84px 16px 60px !important; }
        }
        .dep-kpi-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 24px; }
        @media (max-width: 1150px) { .dep-kpi-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 600px) { .dep-kpi-grid { grid-template-columns: 1fr; } }

        .dep-kpi-card {
            background: #ffffff;
            border-radius: 18px;
            padding: 18px 20px;
            border: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            gap: 14px;
            text-decoration: none;
            color: inherit;
            transition: transform 0.2s, box-shadow 0.2s;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.03);
        }
        .dep-kpi-card:hover { transform: translateY(-3px); box-shadow: 0 10px 24px rgba(15, 23, 42, 0.07); }
        .dep-kpi-card.active-kpi { border-width: 2px; border-color: #2563eb; background: #f8fafc; }
        .dep-kpi-icon { width: 48px; height: 48px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; flex-shrink: 0; }

        .dep-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 18px; }
        .dep-tab {
            padding: 8px 16px;
            border-radius: 50px;
            font-size: 0.82rem;
            font-weight: 800;
            text-decoration: none;
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #e2e8f0;
            transition: all 0.15s;
        }
        .dep-tab.active, .dep-tab:hover { background: #0f172a; color: #ffffff; border-color: #0f172a; }

        .badge-paid-amt { background: #dcfce7; color: #15803d; padding: 4px 10px; border-radius: 8px; font-size: 0.78rem; font-weight: 800; display: inline-block; white-space: nowrap; }
        .badge-unpaid-amt { background: #fee2e2; color: #b91c1c; padding: 4px 10px; border-radius: 8px; font-size: 0.76rem; font-weight: 800; display: inline-block; white-space: nowrap; border: 1px solid #fecaca; }
        .badge-zero-adv { background: #f1f5f9; color: #64748b; padding: 4px 10px; border-radius: 8px; font-size: 0.76rem; font-weight: 700; display: inline-block; white-space: nowrap; }
        .badge-has-adv { background: #e0f2fe; color: #0369a1; padding: 4px 10px; border-radius: 8px; font-size: 0.78rem; font-weight: 800; display: inline-block; white-space: nowrap; }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 14px;">
            <div>
                <h1 style="margin: 0 0 4px 0;"><i class="fas fa-shield-alt" style="color:#7c3aed;"></i> Unpaid Deposits &amp; One-Time Fees</h1>
                <p style="margin: 0; color: #64748b;">Separate evaluation of Security Deposit, Registration Fee, Admission Fee &amp; Advance Amount across active students.</p>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <button type="button" onclick="exportDepositsCSV()" class="btn-glass" style="cursor:pointer;">
                    <i class="fas fa-file-csv" style="color:#0284c7;"></i> Export CSV
                </button>
                <a href="fees" class="btn-portal" style="text-decoration:none;">
                    <i class="fas fa-arrow-left"></i> Fee Ledger
                </a>
            </div>
        </header>

        <?php if ($msg): ?>
            <div style="background:#f0fdf4; border:1px solid #86efac; color:#166534; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700;">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($msg); ?>
            </div>
        <?php endif; ?>
        <?php if ($err): ?>
            <div style="background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700;">
                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($err); ?>
            </div>
        <?php endif; ?>

        <!-- 4 CLICKABLE KPI CARDS -->
        <div class="dep-kpi-grid">
            <a href="?head=security" class="dep-kpi-card <?php echo $filter_head === 'security' ? 'active-kpi' : ''; ?>">
                <div class="dep-kpi-icon" style="background:#f3e8ff; color:#7c3aed;"><i class="fas fa-shield-alt"></i></div>
                <div>
                    <div style="font-size:1.45rem; font-weight:900; color:#dc2626;"><?php echo (int)($summary['unpaid_sec'] ?? 0); ?> <small style="font-size:0.78rem; color:#64748b; font-weight:700;">/ <?php echo (int)($summary['total_active'] ?? 0); ?></small></div>
                    <div style="font-size:0.8rem; font-weight:800; color:#0f172a;">Unpaid Security Deposit</div>
                    <small style="font-size:0.72rem; color:#7c3aed; font-weight:700;">Collected: ₹<?php echo number_format((float)($summary['total_sec'] ?? 0), 0); ?></small>
                </div>
            </a>

            <a href="?head=registration" class="dep-kpi-card <?php echo $filter_head === 'registration' ? 'active-kpi' : ''; ?>">
                <div class="dep-kpi-icon" style="background:#dbeafe; color:#2563eb;"><i class="fas fa-id-card"></i></div>
                <div>
                    <div style="font-size:1.45rem; font-weight:900; color:#dc2626;"><?php echo (int)($summary['unpaid_reg'] ?? 0); ?> <small style="font-size:0.78rem; color:#64748b; font-weight:700;">/ <?php echo (int)($summary['total_active'] ?? 0); ?></small></div>
                    <div style="font-size:0.8rem; font-weight:800; color:#0f172a;">Unpaid Registration Fee</div>
                    <small style="font-size:0.72rem; color:#2563eb; font-weight:700;">Collected: ₹<?php echo number_format((float)($summary['total_reg'] ?? 0), 0); ?></small>
                </div>
            </a>

            <a href="?head=admission" class="dep-kpi-card <?php echo $filter_head === 'admission' ? 'active-kpi' : ''; ?>">
                <div class="dep-kpi-icon" style="background:#dcfce7; color:#16a34a;"><i class="fas fa-file-invoice-dollar"></i></div>
                <div>
                    <div style="font-size:1.45rem; font-weight:900; color:#dc2626;"><?php echo (int)($summary['unpaid_adm'] ?? 0); ?> <small style="font-size:0.78rem; color:#64748b; font-weight:700;">/ <?php echo (int)($summary['total_active'] ?? 0); ?></small></div>
                    <div style="font-size:0.8rem; font-weight:800; color:#0f172a;">Unpaid Admission Fee</div>
                    <small style="font-size:0.72rem; color:#16a34a; font-weight:700;">Collected: ₹<?php echo number_format((float)($summary['total_adm'] ?? 0), 0); ?></small>
                </div>
            </a>

            <a href="?head=advance" class="dep-kpi-card <?php echo $filter_head === 'advance' ? 'active-kpi' : ''; ?>">
                <div class="dep-kpi-icon" style="background:#ffedd5; color:#ea580c;"><i class="fas fa-wallet"></i></div>
                <div>
                    <div style="font-size:1.45rem; font-weight:900; color:#ea580c;"><?php echo (int)($summary['zero_adv'] ?? 0); ?> <small style="font-size:0.78rem; color:#64748b; font-weight:700;">/ <?php echo (int)($summary['total_active'] ?? 0); ?></small></div>
                    <div style="font-size:0.8rem; font-weight:800; color:#0f172a;">No Advance Amount</div>
                    <small style="font-size:0.72rem; color:#ea580c; font-weight:700;">Advance Held: ₹<?php echo number_format((float)($summary['total_adv'] ?? 0), 0); ?></small>
                </div>
            </a>
        </div>

        <!-- MAIN CARD -->
        <div class="portal-card" style="padding: 22px 24px;">
            <!-- Filter Tabs -->
            <div class="dep-tabs">
                <a href="?head=any_unpaid" class="dep-tab <?php echo $filter_head === 'any_unpaid' ? 'active' : ''; ?>">Any Unpaid / Missing</a>
                <a href="?head=security" class="dep-tab <?php echo $filter_head === 'security' ? 'active' : ''; ?>">Unpaid Security Deposit</a>
                <a href="?head=registration" class="dep-tab <?php echo $filter_head === 'registration' ? 'active' : ''; ?>">Unpaid Registration Fee</a>
                <a href="?head=admission" class="dep-tab <?php echo $filter_head === 'admission' ? 'active' : ''; ?>">Unpaid Admission Fee</a>
                <a href="?head=advance" class="dep-tab <?php echo $filter_head === 'advance' ? 'active' : ''; ?>">No Advance Amount</a>
                <a href="?head=all" class="dep-tab <?php echo $filter_head === 'all' ? 'active' : ''; ?>">All Active Students</a>
            </div>

            <!-- Search & Dropdown Filters -->
            <form method="GET" style="display: grid; grid-template-columns: 2fr 1fr 1fr auto; gap: 12px; margin-bottom: 20px; align-items: center;">
                <input type="hidden" name="head" value="<?php echo htmlspecialchars($filter_head); ?>">
                <input type="text" name="q" value="<?php echo htmlspecialchars($search_q); ?>" placeholder="Search student name, reg no, parent or phone..." style="padding: 10px 14px; border: 1.5px solid #cbd5e1; border-radius: 12px; font-size: 0.88rem; width: 100%; box-sizing: border-box;">
                <select name="class" style="padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 12px; font-size: 0.88rem;">
                    <option value="all">All Classes</option>
                    <?php foreach ($classes_list as $cl): ?>
                        <option value="<?php echo htmlspecialchars($cl); ?>" <?php echo $filter_class === $cl ? 'selected' : ''; ?>><?php echo htmlspecialchars($cl); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="mode" style="padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 12px; font-size: 0.88rem;">
                    <option value="all">All Modes</option>
                    <option value="hostler" <?php echo $filter_mode === 'hostler' ? 'selected' : ''; ?>>Hostler</option>
                    <option value="day" <?php echo $filter_mode === 'day' ? 'selected' : ''; ?>>Day Scholar</option>
                </select>
                <button type="submit" class="btn-portal" style="padding: 10px 18px;"><i class="fas fa-filter"></i> Apply</button>
            </form>

            <!-- Table -->
            <div style="overflow-x: auto;">
                <table id="depositsTable" style="width: 100%; border-collapse: collapse; min-width: 820px;">
                    <thead>
                        <tr style="border-bottom: 2px solid #f1f5f9; text-align: left; font-size: 0.74rem; text-transform: uppercase; color: #64748b;">
                            <th style="padding: 10px;">#</th>
                            <th style="padding: 10px;">Student &amp; Reg No</th>
                            <th style="padding: 10px;">Parent &amp; Phone</th>
                            <th style="padding: 10px;">Class / Mode</th>
                            <th style="padding: 10px;">Security Deposit</th>
                            <th style="padding: 10px;">Registration Fee</th>
                            <th style="padding: 10px;">Admission Fee</th>
                            <th style="padding: 10px;">Advance Amount</th>
                            <th style="padding: 10px; text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($students)): ?>
                            <tr>
                                <td colspan="9" style="text-align: center; padding: 45px; color: #166534; font-weight: 700;">
                                    <i class="fas fa-check-circle" style="font-size: 2.2rem; display: block; margin-bottom: 8px;"></i>
                                    No matching unpaid records found for this filter!
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $idx = 1; foreach ($students as $st): 
                                $sec = (float)$st['security_amount'];
                                $reg = (float)$st['registration_fee'];
                                $adm = (float)$st['admission_fee'];
                                $adv = (float)$st['advance_amount'];
                            ?>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 12px 10px; font-weight: 800; color: #94a3b8;"><?php echo $idx++; ?></td>
                                <td style="padding: 12px 10px;">
                                    <div style="font-weight: 800; color: #0f172a; font-size: 0.92rem;"><?php echo htmlspecialchars($st['name']); ?></div>
                                    <small style="color: #2563eb; font-weight: 700; font-family: monospace;"><?php echo htmlspecialchars($st['reg_no'] ?: '-'); ?></small>
                                </td>
                                <td style="padding: 12px 10px;">
                                    <div style="font-weight: 700; color: #334155; font-size: 0.85rem;"><?php echo htmlspecialchars($st['parent_name']); ?></div>
                                    <small style="color: #64748b;"><?php echo htmlspecialchars($st['phone'] ?: '-'); ?></small>
                                </td>
                                <td style="padding: 12px 10px;">
                                    <span style="font-weight: 700; font-size: 0.82rem; color: #0f172a; display: block;"><?php echo htmlspecialchars($st['class_admitted'] ?: '-'); ?></span>
                                    <small style="color: #64748b; font-weight: 600;"><?php echo htmlspecialchars($st['scholar_mode'] ?: 'Day'); ?></small>
                                </td>
                                <td style="padding: 12px 10px;">
                                    <?php echo $sec > 0 ? '<span class="badge-paid-amt">₹' . number_format($sec, 0) . '</span>' : '<span class="badge-unpaid-amt">Unpaid</span>'; ?>
                                </td>
                                <td style="padding: 12px 10px;">
                                    <?php echo $reg > 0 ? '<span class="badge-paid-amt">₹' . number_format($reg, 0) . '</span>' : '<span class="badge-unpaid-amt">Unpaid</span>'; ?>
                                </td>
                                <td style="padding: 12px 10px;">
                                    <?php echo $adm > 0 ? '<span class="badge-paid-amt">₹' . number_format($adm, 0) . '</span>' : '<span class="badge-unpaid-amt">Unpaid</span>'; ?>
                                </td>
                                <td style="padding: 12px 10px;">
                                    <?php echo $adv > 0 ? '<span class="badge-has-adv">₹' . number_format($adv, 0) . '</span>' : '<span class="badge-zero-adv">₹0</span>'; ?>
                                </td>
                                <td style="padding: 12px 10px; text-align: right; white-space: nowrap;">
                                    <button type="button" onclick='openCollectModal(<?php echo json_encode($st); ?>)' class="btn-portal" style="padding: 7px 13px; font-size: 0.78rem;">
                                        <i class="fas fa-edit"></i> Collect / Edit
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Quick Collect / Update Modal -->
    <div id="collectDepositModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.72); backdrop-filter:blur(6px); z-index:99999; align-items:center; justify-content:center; padding:16px;">
        <div style="background:#fff; border-radius:24px; padding:28px; width:100%; max-width:480px; box-shadow:0 25px 60px rgba(0,0,0,0.3);">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h3 style="margin:0; font-size:1.2rem; color:#0f172a;"><i class="fas fa-hand-holding-usd" style="color:#2563eb;"></i> Update / Collect: <span id="modalStudentName"></span></h3>
                <button type="button" onclick="closeCollectModal()" style="background:#f1f5f9; border:none; width:32px; height:32px; border-radius:50%; cursor:pointer;"><i class="fas fa-times"></i></button>
            </div>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="student_id" id="modalStudentId">

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:14px;">
                    <div class="portal-input-group" style="margin-bottom:0;">
                        <label>Security Deposit (₹)</label>
                        <input type="number" step="1" min="0" name="security_amount" id="modalSecAmt" required>
                        <small style="color:#64748b;">Std: ₹<?php echo (int)$default_sec; ?></small>
                    </div>
                    <div class="portal-input-group" style="margin-bottom:0;">
                        <label>Registration Fee (₹)</label>
                        <input type="number" step="1" min="0" name="registration_fee" id="modalRegAmt" required>
                        <small style="color:#64748b;">Std: ₹<?php echo (int)$default_reg; ?></small>
                    </div>
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:14px;">
                    <div class="portal-input-group" style="margin-bottom:0;">
                        <label>Admission Fee (₹)</label>
                        <input type="number" step="1" min="0" name="admission_fee" id="modalAdmAmt" required>
                        <small style="color:#64748b;">Std: ₹<?php echo (int)$default_adm; ?></small>
                    </div>
                    <div class="portal-input-group" style="margin-bottom:0;">
                        <label>Advance Amount (₹)</label>
                        <input type="number" step="1" min="0" name="advance_amount" id="modalAdvAmt" required>
                    </div>
                </div>

                <div class="portal-input-group" style="margin-bottom:14px;">
                    <label>Payment Mode</label>
                    <select name="payment_method">
                        <option value="Cash">Cash</option>
                        <option value="UPI / Online">UPI / Online</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                    </select>
                </div>

                <label style="display:flex; align-items:center; gap:8px; font-weight:700; font-size:0.84rem; color:#334155; margin-bottom:18px; cursor:pointer;">
                    <input type="checkbox" name="log_in_ledger" value="1" checked>
                    Record newly added amount as receipt in Fee Ledger
                </label>

                <div style="display:flex; gap:10px;">
                    <button type="submit" name="save_deposit_update" class="btn-portal" style="flex:1; justify-content:center;">
                        <i class="fas fa-save"></i> Save &amp; Update
                    </button>
                    <button type="button" onclick="closeCollectModal()" class="btn-glass">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openCollectModal(st) {
            document.getElementById('modalStudentId').value = st.id;
            document.getElementById('modalStudentName').textContent = st.name;
            document.getElementById('modalSecAmt').value = parseFloat(st.security_amount || 0);
            document.getElementById('modalRegAmt').value = parseFloat(st.registration_fee || 0);
            document.getElementById('modalAdmAmt').value = parseFloat(st.admission_fee || 0);
            document.getElementById('modalAdvAmt').value = parseFloat(st.advance_amount || 0);
            document.getElementById('collectDepositModal').style.display = 'flex';
        }
        function closeCollectModal() {
            document.getElementById('collectDepositModal').style.display = 'none';
        }
        function exportDepositsCSV() {
            var rows = document.querySelectorAll('#depositsTable tr');
            var csv = [];
            rows.forEach(function(row) {
                var cols = row.querySelectorAll('th, td');
                var rowData = [];
                for (var i = 0; i < cols.length - 1; i++) {
                    var txt = cols[i].innerText.replace(/\s+/g, ' ').trim().replace(/"/g, '""');
                    rowData.push('"' + txt + '"');
                }
                csv.push(rowData.join(','));
            });
            var blob = new Blob([csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
            var link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = 'unpaid_deposits_and_fees_' + new Date().toISOString().slice(0,10) + '.csv';
            link.click();
        }
    </script>
</body>
</html>
