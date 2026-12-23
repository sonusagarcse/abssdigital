<?php
// admin/fee_passbook.php — Bank-Style Student Fee Passbook (Debit/Credit Running Balance Ledger)
require_once __DIR__ . '/includes/auth.php';

$tid_pb = function_exists('current_tenant_id') ? current_tenant_id() : 1;
$tenant = function_exists('get_active_tenant') ? get_active_tenant($conn, true) : [];
$active_sess = function_exists('get_active_academic_session') ? get_active_academic_session($conn, $tid_pb) : [];
$session_label = $active_sess['session_label'] ?? (date('Y') . '–' . date('y', strtotime('+1 year')));

// Fetch active students for selector dropdown
$students_all = [];
$sq = $conn->query("SELECT id, reg_no, name, parent_name, class_admitted, scholar_mode, admission_date, student_photo, photo FROM students WHERE COALESCE(tenant_id, 1) = $tid_pb AND status = 'active' ORDER BY name ASC");
if ($sq) {
    while ($row = $sq->fetch_assoc()) {
        $students_all[] = $row;
    }
}

$student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
if ($student_id <= 0 && !empty($students_all)) {
    $student_id = (int)$students_all[0]['id'];
}

$student = null;
foreach ($students_all as $st) {
    if ((int)$st['id'] === $student_id) {
        $student = $st;
        break;
    }
}
if (!$student && $student_id > 0) {
    $ps = $conn->prepare("SELECT id, reg_no, name, parent_name, class_admitted, scholar_mode, admission_date, student_photo, photo FROM students WHERE id = ? AND COALESCE(tenant_id, 1) = ? LIMIT 1");
    if ($ps) {
        $ps->bind_param("ii", $student_id, $tid_pb);
        $ps->execute();
        $student = $ps->get_result()->fetch_assoc();
        $ps->close();
    }
}

// Period Filter
$period = trim((string)($_GET['period'] ?? 'all'));
$period_sql_bill = '';
$period_sql_pay  = '';
$period_sql_reb  = '';
if (preg_match('/^\d{4}$/', $period)) {
    $yr = (int)$period;
    $period_sql_bill = " AND YEAR(billing_date) = $yr";
    $period_sql_pay  = " AND YEAR(payment_date) = $yr";
    $period_sql_reb  = " AND YEAR(rebate_date) = $yr";
} elseif (preg_match('/^\d{4}-\d{2}$/', $period)) {
    $safe_ym = $conn->real_escape_string($period);
    $period_sql_bill = " AND DATE_FORMAT(billing_date, '%Y-%m') = '$safe_ym'";
    $period_sql_pay  = " AND DATE_FORMAT(payment_date, '%Y-%m') = '$safe_ym'";
    $period_sql_reb  = " AND DATE_FORMAT(rebate_date, '%Y-%m') = '$safe_ym'";
}

// Recover original gross bill amount and clean itemized description before inline payment/rebate deductions
function parse_bill_passbook_details(array $bill): array
{
    $curr = (float)($bill['amount'] ?? 0);
    $raw = trim((string)($bill['remark'] ?? ''));
    $deducted = 0.0;

    if ($raw !== '' && preg_match_all('/\(\s*-\s*(?:₹|Rs\.?)?\s*([0-9,]+(?:\.[0-9]+)?)\s*\)/iu', $raw, $m)) {
        foreach ($m[1] as $val) {
            $deducted += (float)str_replace(',', '', $val);
        }
    }

    // Separate original bill items from appended "Payment received ..." or "Rebate ..." audit tags
    $clean_parts = [];
    if ($raw !== '') {
        foreach (explode('|', $raw) as $part) {
            $p = trim($part);
            if ($p === '') continue;
            if (preg_match('/^(payment received|partial payment|rebate|concession|waiver)/i', $p)) {
                continue;
            }
            $clean_parts[] = $p;
        }
    }

    return [
        'gross_amount' => round(max(0, $curr + $deducted), 2),
        'paid_inline'  => round($deducted, 2),
        'remaining'    => round(max(0, $curr), 2),
        'detail_text'  => !empty($clean_parts) ? implode(' | ', $clean_parts) : 'Monthly Tuition / Hostel Fee',
    ];
}

function format_compact_months(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') return '';
    $parts = array_values(array_filter(array_map('trim', explode(',', $raw))));
    if (count($parts) === 1) {
        $ts = strtotime('1 ' . $parts[0]);
        return $ts ? date('M Y', $ts) : $parts[0];
    }
    if (count($parts) === 2) {
        $a = strtotime('1 ' . $parts[0]);
        $b = strtotime('1 ' . $parts[1]);
        return ($a && $b) ? (date('M', $a) . ', ' . date('M Y', $b)) : ($parts[0] . ', ' . $parts[1]);
    }
    $first = strtotime('1 ' . $parts[0]);
    $last  = strtotime('1 ' . $parts[count($parts) - 1]);
    if ($first && $last) {
        return date('M Y', $first) . ' – ' . date('M Y', $last) . ' (' . count($parts) . ' mos)';
    }
    return count($parts) . ' Months';
}

function format_en_date(?string $date_str): string
{
    if (empty($date_str)) return '—';
    $ts = strtotime($date_str);
    return $ts ? date('d M Y', $ts) : htmlspecialchars($date_str);
}

function format_inr(float $amount): string
{
    $dec = (abs($amount - round($amount)) >= 0.005) ? 2 : 0;
    return number_format($amount, $dec);
}

// Build chronological passbook ledger entries
$entries = [];
$available_years = [];

if ($student) {
    // 1. Generated Bills (Debit)
    $bq = $conn->query("SELECT * FROM fees_generated WHERE student_id = $student_id AND COALESCE(tenant_id, 1) = $tid_pb $period_sql_bill ORDER BY billing_date ASC, id ASC");
    if ($bq) {
        while ($b = $bq->fetch_assoc()) {
            $yr = !empty($b['billing_date']) ? date('Y', strtotime($b['billing_date'])) : '';
            if ($yr) $available_years[$yr] = true;

            $parsed = parse_bill_passbook_details($b);
            $inv = trim((string)($b['invoice_no'] ?? ('INV-' . $b['id'])));
            $mfor = trim((string)($b['month_for'] ?? ''));
            $status_raw = strtolower((string)($b['status'] ?? 'unpaid'));
            if ($status_raw === 'paid' || $parsed['remaining'] <= 0) {
                $bill_badge = ['text' => 'PAID', 'bg' => '#dcfce7', 'color' => '#15803d'];
            } elseif ($parsed['paid_inline'] > 0) {
                $bill_badge = ['text' => 'PARTIAL (Due: ₹' . format_inr($parsed['remaining']) . ')', 'bg' => '#fef3c7', 'color' => '#92400e'];
            } else {
                $bill_badge = ['text' => 'UNPAID', 'bg' => '#fee2e2', 'color' => '#b91c1c'];
            }

            $month_short = format_compact_months($mfor);
            $entries[] = [
                'sort_date'   => $b['billing_date'] ?: date('Y-m-d', strtotime((string)$b['created_at'])),
                'time_label'  => !empty($b['created_at']) ? date('h:i A', strtotime((string)$b['created_at'])) : '',
                'sort_type'   => 1,
                'sort_id'     => (int)$b['id'],
                'entry_type'  => 'bill',
                'title'       => 'Bill Generated' . ($month_short !== '' ? " — $month_short" : ''),
                'ref_code'    => '#' . $inv,
                'badge'       => $bill_badge,
                'sub_note'    => '',
                'debit'       => $parsed['gross_amount'],
                'credit'      => 0.0,
                'ref_url'     => 'view_bill?id=' . (int)$b['id'],
                'ref_label'   => 'View Bill',
            ];
        }
    }

    // 2. Payments Received (Credit)
    $pq = $conn->query("SELECT * FROM fee_payments WHERE student_id = $student_id AND COALESCE(tenant_id, 1) = $tid_pb $period_sql_pay ORDER BY payment_date ASC, id ASC");
    if ($pq) {
        while ($p = $pq->fetch_assoc()) {
            $yr = !empty($p['payment_date']) ? date('Y', strtotime($p['payment_date'])) : '';
            if ($yr) $available_years[$yr] = true;

            $mfor = trim((string)($p['month_for'] ?? ''));
            $method = trim((string)($p['payment_method'] ?? 'Cash'));
            $rcpt = '#RCPT-' . str_pad((string)$p['id'], 4, '0', STR_PAD_LEFT);
            $is_online = (stripos($method, 'razorpay') !== false || stripos($method, 'cashfree') !== false || stripos($method, 'online') !== false || stripos($method, 'pay_') !== false || stripos($method, 'upi') !== false);

            $m_short_pay = format_compact_months($mfor);
            $method_short = (stripos($method, 'razorpay') !== false) ? 'Razorpay'
                : ((stripos($method, 'cashfree') !== false) ? 'Cashfree'
                : ((stripos($method, 'upi') !== false) ? 'UPI'
                : ((stripos($method, 'bank') !== false) ? 'Bank Transfer'
                : ((stripos($method, 'online') !== false) ? 'Online' : 'Cash'))));
            $entries[] = [
                'sort_date'   => $p['payment_date'] ?: date('Y-m-d', strtotime((string)$p['created_at'])),
                'time_label'  => !empty($p['created_at']) ? date('h:i A', strtotime((string)$p['created_at'])) : '',
                'sort_type'   => 2,
                'sort_id'     => (int)$p['id'],
                'entry_type'  => 'deposit',
                'title'       => 'Payment Received' . ($m_short_pay !== '' ? " — $m_short_pay" : '') . " ($method_short)",
                'ref_code'    => $rcpt,
                'badge'       => ['text' => $is_online ? 'ONLINE' : 'OFFLINE', 'bg' => $is_online ? '#e0f2fe' : '#f1f5f9', 'color' => $is_online ? '#0369a1' : '#334155'],
                'sub_note'    => '',
                'debit'       => 0.0,
                'credit'      => (float)$p['amount'],
                'ref_url'     => 'receipt?id=' . (int)$p['id'],
                'ref_label'   => 'Receipt',
            ];
        }
    }

    // 3. Fee Rebates / Concessions (Credit)
    $rq = $conn->query("SELECT * FROM fee_rebates WHERE student_id = $student_id AND COALESCE(tenant_id, 1) = $tid_pb $period_sql_reb ORDER BY rebate_date ASC, id ASC");
    if ($rq) {
        while ($r = $rq->fetch_assoc()) {
            $yr = !empty($r['rebate_date']) ? date('Y', strtotime($r['rebate_date'])) : '';
            if ($yr) $available_years[$yr] = true;

            $mfor = trim((string)($r['month_for'] ?? ''));
            $entries[] = [
                'sort_date'   => $r['rebate_date'] ?: date('Y-m-d', strtotime((string)$r['created_at'])),
                'time_label'  => !empty($r['created_at']) ? date('h:i A', strtotime((string)$r['created_at'])) : '',
                'sort_type'   => 3,
                'sort_id'     => (int)$r['id'],
                'entry_type'  => 'deposit',
                'title'       => 'Fee Rebate / Waiver' . ($mfor !== '' ? " — " . format_compact_months($mfor) : ''),
                'ref_code'    => '#REB-' . str_pad((string)$r['id'], 4, '0', STR_PAD_LEFT),
                'badge'       => ['text' => 'WAIVED', 'bg' => '#fef3c7', 'color' => '#b45309'],
                'sub_note'    => '',
                'debit'       => 0.0,
                'credit'      => (float)$r['amount'],
                'ref_url'     => '',
                'ref_label'   => '',
            ];
        }
    }

    usort($entries, function ($a, $b) {
        $d = strcmp($a['sort_date'], $b['sort_date']);
        if ($d !== 0) return $d;
        if ($a['sort_type'] !== $b['sort_type']) return $a['sort_type'] <=> $b['sort_type'];
        return $a['sort_id'] <=> $b['sort_id'];
    });
}

// Compute running balance & totals
$total_billed = 0.0;
$total_deposited = 0.0;
$running = 0.0;
foreach ($entries as &$e) {
    $total_billed += $e['debit'];
    $total_deposited += $e['credit'];
    $running = round($running + $e['debit'] - $e['credit'], 2);
    $e['balance'] = $running;
}
unset($e);
$net_due = round($total_billed - $total_deposited, 2);

krsort($available_years);

$base_app_url = defined('APP_URL') ? rtrim(APP_URL, '/') : '/abss';
$school_name = $tenant['school_name'] ?? 'ABSS Foundation & Competitive Academy';
$school_tagline = $tenant['tagline'] ?? 'Strong Foundation | Competitive Preparation | Holistic Development';
$logo_url = $base_app_url . '/' . ltrim($tenant['logo_path'] ?: 'assets/logo.png', '/');
$banner_url = $base_app_url . '/assets/campus-illustration.svg';
$photo_raw = $student['student_photo'] ?? ($student['photo'] ?? '');
$student_photo_url = !empty($photo_raw) ? ($base_app_url . '/' . ltrim($photo_raw, '/')) : ($base_app_url . '/assets/logo.png');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fee Passbook | <?php echo htmlspecialchars($student['name'] ?? 'ABSS'); ?></title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        .pb-wrap { max-width: 1200px; margin: 0 auto; }
        .pb-sheet {
            background: linear-gradient(180deg, #f8fbff 0%, #ffffff 100%);
            border: 1.5px solid #dbe6f5;
            border-radius: 26px;
            box-shadow: 0 18px 45px rgba(15, 23, 66, 0.08);
            overflow: hidden;
            padding: 22px 26px 26px;
        }
        .pb-top-header {
            display: grid;
            grid-template-columns: auto 1fr auto;
            gap: 18px;
            align-items: center;
            border-bottom: 2px solid #e2eaf6;
            padding-bottom: 16px;
            margin-bottom: 18px;
        }
        .pb-logo-box { width: 80px; height: 80px; border-radius: 18px; background: #fff; border: 1.5px solid #dbe6f5; display: flex; align-items: center; justify-content: center; padding: 6px; box-shadow: 0 6px 18px rgba(15,23,66,0.06); }
        .pb-logo-box img { width: 100%; height: 100%; object-fit: contain; }
        .pb-title-center { text-align: center; }
        .pb-school-title { margin: 0; font-size: clamp(1.3rem, 2.4vw, 1.85rem); font-weight: 800; color: #0f2964; line-height: 1.2; }
        .pb-tagline { display: flex; align-items: center; justify-content: center; gap: 10px; font-size: 0.86rem; font-weight: 700; color: #b91c1c; margin: 4px 0 8px; }
        .pb-tagline::before, .pb-tagline::after { content: ""; width: 38px; height: 2px; background: linear-gradient(90deg, transparent, #b91c1c); }
        .pb-tagline::after { background: linear-gradient(90deg, #b91c1c, transparent); }
        .pb-pill-badge {
            display: inline-flex; align-items: center; gap: 8px;
            background: linear-gradient(135deg, #102a68 0%, #1e429f 100%);
            color: #fff; padding: 8px 26px; border-radius: 999px;
            font-size: 1rem; font-weight: 800;
            box-shadow: 0 8px 20px rgba(16, 42, 104, 0.25);
        }
        .pb-campus-thumb { width: 165px; height: 82px; border-radius: 16px; object-fit: cover; border: 2px solid #fff; box-shadow: 0 6px 18px rgba(15,23,66,0.1); }

        .pb-profile-card {
            background: #ffffff;
            border: 1.5px solid #dbe6f5;
            border-radius: 18px;
            padding: 14px 20px;
            display: grid;
            grid-template-columns: auto 1.5fr 1fr 1fr 1fr;
            gap: 16px;
            align-items: center;
            margin-bottom: 18px;
            box-shadow: 0 4px 16px rgba(15,23,66,0.03);
        }
        .pb-avatar { width: 64px; height: 64px; border-radius: 50%; object-fit: cover; border: 3px solid #dbeafe; }
        .pb-p-sep { border-left: 1.5px solid #e2e8f0; padding-left: 16px; }
        .pb-p-label { font-size: 0.74rem; color: #64748b; font-weight: 700; display: flex; align-items: center; gap: 6px; margin-bottom: 2px; text-transform: uppercase; letter-spacing: 0.03em; }
        .pb-p-val { font-size: 0.96rem; font-weight: 800; color: #0f2964; }

        .pb-controls-strip {
            display: flex; align-items: center; justify-content: space-between;
            gap: 12px; flex-wrap: wrap; margin-bottom: 18px;
        }
        .pb-kpis { display: flex; gap: 12px; flex-wrap: wrap; flex: 1; }
        .pb-kpi {
            display: flex; align-items: center; gap: 12px;
            padding: 10px 18px; border-radius: 14px; min-width: 162px;
            border: 1.5px solid transparent;
        }
        .pb-kpi.billed { background: #eff6ff; border-color: #bfdbfe; color: #1e3a8a; }
        .pb-kpi.paid   { background: #ecfdf5; border-color: #a7f3d0; color: #065f46; }
        .pb-kpi.due    { background: #fef2f2; border-color: #fecaca; color: #991b1b; }
        .pb-kpi i { font-size: 1.25rem; }
        .pb-kpi small { display: block; font-size: 0.72rem; font-weight: 700; text-transform: uppercase; opacity: 0.85; }
        .pb-kpi strong { font-size: 1.18rem; font-weight: 800; }

        .pb-tabs { display: flex; gap: 8px; flex-wrap: wrap; border-left: 2px solid #e2e8f0; padding-left: 14px; }
        .pb-tab {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 10px 16px; border-radius: 12px;
            border: 1.5px solid #cbd5e1; background: #fff; color: #334155;
            font-weight: 800; font-size: 0.84rem; cursor: pointer;
            transition: all 0.2s ease;
        }
        .pb-tab.active {
            background: linear-gradient(135deg, #102a68 0%, #1e429f 100%);
            color: #fff; border-color: #102a68;
            box-shadow: 0 6px 16px rgba(16,42,104,0.22);
        }

        .pb-table-wrap { overflow-x: auto; border-radius: 16px; border: 1.5px solid #cbd5e1; }
        .pb-table { width: 100%; border-collapse: collapse; min-width: 780px; }
        .pb-table thead th {
            padding: 13px 14px; color: #fff; font-weight: 800; font-size: 0.82rem;
            text-transform: uppercase; letter-spacing: 0.03em;
            text-align: center; border-right: 1px solid rgba(255,255,255,0.18);
        }
        .pb-table thead th:nth-child(1),
        .pb-table thead th:nth-child(2),
        .pb-table thead th:nth-child(3),
        .pb-table thead th:nth-child(6) { background: linear-gradient(180deg, #173a82 0%, #0e265a 100%); }
        .pb-table thead th:nth-child(4) { background: linear-gradient(180deg, #c83358 0%, #9f1239 100%); }
        .pb-table thead th:nth-child(5) { background: linear-gradient(180deg, #15803d 0%, #14532d 100%); }
        .pb-table tbody td {
            padding: 9px 14px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #edf2f7;
            font-size: 0.87rem; font-weight: 600; color: #1e293b; vertical-align: middle;
        }
        .pb-table tbody tr:nth-child(even) { background: #f8fbff; }
        .pb-table tbody td.col-debit { background: rgba(254, 226, 226, 0.45); color: #9f1239; font-weight: 800; text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .pb-table tbody td.col-credit { background: rgba(220, 252, 231, 0.5); color: #15803d; font-weight: 800; text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .pb-table tbody td.col-bal { text-align: right; font-weight: 800; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .bal-due { color: #b91c1c; }
        .bal-zero { color: #0f172a; }
        .bal-adv { color: #15803d; }

        .entry-head { display: flex; align-items: center; gap: 7px; flex-wrap: wrap; }
        .entry-ref { font-family: monospace; font-size: 0.76rem; color: #475569; background: #f1f5f9; padding: 1px 6px; border-radius: 5px; font-weight: 700; }
        .entry-badge { font-size: 0.67rem; font-weight: 800; padding: 2px 7px; border-radius: 999px; letter-spacing: 0.02em; }
        .entry-sub { font-size: 0.77rem; color: #64748b; margin-top: 4px; line-height: 1.45; }

        .pb-table tfoot td { padding: 13px 14px; font-weight: 800; font-size: 0.98rem; border-top: 2px solid #0e265a; }
        .pb-table tfoot td.tot-label { background: linear-gradient(90deg, #0e265a, #1d4ed8); color: #fff; text-align: right; padding-right: 22px; }
        .pb-table tfoot td.tot-debit { background: #fecdd3; color: #9f1239; text-align: right; }
        .pb-table tfoot td.tot-credit { background: #bbf7d0; color: #14532d; text-align: right; }
        .pb-table tfoot td.tot-bal { background: #fee2e2; color: #991b1b; text-align: right; }

        .pb-footer-bar {
            display: flex; justify-content: space-between; align-items: center;
            gap: 14px; flex-wrap: wrap; margin-top: 18px;
        }
        .pb-btn-pdf {
            background: linear-gradient(135deg, #16a34a 0%, #15803d 100%);
            color: #fff; border: none; padding: 11px 22px; border-radius: 999px;
            font-weight: 800; font-size: 0.9rem; cursor: pointer;
            display: inline-flex; align-items: center; gap: 8px;
            box-shadow: 0 8px 20px rgba(21,128,61,0.28);
        }
        .pb-btn-print {
            background: linear-gradient(135deg, #7c3aed 0%, #5b21b6 100%);
            color: #fff; border: none; padding: 11px 24px; border-radius: 999px;
            font-weight: 800; font-size: 0.9rem; cursor: pointer;
            display: inline-flex; align-items: center; gap: 8px;
            box-shadow: 0 8px 20px rgba(91,33,182,0.28);
        }
        .pb-top-selector {
            display: flex; justify-content: space-between; align-items: center;
            gap: 12px; flex-wrap: wrap; margin-bottom: 16px;
        }
        .pb-select {
            padding: 9px 14px; border: 1.5px solid #cbd5e1; border-radius: 12px;
            font-weight: 700; font-size: 0.88rem; background: #fff; color: #0f172a;
        }
        .ref-link { color: #2563eb; text-decoration: none; font-size: 0.74rem; font-weight: 700; }

        @media (max-width: 960px) {
            .pb-profile-card { grid-template-columns: auto 1fr 1fr; }
            .pb-top-header { grid-template-columns: auto 1fr; }
            .pb-campus-thumb { display: none; }
            .pb-tabs { border-left: none; padding-left: 0; }
        }
        @media (max-width: 640px) {
            .pb-sheet:not(.pdf-exporting) { padding: 14px 12px; border-radius: 16px; }
            .pb-sheet:not(.pdf-exporting) .pb-top-header { grid-template-columns: auto 1fr; gap: 10px; text-align: left; }
            .pb-sheet:not(.pdf-exporting) .pb-logo-box { width: 52px; height: 52px; padding: 4px; }
            .pb-sheet:not(.pdf-exporting) .pb-school-title { font-size: 1.08rem; line-height: 1.2; }
            .pb-sheet:not(.pdf-exporting) .pb-school-tag { font-size: 0.72rem; }
            .pb-sheet:not(.pdf-exporting) .pb-badge-pill { font-size: 0.78rem; padding: 5px 12px; margin-top: 6px; }
            .pb-sheet:not(.pdf-exporting) .pb-profile-card { grid-template-columns: 1fr; gap: 10px; padding: 12px 14px; }
            .pb-sheet:not(.pdf-exporting) .pb-p-sep { border-left: none; padding-left: 0; border-top: 1px solid #e2e8f0; padding-top: 10px; }
            .pb-sheet:not(.pdf-exporting) .pb-top-selector { flex-direction: column; align-items: stretch; gap: 10px; }
            .pb-sheet:not(.pdf-exporting) .pb-top-selector select,
            .pb-sheet:not(.pdf-exporting) .pb-top-selector input { width: 100%; }
            .pb-sheet:not(.pdf-exporting) .pb-summary-row,
            .pb-sheet:not(.pdf-exporting) .pb-kpis { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
            .pb-sheet:not(.pdf-exporting) .pb-tabs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; width: 100%; border-left: none; padding-left: 0; margin-top: 8px; }
            .pb-sheet:not(.pdf-exporting) .pb-tabs button { padding: 8px 6px; font-size: 0.76rem; justify-content: center; text-align: center; }

            /* Mobile Statement Cards (No Horizontal Scrolling) */
            .pb-sheet:not(.pdf-exporting) .pb-table-wrap { border: none; background: transparent; overflow: visible; border-radius: 0; }
            .pb-sheet:not(.pdf-exporting) .pb-table { min-width: 0; width: 100%; display: block; }
            .pb-sheet:not(.pdf-exporting) .pb-table thead { display: none; }
            .pb-sheet:not(.pdf-exporting) .pb-table tbody { display: flex; flex-direction: column; gap: 10px; }
            .pb-sheet:not(.pdf-exporting) .pb-table tbody tr.pb-row {
                display: block;
                background: #ffffff;
                border: 1.5px solid #e2e8f0;
                border-radius: 14px;
                padding: 12px 13px;
                box-shadow: 0 3px 10px rgba(15, 23, 66, 0.04);
            }
            .pb-sheet:not(.pdf-exporting) .pb-table tbody td {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 10px;
                width: 100% !important;
                border: none !important;
                padding: 5px 0 !important;
                background: transparent !important;
                text-align: right !important;
                white-space: normal !important;
                font-size: 0.86rem;
            }
            .pb-sheet:not(.pdf-exporting) .pb-table tbody td::before {
                content: attr(data-label);
                font-size: 0.69rem;
                font-weight: 800;
                text-transform: uppercase;
                color: #64748b;
                letter-spacing: 0.03em;
                text-align: left;
                flex-shrink: 0;
            }
            .pb-sheet:not(.pdf-exporting) .pb-table tbody td.pb-cell-particulars {
                display: block;
                text-align: left !important;
                border-top: 1px dashed #e2e8f0 !important;
                border-bottom: 1px dashed #e2e8f0 !important;
                padding: 8px 0 !important;
                margin: 4px 0 !important;
            }
            .pb-sheet:not(.pdf-exporting) .pb-table tbody td.pb-cell-particulars::before { display: none; }
            .pb-sheet:not(.pdf-exporting) .pb-table tbody td.col-debit { color: #9f1239; font-weight: 800; }
            .pb-sheet:not(.pdf-exporting) .pb-table tbody td.col-credit { color: #15803d; font-weight: 800; }
            .pb-sheet:not(.pdf-exporting) .pb-table tfoot { display: block; margin-top: 12px; }
            .pb-sheet:not(.pdf-exporting) .pb-table tfoot tr {
                display: grid;
                grid-template-columns: 1fr 1fr 1fr;
                border-radius: 14px;
                overflow: hidden;
                border: 1.5px solid #cbd5e1;
            }
            .pb-sheet:not(.pdf-exporting) .pb-table tfoot td.tot-label { grid-column: 1 / -1; text-align: center !important; padding: 8px 10px !important; font-size: 0.85rem; }
            .pb-sheet:not(.pdf-exporting) .pb-table tfoot td.tot-debit,
            .pb-sheet:not(.pdf-exporting) .pb-table tfoot td.tot-credit,
            .pb-sheet:not(.pdf-exporting) .pb-table tfoot td.tot-bal {
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                text-align: center !important;
                padding: 9px 6px !important;
                font-size: 0.82rem !important;
                border-top: none !important;
            }
            .pb-sheet:not(.pdf-exporting) .pb-table tfoot td.tot-debit::before { content: "BILLED"; font-size: 0.62rem; opacity: 0.85; margin-bottom: 2px; }
            .pb-sheet:not(.pdf-exporting) .pb-table tfoot td.tot-credit::before { content: "PAID"; font-size: 0.62rem; opacity: 0.85; margin-bottom: 2px; }
            .pb-sheet:not(.pdf-exporting) .pb-table tfoot td.tot-bal::before { content: "BALANCE"; font-size: 0.62rem; opacity: 0.85; margin-bottom: 2px; }
            .pb-sheet:not(.pdf-exporting) .pb-footer-bar { flex-direction: column; align-items: stretch; gap: 10px; }
            .pb-sheet:not(.pdf-exporting) .pb-footer-bar > div,
            .pb-sheet:not(.pdf-exporting) .pb-footer-bar button,
            .pb-sheet:not(.pdf-exporting) .pb-footer-bar a,
            .pb-sheet:not(.pdf-exporting) .pb-footer-bar select { width: 100%; justify-content: center; }
        }
        /* Crisp A4 Landscape Layout for both PDF Export & Print */
        .print-only-sign { display: none; }
        .pb-sheet.pdf-exporting {
            width: 1040px !important;
            max-width: 1040px !important;
            padding: 18px 22px !important;
            border-radius: 14px !important;
            box-shadow: none !important;
        }
        .pb-sheet.pdf-exporting .pb-top-header { grid-template-columns: auto 1fr auto !important; }
        .pb-sheet.pdf-exporting .pb-campus-thumb { display: block !important; }
        .pb-sheet.pdf-exporting .pb-profile-card { grid-template-columns: auto 1.5fr 1fr 1fr 1fr !important; }
        .pb-sheet.pdf-exporting .pb-p-sep { border-left: 1.5px solid #e2e8f0 !important; border-top: none !important; padding-left: 16px !important; padding-top: 0 !important; }
        .pb-sheet.pdf-exporting .pb-table-wrap { overflow: visible !important; }
        .pb-sheet.pdf-exporting .pb-table { width: 100% !important; min-width: 0 !important; table-layout: fixed !important; }
        .pb-sheet.pdf-exporting .pb-table th:nth-child(1) { width: 6% !important; }
        .pb-sheet.pdf-exporting .pb-table th:nth-child(2) { width: 13% !important; }
        .pb-sheet.pdf-exporting .pb-table th:nth-child(3) { width: 39% !important; }
        .pb-sheet.pdf-exporting .pb-table th:nth-child(4) { width: 14% !important; }
        .pb-sheet.pdf-exporting .pb-table th:nth-child(5) { width: 14% !important; }
        .pb-sheet.pdf-exporting .pb-table th:nth-child(6) { width: 14% !important; }
        .pb-sheet.pdf-exporting .print-only-sign {
            display: flex !important; justify-content: space-between; align-items: flex-end;
            margin-top: 22px; padding-top: 12px; border-top: 1px dashed #cbd5e1;
            font-size: 0.78rem; color: #64748b;
        }
        @page { size: A4 landscape; margin: 8mm; }
        @media print {
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            .no-print, .sidebar, .mobile-header, .mobile-bottom-nav, .pb-top-selector, .pb-tabs, .pb-footer-bar, .ref-link { display: none !important; }
            body { background: #fff !important; }
            .main-content { margin: 0 !important; padding: 0 !important; width: 100% !important; }
            .pb-wrap { max-width: 100% !important; }
            .pb-sheet { box-shadow: none !important; border: 1px solid #cbd5e1 !important; border-radius: 10px !important; padding: 14px 18px !important; width: 100% !important; }
            .pb-top-header { grid-template-columns: auto 1fr auto !important; }
            .pb-campus-thumb { display: block !important; }
            .pb-profile-card { grid-template-columns: auto 1.5fr 1fr 1fr 1fr !important; }
            .pb-p-sep { border-left: 1.5px solid #e2e8f0 !important; border-top: none !important; padding-left: 16px !important; padding-top: 0 !important; }
            .pb-table-wrap { overflow: visible !important; }
            .pb-table { width: 100% !important; min-width: 0 !important; table-layout: fixed !important; }
            .pb-table th:nth-child(1) { width: 6% !important; }
            .pb-table th:nth-child(2) { width: 13% !important; }
            .pb-table th:nth-child(3) { width: 39% !important; }
            .pb-table th:nth-child(4) { width: 14% !important; }
            .pb-table th:nth-child(5) { width: 14% !important; }
            .pb-table th:nth-child(6) { width: 14% !important; }
            .print-only-sign {
                display: flex !important; justify-content: space-between; align-items: flex-end;
                margin-top: 22px; padding-top: 12px; border-top: 1px dashed #cbd5e1;
                font-size: 0.78rem; color: #64748b;
            }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="pb-wrap">
            <!-- Student & Period Switcher -->
            <div class="pb-top-selector no-print">
                <form method="GET" action="fee_passbook" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                    <label style="font-weight:800; color:#161d52; margin:0;"><i class="fas fa-user-graduate" style="color:#4f46e5;"></i> Select Student:</label>
                    <select name="student_id" class="pb-select" onchange="this.form.submit()" style="min-width:270px;">
                        <?php foreach ($students_all as $st): ?>
                            <option value="<?php echo (int)$st['id']; ?>" <?php echo ((int)$st['id'] === $student_id) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($st['name']); ?> (<?php echo htmlspecialchars($st['reg_no'] ?: 'ID#' . $st['id']); ?>) — <?php echo htmlspecialchars($st['class_admitted']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="period" value="<?php echo htmlspecialchars($period); ?>">
                </form>
                <div style="display:flex; gap:8px;">
                    <a href="fees" class="btn-glass" style="padding:8px 14px; font-size:0.84rem; text-decoration:none;"><i class="fas fa-wallet"></i> Fee Ledger</a>
                    <a href="student_dues" class="btn-glass" style="padding:8px 14px; font-size:0.84rem; text-decoration:none;"><i class="fas fa-hand-holding-usd"></i> Student Dues</a>
                </div>
            </div>

            <?php if (!$student): ?>
                <div class="portal-card" style="text-align:center; padding:50px;">
                    <i class="fas fa-book-open" style="font-size:2.5rem; color:#94a3b8; margin-bottom:10px;"></i>
                    <h3>No Student Selected</h3>
                    <p style="color:#64748b;">Please select a student from the dropdown above to view their fee passbook.</p>
                </div>
            <?php else: ?>
                <div class="pb-sheet" id="passbookPrintable">
                    <!-- Passbook Official Header -->
                    <div class="pb-top-header">
                        <div class="pb-logo-box"><img src="<?php echo htmlspecialchars($logo_url); ?>" alt="Logo"></div>
                        <div class="pb-title-center">
                            <h1 class="pb-school-title"><?php echo htmlspecialchars($school_name); ?></h1>
                            <div class="pb-tagline"><?php echo htmlspecialchars($school_tagline); ?></div>
                            <span class="pb-pill-badge"><i class="fas fa-book-open"></i> Student Fee Passbook</span>
                        </div>
                        <img src="<?php echo htmlspecialchars($banner_url); ?>" alt="Campus" class="pb-campus-thumb">
                    </div>

                    <!-- Student Profile Strip -->
                    <div class="pb-profile-card">
                        <img src="<?php echo htmlspecialchars($student_photo_url); ?>" alt="Student" class="pb-avatar" onerror="this.onerror=null;this.src='<?php echo htmlspecialchars($logo_url); ?>';">
                        <div>
                            <div style="font-size:1.22rem; font-weight:800; color:#0f2964;"><?php echo htmlspecialchars($student['name']); ?></div>
                            <div style="font-size:0.82rem; color:#475569; font-weight:600;">Reg No: <strong><?php echo htmlspecialchars($student['reg_no'] ?: ('ID-' . $student['id'])); ?></strong></div>
                            <div style="font-size:0.82rem; color:#475569; font-weight:600;">Class: <strong><?php echo htmlspecialchars($student['class_admitted'] ?: '—'); ?></strong> &nbsp;|&nbsp; Session: <strong><?php echo htmlspecialchars($session_label); ?></strong></div>
                        </div>
                        <div class="pb-p-sep">
                            <div class="pb-p-label"><i class="far fa-user"></i> Father / Guardian</div>
                            <div class="pb-p-val"><?php echo htmlspecialchars($student['parent_name'] ?: '—'); ?></div>
                        </div>
                        <div class="pb-p-sep">
                            <div class="pb-p-label"><i class="fas fa-home"></i> Scholar Mode</div>
                            <div class="pb-p-val"><?php echo htmlspecialchars($student['scholar_mode'] ?: 'Day Scholar'); ?></div>
                        </div>
                        <div class="pb-p-sep">
                            <div class="pb-p-label"><i class="far fa-calendar-check"></i> Admission Date</div>
                            <div class="pb-p-val"><?php echo format_en_date($student['admission_date'] ?? null); ?></div>
                        </div>
                    </div>

                    <!-- KPI Pills + Passbook View Tabs -->
                    <div class="pb-controls-strip">
                        <div class="pb-kpis">
                            <div class="pb-kpi billed">
                                <i class="fas fa-file-invoice"></i>
                                <div><small>Total Billed</small><strong>₹ <?php echo format_inr($total_billed); ?></strong></div>
                            </div>
                            <div class="pb-kpi paid">
                                <i class="fas fa-coins"></i>
                                <div><small>Total Paid / Waived</small><strong>₹ <?php echo format_inr($total_deposited); ?></strong></div>
                            </div>
                            <div class="pb-kpi due">
                                <i class="fas fa-exclamation-circle"></i>
                                <div><small><?php echo $net_due >= 0 ? 'Total Due' : 'Advance Credit'; ?></small><strong>₹ <?php echo format_inr(abs($net_due)); ?></strong></div>
                            </div>
                        </div>
                        <div class="pb-tabs no-print">
                            <button type="button" class="pb-tab active" onclick="switchPassbookTab('all', this)"><i class="fas fa-book-open"></i> Passbook</button>
                            <button type="button" class="pb-tab" onclick="switchPassbookTab('bill', this)"><i class="fas fa-file-invoice"></i> Bills Only</button>
                            <button type="button" class="pb-tab" onclick="switchPassbookTab('deposit', this)"><i class="fas fa-money-bill-wave"></i> Payments Only</button>
                        </div>
                    </div>

                    <!-- Running Balance Passbook Table -->
                    <div class="pb-table-wrap">
                        <table class="pb-table" id="passbookTable">
                            <thead>
                                <tr>
                                    <th style="width:58px;">S.No</th>
                                    <th style="width:130px;">Date &amp; Time</th>
                                    <th style="text-align:left;">Particulars &amp; Details</th>
                                    <th style="width:140px;">Bill (Debit)<br>(₹)</th>
                                    <th style="width:140px;">Paid (Credit)<br>(₹)</th>
                                    <th style="width:155px;">Balance<br>(₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($entries)): ?>
                                    <tr><td colspan="6" style="text-align:center; padding:42px; color:#64748b;">No bill or payment entries found for this period.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($entries as $idx => $row): ?>
                                        <tr class="pb-row" data-type="<?php echo $row['entry_type']; ?>">
                                            <td data-label="S.No" style="text-align:center; font-weight:700;"><?php echo $idx + 1; ?>.</td>
                                            <td data-label="Date &amp; Time" style="white-space:nowrap; text-align:center;">
                                                <div><?php echo format_en_date($row['sort_date']); ?></div>
                                                <?php if (!empty($row['time_label'])): ?>
                                                    <div style="font-size:0.72rem; color:#64748b; font-weight:600; margin-top:2px;"><?php echo htmlspecialchars($row['time_label']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="pb-cell-particulars" data-label="Particulars">
                                                <div class="entry-head">
                                                    <span style="font-weight:800; color:#0f2964;"><?php echo htmlspecialchars($row['title']); ?></span>
                                                    <span class="entry-ref"><?php echo htmlspecialchars($row['ref_code']); ?></span>
                                                    <span class="entry-badge" style="background:<?php echo $row['badge']['bg']; ?>; color:<?php echo $row['badge']['color']; ?>;"><?php echo htmlspecialchars($row['badge']['text']); ?></span>
                                                    <?php if (!empty($row['ref_url'])): ?>
                                                        <a href="<?php echo htmlspecialchars($row['ref_url']); ?>" target="_blank" class="ref-link no-print"><i class="fas fa-external-link-alt"></i> <?php echo htmlspecialchars($row['ref_label']); ?></a>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if (!empty($row['sub_note'])): ?>
                                                    <div class="entry-sub"><?php echo htmlspecialchars($row['sub_note']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Bill (Debit)" class="col-debit"><?php echo $row['debit'] > 0 ? format_inr($row['debit']) : '—'; ?></td>
                                            <td data-label="Paid (Credit)" class="col-credit"><?php echo $row['credit'] > 0 ? format_inr($row['credit']) : '—'; ?></td>
                                            <td data-label="Balance" class="col-bal">
                                                <?php if ($row['balance'] > 0): ?>
                                                    <span class="bal-due"><?php echo format_inr($row['balance']); ?> <small>(Due)</small></span>
                                                <?php elseif ($row['balance'] < 0): ?>
                                                    <span class="bal-adv"><?php echo format_inr(abs($row['balance'])); ?> <small>(Adv)</small></span>
                                                <?php else: ?>
                                                    <span class="bal-zero">0</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="3" class="tot-label">Total</td>
                                    <td class="tot-debit">₹ <?php echo format_inr($total_billed); ?></td>
                                    <td class="tot-credit">₹ <?php echo format_inr($total_deposited); ?></td>
                                    <td class="tot-bal">₹ <?php echo format_inr(abs($net_due)); ?><?php echo $net_due < 0 ? ' (Adv)' : ($net_due > 0 ? ' (Due)' : ''); ?></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <!-- Official Print & PDF Signature Footer -->
                    <div class="print-only-sign">
                        <div>Generated on <?php echo date('d M Y, h:i A'); ?> &bull; Official Computerized Fee Passbook</div>
                        <div style="text-align:center;">
                            <div style="border-top:1px solid #0f2964; padding-top:4px; min-width:170px; font-weight:800; color:#0f2964;">Authorized Signatory / Accounts</div>
                        </div>
                    </div>

                    <!-- Footer Filter & PDF / Print Buttons -->
                    <div class="pb-footer-bar no-print">
                        <form method="GET" action="fee_passbook" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                            <input type="hidden" name="student_id" value="<?php echo $student_id; ?>">
                            <label style="font-weight:800; color:#0f2964; margin:0;"><i class="far fa-calendar-alt"></i> Period:</label>
                            <select name="period" class="pb-select" onchange="this.form.submit()">
                                <option value="all" <?php echo $period === 'all' ? 'selected' : ''; ?>>All Entries (Session <?php echo htmlspecialchars($session_label); ?>)</option>
                                <?php foreach ($available_years as $yr => $_): ?>
                                    <option value="<?php echo $yr; ?>" <?php echo $period === (string)$yr ? 'selected' : ''; ?>>Year <?php echo $yr; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                        <div style="display:flex; gap:10px; flex-wrap:wrap;">
                            <button type="button" class="pb-btn-pdf" onclick="downloadPassbookPdf()"><i class="fas fa-download"></i> Download Passbook (PDF)</button>
                            <button type="button" class="pb-btn-print" onclick="window.print()"><i class="fas fa-print"></i> Print Passbook</button>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
        function switchPassbookTab(mode, btn) {
            document.querySelectorAll('.pb-tab').forEach(b => b.classList.remove('active'));
            if (btn) btn.classList.add('active');
            let sno = 1;
            document.querySelectorAll('#passbookTable tbody tr.pb-row').forEach(row => {
                const match = (mode === 'all') || (row.dataset.type === mode);
                row.style.display = match ? '' : 'none';
                if (match) {
                    const c = row.querySelector('td:first-child');
                    if (c) c.textContent = (sno++) + '.';
                }
            });
        }

        function downloadPassbookPdf() {
            const el = document.getElementById('passbookPrintable');
            if (!el) return;
            const hidden = el.querySelectorAll('.no-print');
            hidden.forEach(n => n.style.display = 'none');
            el.classList.add('pdf-exporting');
            const name = <?php echo json_encode('ABSS_Fee_Passbook_' . preg_replace('/[^A-Za-z0-9]+/', '_', (string)($student['name'] ?? 'Student'))); ?>;
            html2pdf().set({
                margin: [8, 8, 8, 8],
                filename: name + '.pdf',
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true, windowWidth: 1120, scrollX: 0, scrollY: 0 },
                jsPDF: { unit: 'mm', format: 'a4', orientation: 'landscape' }
            }).from(el).save().then(() => {
                el.classList.remove('pdf-exporting');
                hidden.forEach(n => n.style.display = '');
            });
        }
    </script>
</body>
</html>
