<?php
// superadmin/dashboard.php — Executive SaaS Analytics Dashboard (100% Live DB Data)
require_once __DIR__ . '/includes/auth.php';

$lifecycle = get_saas_lifecycle_config($conn);
if (function_exists('sync_saas_tenant_lifecycle')) {
    sync_saas_tenant_lifecycle($conn);
}

// Date Range Filter (drives Revenue & Period KPIs)
$range = $_GET['range'] ?? 'month';
if (!in_array($range, ['today', 'week', 'month', 'year', 'all'], true)) {
    $range = 'month';
}
$today_ymd = date('Y-m-d');
if ($range === 'today') {
    $range_start = $today_ymd;
    $range_label = 'Today';
} elseif ($range === 'week') {
    $range_start = date('Y-m-d', strtotime('monday this week'));
    $range_label = 'This week';
} elseif ($range === 'month') {
    $range_start = date('Y-m-01');
    $range_label = 'This month';
} elseif ($range === 'year') {
    $range_start = date('Y-01-01');
    $range_label = 'This year';
} else {
    $range_start = '2000-01-01';
    $range_label = 'All time';
}

// Helper: compact Indian number formatting (e.g. ₹4.5L, ₹85K)
if (!function_exists('sa_format_inr_short')) {
    function sa_format_inr_short(float $num): string {
        if ($num >= 10000000) return '₹' . round($num / 10000000, 2) . 'Cr';
        if ($num >= 100000)   return '₹' . round($num / 100000, 1) . 'L';
        if ($num >= 1000)     return '₹' . round($num / 1000, 1) . 'K';
        return '₹' . number_format($num, 0);
    }
}
if (!function_exists('sa_time_ago')) {
    function sa_time_ago($datetime): string {
        $ts = is_numeric($datetime) ? (int)$datetime : strtotime((string)$datetime);
        if (!$ts) return '';
        $diff = time() - $ts;
        if ($diff < 60) return 'Just now';
        if ($diff < 3600) return floor($diff / 60) . ' min ago';
        if ($diff < 86400) return floor($diff / 3600) . ' hr ago';
        if ($diff < 604800) return floor($diff / 86400) . ' d ago';
        return date('d M Y', $ts);
    }
}

// 1. All Tenants + Strength + Collected Fees
$tenants = $conn->query("
    SELECT t.*,
           (SELECT COUNT(*) FROM students s WHERE COALESCE(s.tenant_id, 1) = t.id AND s.status = 'active') AS active_students,
           (SELECT COUNT(*) FROM teachers tc WHERE COALESCE(tc.tenant_id, 1) = t.id AND tc.status = 'active') AS active_teachers,
           (SELECT COALESCE(SUM(fp.amount), 0) FROM fee_payments fp WHERE COALESCE(fp.tenant_id, 1) = t.id) AS total_collected
    FROM saas_tenants t
    ORDER BY active_students DESC, t.id ASC
")->fetch_all(MYSQLI_ASSOC);

$total_schools = count($tenants);
$active_schools = 0;
$trial_schools = 0;
$pending_approvals = 0;
$hold_schools = 0;
$suspended_schools = 0;
$expiring_7d = 0;
$unpaid_non_primary = 0;
$platform_students = 0;
$platform_teachers = 0;
$platform_saas_total = 0.0;
$platform_fees_all = 0.0;
$paid_branches = 0;

$seven_days_later = date('Y-m-d', strtotime('+7 days'));
foreach ($tenants as $tn) {
    $st = (string)($tn['subscription_status'] ?? 'active');
    if ($st === 'active') $active_schools++;
    elseif ($st === 'trial') $trial_schools++;
    elseif ($st === 'pending') $pending_approvals++;
    elseif ($st === 'hold') $hold_schools++;
    else $suspended_schools++;

    if ($st === 'trial' && !empty($tn['trial_ends_at']) && $tn['trial_ends_at'] >= $today_ymd && $tn['trial_ends_at'] <= $seven_days_later) {
        $expiring_7d++;
    }

    $saas_amt = (float)($tn['payment_amount'] ?? 0);
    if ($saas_amt > 0) {
        $platform_saas_total += $saas_amt;
        $paid_branches++;
    } elseif ((int)$tn['id'] > 1 && in_array($st, ['pending', 'trial', 'hold'], true)) {
        $unpaid_non_primary++;
    }

    $platform_students += (int)($tn['active_students'] ?? 0);
    $platform_teachers += (int)($tn['active_teachers'] ?? 0);
    $platform_fees_all += (float)($tn['total_collected'] ?? 0);
}

// Potential pending SaaS amount (unpaid trial/hold/pending branches * activation fee)
$activation_fee = (float)$lifecycle['activation_amount'];
$pending_saas_amount = $unpaid_non_primary * $activation_fee;

// Hostellers vs Day Scholars across platform
$hostellers_count = 0;
$day_scholars_count = 0;
$mode_res = $conn->query("
    SELECT
        SUM(CASE
            WHEN LOWER(TRIM(COALESCE(scholar_mode, ''))) LIKE '%host%' THEN 1
            WHEN TRIM(COALESCE(scholar_mode, '')) = '' AND residence_type = 'hosteller' THEN 1
            ELSE 0
        END) AS hostellers,
        SUM(CASE
            WHEN TRIM(COALESCE(scholar_mode, '')) != '' AND LOWER(TRIM(scholar_mode)) NOT LIKE '%host%' THEN 1
            WHEN TRIM(COALESCE(scholar_mode, '')) = '' AND residence_type = 'day_scholar' THEN 1
            ELSE 0
        END) AS day_scholars
    FROM students
    WHERE status = 'active'
");
if ($mode_res && ($mr = $mode_res->fetch_assoc())) {
    $hostellers_count = (int)($mr['hostellers'] ?? 0);
    $day_scholars_count = (int)($mr['day_scholars'] ?? 0);
}

// Period-filtered Student Fee Collection & SaaS Collection
$period_fees = 0.0;
$pf_q = $conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total FROM fee_payments WHERE payment_date >= ?");
if ($pf_q) {
    $pf_q->bind_param("s", $range_start);
    $pf_q->execute();
    $period_fees = (float)($pf_q->get_result()->fetch_assoc()['total'] ?? 0);
    $pf_q->close();
}

$period_saas = 0.0;
$ps_q = $conn->prepare("SELECT COALESCE(SUM(payment_amount), 0) AS total FROM saas_tenants WHERE payment_amount > 0 AND DATE(COALESCE(paid_at, created_at)) >= ?");
if ($ps_q) {
    $ps_q->bind_param("s", $range_start);
    $ps_q->execute();
    $period_saas = (float)($ps_q->get_result()->fetch_assoc()['total'] ?? 0);
    $ps_q->close();
}

// New students added in period (for growth badge)
$new_students_period = 0;
$ns_q = $conn->prepare("SELECT COUNT(*) AS c FROM students WHERE status = 'active' AND DATE(COALESCE(admission_date, created_at)) >= ?");
if ($ns_q) {
    $ns_q->bind_param("s", $range_start);
    $ns_q->execute();
    $new_students_period = (int)($ns_q->get_result()->fetch_assoc()['c'] ?? 0);
    $ns_q->close();
}

// 2. Last 6 Months — Monthly Fee Revenue & Cumulative Student Growth
$months_keys = [];
$months_labels = [];
$monthly_revenue = [];
$monthly_students = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("first day of -$i month"));
    $months_keys[] = $ym;
    $months_labels[] = date('M', strtotime($ym . '-01'));
    $monthly_revenue[$ym] = 0.0;
    $monthly_students[$ym] = 0;
}

$six_start = date('Y-m-01', strtotime('first day of -5 month'));
$mr_q = $conn->prepare("
    SELECT DATE_FORMAT(payment_date, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total
    FROM fee_payments
    WHERE payment_date >= ?
    GROUP BY ym
");
if ($mr_q) {
    $mr_q->bind_param("s", $six_start);
    $mr_q->execute();
    $mres = $mr_q->get_result();
    while ($r = $mres->fetch_assoc()) {
        if (isset($monthly_revenue[$r['ym']])) {
            $monthly_revenue[$r['ym']] = round((float)$r['total'], 2);
        }
    }
    $mr_q->close();
}

// Cumulative active students at end of each of the last 6 months
$st_cum_q = $conn->prepare("
    SELECT COUNT(*) AS c
    FROM students
    WHERE status = 'active' AND DATE(COALESCE(admission_date, created_at)) <= ?
");
if ($st_cum_q) {
    foreach ($months_keys as $ym) {
        $m_end = date('Y-m-t', strtotime($ym . '-01'));
        $st_cum_q->bind_param("s", $m_end);
        $st_cum_q->execute();
        $monthly_students[$ym] = (int)($st_cum_q->get_result()->fetch_assoc()['c'] ?? 0);
    }
    $st_cum_q->close();
}

// 3. Branch Status Distribution (real counts + %)
$status_dist = [
    ['label' => 'Active',    'count' => $active_schools,    'color' => '#7c3aed'],
    ['label' => 'Trial',     'count' => $trial_schools,     'color' => '#3b82f6'],
    ['label' => 'Pending',   'count' => $pending_approvals, 'color' => '#10b981'],
    ['label' => 'On Hold',   'count' => $hold_schools,      'color' => '#f59e0b'],
    ['label' => 'Other',     'count' => $suspended_schools, 'color' => '#ec4899'],
];

// 4. Failed Push Notifications in last 7 days
$failed_push_7d = 0;
if (function_exists('get_saas_table_exists') && get_saas_table_exists($conn, 'notification_history')) {
    $fp_q = $conn->query("SELECT COALESCE(SUM(failed_count), 0) AS c FROM notification_history WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
    if ($fp_q) $failed_push_7d = (int)($fp_q->fetch_assoc()['c'] ?? 0);
}

// 5. Recent Platform Activity (merged from registrations, payments, activity_logs)
$activities = [];

$act_t = $conn->query("SELECT id, school_name, branch_name, subscription_status, paid_at, payment_amount, created_at FROM saas_tenants ORDER BY id DESC LIMIT 4");
if ($act_t) {
    while ($r = $act_t->fetch_assoc()) {
        $bname = $r['school_name'] . (!empty($r['branch_name']) ? ' (' . $r['branch_name'] . ')' : '');
        if (!empty($r['paid_at']) && (float)$r['payment_amount'] > 0) {
            $activities[] = [
                'ts' => strtotime($r['paid_at']),
                'icon' => 'fa-indian-rupee-sign', 'bg' => '#dcfce7', 'color' => '#15803d',
                'text' => 'SaaS payment ₹' . number_format((float)$r['payment_amount'], 0) . ' from ' . $bname,
                'url' => 'branch_settings',
            ];
        }
        $activities[] = [
            'ts' => strtotime($r['created_at']),
            'icon' => 'fa-school', 'bg' => '#e0f2fe', 'color' => '#0284c7',
            'text' => 'School registered: ' . $bname,
            'url' => 'branch_settings',
        ];
    }
}

$act_p = $conn->query("
    SELECT fp.amount, fp.payment_date, fp.created_at, s.name AS student_name, t.school_name
    FROM fee_payments fp
    LEFT JOIN students s ON s.id = fp.student_id
    LEFT JOIN saas_tenants t ON t.id = COALESCE(fp.tenant_id, 1)
    ORDER BY fp.id DESC LIMIT 4
");
if ($act_p) {
    while ($r = $act_p->fetch_assoc()) {
        $activities[] = [
            'ts' => strtotime($r['created_at'] ?: $r['payment_date']),
            'icon' => 'fa-wallet', 'bg' => '#ede9fe', 'color' => '#6d28d9',
            'text' => 'Fee ₹' . number_format((float)$r['amount'], 0) . ' received — ' . ($r['student_name'] ?: 'Student') . ($r['school_name'] ? ' (' . $r['school_name'] . ')' : ''),
            'url' => 'dashboard',
        ];
    }
}

if (function_exists('get_saas_table_exists') && get_saas_table_exists($conn, 'activity_logs')) {
    $act_l = $conn->query("SELECT action_details, action_type, created_at FROM activity_logs ORDER BY id DESC LIMIT 4");
    if ($act_l) {
        while ($r = $act_l->fetch_assoc()) {
            $txt = trim((string)($r['action_details'] ?: $r['action_type']));
            if ($txt !== '') {
                $activities[] = [
                    'ts' => strtotime($r['created_at']),
                    'icon' => 'fa-bolt', 'bg' => '#fef3c7', 'color' => '#b45309',
                    'text' => function_exists('mb_strimwidth') ? mb_strimwidth($txt, 0, 72, '...') : (strlen($txt) > 72 ? substr($txt, 0, 69) . '...' : $txt),
                    'url' => 'dashboard',
                ];
            }
        }
    }
}
usort($activities, function ($a, $b) { return $b['ts'] <=> $a['ts']; });
$activities = array_slice($activities, 0, 6);

// 6. Top 5 Schools by Active Students
$top_schools = array_slice($tenants, 0, 5);

// 7. Pending Actions Count
$pending_actions_list = [];
if ($pending_approvals > 0) {
    $pending_actions_list[] = [
        'icon' => 'fa-school', 'bg' => '#dcfce7', 'color' => '#15803d', 'row_bg' => '#f0fdf4',
        'text' => $pending_approvals . ' School registration request' . ($pending_approvals === 1 ? '' : 's'),
        'cta' => 'Review →', 'cta_color' => '#6d28d9', 'url' => 'branch_settings',
    ];
}
if ($hold_schools > 0 || $unpaid_non_primary > 0) {
    $cnt_unpaid = max($hold_schools, $unpaid_non_primary);
    $pending_actions_list[] = [
        'icon' => 'fa-file-invoice-dollar', 'bg' => '#ede9fe', 'color' => '#6d28d9', 'row_bg' => '#f5f3ff',
        'text' => $cnt_unpaid . ' Unpaid SaaS branch' . ($cnt_unpaid === 1 ? '' : 'es') . ' (₹' . number_format($pending_saas_amount, 0) . ')',
        'cta' => 'View →', 'cta_color' => '#6d28d9', 'url' => 'branch_settings',
    ];
}
if ($expiring_7d > 0) {
    $pending_actions_list[] = [
        'icon' => 'fa-calendar-xmark', 'bg' => '#fee2e2', 'color' => '#dc2626', 'row_bg' => '#fff1f2',
        'text' => $expiring_7d . ' Trial' . ($expiring_7d === 1 ? '' : 's') . ' expiring in next 7 days',
        'cta' => 'Manage →', 'cta_color' => '#dc2626', 'url' => 'branch_settings',
    ];
}
if ($failed_push_7d > 0) {
    $pending_actions_list[] = [
        'icon' => 'fa-triangle-exclamation', 'bg' => '#fef3c7', 'color' => '#d97706', 'row_bg' => '#fffbeb',
        'text' => $failed_push_7d . ' Failed push notification' . ($failed_push_7d === 1 ? '' : 's') . ' (7d)',
        'cta' => 'Check →', 'cta_color' => '#b45309', 'url' => 'platform_settings',
    ];
}
$pending_total_badge = $pending_approvals + $hold_schools + $expiring_7d + ($failed_push_7d > 0 ? 1 : 0);

$sa_name = $_SESSION['super_admin_name'] ?? 'Super Admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Analytics Dashboard | ABSS Super Admin</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <style>
        .sa-main { padding: 18px 24px 32px !important; }

        /* Top Utility Bar */
        .dash-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            background: #ffffff;
            border: 1px solid #e6ebf5;
            border-radius: 16px;
            padding: 10px 18px;
            margin-bottom: 18px;
            box-shadow: 0 2px 10px rgba(15, 23, 66, 0.03);
            flex-wrap: wrap;
        }
        .dash-search-form {
            flex: 1;
            min-width: 220px;
            max-width: 440px;
            position: relative;
            display: flex;
            align-items: center;
        }
        .dash-search-form i { position: absolute; left: 13px; color: #94a3b8; font-size: 0.88rem; }
        .dash-search-form input {
            width: 100%;
            padding: 9px 14px 9px 36px;
            border: 1px solid #e2e8f0;
            border-radius: 11px;
            background: #f8fafc;
            font-family: inherit;
            font-size: 0.85rem;
            font-weight: 500;
            color: #0f172a;
            outline: none;
        }
        .dash-search-form input:focus { border-color: #7c3aed; background: #fff; box-shadow: 0 0 0 3px rgba(124,58,237,0.1); }
        .dash-top-right { display: flex; align-items: center; gap: 12px; }
        .dash-bell {
            position: relative;
            width: 38px;
            height: 38px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #334155;
            text-decoration: none;
            font-size: 1.05rem;
            transition: background 0.15s;
        }
        .dash-bell:hover { background: #f1f5f9; }
        .dash-bell-dot {
            position: absolute;
            top: 7px; right: 8px;
            width: 8px; height: 8px;
            border-radius: 50%;
            background: #ef4444;
            border: 2px solid #fff;
        }
        .dash-user {
            display: flex; align-items: center; gap: 9px;
            padding-left: 12px;
            border-left: 1px solid #e2e8f0;
            text-decoration: none; color: #0f172a;
        }
        .dash-avatar {
            width: 36px; height: 36px; border-radius: 50%;
            background: linear-gradient(135deg, #7c3aed, #4f46e5);
            color: #fff; font-weight: 800; font-size: 0.9rem;
            display: flex; align-items: center; justify-content: center;
        }
        .dash-user strong { display: block; font-size: 0.84rem; font-weight: 800; line-height: 1.15; }
        .dash-user span { display: block; font-size: 0.7rem; color: #64748b; font-weight: 600; }

        /* Title + Date Pill Filter Row */
        .dash-filter-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            margin-bottom: 18px;
            flex-wrap: wrap;
        }
        .dash-title h1 { margin: 0; font-size: 1.45rem; font-weight: 800; color: #161d52; letter-spacing: -0.02em; }
        .dash-title p { margin: 3px 0 0; font-size: 0.84rem; color: #64748b; font-weight: 500; }
        .dash-meta-controls { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .dash-date-pill {
            display: inline-flex; align-items: center; gap: 8px;
            background: #fff; border: 1px solid #e2e8f0; border-radius: 12px;
            padding: 8px 13px; font-size: 0.78rem; font-weight: 700; color: #334155;
            box-shadow: 0 2px 8px rgba(15,23,66,0.03);
        }
        .dash-range-pills {
            display: inline-flex; align-items: center; gap: 3px;
            background: #fff; border: 1px solid #e2e8f0; border-radius: 12px;
            padding: 4px;
            box-shadow: 0 2px 8px rgba(15,23,66,0.03);
        }
        .dash-range-pills a {
            padding: 6px 12px; border-radius: 8px;
            font-size: 0.78rem; font-weight: 700; color: #475569;
            text-decoration: none; transition: all 0.15s; white-space: nowrap;
        }
        .dash-range-pills a:hover { background: #f1f5f9; color: #0f172a; }
        .dash-range-pills a.active {
            background: linear-gradient(135deg, #7c3aed, #5b21b6);
            color: #fff;
            box-shadow: 0 4px 10px rgba(124, 58, 237, 0.28);
        }

        /* 6 Minimalistic KPI Cards Row */
        .kpi-row-6 {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 13px;
            margin-bottom: 18px;
        }
        @media (max-width: 1440px) { .kpi-row-6 { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 768px)  { .kpi-row-6 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 460px)  { .kpi-row-6 { grid-template-columns: 1fr; } }

        .kpi-card {
            background: #fff;
            border: 1px solid #e6ebf5;
            border-radius: 16px;
            padding: 15px 15px 14px;
            box-shadow: 0 2px 10px rgba(15, 23, 66, 0.03);
            transition: transform 0.18s, box-shadow 0.18s, border-color 0.18s;
            min-width: 0;
        }
        .kpi-card:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(15,23,66,0.06); border-color: #cbd5e1; }
        .kpi-head { display: flex; align-items: center; gap: 9px; margin-bottom: 12px; }
        .kpi-ico {
            width: 34px; height: 34px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.9rem; flex-shrink: 0;
        }
        .kpi-lbl { font-size: 0.76rem; font-weight: 700; color: #475569; line-height: 1.2; }
        .kpi-val-row { display: flex; align-items: center; justify-content: space-between; gap: 6px; flex-wrap: wrap; }
        .kpi-val {
            font-size: 1.42rem; font-weight: 800; color: #0f172a;
            letter-spacing: -0.03em; line-height: 1.1; font-variant-numeric: tabular-nums;
        }
        .kpi-pill {
            font-size: 0.67rem; font-weight: 800; padding: 2px 7px; border-radius: 999px;
            background: #dcfce7; color: #15803d; white-space: nowrap;
        }
        .kpi-sub { font-size: 0.71rem; color: #64748b; font-weight: 600; margin-top: 7px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

        .ic-purple { background: #f3e8ff; color: #7c3aed; }
        .ic-blue   { background: #e0f2fe; color: #0284c7; }
        .ic-green  { background: #dcfce7; color: #15803d; }
        .ic-indigo { background: #ede9fe; color: #4f46e5; }
        .ic-amber  { background: #fef3c7; color: #d97706; }

        /* 3-Column Charts Row */
        .charts-row-3 {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 15px;
            margin-bottom: 18px;
        }
        @media (max-width: 1180px) { .charts-row-3 { grid-template-columns: 1fr 1fr; } }
        @media (max-width: 780px)  { .charts-row-3 { grid-template-columns: 1fr; } }

        .dash-card {
            background: #fff;
            border: 1px solid #e6ebf5;
            border-radius: 18px;
            padding: 18px 18px 16px;
            box-shadow: 0 2px 10px rgba(15, 23, 66, 0.03);
            min-width: 0;
        }
        .dash-card-head {
            display: flex; align-items: center; justify-content: space-between;
            gap: 8px; margin-bottom: 14px;
        }
        .dash-card-head h3 {
            margin: 0; font-size: 0.92rem; font-weight: 800; color: #161d52;
            display: flex; align-items: center; gap: 8px;
        }
        .dash-card-head a {
            font-size: 0.76rem; font-weight: 800; color: #6d28d9; text-decoration: none; white-space: nowrap;
        }
        .dash-card-head a:hover { text-decoration: underline; }
        .chart-chip {
            width: 30px; height: 30px; border-radius: 9px;
            display: inline-flex; align-items: center; justify-content: center; font-size: 0.82rem;
        }
        .chart-box { position: relative; height: 220px; width: 100%; }

        .donut-wrap { display: grid; grid-template-columns: 150px 1fr; align-items: center; gap: 14px; min-height: 220px; }
        @media (max-width: 440px) { .donut-wrap { grid-template-columns: 1fr; justify-items: center; } }
        .donut-canvas-box { position: relative; width: 150px; height: 150px; }
        .donut-legend { width: 100%; display: flex; flex-direction: column; gap: 9px; }
        .dl-row { display: flex; align-items: center; justify-content: space-between; font-size: 0.79rem; font-weight: 700; color: #334155; }
        .dl-left { display: flex; align-items: center; gap: 8px; }
        .dl-dot { width: 9px; height: 9px; border-radius: 50%; flex-shrink: 0; }
        .dl-right { color: #0f172a; font-variant-numeric: tabular-nums; }
        .dl-right span { color: #94a3b8; font-weight: 600; margin-left: 3px; }

        /* 3-Column Bottom Intelligence Row */
        .bottom-row-3 {
            display: grid;
            grid-template-columns: minmax(0, 1.05fr) minmax(0, 1.15fr) minmax(0, 0.95fr);
            gap: 15px;
        }
        @media (max-width: 1200px) { .bottom-row-3 { grid-template-columns: 1fr 1fr; } }
        @media (max-width: 820px)  { .bottom-row-3 { grid-template-columns: 1fr; } }

        /* Activity Feed */
        .act-item {
            display: flex; align-items: center; gap: 10px;
            padding: 9px 0; border-bottom: 1px solid #f1f5f9;
            text-decoration: none; color: inherit;
        }
        .act-item:last-child { border-bottom: none; padding-bottom: 0; }
        .act-ico {
            width: 32px; height: 32px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.78rem; flex-shrink: 0;
        }
        .act-txt { flex: 1; min-width: 0; font-size: 0.79rem; font-weight: 600; color: #1e293b; line-height: 1.3; }
        .act-time { font-size: 0.7rem; font-weight: 700; color: #94a3b8; white-space: nowrap; }

        /* Top Schools Table */
        .top-tbl { width: 100%; border-collapse: collapse; }
        .top-tbl th {
            text-align: left; font-size: 0.69rem; font-weight: 800;
            text-transform: uppercase; color: #64748b; padding: 6px 8px 9px;
            border-bottom: 1px solid #e6ebf5;
        }
        .top-tbl td { padding: 9px 8px; border-bottom: 1px solid #f1f5f9; font-size: 0.8rem; font-weight: 700; color: #0f172a; }
        .top-tbl tr:last-child td { border-bottom: none; }
        .rank-dot {
            width: 22px; height: 22px; border-radius: 50%;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 0.7rem; font-weight: 800; color: #fff;
        }

        /* Pending Actions */
        .pa-badge {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 20px; height: 20px; padding: 0 6px; border-radius: 999px;
            background: #ef4444; color: #fff; font-size: 0.7rem; font-weight: 800;
        }
        .pa-row {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            padding: 11px 12px; border-radius: 12px; margin-bottom: 9px;
            text-decoration: none;
        }
        .pa-row:last-child { margin-bottom: 0; }
        .pa-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .pa-ico {
            width: 30px; height: 30px; border-radius: 9px;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.8rem; flex-shrink: 0;
        }
        .pa-txt { font-size: 0.8rem; font-weight: 700; color: #0f172a; }
        .pa-cta { font-size: 0.76rem; font-weight: 800; white-space: nowrap; }
    </style>
</head>
<body>
    <div class="sa-layout">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <main class="sa-main">
            <!-- Row 0: Top Utility Bar -->
            <header class="dash-topbar">
                <div style="display:flex; align-items:center; gap:10px; flex:1; min-width:200px;">
                    <button type="button" class="sa-menu-btn" onclick="toggleSaSidebar()"><i class="fas fa-bars"></i></button>
                    <form action="branch_settings" method="GET" class="dash-search-form">
                        <i class="fas fa-magnifying-glass"></i>
                        <input type="text" name="q" placeholder="Search school, branch, code, student...">
                    </form>
                </div>
                <div class="dash-top-right">
                    <a href="#pendingActionsCard" class="dash-bell" title="Pending Actions">
                        <i class="far fa-bell"></i>
                        <?php if ($pending_total_badge > 0): ?><span class="dash-bell-dot"></span><?php endif; ?>
                    </a>
                    <a href="branch_settings" class="dash-user">
                        <div class="dash-avatar"><?php echo strtoupper(substr($sa_name, 0, 1)); ?></div>
                        <div>
                            <strong><?php echo htmlspecialchars($sa_name); ?></strong>
                            <span>Super Admin</span>
                        </div>
                    </a>
                </div>
            </header>

            <!-- Row 1: Compact Title + Live Date & Range Pills -->
            <div class="dash-filter-row">
                <div class="dash-title">
                    <h1>Analytics <span style="color:#6d28d9;">Dashboard</span></h1>
                    <p>Live overview of branches, enrollment, fee collections &amp; SaaS billing.</p>
                </div>
                <div class="dash-meta-controls">
                    <div class="dash-date-pill">
                        <i class="far fa-calendar" style="color:#6366f1;"></i>
                        <span><?php echo date('D, d M Y'); ?> &middot; <?php echo date('h:i A'); ?></span>
                    </div>
                    <nav class="dash-range-pills" aria-label="Date range filter">
                        <a href="?range=today" class="<?php echo $range === 'today' ? 'active' : ''; ?>">Today</a>
                        <a href="?range=week" class="<?php echo $range === 'week' ? 'active' : ''; ?>">This Week</a>
                        <a href="?range=month" class="<?php echo $range === 'month' ? 'active' : ''; ?>">This Month</a>
                        <a href="?range=year" class="<?php echo $range === 'year' ? 'active' : ''; ?>">This Year</a>
                        <a href="?range=all" class="<?php echo $range === 'all' ? 'active' : ''; ?>">All</a>
                    </nav>
                </div>
            </div>

            <!-- Row 2: 6 KPI Cards -->
            <section class="kpi-row-6">
                <div class="kpi-card">
                    <div class="kpi-head">
                        <div class="kpi-ico ic-purple"><i class="fas fa-school"></i></div>
                        <div class="kpi-lbl">Total Schools</div>
                    </div>
                    <div class="kpi-val-row">
                        <div class="kpi-val"><?php echo number_format($total_schools); ?></div>
                    </div>
                    <div class="kpi-sub"><?php echo $active_schools; ?> Active &middot; <?php echo $trial_schools; ?> Trial &middot; <?php echo $pending_approvals; ?> Pending</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-head">
                        <div class="kpi-ico ic-blue"><i class="fas fa-users"></i></div>
                        <div class="kpi-lbl">Total Students</div>
                    </div>
                    <div class="kpi-val-row">
                        <div class="kpi-val"><?php echo number_format($platform_students); ?></div>
                        <?php if ($new_students_period > 0): ?>
                            <span class="kpi-pill">+<?php echo $new_students_period; ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="kpi-sub">Across all institutions</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-head">
                        <div class="kpi-ico ic-green"><i class="fas fa-graduation-cap"></i></div>
                        <div class="kpi-lbl">Active Teachers</div>
                    </div>
                    <div class="kpi-val-row">
                        <div class="kpi-val"><?php echo number_format($platform_teachers); ?></div>
                    </div>
                    <div class="kpi-sub">Verified faculty members</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-head">
                        <div class="kpi-ico ic-indigo"><i class="fas fa-bed"></i></div>
                        <div class="kpi-lbl">Hostellers</div>
                    </div>
                    <div class="kpi-val-row">
                        <div class="kpi-val"><?php echo number_format($hostellers_count); ?></div>
                    </div>
                    <div class="kpi-sub"><?php echo number_format($day_scholars_count); ?> Day scholars</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-head">
                        <div class="kpi-ico ic-green"><i class="fas fa-indian-rupee-sign"></i></div>
                        <div class="kpi-lbl">Fee Revenue</div>
                    </div>
                    <div class="kpi-val-row">
                        <div class="kpi-val">&#8377;<?php echo number_format($period_fees, 0); ?></div>
                    </div>
                    <div class="kpi-sub"><?php echo $range_label; ?> &middot; SaaS &#8377;<?php echo number_format($platform_saas_total, 0); ?></div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-head">
                        <div class="kpi-ico ic-amber"><i class="fas fa-hourglass-half"></i></div>
                        <div class="kpi-lbl">Pending SaaS</div>
                    </div>
                    <div class="kpi-val-row">
                        <div class="kpi-val">&#8377;<?php echo number_format($pending_saas_amount, 0); ?></div>
                    </div>
                    <div class="kpi-sub"><?php echo $unpaid_non_primary; ?> unpaid &middot; <?php echo $hold_schools; ?> on hold</div>
                </div>
            </section>

            <!-- Row 3: 3 Interactive Analytics Charts -->
            <section class="charts-row-3">
                <div class="dash-card">
                    <div class="dash-card-head">
                        <h3><i class="fas fa-chart-simple" style="color:#6d28d9;"></i> Monthly Fee Revenue</h3>
                        <span class="chart-chip ic-purple"><i class="fas fa-chart-column"></i></span>
                    </div>
                    <div class="chart-box"><canvas id="monthlyRevenueChart"></canvas></div>
                </div>

                <div class="dash-card">
                    <div class="dash-card-head">
                        <h3><i class="fas fa-arrow-trend-up" style="color:#10b981;"></i> Student Growth Trend</h3>
                        <span class="chart-chip ic-green"><i class="fas fa-chart-line"></i></span>
                    </div>
                    <div class="chart-box"><canvas id="studentGrowthChart"></canvas></div>
                </div>

                <div class="dash-card">
                    <div class="dash-card-head">
                        <h3><i class="fas fa-chart-pie" style="color:#6366f1;"></i> Branch Status Mix</h3>
                        <span class="chart-chip ic-indigo"><i class="fas fa-school"></i></span>
                    </div>
                    <div class="donut-wrap">
                        <div class="donut-canvas-box"><canvas id="statusDonutChart"></canvas></div>
                        <div class="donut-legend">
                            <?php foreach ($status_dist as $sd):
                                $pct = $total_schools > 0 ? round(($sd['count'] / $total_schools) * 100) : 0;
                            ?>
                            <div class="dl-row">
                                <div class="dl-left">
                                    <span class="dl-dot" style="background:<?php echo $sd['color']; ?>;"></span>
                                    <span><?php echo htmlspecialchars($sd['label']); ?></span>
                                </div>
                                <div class="dl-right"><?php echo $pct; ?>%<span>(<?php echo $sd['count']; ?>)</span></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Row 4: 3 Operational Cards -->
            <section class="bottom-row-3">
                <!-- Recent Platform Activity -->
                <div class="dash-card">
                    <div class="dash-card-head">
                        <h3><i class="far fa-clock" style="color:#4f46e5;"></i> Recent Platform Activity</h3>
                        <a href="branch_settings">View All &rarr;</a>
                    </div>
                    <?php if (empty($activities)): ?>
                        <div style="text-align:center; padding:28px 10px; color:#94a3b8; font-size:0.84rem; font-weight:600;">No recent activity yet.</div>
                    <?php else: ?>
                        <?php foreach ($activities as $act): ?>
                        <a href="<?php echo htmlspecialchars($act['url']); ?>" class="act-item">
                            <span class="act-ico" style="background:<?php echo $act['bg']; ?>; color:<?php echo $act['color']; ?>;">
                                <i class="fas <?php echo htmlspecialchars($act['icon']); ?>"></i>
                            </span>
                            <span class="act-txt"><?php echo htmlspecialchars($act['text']); ?></span>
                            <span class="act-time"><?php echo htmlspecialchars(sa_time_ago($act['ts'])); ?></span>
                        </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Top Schools by Students -->
                <div class="dash-card">
                    <div class="dash-card-head">
                        <h3><i class="fas fa-trophy" style="color:#7c3aed;"></i> Top Schools by Students</h3>
                        <a href="branch_settings">View All &rarr;</a>
                    </div>
                    <div style="overflow-x:auto;">
                        <table class="top-tbl">
                            <thead>
                                <tr>
                                    <th style="width:32px;">#</th>
                                    <th>School Name</th>
                                    <th style="text-align:right;">Students</th>
                                    <th style="text-align:right;">Fees</th>
                                    <th style="text-align:right;">SaaS</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($top_schools)): ?>
                                    <tr><td colspan="5" style="text-align:center; color:#94a3b8; padding:22px;">No schools registered yet.</td></tr>
                                <?php else: ?>
                                    <?php
                                        $rank_colors = ['#f59e0b', '#3b82f6', '#7c3aed', '#6366f1', '#10b981'];
                                        foreach ($top_schools as $idx => $ts):
                                            $rc = $rank_colors[$idx] ?? '#64748b';
                                            $saas_paid = (float)($ts['payment_amount'] ?? 0);
                                    ?>
                                    <tr>
                                        <td><span class="rank-dot" style="background:<?php echo $rc; ?>;"><?php echo $idx + 1; ?></span></td>
                                        <td>
                                            <a href="branch_settings?open_tenant=<?php echo (int)$ts['id']; ?>" style="color:#0f172a; text-decoration:none;">
                                                <?php echo htmlspecialchars($ts['school_name']); ?>
                                            </a>
                                            <div style="font-size:0.69rem; color:#64748b; font-weight:600;"><?php echo htmlspecialchars($ts['branch_name']); ?></div>
                                        </td>
                                        <td style="text-align:right; font-variant-numeric:tabular-nums;"><?php echo number_format((int)$ts['active_students']); ?></td>
                                        <td style="text-align:right; color:#059669; font-variant-numeric:tabular-nums;">&#8377;<?php echo number_format((float)$ts['total_collected'], 0); ?></td>
                                        <td style="text-align:right; font-variant-numeric:tabular-nums; color:<?php echo $saas_paid > 0 ? '#6d28d9' : '#94a3b8'; ?>;">
                                            <?php echo $saas_paid > 0 ? '₹' . number_format($saas_paid, 0) : '—'; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Pending Actions -->
                <div class="dash-card" id="pendingActionsCard">
                    <div class="dash-card-head">
                        <h3>
                            <i class="fas fa-bolt" style="color:#f59e0b;"></i> Pending Actions
                            <?php if ($pending_total_badge > 0): ?>
                                <span class="pa-badge"><?php echo $pending_total_badge; ?></span>
                            <?php endif; ?>
                        </h3>
                    </div>
                    <?php if (empty($pending_actions_list)): ?>
                        <div class="pa-row" style="background:#f0fdf4;">
                            <div class="pa-left">
                                <span class="pa-ico" style="background:#dcfce7; color:#15803d;"><i class="fas fa-check-circle"></i></span>
                                <span class="pa-txt" style="color:#166534;">All caught up! No pending actions.</span>
                            </div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($pending_actions_list as $pa): ?>
                        <a href="<?php echo htmlspecialchars($pa['url']); ?>" class="pa-row" style="background:<?php echo $pa['row_bg']; ?>;">
                            <div class="pa-left">
                                <span class="pa-ico" style="background:<?php echo $pa['bg']; ?>; color:<?php echo $pa['color']; ?>;">
                                    <i class="fas <?php echo htmlspecialchars($pa['icon']); ?>"></i>
                                </span>
                                <span class="pa-txt"><?php echo htmlspecialchars($pa['text']); ?></span>
                            </div>
                            <span class="pa-cta" style="color:<?php echo $pa['cta_color']; ?>;"><?php echo htmlspecialchars($pa['cta']); ?></span>
                        </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <div style="margin-top:12px; padding-top:10px; border-top:1px solid #f1f5f9; display:flex; justify-content:space-between; font-size:0.75rem; font-weight:700; color:#64748b;">
                        <span>Trial: <?php echo (int)$lifecycle['trial_days']; ?>d &middot; Hold Delete: <?php echo (int)$lifecycle['delete_after_days']; ?>d</span>
                        <a href="branch_settings" style="color:#6d28d9; text-decoration:none;">Edit Policy &rarr;</a>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof Chart === 'undefined') return;
            const monthLabels = <?php echo json_encode($months_labels); ?>;
            const revData = <?php echo json_encode(array_values($monthly_revenue)); ?>;
            const growthData = <?php echo json_encode(array_values($monthly_students)); ?>;

            function shortInr(val) {
                if (val >= 10000000) return '₹' + (val / 10000000).toFixed(1) + 'Cr';
                if (val >= 100000) return '₹' + (val / 100000).toFixed(1) + 'L';
                if (val >= 1000) return '₹' + (val / 1000).toFixed(1) + 'K';
                return '₹' + Math.round(val);
            }

            // Custom plugin: bar top labels
            const barLabelPlugin = {
                id: 'barTopLabels',
                afterDatasetsDraw(chart) {
                    const { ctx } = chart;
                    ctx.save();
                    ctx.font = '700 10px "Plus Jakarta Sans", sans-serif';
                    ctx.fillStyle = '#334155';
                    ctx.textAlign = 'center';
                    chart.getDatasetMeta(0).data.forEach((bar, i) => {
                        const val = chart.data.datasets[0].data[i] || 0;
                        if (val > 0) {
                            ctx.fillText(shortInr(val), bar.x, bar.y - 6);
                        }
                    });
                    ctx.restore();
                }
            };

            // 1. Monthly Revenue Bar Chart
            const rEl = document.getElementById('monthlyRevenueChart');
            if (rEl) {
                const rCtx = rEl.getContext('2d');
                const grad = rCtx.createLinearGradient(0, 0, 0, 220);
                grad.addColorStop(0, '#7c3aed');
                grad.addColorStop(1, '#c4b5fd');
                new Chart(rCtx, {
                    type: 'bar',
                    data: {
                        labels: monthLabels,
                        datasets: [{
                            label: 'Fee Revenue',
                            data: revData,
                            backgroundColor: grad,
                            borderRadius: { topLeft: 8, topRight: 8 },
                            borderSkipped: 'bottom',
                            maxBarThickness: 38
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        layout: { padding: { top: 20 } },
                        plugins: {
                            legend: { display: false },
                            tooltip: { callbacks: { label: c => '₹' + Number(c.raw || 0).toLocaleString('en-IN') } }
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { color: '#64748b', font: { weight: '700', size: 11 } } },
                            y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { color: '#94a3b8', font: { size: 10 }, callback: v => shortInr(v) } }
                        }
                    },
                    plugins: [barLabelPlugin]
                });
            }

            // 2. Student Growth Area Line Chart
            const gEl = document.getElementById('studentGrowthChart');
            if (gEl) {
                const gCtx = gEl.getContext('2d');
                const gGrad = gCtx.createLinearGradient(0, 0, 0, 220);
                gGrad.addColorStop(0, 'rgba(16, 185, 129, 0.32)');
                gGrad.addColorStop(1, 'rgba(16, 185, 129, 0.02)');
                new Chart(gCtx, {
                    type: 'line',
                    data: {
                        labels: monthLabels,
                        datasets: [{
                            label: 'Active Students',
                            data: growthData,
                            borderColor: '#10b981',
                            backgroundColor: gGrad,
                            borderWidth: 2.5,
                            fill: true,
                            tension: 0.35,
                            pointBackgroundColor: '#10b981',
                            pointBorderColor: '#fff',
                            pointBorderWidth: 2,
                            pointRadius: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        layout: { padding: { top: 14 } },
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { grid: { display: false }, ticks: { color: '#64748b', font: { weight: '700', size: 11 } } },
                            y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { precision: 0, color: '#94a3b8', font: { size: 10 } } }
                        }
                    }
                });
            }

            // 3. Branch Status Doughnut Chart with Centered Total
            const dEl = document.getElementById('statusDonutChart');
            if (dEl) {
                const centerTextPlugin = {
                    id: 'centerTotal',
                    afterDraw(chart) {
                        const { ctx, chartArea } = chart;
                        if (!chartArea) return;
                        const cx = (chartArea.left + chartArea.right) / 2;
                        const cy = (chartArea.top + chartArea.bottom) / 2;
                        ctx.save();
                        ctx.textAlign = 'center';
                        ctx.fillStyle = '#0f172a';
                        ctx.font = '800 22px "Plus Jakarta Sans", sans-serif';
                        ctx.fillText(<?php echo json_encode((string)$total_schools); ?>, cx, cy + 2);
                        ctx.fillStyle = '#64748b';
                        ctx.font = '600 11px "Plus Jakarta Sans", sans-serif';
                        ctx.fillText('Schools', cx, cy + 18);
                        ctx.restore();
                    }
                };
                new Chart(dEl.getContext('2d'), {
                    type: 'doughnut',
                    data: {
                        labels: <?php echo json_encode(array_column($status_dist, 'label')); ?>,
                        datasets: [{
                            data: <?php echo json_encode(array_column($status_dist, 'count')); ?>,
                            backgroundColor: <?php echo json_encode(array_column($status_dist, 'color')); ?>,
                            borderWidth: 2,
                            borderColor: '#fff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '66%',
                        plugins: { legend: { display: false } }
                    },
                    plugins: [centerTextPlugin]
                });
            }
        });
    </script>
</body>
</html>
