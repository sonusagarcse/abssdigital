<?php
require_once 'includes/auth.php';

$msg = '';
$today = date('Y-m-d');
$selected_date = (isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'])) ? $_GET['date'] : $today;
$selected_month = (isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month'])) ? $_GET['month'] : date('Y-m', strtotime($selected_date));
$active_range = $_GET['range'] ?? 'month';
if (!in_array($active_range, ['today', '7d', 'month'], true)) {
    $active_range = 'month';
}
$active_tab = (($_GET['tab'] ?? 'mark') === 'analytics') ? 'analytics' : 'mark';

$tid_att = function_exists('current_tenant_id') ? (int)current_tenant_id() : 1;

// Handle Attendance Submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['save_attendance'])) {
    $date = (isset($_POST['attendance_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['attendance_date'])) ? $_POST['attendance_date'] : $today;
    $selected_date = $date;
    $selected_month = date('Y-m', strtotime($date));
    if (isset($_POST['status']) && is_array($_POST['status'])) {
        $chk_stmt = $conn->prepare("SELECT id FROM attendance WHERE student_id = ? AND date = ? LIMIT 1");
        $upd_stmt = $conn->prepare("UPDATE attendance SET status = ? WHERE student_id = ? AND date = ?");
        $ins_stmt = $conn->prepare("INSERT INTO attendance (tenant_id, student_id, date, status) VALUES (?, ?, ?, ?)");
        foreach ($_POST['status'] as $sid => $status) {
            $sid = (int)$sid;
            if ($sid <= 0) continue;
            $status = in_array($status, ['present', 'absent', 'late'], true) ? $status : 'present';

            $chk_stmt->bind_param("is", $sid, $date);
            $chk_stmt->execute();
            $res = $chk_stmt->get_result();

            if ($res && $res->num_rows > 0) {
                $upd_stmt->bind_param("sis", $status, $sid, $date);
                $upd_stmt->execute();
            } else {
                $ins_stmt->bind_param("iiss", $tid_att, $sid, $date, $status);
                $ins_stmt->execute();
            }
        }
        $chk_stmt->close();
        $upd_stmt->close();
        $ins_stmt->close();
    }
    $msg = "Attendance for " . date('d M Y', strtotime($date)) . " has been saved successfully.";
}

$month_start = $selected_month . '-01';
$month_end = date('Y-m-t', strtotime($month_start));
$week_start = date('Y-m-d', strtotime('-6 days', strtotime($today)));

// 1. Students & selected date attendance (Tenant-Scoped, Prepared)
$students_list = [];
$present_count = 0;
$absent_count = 0;
$late_count = 0;
$marked_selected_count = 0;

$st_q = $conn->prepare("
    SELECT s.id, s.name, s.target_school, s.scholar_mode, s.residence_type, a.status
    FROM students s
    LEFT JOIN attendance a ON s.id = a.student_id AND a.date = ?
    WHERE s.status = 'active' AND COALESCE(s.tenant_id, 1) = ?
    ORDER BY s.name ASC
");
$st_q->bind_param("si", $selected_date, $tid_att);
$st_q->execute();
$st_res = $st_q->get_result();
if ($st_res) {
    while ($row = $st_res->fetch_assoc()) {
        if (!empty($row['status'])) {
            $marked_selected_count++;
        }
        $st = $row['status'] ?: 'present';
        if ($st === 'present') $present_count++;
        elseif ($st === 'absent') $absent_count++;
        elseif ($st === 'late') $late_count++;

        $row['effective_status'] = $st;
        $students_list[$row['id']] = $row;
    }
}
$st_q->close();
$total_students = count($students_list);

// 2. Today's Snapshot Analytics
$today_p = 0;
$today_a = 0;
$today_l = 0;
$tq = $conn->prepare("
    SELECT
        SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS p,
        SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS a,
        SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS l
    FROM attendance a
    INNER JOIN students s ON s.id = a.student_id
    WHERE a.date = ? AND s.status = 'active' AND COALESCE(s.tenant_id, 1) = ?
");
$tq->bind_param("si", $today, $tid_att);
$tq->execute();
if ($tr = $tq->get_result()->fetch_assoc()) {
    $today_p = (int)($tr['p'] ?? 0);
    $today_a = (int)($tr['a'] ?? 0);
    $today_l = (int)($tr['l'] ?? 0);
}
$tq->close();
$today_marked = $today_p + $today_a + $today_l;
$today_rate = $today_marked > 0 ? round((($today_p + $today_l) / $today_marked) * 100, 1) : 0.0;

// 3. Last 7 Days Analytics
$wk_p = 0;
$wk_a = 0;
$wk_l = 0;
$wq = $conn->prepare("
    SELECT
        SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS p,
        SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS a,
        SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS l
    FROM attendance a
    INNER JOIN students s ON s.id = a.student_id
    WHERE a.date BETWEEN ? AND ? AND s.status = 'active' AND COALESCE(s.tenant_id, 1) = ?
");
$wq->bind_param("ssi", $week_start, $today, $tid_att);
$wq->execute();
if ($wr = $wq->get_result()->fetch_assoc()) {
    $wk_p = (int)($wr['p'] ?? 0);
    $wk_a = (int)($wr['a'] ?? 0);
    $wk_l = (int)($wr['l'] ?? 0);
}
$wq->close();
$wk_total = $wk_p + $wk_a + $wk_l;
$wk_rate = $wk_total > 0 ? round((($wk_p + $wk_l) / $wk_total) * 100, 1) : 0.0;

// 4. Selected Month Per-Student Breakdown (also computes Month KPI + Hosteller/Day Scholar + Program breakdown)
$month_p = 0;
$month_a = 0;
$month_l = 0;
$student_monthly = [];
$mode_stats = [
    'hosteller' => ['label' => 'Hostellers', 'p' => 0, 'l' => 0, 'a' => 0],
    'day_scholar' => ['label' => 'Day Scholars', 'p' => 0, 'l' => 0, 'a' => 0],
];
$program_stats = [];

$ms_q = $conn->prepare("
    SELECT a.student_id,
        SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS p,
        SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS a,
        SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS l
    FROM attendance a
    INNER JOIN students s ON s.id = a.student_id
    WHERE a.date BETWEEN ? AND ? AND s.status = 'active' AND COALESCE(s.tenant_id, 1) = ?
    GROUP BY a.student_id
");
$ms_q->bind_param("ssi", $month_start, $month_end, $tid_att);
$ms_q->execute();
$ms_res = $ms_q->get_result();
$raw_monthly = [];
if ($ms_res) {
    while ($mr = $ms_res->fetch_assoc()) {
        $raw_monthly[(int)$mr['student_id']] = [
            'p' => (int)($mr['p'] ?? 0),
            'a' => (int)($mr['a'] ?? 0),
            'l' => (int)($mr['l'] ?? 0),
        ];
    }
}
$ms_q->close();

$low_attendance_count = 0;
$perfect_attendance_count = 0;

foreach ($students_list as $sid => $st_info) {
    $p = $raw_monthly[$sid]['p'] ?? 0;
    $a = $raw_monthly[$sid]['a'] ?? 0;
    $l = $raw_monthly[$sid]['l'] ?? 0;
    $tot = $p + $a + $l;
    $pct = $tot > 0 ? round((($p + $l) / $tot) * 100, 1) : null;

    $month_p += $p;
    $month_a += $a;
    $month_l += $l;

    if ($pct !== null && $pct < 75) {
        $low_attendance_count++;
    }
    if ($pct !== null && $pct >= 100) {
        $perfect_attendance_count++;
    }

    $mode_raw = strtolower(trim((string)($st_info['scholar_mode'] ?? '')));
    $is_hosteller = (strpos($mode_raw, 'host') !== false) || ($mode_raw === '' && ($st_info['residence_type'] ?? '') === 'hosteller');
    $mode_key = $is_hosteller ? 'hosteller' : 'day_scholar';
    $mode_stats[$mode_key]['p'] += $p;
    $mode_stats[$mode_key]['l'] += $l;
    $mode_stats[$mode_key]['a'] += $a;

    $prog = trim((string)($st_info['target_school'] ?? ''));
    if ($prog === '') $prog = 'General';
    if (!isset($program_stats[$prog])) {
        $program_stats[$prog] = ['p' => 0, 'l' => 0, 'a' => 0];
    }
    $program_stats[$prog]['p'] += $p;
    $program_stats[$prog]['l'] += $l;
    $program_stats[$prog]['a'] += $a;

    $student_monthly[] = [
        'id' => $sid,
        'name' => $st_info['name'],
        'program' => $prog,
        'mode' => $st_info['scholar_mode'] ?: ($is_hosteller ? 'Hosteller' : 'Day Scholar'),
        'p' => $p,
        'l' => $l,
        'a' => $a,
        'total' => $tot,
        'pct' => $pct,
    ];
    $students_list[$sid]['month_pct'] = $pct;
    $students_list[$sid]['month_total'] = $tot;
}

// Sort analytics table: lowest attendance first (unmarked last)
usort($student_monthly, function ($x, $y) {
    if ($x['pct'] === null && $y['pct'] === null) return strcasecmp($x['name'], $y['name']);
    if ($x['pct'] === null) return 1;
    if ($y['pct'] === null) return -1;
    if ($x['pct'] == $y['pct']) return strcasecmp($x['name'], $y['name']);
    return ($x['pct'] < $y['pct']) ? -1 : 1;
});

$month_total = $month_p + $month_a + $month_l;
$month_rate = $month_total > 0 ? round((($month_p + $month_l) / $month_total) * 100, 1) : 0.0;

// 5. Daily Trend Series for Chart.js (based on active range: today / 7d / month)
if ($active_range === 'today') {
    $chart_start = $today;
    $chart_end = $today;
    $chart_title = "Today's Attendance Breakdown (" . date('d M Y', strtotime($today)) . ")";
} elseif ($active_range === '7d') {
    $chart_start = $week_start;
    $chart_end = $today;
    $chart_title = "Last 7 Days Attendance Trend";
} else {
    $chart_start = $month_start;
    $chart_end = $month_end;
    $chart_title = "Daily Attendance Trend — " . date('F Y', strtotime($month_start));
}

$daily_labels = [];
$daily_present = [];
$daily_late = [];
$daily_absent = [];
$daily_rates = [];

$dq = $conn->prepare("
    SELECT a.date,
        SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS p,
        SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS a,
        SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS l
    FROM attendance a
    INNER JOIN students s ON s.id = a.student_id
    WHERE a.date BETWEEN ? AND ? AND s.status = 'active' AND COALESCE(s.tenant_id, 1) = ?
    GROUP BY a.date
    ORDER BY a.date ASC
");
$dq->bind_param("ssi", $chart_start, $chart_end, $tid_att);
$dq->execute();
$dres = $dq->get_result();
$recorded_days_count = 0;
if ($dres) {
    while ($dr = $dres->fetch_assoc()) {
        $p = (int)($dr['p'] ?? 0);
        $a = (int)($dr['a'] ?? 0);
        $l = (int)($dr['l'] ?? 0);
        $tot = $p + $a + $l;
        $daily_labels[] = date('d M', strtotime($dr['date']));
        $daily_present[] = $p;
        $daily_late[] = $l;
        $daily_absent[] = $a;
        $daily_rates[] = $tot > 0 ? round((($p + $l) / $tot) * 100, 1) : 0;
        $recorded_days_count++;
    }
}
$dq->close();

// Count unique marked days in selected month for context
$mdq = $conn->prepare("
    SELECT COUNT(DISTINCT a.date) AS cnt
    FROM attendance a
    INNER JOIN students s ON s.id = a.student_id
    WHERE a.date BETWEEN ? AND ? AND s.status = 'active' AND COALESCE(s.tenant_id, 1) = ?
");
$mdq->bind_param("ssi", $month_start, $month_end, $tid_att);
$mdq->execute();
$month_recorded_days = (int)($mdq->get_result()->fetch_assoc()['cnt'] ?? 0);
$mdq->close();

// Sort top programs by total records descending
uasort($program_stats, function ($x, $y) {
    return (($y['p'] + $y['l'] + $y['a']) <=> ($x['p'] + $x['l'] + $x['a']));
});
$program_stats = array_slice($program_stats, 0, 5, true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Attendance &amp; Analytics | ABSS Admin Portal</title>
    <?php include 'includes/head_css.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <style>
        .att-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
        }
        .att-range-bar {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            background: #fff;
            padding: 8px 10px;
            border-radius: 16px;
            border: 1px solid #e5eaf5;
            box-shadow: 0 4px 14px rgba(15,23,66,0.03);
        }
        .range-btn {
            padding: 7px 14px;
            border-radius: 10px;
            font-size: 0.8rem;
            font-weight: 800;
            color: #475569;
            text-decoration: none;
            transition: all 0.2s;
            border: 1px solid transparent;
        }
        .range-btn:hover { background: #f1f5f9; color: #0f172a; }
        .range-btn.active { background: linear-gradient(135deg, #0d47a1, #2563eb); color: #fff; box-shadow: 0 4px 12px rgba(37,99,235,0.28); }
        .month-input {
            padding: 6px 10px;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            font-size: 0.82rem;
            font-weight: 700;
            font-family: inherit;
            color: #0f172a;
            background: #f8fafc;
        }

        /* Analytics KPI Grid */
        .att-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 18px;
        }
        @media (max-width: 1050px) { .att-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 520px) { .att-kpi-grid { grid-template-columns: 1fr; } }
        .att-kpi {
            background: #fff;
            border-radius: 18px;
            padding: 16px 18px;
            border: 1px solid #e5eaf5;
            box-shadow: 0 6px 18px rgba(15,23,66,0.03);
            display: flex;
            align-items: center;
            gap: 14px;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .att-kpi:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(15,23,66,0.06); }
        .att-kpi-icon {
            width: 46px; height: 46px; border-radius: 14px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.2rem; flex-shrink: 0;
        }
        .att-kpi-label { font-size: 0.74rem; font-weight: 800; color: #64748b; text-transform: uppercase; letter-spacing: 0.03em; }
        .att-kpi-val { font-size: 1.45rem; font-weight: 900; color: #0f172a; line-height: 1.15; margin-top: 2px; }
        .att-kpi-sub { font-size: 0.76rem; font-weight: 700; color: #64748b; margin-top: 3px; }

        /* Chart + Breakdown Row */
        .analytics-grid {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
            gap: 16px;
            margin-bottom: 20px;
        }
        @media (max-width: 980px) { .analytics-grid { grid-template-columns: 1fr; } }
        .att-card {
            background: #fff;
            border-radius: 20px;
            border: 1px solid #e5eaf5;
            padding: 18px 20px;
            box-shadow: 0 6px 18px rgba(15,23,66,0.03);
        }
        .att-card-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            flex-wrap: wrap;
        }
        .att-card-head h3 { margin: 0; font-size: 0.98rem; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 8px; }
        .bd-item { margin-bottom: 11px; }
        .bd-item:last-child { margin-bottom: 0; }
        .bd-top { display: flex; justify-content: space-between; font-size: 0.8rem; font-weight: 700; color: #334155; margin-bottom: 5px; }
        .bd-bar { height: 8px; background: #eef2f6; border-radius: 999px; overflow: hidden; }
        .bd-fill { height: 100%; border-radius: 999px; transition: width 0.3s ease; }

        /* View Mode Tabs */
        .view-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 16px;
            flex-wrap: wrap;
        }
        .view-tab-btn {
            padding: 10px 18px;
            border-radius: 13px;
            border: 1.5px solid #e2e8f0;
            background: #fff;
            color: #475569;
            font-weight: 800;
            font-size: 0.86rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-family: inherit;
            transition: all 0.2s;
        }
        .view-tab-btn.active {
            background: #161d52;
            color: #fff;
            border-color: #161d52;
            box-shadow: 0 6px 16px rgba(22,29,82,0.22);
        }

        .stats-ribbon {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }
        .stat-pill {
            background: #ffffff;
            border: 2px solid #eef2f6;
            border-radius: 16px;
            padding: 12px 15px;
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            user-select: none;
            transition: all 0.2s ease;
        }
        .stat-pill:hover { transform: translateY(-2px); border-color: #cbd5e1; }
        .stat-pill.pill-selected-present { border-color: #16a34a !important; background: #f0fdf4 !important; }
        .stat-pill.pill-selected-absent { border-color: #dc2626 !important; background: #fef2f2 !important; }
        .stat-pill.pill-selected-late { border-color: #d97706 !important; background: #fff7ed !important; }
        .stat-pill .icon { width: 36px; height: 36px; border-radius: 11px; display: flex; align-items: center; justify-content: center; font-size: 0.95rem; flex-shrink: 0; }

        .action-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 16px;
            background: #ffffff;
            padding: 14px 18px;
            border-radius: 18px;
            border: 1px solid #eef2f6;
        }
        .portal-input {
            padding: 10px 14px;
            border: 1.5px solid #cbd5e1;
            border-radius: 12px;
            font-size: 0.9rem;
            outline: none;
            font-family: inherit;
            font-weight: 600;
        }
        .portal-input:focus { border-color: var(--portal-blue); }
        .btn-action-sm {
            padding: 9px 16px;
            border-radius: 11px;
            font-weight: 800;
            font-size: 0.8rem;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
            font-family: inherit;
        }
        .btn-present-all { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .btn-absent-all { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .btn-export { background: #eef2ff; color: #1d4ed8; border: 1px solid #c7d2fe; }

        /* Tables */
        .attendance-table { width: 100%; border-collapse: separate; border-spacing: 0 8px; }
        .attendance-row td { padding: 14px 18px; background: #fff; border-top: 1px solid #f0f4f8; border-bottom: 1px solid #f0f4f8; vertical-align: middle; }
        .attendance-row td:first-child { border-left: 1px solid #f0f4f8; border-radius: 16px 0 0 16px; }
        .attendance-row td:last-child { border-right: 1px solid #f0f4f8; border-radius: 0 16px 16px 0; }
        .student-meta h4 { color: var(--portal-blue); font-weight: 800; font-size: 0.98rem; margin: 0; }

        .pct-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 800;
        }
        .pct-good { background: #dcfce7; color: #15803d; }
        .pct-warn { background: #fef3c7; color: #b45309; }
        .pct-bad { background: #fee2e2; color: #dc2626; }
        .pct-none { background: #f1f5f9; color: #64748b; }

        .status-segmented { display: inline-flex; gap: 5px; background: #f1f5f9; padding: 4px; border-radius: 12px; }
        .status-radio-label { position: relative; cursor: pointer; user-select: none; }
        .status-radio-label input { position: absolute; opacity: 0; width: 0; height: 0; }
        .status-radio-label span { display: inline-flex; align-items: center; gap: 5px; padding: 7px 14px; border-radius: 9px; font-size: 0.78rem; font-weight: 800; color: #64748b; transition: all 0.2s ease; }
        .status-radio-label input:checked + span.btn-p { background: #16a34a; color: #fff; box-shadow: 0 2px 8px rgba(22,163,74,0.3); }
        .status-radio-label input:checked + span.btn-a { background: #dc2626; color: #fff; box-shadow: 0 2px 8px rgba(220,38,38,0.3); }
        .status-radio-label input:checked + span.btn-l { background: #d97706; color: #fff; box-shadow: 0 2px 8px rgba(217,119,6,0.3); }

        .save-btn {
            background: linear-gradient(135deg, #0d47a1 0%, #1565c0 100%);
            border: none;
            color: #fff;
            padding: 13px 32px;
            border-radius: 13px;
            font-weight: 800;
            font-size: 0.96rem;
            cursor: pointer;
            box-shadow: 0 8px 22px rgba(13,71,161,0.25);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .analytics-table { width: 100%; border-collapse: collapse; }
        .analytics-table th { text-align: left; padding: 11px 14px; font-size: 0.74rem; text-transform: uppercase; color: #64748b; background: #f8fafd; border-bottom: 2px solid #e6ebf5; }
        .analytics-table td { padding: 12px 14px; border-bottom: 1px solid #f1f5f9; font-size: 0.88rem; vertical-align: middle; }

        .chart-wrap { position: relative; height: 225px; width: 100%; }

        @media (max-width: 768px) {
            .portal-table-container { display: none; }
            .mobile-attendance-cards { display: flex; flex-direction: column; gap: 12px; }
            .student-card { background: #fff; border: 1.5px solid #eef2f6; border-radius: 16px; padding: 14px; }
            .status-segmented-mobile { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 6px; background: #f1f5f9; padding: 4px; border-radius: 12px; width: 100%; }
            .status-segmented-mobile .status-radio-label { width: 100%; text-align: center; }
            .status-segmented-mobile .status-radio-label span { width: 100%; justify-content: center; padding: 9px 6px; font-size: 0.82rem; }
            .floating-mobile-save { position: sticky; bottom: 14px; z-index: 1000; background: rgba(255,255,255,0.96); backdrop-filter: blur(10px); border: 1px solid #e2e8f0; border-radius: 16px; padding: 10px 12px; box-shadow: 0 10px 28px rgba(0,0,0,0.12); margin-top: 16px; }
            .floating-mobile-save .save-btn { width: 100%; justify-content: center; }
            .action-toolbar { flex-direction: column; align-items: stretch; }
            .desktop-save-bar { display: none !important; }
        }
        @media (min-width: 769px) {
            .mobile-attendance-cards { display: none; }
            .floating-mobile-save { display: none; }
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="att-header">
            <div>
                <h1 style="font-size: clamp(1.35rem, 2.5vw, 1.8rem); font-weight: 900; margin: 0;">Attendance &amp; Analytics</h1>
                <p style="color: #64748b; margin: 2px 0 0 0; font-size: 0.88rem; font-weight: 600;">
                    Real-time insights for Today, Last 7 Days &amp; <?= date('F Y', strtotime($month_start)) ?> — plus quick daily marking.
                </p>
            </div>
            <div class="att-range-bar">
                <a href="?date=<?= urlencode($selected_date) ?>&month=<?= urlencode($selected_month) ?>&range=today&tab=<?= urlencode($active_tab) ?>" class="range-btn <?= $active_range === 'today' ? 'active' : '' ?>">Today</a>
                <a href="?date=<?= urlencode($selected_date) ?>&month=<?= urlencode($selected_month) ?>&range=7d&tab=<?= urlencode($active_tab) ?>" class="range-btn <?= $active_range === '7d' ? 'active' : '' ?>">7 Days</a>
                <a href="?date=<?= urlencode($selected_date) ?>&month=<?= urlencode($selected_month) ?>&range=month&tab=<?= urlencode($active_tab) ?>" class="range-btn <?= $active_range === 'month' ? 'active' : '' ?>">This Month</a>
                <form method="GET" style="display:inline-flex; align-items:center; margin:0;">
                    <input type="hidden" name="date" value="<?= htmlspecialchars($selected_date) ?>">
                    <input type="hidden" name="range" value="month">
                    <input type="hidden" name="tab" value="<?= htmlspecialchars($active_tab) ?>">
                    <input type="month" name="month" class="month-input" value="<?= htmlspecialchars($selected_month) ?>" onchange="this.form.submit()" title="Select Analytics Month">
                </form>
            </div>
        </header>

        <?php if ($msg): ?>
            <div style="background:#f0fdf4; color:#166534; padding:13px 18px; border-radius:14px; margin-bottom:18px; font-weight:700; border:1px solid #bbf7d0; display:flex; align-items:center; gap:10px; font-size:0.9rem;">
                <i class="fas fa-check-circle" style="font-size:1.15rem; color:#22c55e;"></i>
                <span><?= htmlspecialchars($msg) ?></span>
            </div>
        <?php endif; ?>

        <!-- 4 Analytics KPI Cards -->
        <section class="att-kpi-grid">
            <div class="att-kpi">
                <div class="att-kpi-icon" style="background:#dcfce7; color:#15803d;"><i class="fas fa-calendar-day"></i></div>
                <div>
                    <div class="att-kpi-label">Today's Rate</div>
                    <div class="att-kpi-val"><?= $today_marked > 0 ? $today_rate . '%' : '—' ?></div>
                    <div class="att-kpi-sub">
                        <?= $today_marked > 0 ? "P:$today_p &bull; L:$today_l &bull; A:$today_a ($today_marked/$total_students)" : "Not marked yet today" ?>
                    </div>
                </div>
            </div>
            <div class="att-kpi">
                <div class="att-kpi-icon" style="background:#dbeafe; color:#1d4ed8;"><i class="fas fa-calendar-alt"></i></div>
                <div>
                    <div class="att-kpi-label"><?= date('M Y', strtotime($month_start)) ?> Rate</div>
                    <div class="att-kpi-val"><?= $month_total > 0 ? $month_rate . '%' : '—' ?></div>
                    <div class="att-kpi-sub">
                        <?= $month_total > 0 ? "$month_recorded_days days &bull; P:$month_p L:$month_l A:$month_a" : "No records this month" ?>
                    </div>
                </div>
            </div>
            <div class="att-kpi">
                <div class="att-kpi-icon" style="background:#f3e8ff; color:#7c3aed;"><i class="fas fa-chart-line"></i></div>
                <div>
                    <div class="att-kpi-label">Last 7 Days Avg</div>
                    <div class="att-kpi-val"><?= $wk_total > 0 ? $wk_rate . '%' : '—' ?></div>
                    <div class="att-kpi-sub">
                        <?= $wk_total > 0 ? "P:$wk_p &bull; L:$wk_l &bull; A:$wk_a" : "No recent logs" ?>
                    </div>
                </div>
            </div>
            <div class="att-kpi" onclick="switchTab('analytics', 'low')" style="cursor:pointer;" title="Click to view students below 75%">
                <div class="att-kpi-icon" style="background:<?= $low_attendance_count > 0 ? '#fee2e2; color:#dc2626;' : '#dcfce7; color:#15803d;' ?>"><i class="fas fa-triangle-exclamation"></i></div>
                <div>
                    <div class="att-kpi-label">Below 75% (Month)</div>
                    <div class="att-kpi-val" style="color:<?= $low_attendance_count > 0 ? '#dc2626' : '#15803d' ?>;"><?= $low_attendance_count ?></div>
                    <div class="att-kpi-sub"><?= $perfect_attendance_count ?> student<?= $perfect_attendance_count === 1 ? '' : 's' ?> at 100%</div>
                </div>
            </div>
        </section>

        <!-- Trend Chart + Mode/Program Breakdown -->
        <section class="analytics-grid">
            <div class="att-card">
                <div class="att-card-head">
                    <h3><i class="fas fa-chart-column" style="color:#2563eb;"></i> <?= htmlspecialchars($chart_title) ?></h3>
                    <span style="font-size:0.76rem; font-weight:800; color:#64748b;">
                        <?= $recorded_days_count ?> day<?= $recorded_days_count === 1 ? '' : 's' ?> recorded
                    </span>
                </div>
                <?php if ($recorded_days_count > 0): ?>
                    <div class="chart-wrap">
                        <canvas id="attendanceTrendChart"></canvas>
                    </div>
                <?php else: ?>
                    <div style="height:225px; display:flex; align-items:center; justify-content:center; flex-direction:column; color:#94a3b8; font-weight:700; gap:6px;">
                        <i class="fas fa-chart-bar" style="font-size:2rem; opacity:0.4;"></i>
                        <span>No attendance records found for this period.</span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="att-card">
                <div class="att-card-head">
                    <h3><i class="fas fa-layer-group" style="color:#7c3aed;"></i> <?= date('M Y', strtotime($month_start)) ?> Breakdown</h3>
                </div>
                <div style="margin-bottom:14px;">
                    <div style="font-size:0.72rem; font-weight:800; color:#64748b; text-transform:uppercase; margin-bottom:8px;">By Scholar Mode</div>
                    <?php foreach ($mode_stats as $mk => $ms):
                        $mtot = $ms['p'] + $ms['l'] + $ms['a'];
                        $mpct = $mtot > 0 ? round((($ms['p'] + $ms['l']) / $mtot) * 100, 1) : 0;
                        $mcol = $mk === 'hosteller' ? '#16a34a' : '#2563eb';
                    ?>
                        <div class="bd-item">
                            <div class="bd-top">
                                <span><?= htmlspecialchars($ms['label']) ?></span>
                                <span style="color:<?= $mcol ?>;"><?= $mtot > 0 ? $mpct . '%' : '—' ?></span>
                            </div>
                            <div class="bd-bar"><div class="bd-fill" style="width:<?= $mpct ?>%; background:<?= $mcol ?>;"></div></div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (!empty($program_stats)): ?>
                <div>
                    <div style="font-size:0.72rem; font-weight:800; color:#64748b; text-transform:uppercase; margin-bottom:8px;">By Program</div>
                    <?php foreach ($program_stats as $pname => $ps):
                        $ptot = $ps['p'] + $ps['l'] + $ps['a'];
                        $ppct = $ptot > 0 ? round((($ps['p'] + $ps['l']) / $ptot) * 100, 1) : 0;
                        $pcol = $ppct >= 85 ? '#16a34a' : ($ppct >= 75 ? '#d97706' : '#dc2626');
                    ?>
                        <div class="bd-item">
                            <div class="bd-top">
                                <span style="max-width:75%; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"><?= htmlspecialchars($pname) ?></span>
                                <span style="color:<?= $ptot > 0 ? $pcol : '#94a3b8' ?>;"><?= $ptot > 0 ? $ppct . '%' : '—' ?></span>
                            </div>
                            <div class="bd-bar"><div class="bd-fill" style="width:<?= $ppct ?>%; background:<?= $pcol ?>;"></div></div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- View Switch Tabs -->
        <div class="view-tabs">
            <button type="button" class="view-tab-btn <?= $active_tab === 'mark' ? 'active' : '' ?>" id="tabBtnMark" onclick="switchTab('mark')">
                <i class="fas fa-check-to-slot"></i> Mark Daily Attendance (<?= date('d M', strtotime($selected_date)) ?>)
            </button>
            <button type="button" class="view-tab-btn <?= $active_tab === 'analytics' ? 'active' : '' ?>" id="tabBtnAnalytics" onclick="switchTab('analytics')">
                <i class="fas fa-chart-pie"></i> Student Monthly Report (<?= date('M Y', strtotime($month_start)) ?>)
            </button>
        </div>

        <!-- TAB 1: DAILY MARKING -->
        <div id="sectionMark" style="display:<?= $active_tab === 'mark' ? 'block' : 'none' ?>;">
            <div class="stats-ribbon">
                <div class="stat-pill" id="pillAll" onclick="toggleStudentStatusFilter(null)">
                    <div class="icon" style="background:#eef2ff; color:#0d47a1;"><i class="fas fa-user-graduate"></i></div>
                    <div>
                        <strong style="display:block; font-size:1.1rem; color:#0f172a;"><?= $total_students ?></strong>
                        <span style="font-size:0.74rem; color:#64748b; font-weight:700;">Total Active</span>
                    </div>
                </div>
                <div class="stat-pill" id="pillPresent" onclick="toggleStudentStatusFilter('present')">
                    <div class="icon" style="background:#f0fdf4; color:#16a34a;"><i class="fas fa-user-check"></i></div>
                    <div>
                        <strong style="display:block; font-size:1.1rem; color:#16a34a;" id="statPresentCount"><?= $present_count ?></strong>
                        <span style="font-size:0.74rem; color:#64748b; font-weight:700;">Present</span>
                    </div>
                </div>
                <div class="stat-pill" id="pillAbsent" onclick="toggleStudentStatusFilter('absent')">
                    <div class="icon" style="background:#fef2f2; color:#dc2626;"><i class="fas fa-user-times"></i></div>
                    <div>
                        <strong style="display:block; font-size:1.1rem; color:#dc2626;" id="statAbsentCount"><?= $absent_count ?></strong>
                        <span style="font-size:0.74rem; color:#64748b; font-weight:700;">Absent</span>
                    </div>
                </div>
                <div class="stat-pill" id="pillLate" onclick="toggleStudentStatusFilter('late')">
                    <div class="icon" style="background:#fff7ed; color:#d97706;"><i class="fas fa-user-clock"></i></div>
                    <div>
                        <strong style="display:block; font-size:1.1rem; color:#d97706;" id="statLateCount"><?= $late_count ?></strong>
                        <span style="font-size:0.74rem; color:#64748b; font-weight:700;">Late</span>
                    </div>
                </div>
            </div>

            <div class="action-toolbar">
                <form action="" method="GET" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                    <input type="hidden" name="range" value="<?= htmlspecialchars($active_range) ?>">
                    <input type="hidden" name="tab" value="mark">
                    <label style="font-weight:800; font-size:0.84rem; color:#334155;">Date:</label>
                    <input type="date" name="date" class="portal-input" value="<?= htmlspecialchars($selected_date) ?>" onchange="this.form.submit()">
                    <?php if ($marked_selected_count === 0): ?>
                        <span style="font-size:0.75rem; font-weight:800; color:#b45309; background:#fef3c7; padding:4px 10px; border-radius:999px;">Unsaved draft (default Present)</span>
                    <?php else: ?>
                        <span style="font-size:0.75rem; font-weight:800; color:#15803d; background:#dcfce7; padding:4px 10px; border-radius:999px;">Saved (<?= $marked_selected_count ?>/<?= $total_students ?>)</span>
                    <?php endif; ?>
                </form>

                <div style="flex:1; min-width:180px; max-width:260px;">
                    <input type="text" id="studentSearch" class="portal-input" placeholder="Search student or ID..." style="width:100%;" onkeyup="applyAllStudentFilters()">
                </div>

                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <button type="button" class="btn-action-sm btn-present-all" onclick="markAllStatus('present')"><i class="fas fa-check-double"></i> All Present</button>
                    <button type="button" class="btn-action-sm btn-absent-all" onclick="markAllStatus('absent')"><i class="fas fa-times"></i> All Absent</button>
                </div>
            </div>

            <form action="" method="POST" id="adminAttendanceForm">
                <input type="hidden" name="attendance_date" value="<?= htmlspecialchars($selected_date) ?>">

                <div class="portal-table-container">
                    <table class="attendance-table">
                        <thead>
                            <tr>
                                <th style="padding:8px 18px; color:var(--portal-blue); font-weight:800; font-size:0.78rem; text-transform:uppercase;">ID</th>
                                <th style="padding:8px 18px; color:var(--portal-blue); font-weight:800; font-size:0.78rem; text-transform:uppercase;">Student Information</th>
                                <th style="padding:8px 18px; color:var(--portal-blue); font-weight:800; font-size:0.78rem; text-transform:uppercase;">Program</th>
                                <th style="padding:8px 18px; color:var(--portal-blue); font-weight:800; font-size:0.78rem; text-transform:uppercase;">Month %</th>
                                <th style="padding:8px 18px; color:var(--portal-blue); font-weight:800; font-size:0.78rem; text-transform:uppercase; text-align:right;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($students_list)): ?>
                                <?php foreach ($students_list as $row):
                                    $mp = $row['month_pct'];
                                    $pcls = $mp === null ? 'pct-none' : ($mp >= 85 ? 'pct-good' : ($mp >= 75 ? 'pct-warn' : 'pct-bad'));
                                ?>
                                <tr class="attendance-row student-item" data-name="<?= htmlspecialchars(strtolower($row['name'] . ' ' . $row['id'])) ?>">
                                    <td><strong style="color:#64748b;">#<?= $row['id'] ?></strong></td>
                                    <td>
                                        <div class="student-meta">
                                            <h4><?= htmlspecialchars($row['name']) ?></h4>
                                            <span style="font-size:0.76rem; color:#64748b; font-weight:600;"><?= htmlspecialchars($row['scholar_mode'] ?? 'Day Scholar') ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <span style="display:inline-block; background:#eef2ff; color:#0d47a1; padding:4px 10px; border-radius:6px; font-weight:700; font-size:0.78rem;">
                                            <?= htmlspecialchars($row['target_school'] ?: 'General') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="pct-badge <?= $pcls ?>">
                                            <?= $mp !== null ? $mp . '%' : 'N/A' ?>
                                        </span>
                                    </td>
                                    <td align="right">
                                        <div class="status-segmented">
                                            <label class="status-radio-label">
                                                <input type="radio" name="status[<?= $row['id'] ?>]" value="present" <?= ($row['effective_status'] === 'present') ? 'checked' : '' ?> onchange="updateCounters()">
                                                <span class="btn-p"><i class="fas fa-check"></i> Present</span>
                                            </label>
                                            <label class="status-radio-label">
                                                <input type="radio" name="status[<?= $row['id'] ?>]" value="absent" <?= ($row['effective_status'] === 'absent') ? 'checked' : '' ?> onchange="updateCounters()">
                                                <span class="btn-a"><i class="fas fa-times"></i> Absent</span>
                                            </label>
                                            <label class="status-radio-label">
                                                <input type="radio" name="status[<?= $row['id'] ?>]" value="late" <?= ($row['effective_status'] === 'late') ? 'checked' : '' ?> onchange="updateCounters()">
                                                <span class="btn-l"><i class="fas fa-clock"></i> Late</span>
                                            </label>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="5" style="text-align:center; color:#94a3b8; padding:30px;">No active students found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="mobile-attendance-cards">
                    <?php if (!empty($students_list)): ?>
                        <?php foreach ($students_list as $row):
                            $mp = $row['month_pct'];
                            $pcls = $mp === null ? 'pct-none' : ($mp >= 85 ? 'pct-good' : ($mp >= 75 ? 'pct-warn' : 'pct-bad'));
                        ?>
                            <div class="student-card student-item" data-name="<?= htmlspecialchars(strtolower($row['name'] . ' ' . $row['id'])) ?>">
                                <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:10px;">
                                    <div>
                                        <div style="font-weight:800; font-size:0.98rem; color:#0f172a;"><?= htmlspecialchars($row['name']) ?></div>
                                        <div style="display:flex; align-items:center; gap:6px; font-size:0.75rem; margin-top:2px; flex-wrap:wrap;">
                                            <span style="color:#0d47a1; font-weight:800;">#<?= $row['id'] ?></span>
                                            <span style="color:#64748b; font-weight:600;"><?= htmlspecialchars($row['target_school'] ?? 'General') ?></span>
                                        </div>
                                    </div>
                                    <span class="pct-badge <?= $pcls ?>"><?= $mp !== null ? $mp . '% Mo' : 'N/A' ?></span>
                                </div>
                                <div class="status-segmented-mobile">
                                    <label class="status-radio-label">
                                        <input type="radio" name="status[<?= $row['id'] ?>]" value="present" <?= ($row['effective_status'] === 'present') ? 'checked' : '' ?> onchange="syncAndRecalc(this)">
                                        <span class="btn-p"><i class="fas fa-check"></i> Present</span>
                                    </label>
                                    <label class="status-radio-label">
                                        <input type="radio" name="status[<?= $row['id'] ?>]" value="absent" <?= ($row['effective_status'] === 'absent') ? 'checked' : '' ?> onchange="syncAndRecalc(this)">
                                        <span class="btn-a"><i class="fas fa-times"></i> Absent</span>
                                    </label>
                                    <label class="status-radio-label">
                                        <input type="radio" name="status[<?= $row['id'] ?>]" value="late" <?= ($row['effective_status'] === 'late') ? 'checked' : '' ?> onchange="syncAndRecalc(this)">
                                        <span class="btn-l"><i class="fas fa-clock"></i> Late</span>
                                    </label>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="desktop-save-bar" style="margin-top:20px; display:flex; justify-content:space-between; align-items:center; padding-top:14px; border-top:1px solid #eef2f6;">
                    <span style="color:#64748b; font-size:0.88rem; font-weight:600;">Saving for: <strong><?= date('d M, Y', strtotime($selected_date)) ?></strong></span>
                    <button type="submit" name="save_attendance" class="save-btn"><i class="fas fa-save"></i> Save Attendance &rarr;</button>
                </div>

                <div class="floating-mobile-save">
                    <button type="submit" name="save_attendance" class="save-btn"><i class="fas fa-save"></i> Save Attendance (<?= date('d M', strtotime($selected_date)) ?>)</button>
                </div>
            </form>
        </div>

        <!-- TAB 2: MONTHLY ANALYTICS REPORT -->
        <div id="sectionAnalytics" style="display:<?= $active_tab === 'analytics' ? 'block' : 'none' ?>;">
            <div class="att-card">
                <div class="action-toolbar" style="margin-bottom:14px; padding:0; border:none; background:none;">
                    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                        <button type="button" class="btn-action-sm" id="rfAll" onclick="filterAnalytics('all')" style="background:#161d52; color:#fff;">All (<?= count($student_monthly) ?>)</button>
                        <button type="button" class="btn-action-sm" id="rfLow" onclick="filterAnalytics('low')" style="background:#fee2e2; color:#dc2626;">&lt; 75% Alert (<?= $low_attendance_count ?>)</button>
                        <button type="button" class="btn-action-sm" id="rfPerfect" onclick="filterAnalytics('perfect')" style="background:#dcfce7; color:#15803d;">100% Regular (<?= $perfect_attendance_count ?>)</button>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                        <input type="text" id="analyticsSearch" class="portal-input" placeholder="Search student..." onkeyup="applyAnalyticsFilters()" style="min-width:190px;">
                        <button type="button" class="btn-action-sm btn-export" onclick="exportAnalyticsCSV()"><i class="fas fa-download"></i> Export CSV</button>
                    </div>
                </div>

                <div style="overflow-x:auto;">
                    <table class="analytics-table" id="analyticsReportTable">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Program / Mode</th>
                                <th style="text-align:center;">Present</th>
                                <th style="text-align:center;">Late</th>
                                <th style="text-align:center;">Absent</th>
                                <th style="text-align:center;">Days</th>
                                <th style="min-width:160px;">Attendance %</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($student_monthly)): ?>
                                <?php foreach ($student_monthly as $sm):
                                    $pct = $sm['pct'];
                                    $pcls = $pct === null ? 'pct-none' : ($pct >= 85 ? 'pct-good' : ($pct >= 75 ? 'pct-warn' : 'pct-bad'));
                                    $bcol = $pct === null ? '#cbd5e1' : ($pct >= 85 ? '#16a34a' : ($pct >= 75 ? '#d97706' : '#dc2626'));
                                    $rflag = $pct === null ? 'none' : ($pct < 75 ? 'low' : ($pct >= 100 ? 'perfect' : 'ok'));
                                ?>
                                <tr class="analytics-row" data-name="<?= htmlspecialchars(strtolower($sm['name'] . ' ' . $sm['id'] . ' ' . $sm['program'])) ?>" data-flag="<?= $rflag ?>">
                                    <td>
                                        <strong style="color:#0f172a;"><?= htmlspecialchars($sm['name']) ?></strong>
                                        <div style="font-size:0.75rem; color:#64748b; font-weight:700;">#<?= $sm['id'] ?></div>
                                    </td>
                                    <td>
                                        <div style="font-weight:700; color:#1d4ed8; font-size:0.82rem;"><?= htmlspecialchars($sm['program']) ?></div>
                                        <div style="font-size:0.74rem; color:#64748b;"><?= htmlspecialchars($sm['mode']) ?></div>
                                    </td>
                                    <td style="text-align:center; font-weight:800; color:#15803d;"><?= $sm['p'] ?></td>
                                    <td style="text-align:center; font-weight:800; color:#b45309;"><?= $sm['l'] ?></td>
                                    <td style="text-align:center; font-weight:800; color:#dc2626;"><?= $sm['a'] ?></td>
                                    <td style="text-align:center; font-weight:700; color:#475569;"><?= $sm['total'] ?></td>
                                    <td>
                                        <div style="display:flex; align-items:center; gap:8px;">
                                            <div class="bd-bar" style="flex:1; height:7px;"><div class="bd-fill" style="width:<?= $pct ?? 0 ?>%; background:<?= $bcol ?>;"></div></div>
                                            <span class="pct-badge <?= $pcls ?>"><?= $pct !== null ? $pct . '%' : 'N/A' ?></span>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="7" style="text-align:center; padding:28px; color:#94a3b8;">No active students found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script>
        let currentStudentStatusFilter = null;
        let currentAnalyticsFilter = 'all';

        function switchTab(tab, analyticsFilter) {
            const markSec = document.getElementById('sectionMark');
            const anaSec = document.getElementById('sectionAnalytics');
            const btnMark = document.getElementById('tabBtnMark');
            const btnAna = document.getElementById('tabBtnAnalytics');

            if (tab === 'analytics') {
                markSec.style.display = 'none';
                anaSec.style.display = 'block';
                btnMark.classList.remove('active');
                btnAna.classList.add('active');
                if (analyticsFilter) {
                    filterAnalytics(analyticsFilter);
                }
            } else {
                markSec.style.display = 'block';
                anaSec.style.display = 'none';
                btnAna.classList.remove('active');
                btnMark.classList.add('active');
            }
        }

        function filterAnalytics(flag) {
            currentAnalyticsFilter = flag;
            const styles = {
                all: ['rfAll', '#161d52', '#fff'],
                low: ['rfLow', '#dc2626', '#fff'],
                perfect: ['rfPerfect', '#15803d', '#fff']
            };
            const defaults = {
                all: ['#f1f5f9', '#334155'],
                low: ['#fee2e2', '#dc2626'],
                perfect: ['#dcfce7', '#15803d']
            };
            for (const [k, meta] of Object.entries(styles)) {
                const btn = document.getElementById(meta[0]);
                if (!btn) continue;
                if (k === flag) {
                    btn.style.background = meta[1];
                    btn.style.color = meta[2];
                } else {
                    btn.style.background = defaults[k][0];
                    btn.style.color = defaults[k][1];
                }
            }
            applyAnalyticsFilters();
        }

        function applyAnalyticsFilters() {
            const q = (document.getElementById('analyticsSearch')?.value || '').toLowerCase().trim();
            document.querySelectorAll('.analytics-row').forEach(row => {
                const name = row.getAttribute('data-name') || '';
                const flag = row.getAttribute('data-flag') || '';
                const okSearch = !q || name.includes(q);
                const okFlag = (currentAnalyticsFilter === 'all') || (flag === currentAnalyticsFilter);
                row.style.display = (okSearch && okFlag) ? '' : 'none';
            });
        }

        function exportAnalyticsCSV() {
            const rows = [['ID', 'Student', 'Program', 'Mode', 'Present', 'Late', 'Absent', 'Total Days', 'Attendance %']];
            document.querySelectorAll('#analyticsReportTable tbody tr.analytics-row').forEach(tr => {
                if (tr.style.display === 'none') return;
                const cols = tr.querySelectorAll('td');
                const name = cols[0].querySelector('strong')?.innerText.trim() || '';
                const id = (cols[0].querySelector('div')?.innerText || '').replace('#', '').trim();
                const prog = cols[1].querySelectorAll('div')[0]?.innerText.trim() || '';
                const mode = cols[1].querySelectorAll('div')[1]?.innerText.trim() || '';
                const p = cols[2].innerText.trim();
                const l = cols[3].innerText.trim();
                const a = cols[4].innerText.trim();
                const d = cols[5].innerText.trim();
                const pct = cols[6].querySelector('.pct-badge')?.innerText.trim() || '';
                rows.push([id, name, prog, mode, p, l, a, d, pct]);
            });
            const csv = rows.map(r => r.map(v => '"' + String(v).replace(/"/g, '""') + '"').join(',')).join('\n');
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = 'attendance_report_<?= $selected_month ?>.csv';
            link.click();
        }

        function toggleStudentStatusFilter(status) {
            currentStudentStatusFilter = (currentStudentStatusFilter === status) ? null : status;
            updateStudentPillStyles();
            applyAllStudentFilters();
        }

        function updateStudentPillStyles() {
            const pills = {
                present: { id: 'pillPresent', cls: 'pill-selected-present' },
                absent: { id: 'pillAbsent', cls: 'pill-selected-absent' },
                late: { id: 'pillLate', cls: 'pill-selected-late' }
            };
            for (const [st, meta] of Object.entries(pills)) {
                const el = document.getElementById(meta.id);
                if (el) el.classList.toggle(meta.cls, currentStudentStatusFilter === st);
            }
            const pillAll = document.getElementById('pillAll');
            if (pillAll) {
                pillAll.style.borderColor = currentStudentStatusFilter === null ? '#2563eb' : '#eef2f6';
                pillAll.style.background = currentStudentStatusFilter === null ? '#eff6ff' : '#ffffff';
            }
        }

        function markAllStatus(statusVal) {
            document.querySelectorAll(`input[type="radio"][value="${statusVal}"]`).forEach(r => r.checked = true);
            updateCounters();
            applyAllStudentFilters();
        }

        function applyAllStudentFilters() {
            const searchFilter = (document.getElementById('studentSearch')?.value || '').toLowerCase().trim();
            document.querySelectorAll('.student-item').forEach(item => {
                const searchStr = item.getAttribute('data-name') || '';
                const checkedRadio = item.querySelector('input[type="radio"]:checked');
                const itemStatus = checkedRadio ? checkedRadio.value : 'present';
                item.style.display = ((!searchFilter || searchStr.includes(searchFilter)) && (!currentStudentStatusFilter || itemStatus === currentStudentStatusFilter)) ? '' : 'none';
            });
        }

        function updateCounters() {
            let p = 0, a = 0, l = 0;
            const countedIds = new Set();
            document.querySelectorAll('input[type="radio"]:checked').forEach(cr => {
                if (!countedIds.has(cr.name)) {
                    countedIds.add(cr.name);
                    if (cr.value === 'present') p++;
                    else if (cr.value === 'absent') a++;
                    else if (cr.value === 'late') l++;
                }
            });
            document.getElementById('statPresentCount').innerText = p;
            document.getElementById('statAbsentCount').innerText = a;
            document.getElementById('statLateCount').innerText = l;
        }

        function syncAndRecalc(elem) {
            document.querySelectorAll(`input[name="${elem.name}"][value="${elem.value}"]`).forEach(i => i.checked = true);
            updateCounters();
            applyAllStudentFilters();
        }

        document.addEventListener('DOMContentLoaded', function() {
            updateCounters();
            updateStudentPillStyles();

            const canvas = document.getElementById('attendanceTrendChart');
            if (canvas && typeof Chart !== 'undefined') {
                new Chart(canvas.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: <?= json_encode($daily_labels) ?>,
                        datasets: [
                            { label: 'Present', data: <?= json_encode($daily_present) ?>, backgroundColor: '#16a34a', borderRadius: 5, stack: 'att' },
                            { label: 'Late', data: <?= json_encode($daily_late) ?>, backgroundColor: '#f59e0b', borderRadius: 5, stack: 'att' },
                            { label: 'Absent', data: <?= json_encode($daily_absent) ?>, backgroundColor: '#ef4444', borderRadius: 5, stack: 'att' }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { position: 'top', labels: { usePointStyle: true, boxWidth: 8, font: { weight: '700' } } },
                            tooltip: {
                                callbacks: {
                                    afterBody: function(items) {
                                        const rates = <?= json_encode($daily_rates) ?>;
                                        const idx = items[0]?.dataIndex ?? 0;
                                        return rates[idx] !== undefined ? ['Rate: ' + rates[idx] + '%'] : [];
                                    }
                                }
                            }
                        },
                        scales: {
                            x: { stacked: true, grid: { display: false } },
                            y: { stacked: true, beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#f1f5f9' } }
                        }
                    }
                });
            }
        });
    </script>
</body>
</html>
