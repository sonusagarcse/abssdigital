<?php
// admin/student_dues.php - Student Dues & Arrears Statement (Printable & Exportable)

require_once __DIR__ . '/includes/auth.php';

// Trigger automated billing engine to ensure latest month bills are calculated
$skip_email = true;
require_once __DIR__ . '/includes/billing_engine.php';

// Current session and cutoff details
$current_month_name = date('F Y');

// Fetch all students who have unpaid generated bills
$dues_query = $conn->query("
    SELECT 
        s.id,
        s.reg_no,
        s.name,
        s.parent_name,
        s.guardian_relationship,
        s.phone,
        s.guardian_email,
        p.email AS parent_email,
        s.home_address,
        s.city,
        s.state,
        s.zip_code,
        s.guardian_address,
        s.class_admitted,
        s.scholar_mode,
        s.target_school,
        s.base_fee,
        s.security_amount,
        COALESCE(unpaid.latest_bill_id, 0) AS latest_bill_id,
        COALESCE(unpaid.total_due, 0) AS total_due,
        COALESCE(unpaid.unpaid_count, 0) AS unpaid_count,
        COALESCE(unpaid.due_months, '') AS due_months,
        COALESCE((
            SELECT COUNT(*) FROM fcm_tokens f 
            WHERE f.student_id = s.id OR (f.parent_id > 0 AND f.parent_id = s.parent_id)
        ), 0) AS fcm_device_count,
        COALESCE(latest_call.call_outcome, '') AS last_call_outcome,
        COALESCE(latest_call.remark, '') AS last_call_remark,
        latest_call.followup_date AS next_followup_date
    FROM students s
    LEFT JOIN parents p ON s.parent_id = p.id
    INNER JOIN (
        SELECT 
            student_id,
            MAX(id) AS latest_bill_id,
            SUM(amount) AS total_due,
            COUNT(id) AS unpaid_count,
            GROUP_CONCAT(DISTINCT month_for ORDER BY billing_date ASC SEPARATOR ', ') AS due_months
        FROM fees_generated
        WHERE status = 'unpaid'
        GROUP BY student_id
    ) unpaid ON s.id = unpaid.student_id
    LEFT JOIN (
        SELECT scl1.student_id, scl1.call_outcome, scl1.remark, scl1.followup_date
        FROM student_call_logs scl1
        INNER JOIN (
            SELECT student_id, MAX(id) as max_id
            FROM student_call_logs
            GROUP BY student_id
        ) scl2 ON scl1.id = scl2.max_id
    ) latest_call ON s.id = latest_call.student_id
    WHERE s.status = 'active' AND COALESCE(s.tenant_id, 1) = " . (function_exists('current_tenant_id') ? current_tenant_id() : 1) . "
    ORDER BY total_due DESC, s.name ASC
");

$dues_list = [];
$total_due_amount = 0.0;
$total_base_due = 0.0;
$total_fine_due = 0.0;
$total_defaulters = 0;
$total_unpaid_invoices = 0;

if ($dues_query) {
    $settings = function_exists('getAllSettings') ? getAllSettings() : [];
    while ($row = $dues_query->fetch_assoc()) {
        $sid = (int)$row['id'];
        $fine_info = function_exists('get_student_total_fine') ? get_student_total_fine($sid, $conn, $settings) : ['total_fine' => 0.00];
        $row['fine_amount'] = (float)$fine_info['total_fine'];
        $row['base_due'] = (float)$row['total_due'];
        $row['total_due'] = $row['base_due'] + $row['fine_amount'];
        $row['unpaid_count'] = (int)$row['unpaid_count'];
        
        // Build formatted complete address
        $addr_parts = [];
        if (!empty($row['home_address'])) $addr_parts[] = trim($row['home_address']);
        elseif (!empty($row['guardian_address'])) $addr_parts[] = trim($row['guardian_address']);
        
        if (!empty($row['city'])) $addr_parts[] = trim($row['city']);
        if (!empty($row['state'])) $addr_parts[] = trim($row['state']);
        if (!empty($row['zip_code'])) $addr_parts[] = trim($row['zip_code']);
        
        $row['full_address'] = !empty($addr_parts) ? implode(', ', $addr_parts) : 'Address not specified';
        
        $dues_list[] = $row;
        $total_base_due += $row['base_due'];
        $total_fine_due += $row['fine_amount'];
        $total_due_amount += $row['total_due'];
        $total_defaulters++;
        $total_unpaid_invoices += $row['unpaid_count'];
    }
}

$avg_due_per_student = $total_defaulters > 0 ? ($total_due_amount / $total_defaulters) : 0;

// Determine portal URL for parent WhatsApp links
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'abss.lkvmbihar.in';
$base_app_url = (strpos($host, 'localhost') !== false) ? "http://localhost/abss" : "$protocol://$host";
$parent_portal_url = "$base_app_url/parent/login.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dues & Arrears Statement | ABSS Admin Portal</title>
    <?php include 'includes/head_css.php'; ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        /* Scoped Canvas & Container Layout */
        .main-content {
            margin-left: var(--sidebar-width, 280px);
            flex: 1;
            min-height: 100vh;
            width: calc(100% - var(--sidebar-width, 280px));
            max-width: 100%;
            box-sizing: border-box;
            padding: 24px 24px 50px;
            overflow-x: hidden;
        }

        @media (max-width: 992px) {
            .main-content {
                margin-left: 0 !important;
                width: 100% !important;
                padding: 84px 16px 60px !important;
            }
        }

        /* Top Executive Header Card */
        .dues-header-card {
            background: #ffffff;
            border-radius: 20px;
            padding: 24px 28px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.04);
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 22px;
            flex-wrap: wrap;
        }

        .dues-header-meta h1 {
            font-size: 1.75rem;
            font-weight: 900;
            margin: 4px 0 6px;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 12px;
            letter-spacing: -0.02em;
        }

        .dues-header-meta p {
            margin: 0;
            color: #64748b;
            font-size: 0.92rem;
            font-weight: 600;
        }

        .dues-desk-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #f0fdf4;
            color: #166534;
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            padding: 4px 12px;
            border-radius: 50px;
            border: 1px solid #bbf7d0;
            margin-bottom: 4px;
        }

        .live-pulse-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #16a34a;
            box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.3);
            animation: pulseGreen 1.8s infinite;
        }

        @keyframes pulseGreen {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(22, 163, 74, 0.7); }
            70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(22, 163, 74, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(22, 163, 74, 0); }
        }

        .dues-header-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-hero-action {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 11px 18px;
            border-radius: 12px;
            font-size: 0.88rem;
            font-weight: 700;
            border: none;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            white-space: nowrap;
        }
        .btn-hero-action:hover {
            transform: translateY(-2px);
        }
        .btn-email { background: linear-gradient(135deg, #2563eb, #1d4ed8); color: #ffffff; box-shadow: 0 4px 14px rgba(37, 99, 235, 0.25); }
        .btn-invoices { background: #0f172a; color: #ffffff; box-shadow: 0 4px 14px rgba(15, 23, 42, 0.2); }
        .btn-print { background: #475569; color: #ffffff; }
        .btn-csv { background: #ffffff; color: #0284c7; border: 2px solid #38bdf8; }
        .btn-whatsapp { background: #25d366; color: #ffffff; box-shadow: 0 4px 14px rgba(37, 211, 102, 0.25); }

        /* KPI Cards Grid */
        .stats-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 24px;
        }
        @media (max-width: 1200px) {
            .stats-kpi-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        @media (max-width: 640px) {
            .stats-kpi-grid {
                grid-template-columns: 1fr;
            }
        }

        .stat-card {
            background: #ffffff;
            border-radius: 18px;
            padding: 22px 24px;
            display: flex;
            align-items: center;
            gap: 18px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.04);
            position: relative;
            overflow: hidden;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.08);
        }

        .stat-card.card-red { border-left: 5px solid #dc2626; }
        .stat-card.card-orange { border-left: 5px solid #ea580c; }
        .stat-card.card-purple { border-left: 5px solid #7c3aed; }
        .stat-card.card-blue { border-left: 5px solid #0284c7; }

        .stat-icon {
            width: 58px;
            height: 58px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.55rem;
            flex-shrink: 0;
        }
        .icon-red { background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; }
        .icon-orange { background: #ffedd5; color: #ea580c; border: 1px solid #fed7aa; }
        .icon-green { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .icon-purple { background: #f3e8ff; color: #7c3aed; border: 1px solid #e9d5ff; }
        .icon-blue, .icon-teal { background: #e0f2fe; color: #0284c7; border: 1px solid #bae6fd; }

        .stat-info { flex: 1; min-width: 0; }
        .stat-info h3 {
            margin: 0;
            font-size: 1.65rem;
            font-weight: 900;
            color: #0f172a;
            line-height: 1.2;
            letter-spacing: -0.02em;
        }
        .stat-info p {
            margin: 4px 0 2px;
            color: #64748b;
            font-size: 0.82rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .stat-info small {
            display: block;
            font-size: 0.76rem;
            font-weight: 700;
            margin-top: 3px;
        }

        /* Filter Console */
        .filter-glass-box {
            background: var(--glass-bg);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border-radius: var(--radius-lg);
            padding: 22px 26px;
            border: 1px solid var(--glass-border);
            box-shadow: var(--glass-shadow);
            margin-bottom: 25px;
        }

        .filter-grid-row {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 12px;
            align-items: center;
        }
        @media (max-width: 1100px) {
            .filter-grid-row {
                grid-template-columns: 1fr 1fr;
            }
        }
        @media (max-width: 640px) {
            .filter-grid-row {
                grid-template-columns: 1fr;
            }
        }

        .search-field-box {
            position: relative;
            width: 100%;
        }
        .search-field-box i {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.95rem;
        }
        .search-field-box input {
            width: 100%;
            padding: 12px 16px 12px 44px;
            border-radius: var(--radius-md);
            border: 2px solid #cbd5e1;
            background: #ffffff;
            font-size: 0.92rem;
            font-weight: 600;
            outline: none;
            transition: 0.25s;
            box-sizing: border-box;
        }
        .search-field-box input:focus {
            border-color: var(--portal-blue);
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
        }

        .select-filter-box {
            width: 100%;
            padding: 12px 14px;
            border-radius: var(--radius-md);
            border: 2px solid #cbd5e1;
            background: #ffffff;
            font-size: 0.9rem;
            font-weight: 700;
            color: #334155;
            outline: none;
            box-sizing: border-box;
        }

        /* Dues Table - Full-Width Responsive on Large Screens */
        .portal-card {
            width: 100%;
            box-sizing: border-box;
            padding: 20px 22px !important;
        }
        .dues-table {
            width: 100%;
            min-width: 0;
            border-collapse: separate;
            border-spacing: 0 8px;
        }
        .dues-table th {
            text-align: left;
            padding: 10px 10px;
            color: var(--portal-blue);
            font-weight: 800;
            font-size: 0.74rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            background: transparent;
            border: none;
            white-space: nowrap;
        }
        .dues-row td {
            padding: 12px 10px;
            background: #ffffff;
            border-top: 1px solid #f1f5f9;
            border-bottom: 1px solid #f1f5f9;
            font-weight: 600;
            font-size: 0.88rem;
            color: #334155;
            vertical-align: middle;
            transition: background 0.2s;
        }
        .dues-row:hover td {
            background: #f8fafc;
        }
        .dues-row td:first-child {
            border-left: 1px solid #f1f5f9;
            border-radius: 14px 0 0 14px;
            padding-left: 14px;
        }
        .dues-row td:last-child {
            border-right: 1px solid #f1f5f9;
            border-radius: 0 14px 14px 0;
            padding-right: 14px;
        }

        .due-amount-pill {
            font-size: 1.02rem;
            font-weight: 900;
            color: #dc2626;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }

        .due-month-tag {
            background: #fee2e2;
            color: #991b1b;
            padding: 2px 7px;
            border-radius: 6px;
            font-size: 0.7rem;
            font-weight: 800;
            display: inline-block;
            margin: 2px 3px 2px 0;
            border: 1px solid #fecaca;
        }

        .address-snippet {
            font-size: 0.78rem;
            color: #64748b;
            font-weight: 600;
            line-height: 1.3;
            max-width: 185px;
            word-break: break-word;
        }
        @media (max-width: 1360px) and (min-width: 993px) {
            .dues-table th { padding: 8px 7px; font-size: 0.7rem; }
            .dues-row td { padding: 10px 7px; font-size: 0.82rem; }
            .address-snippet { max-width: 145px; }
        }

        .scholar-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 6px;
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
        }
        .mode-hostler { background: #f3e8ff; color: #7c3aed; }
        .mode-day { background: #dcfce7; color: #166534; }

        .act-btn {
            border: none;
            cursor: pointer;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            font-size: 0.9rem;
        }
        .act-btn:hover {
            transform: translateY(-2px);
            filter: brightness(0.95);
        }

        .btn-call-desk-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #ecfdf5;
            color: #059669;
            border: 1px solid #a7f3d0;
            padding: 7px 12px;
            border-radius: 10px;
            font-size: 0.82rem;
            font-weight: 800;
            text-decoration: none;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            white-space: nowrap;
        }
        .btn-call-desk-pill:hover {
            background: #059669;
            color: #ffffff;
            border-color: #059669;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.28);
        }

        /* Mobile Scroll & Actions Optimization */
        .portal-table-container {
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: thin;
            scrollbar-color: #cbd5e1 #f8fafc;
        }
        .portal-table-container::-webkit-scrollbar {
            height: 8px;
        }
        .portal-table-container::-webkit-scrollbar-track {
            background: #f8fafc;
            border-radius: 4px;
        }
        .portal-table-container::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }

        .mobile-scroll-hint {
            display: none;
            align-items: center;
            gap: 8px;
            background: #f0fdfa;
            color: #0d9488;
            border: 1px dashed #99f6e4;
            border-radius: 10px;
            padding: 8px 14px;
            font-size: 0.78rem;
            font-weight: 800;
            margin-bottom: 14px;
        }

        @media (max-width: 992px) {
            .mobile-scroll-hint {
                display: flex;
            }
            .portal-card {
                padding: 16px !important;
                border-radius: 16px !important;
                overflow: hidden;
            }
            .dues-table {
                min-width: 820px !important;
            }
            .dues-actions .act-btn {
                display: none !important;
            }
            .dues-table th:last-child {
                min-width: 110px !important;
                text-align: center !important;
            }
            .dues-actions {
                justify-content: center !important;
            }
        }

        /* Email Due Bill Modal */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(15, 23, 42, 0.6);
            backdrop-filter: blur(6px);
            -webkit-backdrop-filter: blur(6px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 10000;
            padding: 20px;
            box-sizing: border-box;
        }
        .modal-card {
            background: #ffffff;
            border-radius: 24px;
            max-width: 540px;
            width: 100%;
            padding: 30px;
            box-shadow: 0 25px 60px rgba(0,0,0,0.25);
            border: 1px solid #e2e8f0;
            position: relative;
            animation: modalPop 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }
        @keyframes modalPop {
            0% { transform: scale(0.94); opacity: 0; }
            100% { transform: scale(1); opacity: 1; }
        }
        .modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #f1f5f9;
        }
        .modal-title {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 800;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .modal-close-btn {
            background: #f1f5f9;
            border: none;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            cursor: pointer;
            color: #64748b;
            font-size: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
        }
        .modal-close-btn:hover {
            background: #fee2e2;
            color: #dc2626;
        }
        .modal-info-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 16px;
            margin-bottom: 20px;
        }

        /* Print Header Box (Hidden on Web, Visible on Print) */
        .print-only-header {
            display: none;
        }

        /* Print Media Styles */
        @media print {
            body {
                background: #ffffff !important;
                color: #000000 !important;
                font-family: Arial, sans-serif !important;
            }
            .sidebar, 
            .mobile-header, 
            .mobile-bottom-nav, 
            #adminBottomNav, 
            .sidebar-overlay, 
            .close-sidebar-btn, 
            .hamburger-btn, 
            .page-header, 
            .filter-glass-box, 
            .btn-portal, 
            .dues-actions, 
            .stats-kpi-grid, 
            .no-print {
                display: none !important;
                visibility: hidden !important;
            }
            .main-content {
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
            }
            .portal-card {
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                background: transparent !important;
            }
            .print-only-header {
                display: block !important;
                text-align: center;
                border-bottom: 2px solid #000;
                padding-bottom: 15px;
                margin-bottom: 20px;
            }
            .print-only-header h1 {
                margin: 0;
                font-size: 1.5rem;
                font-weight: 900;
                color: #000;
                text-transform: uppercase;
            }
            .print-only-header p {
                margin: 3px 0;
                font-size: 0.85rem;
                color: #333;
            }
            .dues-table {
                min-width: 100% !important;
                border-collapse: collapse !important;
                font-size: 9pt !important;
            }
            .dues-table th {
                background: #f1f5f9 !important;
                color: #000 !important;
                border: 1px solid #94a3b8 !important;
                padding: 8px 6px !important;
                font-weight: bold !important;
            }
            .dues-row td {
                background: transparent !important;
                border: 1px solid #cbd5e1 !important;
                padding: 8px 6px !important;
                color: #000 !important;
                border-radius: 0 !important;
            }
            .due-amount-pill {
                color: #000 !important;
                font-weight: 900 !important;
            }
            .due-month-tag {
                background: transparent !important;
                color: #000 !important;
                border: none !important;
                padding: 0 !important;
            }
            .print-footer {
                display: block !important;
                margin-top: 40px;
                padding-top: 20px;
            }
        }

        @media (max-width: 900px) {
            .filter-grid-row {
                grid-template-columns: 1fr;
            }
        }
        /* Dashboard-Style Pastel Wave Overrides (Organized & Premium) */
        .dues-header-card {
            background: #ffffff !important;
            border: 1px solid #e5eaf5 !important;
            border-radius: 22px !important;
            box-shadow: 0 10px 28px rgba(15, 23, 66, 0.05) !important;
            padding: 20px 24px !important;
        }
        .dues-desk-pill {
            background: #f5f3ff !important;
            color: #6d28d9 !important;
            border: 1px solid #ddd6fe !important;
        }
        .stats-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }
        @media (max-width: 1120px) { .stats-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 540px) { .stats-kpi-grid { grid-template-columns: 1fr; } }
        .dues-kpi-card {
            position: relative;
            overflow: hidden;
            border-radius: 20px;
            padding: 18px 18px 20px;
            display: flex;
            align-items: center;
            gap: 14px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            box-shadow: 0 10px 26px rgba(15, 23, 66, 0.05);
            transition: transform 0.22s ease, box-shadow 0.22s ease;
            min-width: 0;
        }
        .dues-kpi-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 16px 32px rgba(15, 23, 66, 0.09);
        }
        .dues-kpi-wave {
            position: absolute; left: 0; bottom: 0; width: 100%; height: 42px; pointer-events: none;
        }
        .dues-kpi-circle {
            position: relative; z-index: 1;
            width: 50px; height: 50px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            color: #fff; font-size: 1.2rem; flex-shrink: 0;
        }
        .dues-kpi-body { position: relative; z-index: 1; min-width: 0; }
        .dues-kpi-label { font-size: 0.72rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.03em; color: #475569; margin-bottom: 3px; }
        .dues-kpi-val { margin: 0; font-size: 1.38rem; font-weight: 900; color: #131943; line-height: 1.15; }
        .dues-kpi-sub { display: block; margin-top: 4px; font-size: 0.74rem; font-weight: 700; color: #64748b; }

        .dkpi-rose { background: linear-gradient(145deg, #fff1f2 0%, #ffe4e6 100%); }
        .dkpi-rose .dues-kpi-circle { background: linear-gradient(135deg, #f43f5e, #be123c); box-shadow: 0 8px 18px rgba(225, 29, 72, 0.28); }
        .dkpi-orange { background: linear-gradient(145deg, #fff7ed 0%, #ffedd5 100%); }
        .dkpi-orange .dues-kpi-circle { background: linear-gradient(135deg, #fb923c, #ea580c); box-shadow: 0 8px 18px rgba(234, 88, 12, 0.28); }
        .dkpi-purple { background: linear-gradient(145deg, #faf5ff 0%, #ede9fe 100%); }
        .dkpi-purple .dues-kpi-circle { background: linear-gradient(135deg, #9333ea, #6d28d9); box-shadow: 0 8px 18px rgba(124, 58, 237, 0.28); }
        .dkpi-blue { background: linear-gradient(145deg, #eff6ff 0%, #dbeafe 100%); }
        .dkpi-blue .dues-kpi-circle { background: linear-gradient(135deg, #3b82f6, #1d4ed8); box-shadow: 0 8px 18px rgba(37, 99, 235, 0.28); }

        .filter-glass-box {
            background: #ffffff !important;
            border: 1px solid #e5eaf5 !important;
            border-radius: 18px !important;
            box-shadow: 0 8px 22px rgba(15, 23, 66, 0.04) !important;
            padding: 16px 18px !important;
        }
        .dues-table-card, .table-wrapper-card {
            border-radius: 20px !important;
            border: 1px solid #e5eaf5 !important;
            box-shadow: 0 10px 26px rgba(15, 23, 66, 0.04) !important;
        }
        @media (max-width: 640px) {
            .dues-header-card { padding: 16px !important; }
            .dues-header-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; width: 100%; }
            .dues-header-actions .btn-hero-action { justify-content: center; text-align: center; font-size: 0.78rem; padding: 9px 10px; }
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <!-- Print Header Layout (A4 Print / PDF View) -->
        <div class="print-only-header">
            <h1>AWASIYA BAL SHIKSHAN SANSTHAN (ABSS)</h1>
            <p><strong>Campus:</strong> Imamganj, Gaya (Bihar) - 824206 | <strong>Contact:</strong> +91 9523012888 | <strong>Email:</strong> info@abss.in</p>
            <p style="font-size: 0.95rem; font-weight: 800; margin-top: 6px; text-transform: uppercase;">
                OFFICIAL OUTSTANDING DUES & ARREARS STATEMENT (TILL <?php echo strtoupper($current_month_name); ?>)
            </p>
            <p style="font-size: 0.78rem; color: #555;">Generated on: <?php echo date('d M Y, h:i A'); ?> | Session: 2026-27</p>
        </div>

        <!-- Top Web Navigation Header Card -->
        <div class="dues-header-card no-print">
            <div class="dues-header-meta">
                <div class="dues-desk-pill">
                    <span class="live-pulse-dot"></span>
                    <?php echo defined('IS_COUNSELOR_VIEW') ? 'COUNSELOR CALLING & DUES DESK' : 'ADMINISTRATIVE DUES & RECOVERY PORTAL'; ?>
                </div>
                <h1>
                    <i class="fas fa-file-invoice-dollar" style="color: #dc2626;"></i> Student Dues &amp; Arrears Statement
                </h1>
                <p>Official registry of outstanding fee balances, invoice arrears, and tele-calling follow-up records till <b><?php echo $current_month_name; ?></b>.</p>
            </div>

            <div class="dues-header-actions">
                <button type="button" class="btn-hero-action btn-email" onclick="bulkSendDueEmails()">
                    <i class="fas fa-paper-plane"></i> Email All Dues &amp; PDFs
                </button>
                <?php $all_bill_ids = array_filter(array_column($dues_list, 'latest_bill_id')); ?>
                <?php if (!empty($all_bill_ids)): ?>
                    <a href="bulk_print.php?ids=<?php echo implode(',', $all_bill_ids); ?>" target="_blank" class="btn-hero-action btn-invoices">
                        <i class="fas fa-file-pdf"></i> Download All Invoices
                    </a>
                <?php endif; ?>
                <button type="button" class="btn-hero-action btn-print" onclick="window.print()">
                    <i class="fas fa-print"></i> Print Statement
                </button>
                <button type="button" class="btn-hero-action btn-csv" onclick="exportDuesToCSV()">
                    <i class="fas fa-file-csv"></i> Export CSV
                </button>
                <a href="whatsapp.php" class="btn-hero-action btn-whatsapp">
                    <i class="fab fa-whatsapp"></i> WhatsApp Hub
                </a>
            </div>
        </div>

        <!-- Dashboard-Style Pastel Wave KPI Metrics Summary Cards -->
        <div class="stats-kpi-grid no-print">
            <div class="dues-kpi-card dkpi-rose">
                <svg class="dues-kpi-wave" viewBox="0 0 300 40" preserveAspectRatio="none"><path d="M0,25 C80,5 180,42 300,14 L300,40 L0,40 Z" fill="rgba(225,29,72,0.14)"/></svg>
                <div class="dues-kpi-circle"><i class="fas fa-exclamation-triangle"></i></div>
                <div class="dues-kpi-body">
                    <div class="dues-kpi-label">Total Outstanding Dues</div>
                    <h3 class="dues-kpi-val" style="color: #be123c;">₹ <?php echo number_format($total_due_amount, 2); ?></h3>
                    <span class="dues-kpi-sub" style="color: #be123c;">
                        <?php echo number_format($total_unpaid_invoices); ?> Unpaid Invoices
                        <?php if ($total_fine_due > 0): ?>
                            • <span style="color:#64748b;">Base: ₹<?php echo number_format($total_base_due, 0); ?> + Fine: ₹<?php echo number_format($total_fine_due, 0); ?></span>
                        <?php endif; ?>
                    </span>
                </div>
            </div>

            <div class="dues-kpi-card dkpi-orange">
                <svg class="dues-kpi-wave" viewBox="0 0 300 40" preserveAspectRatio="none"><path d="M0,28 C90,8 190,40 300,16 L300,40 L0,40 Z" fill="rgba(234,88,12,0.14)"/></svg>
                <div class="dues-kpi-circle"><i class="fas fa-user-times"></i></div>
                <div class="dues-kpi-body">
                    <div class="dues-kpi-label">Students With Dues</div>
                    <h3 class="dues-kpi-val"><?php echo number_format($total_defaulters); ?></h3>
                    <span class="dues-kpi-sub" style="color: #c2410c;">Active Enrolled Defaulters</span>
                </div>
            </div>

            <div class="dues-kpi-card dkpi-purple">
                <svg class="dues-kpi-wave" viewBox="0 0 300 40" preserveAspectRatio="none"><path d="M0,24 C85,4 185,38 300,18 L300,40 L0,40 Z" fill="rgba(124,58,237,0.14)"/></svg>
                <div class="dues-kpi-circle"><i class="fas fa-calculator"></i></div>
                <div class="dues-kpi-body">
                    <div class="dues-kpi-label">Average Due / Student</div>
                    <h3 class="dues-kpi-val">₹ <?php echo number_format($avg_due_per_student, 2); ?></h3>
                    <span class="dues-kpi-sub" style="color: #6d28d9;">Per Defaulter Average</span>
                </div>
            </div>

            <div class="dues-kpi-card dkpi-blue">
                <svg class="dues-kpi-wave" viewBox="0 0 300 40" preserveAspectRatio="none"><path d="M0,26 C85,10 185,40 300,12 L300,40 L0,40 Z" fill="rgba(37,99,235,0.14)"/></svg>
                <div class="dues-kpi-circle"><i class="fas fa-calendar-alt"></i></div>
                <div class="dues-kpi-body">
                    <div class="dues-kpi-label">Statement Cutoff</div>
                    <h3 class="dues-kpi-val" style="font-size: 1.24rem;"><?php echo $current_month_name; ?></h3>
                    <span class="dues-kpi-sub" style="color: #1d4ed8;">All Dues Computed</span>
                </div>
            </div>
        </div>

        <!-- Filter & Search Box -->
        <div class="filter-glass-box no-print">
            <div class="filter-grid-row">
                <div class="search-field-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="duesSearchInput" placeholder="Search by student name, father name, phone, address, or reg no..." onkeyup="filterDuesTable()">
                </div>

                <div>
                    <select id="classFilterSelect" class="select-filter-box" onchange="filterDuesTable()">
                        <option value="">-- All Classes --</option>
                        <option value="class 5">Class 5 (Preparation)</option>
                        <option value="class 6">Class 6</option>
                        <option value="class 7">Class 7</option>
                        <option value="senior">Senior Section</option>
                    </select>
                </div>

                <div>
                    <select id="modeFilterSelect" class="select-filter-box" onchange="filterDuesTable()">
                        <option value="">-- All Scholar Modes --</option>
                        <option value="hostler">Hostler (Boarding)</option>
                        <option value="day scholar">Day Scholar</option>
                    </select>
                </div>

                <div>
                    <button type="button" class="btn-portal" onclick="resetDuesFilters()" style="background: #f1f5f9; color: #475569; border: 2px solid #cbd5e1; box-shadow: none; padding: 12px 18px;">
                        <i class="fas fa-undo"></i> Reset
                    </button>
                </div>
            </div>

            <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 14px; padding-top: 12px; border-top: 1px solid #f1f5f9; font-size: 0.85rem; color: #64748b; font-weight: 700;">
                <div>
                    Showing <span id="duesVisibleCount" style="color: var(--portal-blue); font-weight: 800;"><?php echo $total_defaulters; ?></span> of <?php echo $total_defaulters; ?> students with pending fee dues
                </div>
                <div>
                    <span style="color: #dc2626;"><i class="fas fa-shield-alt"></i> Official School Arrears Registry</span>
                </div>
            </div>
        </div>

        <!-- Dues Statement Table Card -->
        <div class="portal-card" style="padding: 20px;">
            <!-- Mobile Horizontal Scroll Indicator -->
            <div class="mobile-scroll-hint no-print">
                <i class="fas fa-arrows-left-right"></i>
                <span>Swipe or scroll horizontally to view full student statement &amp; call desk</span>
            </div>

            <div class="portal-table-container">
                <table class="dues-table" id="duesTable">
                    <thead>
                        <tr>
                            <th style="width: 45px;">#</th>
                            <th>Student & Reg No</th>
                            <th>Father / Parent</th>
                            <th>Complete Address</th>
                            <th>Mobile Number</th>
                            <th>Class / Mode</th>
                            <th>Total Due Till Date</th>
                            <th>Due Months Breakdown</th>
                            <th class="no-print" style="text-align: <?php echo defined('IS_COUNSELOR_VIEW') ? 'center' : 'right'; ?>; min-width: <?php echo defined('IS_COUNSELOR_VIEW') ? '120px' : '180px'; ?>;">
                                <?php echo defined('IS_COUNSELOR_VIEW') ? 'Call Action' : 'Actions'; ?>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($dues_list)): ?>
                            <tr>
                                <td colspan="9" style="text-align: center; padding: 50px; color: #166534; background: #f0fdf4;">
                                    <i class="fas fa-check-circle" style="font-size: 3rem; margin-bottom: 12px; display: block;"></i>
                                    <b style="font-size: 1.15rem;">No Pending Student Dues! All accounts are fully cleared till <?php echo $current_month_name; ?>.</b>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php 
                            $s_idx = 1;
                            foreach ($dues_list as $row): 
                                $phone_digits = preg_replace('/[^0-9]/', '', $row['phone'] ?? '');
                                $scholar_slug = strtolower($row['scholar_mode'] ?? 'day');
                                $badge_class = (strpos($scholar_slug, 'hostler') !== false) ? 'mode-hostler' : 'mode-day';
                                
                                $s_name = (string)($row['name'] ?? 'Student');
                                $p_name = (string)($row['parent_name'] ?? 'Parent / Guardian');
                                $r_reg = (string)($row['reg_no'] ?? '');
                                $d_months = (string)($row['due_months'] ?? 'Current Session');
                                
                                // Clean WhatsApp message
                                $wa_text = "*AWASIYA BAL SHIKSHAN SANSTHAN (ABSS)*\n"
                                         . "📍 Imamganj, Gaya (Bihar)\n"
                                         . "------------------------------------------\n"
                                         . "📢 *OUTSTANDING FEE DUE INTIMATION*\n\n"
                                         . "Respected *" . addslashes($p_name) . "* (Parent of *" . addslashes($s_name) . "*),\n\n"
                                         . "This is an intimation that an outstanding academic fee of *₹" . number_format($row['total_due'], 2) . "* is pending for student *" . addslashes($s_name) . "*" . (!empty($r_reg) ? " (Reg No: *" . addslashes($r_reg) . "*)" : "") . ".\n\n"
                                         . "💵 *Total Pending Amount:* ₹" . number_format($row['total_due'], 2) . "\n"
                                         . "📅 *Due For Months:* " . addslashes($d_months) . "\n"
                                         . "🏫 *Institution:* ABSS Imamganj\n\n"
                                         . "Kindly clear the outstanding amount at the earliest.\n\n"
                                         . "⚠️ *Late Fine Notice (विलंब शुल्क):* Please note that a late fee of *₹" . number_format((float)($settings['fine_rate_per_day'] ?? 5), 2) . " per day* is applicable on unpaid dues after the " . (int)($settings['fine_grace_days'] ?? 5) . "th of each month.\n\n"
                                         . "🔗 *Parent Portal Link:* " . $parent_portal_url . "\n"
                                         . "📞 *Accounts Desk:* +91 9523012888\n\n"
                                         . "_ABSS Administration_";
                                $encoded_wa = rawurlencode($wa_text);
                            ?>
                                <tr class="dues-row"
                                    data-name="<?php echo strtolower(htmlspecialchars((string)($row['name'] ?? ''))); ?>"
                                    data-parent="<?php echo strtolower(htmlspecialchars((string)($row['parent_name'] ?? ''))); ?>"
                                    data-phone="<?php echo strtolower(htmlspecialchars((string)($row['phone'] ?? ''))); ?>"
                                    data-address="<?php echo strtolower(htmlspecialchars((string)($row['full_address'] ?? ''))); ?>"
                                    data-reg="<?php echo strtolower(htmlspecialchars((string)($row['reg_no'] ?? ''))); ?>"
                                    data-class="<?php echo strtolower(htmlspecialchars((string)($row['class_admitted'] ?? ''))); ?>"
                                    data-mode="<?php echo strtolower(htmlspecialchars((string)($row['scholar_mode'] ?? ''))); ?>"
                                    data-due="<?php echo (float)($row['total_due'] ?? 0); ?>">

                                    <td style="font-weight: 800; color: #94a3b8;"><?php echo $s_idx++; ?></td>

                                    <td>
                                        <div style="font-weight: 800; color: var(--portal-dark); font-size: 0.98rem; display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                            <span><?php echo htmlspecialchars($row['name']); ?></span>
                                            <?php if (!empty($row['fcm_device_count']) && (int)$row['fcm_device_count'] > 0): ?>
                                                <span class="badge" title="Parent Mobile App Active (<?php echo (int)$row['fcm_device_count']; ?> Device<?php echo (int)$row['fcm_device_count'] > 1 ? 's' : ''; ?> Linked)" style="background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; font-size: 0.72rem; padding: 2px 7px; border-radius: 6px; display: inline-flex; align-items: center; gap: 4px; font-weight: 700;">
                                                    <i class="fab fa-android"></i> App
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($row['reg_no'])): ?>
                                            <small style="color: var(--portal-blue); font-weight: 800; font-family: monospace;"><?php echo htmlspecialchars($row['reg_no']); ?></small>
                                        <?php endif; ?>
                                        <?php if (!empty($row['next_followup_date'])): ?>
                                            <div style="margin-top: 3px;">
                                                <?php if ($row['next_followup_date'] == date('Y-m-d')): ?>
                                                    <span style="background: #fef3c7; color: #b45309; border: 1px solid #fde68a; font-size: 0.70rem; font-weight: 800; padding: 2px 7px; border-radius: 6px; display: inline-flex; align-items: center; gap: 4px;" title="Follow-up Call Scheduled for Today!">
                                                        <i class="fas fa-bell"></i> Call Today
                                                    </span>
                                                <?php else: ?>
                                                    <span style="background: #f1f5f9; color: #475569; font-size: 0.70rem; font-weight: 800; padding: 2px 7px; border-radius: 6px; display: inline-flex; align-items: center; gap: 4px;" title="Scheduled Follow-up Date">
                                                        <i class="fas fa-calendar-check" style="color: #059669;"></i> <?php echo date('d M', strtotime($row['next_followup_date'])); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php elseif (!empty($row['last_call_outcome'])): ?>
                                            <div style="margin-top: 3px;">
                                                <span style="background: #e0f2fe; color: #0369a1; font-size: 0.68rem; font-weight: 800; padding: 2px 6px; border-radius: 4px;" title="Last Call Outcome">
                                                    <i class="fas fa-headset"></i> <?php echo htmlspecialchars($row['last_call_outcome']); ?>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <div style="font-weight: 800; color: #1e293b;"><?php echo htmlspecialchars($row['parent_name']); ?></div>
                                        <small style="color: #64748b; font-weight: 600;"><?php echo htmlspecialchars($row['guardian_relationship'] ?: 'Parent'); ?></small>
                                    </td>

                                    <td>
                                        <div class="address-snippet">
                                            <i class="fas fa-map-marker-alt" style="color: #dc2626; margin-right: 4px;"></i>
                                            <?php echo htmlspecialchars($row['full_address']); ?>
                                        </div>
                                    </td>

                                    <td>
                                        <div style="font-family: monospace; font-weight: 800; color: var(--portal-dark); font-size: 0.92rem;">
                                            <?php if (!empty($phone_digits)): ?>
                                                <a href="call_student.php?id=<?php echo $row['id']; ?>" target="_blank" style="color: inherit; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;" title="Open Call Desk & Details for <?php echo htmlspecialchars(addslashes($s_name)); ?>">
                                                    <i class="fas fa-phone-alt" style="color: #059669; font-size: 0.82rem;"></i>
                                                    <?php echo htmlspecialchars($row['phone']); ?>
                                                </a>
                                            <?php else: ?>
                                                <?php echo htmlspecialchars($row['phone']); ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>

                                    <td>
                                        <div style="font-weight: 700; color: var(--portal-dark); font-size: 0.88rem;"><?php echo htmlspecialchars($row['class_admitted']); ?></div>
                                        <span class="scholar-badge <?php echo $badge_class; ?>">
                                            <?php echo htmlspecialchars($row['scholar_mode']); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="due-amount-pill">
                                            ₹ <?php echo number_format($row['total_due'], 2); ?>
                                        </div>
                                        <?php if ($row['fine_amount'] > 0): ?>
                                            <div style="font-size: 0.72rem; color: #ea580c; font-weight: 700; margin-top: 2px;">
                                                (Base: ₹<?php echo number_format($row['base_due'], 2); ?> + Fine: ₹<?php echo number_format($row['fine_amount'], 2); ?>)
                                            </div>
                                        <?php endif; ?>
                                        <small style="color: #64748b; font-size: 0.72rem; display: block; font-weight: 600; margin-top: 2px;">
                                            <?php echo $row['unpaid_count']; ?> Bill(s)
                                        </small>
                                    </td>

                                    <td>
                                        <div style="max-width: 240px;">
                                            <?php 
                                             $months_arr = explode(', ', $row['due_months']);
                                            foreach ($months_arr as $m) {
                                                if (!empty($m)) {
                                                    echo '<span class="due-month-tag">' . htmlspecialchars($m) . '</span>';
                                                }
                                            }
                                            ?>
                                        </div>
                                    </td>

                                    <td class="no-print" style="text-align: <?php echo defined('IS_COUNSELOR_VIEW') ? 'center' : 'right'; ?>;">
                                        <div class="dues-actions" style="display: inline-flex; align-items: center; gap: 6px; <?php echo defined('IS_COUNSELOR_VIEW') ? 'justify-content: center;' : ''; ?>">
                                            <!-- Dedicated Calling Desk & Follow-up Panel Link (Always visible for callers & mobile) -->
                                            <a href="call_student.php?id=<?php echo $row['id']; ?>" 
                                               target="_blank" 
                                               class="btn-call-desk-pill" 
                                               title="Open Call Desk & Follow-up Panel for <?php echo htmlspecialchars(addslashes($s_name)); ?>">
                                                <i class="fas fa-headset"></i>
                                                <span>Call Desk</span>
                                            </a>

                                            <?php if (!defined('IS_COUNSELOR_VIEW')): ?>
                                                <!-- Direct Email Bill & PDF (Admin Only / Hidden on Mobile) -->
                                                <?php 
                                                $eff_email = $row['guardian_email'] ?: ($row['parent_email'] ?? ''); 
                                                $latest_bid = (int)($row['latest_bill_id'] ?? 0);
                                                ?>
                                                <button type="button" 
                                                        class="act-btn" 
                                                        onclick="openEmailDuesModal(<?php echo $row['id']; ?>, '<?php echo addslashes($s_name); ?>', '<?php echo addslashes($p_name); ?>', '<?php echo addslashes($eff_email); ?>', <?php echo (float)$row['total_due']; ?>, '<?php echo addslashes($d_months); ?>', <?php echo (int)$row['unpaid_count']; ?>, <?php echo $latest_bid; ?>)" 
                                                        style="background: #eff6ff; color: #1d4ed8; width: 34px; height: 34px; border-radius: 8px;" 
                                                        title="Email Official Fee Invoice &amp; Statement PDF">
                                                    <i class="fas fa-envelope-open-text"></i>
                                                </button>

                                                <!-- Direct Download PDF Statement (Exact layout from view_bill.php) -->
                                                <?php if ($latest_bid > 0): ?>
                                                    <button type="button"
                                                            onclick="downloadViewBillPdf(<?php echo $latest_bid; ?>, '<?php echo htmlspecialchars(addslashes($s_name)); ?>', this)"
                                                            class="act-btn"
                                                            style="background: #fee2e2; color: #b91c1c; width: 34px; height: 34px; border-radius: 8px; border: none; cursor: pointer;"
                                                            title="Download Official Fee Invoice PDF (view_bill layout)">
                                                        <i class="fas fa-file-pdf"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <a href="ajax_send_due_email.php?action=download_due_pdf&student_id=<?php echo $row['id']; ?>" 
                                                       target="_blank" 
                                                       class="act-btn" 
                                                       style="background: #fee2e2; color: #b91c1c; width: 34px; height: 34px; border-radius: 8px;" 
                                                       title="Download Dues Statement PDF">
                                                        <i class="fas fa-file-pdf"></i>
                                                    </a>
                                                <?php endif; ?>

                                                <!-- Direct Realtime Dues SMS -->
                                                <?php if (!empty($phone_digits)): ?>
                                                    <button type="button" 
                                                            class="act-btn" 
                                                            onclick="openSmsDuesModal(<?php echo (int)$row['id']; ?>, '<?php echo htmlspecialchars(addslashes($s_name)); ?>', '<?php echo htmlspecialchars(addslashes($p_name)); ?>', '<?php echo htmlspecialchars(addslashes($phone_digits)); ?>', <?php echo (float)$row['total_due']; ?>, <?php echo (float)$row['base_due']; ?>, <?php echo (float)$row['fine_amount']; ?>, '<?php echo htmlspecialchars(addslashes($d_months)); ?>', '<?php echo htmlspecialchars(addslashes($r_reg)); ?>', '<?php echo htmlspecialchars(addslashes($row['class_admitted'] ?? '')); ?>', <?php echo (int)($row['fcm_device_count'] ?? 0); ?>)" 
                                                            style="background: #e0f2fe; color: #0284c7; width: 34px; height: 34px; border-radius: 8px; border: none; cursor: pointer;" 
                                                            title="Send Realtime Dues SMS">
                                                        <i class="fas fa-sms"></i>
                                                    </button>
                                                <?php endif; ?>

                                                <!-- Direct WhatsApp Due Alert -->
                                                <?php if (!empty($phone_digits)): ?>
                                                    <a href="https://api.whatsapp.com/send?phone=<?php echo (strlen($phone_digits) == 10 ? '91' . $phone_digits : $phone_digits); ?>&text=<?php echo $encoded_wa; ?>" 
                                                       target="_blank" 
                                                       class="act-btn" 
                                                       style="background: #dcfce7; color: #15803d; width: 34px; height: 34px; border-radius: 8px;" 
                                                       title="Send Due Fee WhatsApp Alert">
                                                        <i class="fab fa-whatsapp"></i>
                                                    </a>
                                                <?php endif; ?>

                                                <!-- Direct App Push Due Alert (ONLY IF FCM TOKEN LINKED) -->
                                                <?php if (!empty($row['fcm_device_count']) && (int)$row['fcm_device_count'] > 0): ?>
                                                    <button type="button" 
                                                            class="act-btn" 
                                                            onclick="directSendDuePush(<?php echo (int)$row['id']; ?>, '<?php echo htmlspecialchars(addslashes($s_name)); ?>', <?php echo (float)$row['total_due']; ?>, '<?php echo htmlspecialchars(addslashes($d_months)); ?>')" 
                                                            style="background: #faf5ff; color: #7c3aed; width: 34px; height: 34px; border-radius: 8px; border: 1px solid #e9d5ff; cursor: pointer;" 
                                                            title="Push Alert: <?php echo (int)$row['fcm_device_count']; ?> Parent App Device(s) Linked">
                                                        <i class="fas fa-bell"></i>
                                                    </button>
                                                <?php endif; ?>

                                                <!-- View Official Fee Invoice -->
                                                <a href="<?php echo ($latest_bid > 0 ? 'view_bill.php?id=' . $latest_bid : 'fees.php'); ?>" 
                                                   target="_blank"
                                                   class="act-btn" 
                                                   style="background: #f1f5f9; color: var(--portal-dark); width: 34px; height: 34px; border-radius: 8px;" 
                                                   title="View Official Fee Invoice (view_bill.php)">
                                                    <i class="fas fa-file-invoice"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Print Statement Signatures Footer (Only for PDF / Print Output) -->
            <div class="print-footer" style="display: none; justify-content: space-between; align-items: flex-end; margin-top: 50px; padding: 20px 10px; border-top: 1px dashed #000;">
                <div style="text-align: center; width: 220px;">
                    <div style="border-top: 1px solid #000; padding-top: 5px; font-weight: bold; font-size: 9pt;">Prepared By (Accounts Desk)</div>
                </div>
                <div style="text-align: center; width: 220px;">
                    <div style="border-top: 1px solid #000; padding-top: 5px; font-weight: bold; font-size: 9pt;">Verified By (Finance In-Charge)</div>
                </div>
                <div style="text-align: center; width: 220px;">
                    <div style="border-top: 1px solid #000; padding-top: 5px; font-weight: bold; font-size: 9pt;">Principal / Director Seal & Sign</div>
                </div>
            </div>
        </div>
    </main>

    <!-- Client-Side Filter & Export Scripts -->
    <script>
        function filterDuesTable() {
            const query = (document.getElementById('duesSearchInput').value || '').toLowerCase().trim();
            const classFilter = (document.getElementById('classFilterSelect').value || '').toLowerCase().trim();
            const modeFilter = (document.getElementById('modeFilterSelect').value || '').toLowerCase().trim();

            const rows = document.querySelectorAll('#duesTable tbody tr.dues-row');
            let visibleCount = 0;

            rows.forEach(row => {
                const name = row.getAttribute('data-name') || '';
                const parent = row.getAttribute('data-parent') || '';
                const phone = row.getAttribute('data-phone') || '';
                const address = row.getAttribute('data-address') || '';
                const reg = row.getAttribute('data-reg') || '';
                const sClass = row.getAttribute('data-class') || '';
                const sMode = row.getAttribute('data-mode') || '';

                const matchesQuery = query === '' || 
                    name.includes(query) || 
                    parent.includes(query) || 
                    phone.includes(query) || 
                    address.includes(query) || 
                    reg.includes(query);

                const matchesClass = classFilter === '' || sClass.includes(classFilter);
                const matchesMode = modeFilter === '' || sMode.includes(modeFilter);

                if (matchesQuery && matchesClass && matchesMode) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            document.getElementById('duesVisibleCount').textContent = visibleCount;
        }

        function resetDuesFilters() {
            document.getElementById('duesSearchInput').value = '';
            document.getElementById('classFilterSelect').value = '';
            document.getElementById('modeFilterSelect').value = '';
            filterDuesTable();
        }

        function exportDuesToCSV() {
            const rows = document.querySelectorAll('#duesTable tbody tr.dues-row');
            if (!rows.length) {
                alert('No student dues records to export.');
                return;
            }

            let csvContent = "data:text/csv;charset=utf-8,";
            csvContent += "S.No,Student Name,Registration No,Father/Parent Name,Complete Address,Mobile Number,Class,Scholar Mode,Total Due Amount,Due Months\n";

            let idx = 1;
            rows.forEach(row => {
                if (row.style.display !== 'none') {
                    const name = '"' + (row.getAttribute('data-name') || '').replace(/"/g, '""') + '"';
                    const reg = '"' + (row.getAttribute('data-reg') || '').replace(/"/g, '""') + '"';
                    const parent = '"' + (row.getAttribute('data-parent') || '').replace(/"/g, '""') + '"';
                    const address = '"' + (row.getAttribute('data-address') || '').replace(/"/g, '""') + '"';
                    const phone = '"' + (row.getAttribute('data-phone') || '').replace(/"/g, '""') + '"';
                    const sClass = '"' + (row.getAttribute('data-class') || '').replace(/"/g, '""') + '"';
                    const sMode = '"' + (row.getAttribute('data-mode') || '').replace(/"/g, '""') + '"';
                    const due = (row.getAttribute('data-due') || '0');
                    
                    csvContent += `${idx++},${name},${reg},${parent},${address},${phone},${sClass},${sMode},${due}\n`;
                }
            });

            const encodedUri = encodeURI(csvContent);
            const link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", `ABSS_Student_Dues_Statement_${new Date().toISOString().slice(0,10)}.csv`);
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }

        // Email Due Statement Modal Logic
        function openEmailDuesModal(studentId, studentName, parentName, email, totalDue, dueMonths, unpaidCount, billId) {
            document.getElementById('modalStudentId').value = studentId;
            document.getElementById('modalBillId').value = billId || 0;
            document.getElementById('modalStudentName').textContent = studentName;
            document.getElementById('modalParentName').textContent = parentName;
            document.getElementById('modalTotalDue').textContent = '₹ ' + Number(totalDue).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            document.getElementById('modalDueMonths').textContent = dueMonths || 'Current Session';
            document.getElementById('modalUnpaidCount').textContent = (unpaidCount || 1) + ' Bill(s)';
            
            const emailInput = document.getElementById('modalRecipientEmail');
            emailInput.value = email || '';
            
            const errBox = document.getElementById('modalErrorBox');
            if (errBox) errBox.style.display = 'none';

            const btn = document.getElementById('btnSubmitEmailDue');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-paper-plane"></i> Send Email with Bill PDF';

            document.getElementById('emailDueModal').style.display = 'flex';
            if (!email) {
                emailInput.focus();
            }
        }

        function closeEmailDuesModal() {
            document.getElementById('emailDueModal').style.display = 'none';
        }

        // Close on backdrop click
        document.addEventListener('click', function(e) {
            const modal = document.getElementById('emailDueModal');
            if (e.target === modal) {
                closeEmailDuesModal();
            }
        });

        // Submit Single Email Dispatch via AJAX with exact view_bill.php Receipt PDF
        function submitEmailDueForm(e) {
            if (e) e.preventDefault();

            const studentId = document.getElementById('modalStudentId').value;
            const billId = document.getElementById('modalBillId').value;
            const email = (document.getElementById('modalRecipientEmail').value || '').trim();
            const btn = document.getElementById('btnSubmitEmailDue');
            const errBox = document.getElementById('modalErrorBox');

            if (!email || !email.includes('@')) {
                errBox.style.display = 'block';
                errBox.textContent = 'Please provide a valid recipient email address.';
                return false;
            }

            errBox.style.display = 'none';
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Rendering Receipt PDF &amp; Sending...';

            const formData = new FormData();
            formData.append('action', 'send_student_due_email');
            formData.append('student_id', studentId);
            if (billId && parseInt(billId) > 0) {
                formData.append('bill_id', billId);
            }
            formData.append('email', email);

            const dispatchEmail = (fd) => {
                fetch('ajax_send_due_email.php', {
                    method: 'POST',
                    body: fd
                })
                .then(res => res.json())
                .then(data => {
                    if (data && data.success) {
                        btn.innerHTML = '<i class="fas fa-check"></i> Dispatched!';
                        setTimeout(() => {
                            closeEmailDuesModal();
                            alert('✅ ' + data.message);
                        }, 500);
                    } else {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-paper-plane"></i> Try Again';
                        errBox.style.display = 'block';
                        errBox.textContent = (data && data.error) ? data.error : 'Failed to dispatch email.';
                    }
                })
                .catch(err => {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-paper-plane"></i> Try Again';
                    errBox.style.display = 'block';
                    errBox.textContent = 'Network or server error: ' + err.message;
                });
            };

            // Render view_bill.php inside a hidden iframe so all styles/fonts/watermark match view_bill?id=42 1:1
            if (billId && parseInt(billId) > 0 && typeof html2pdf !== 'undefined') {
                renderViewBillPdfViaIframe(billId, 'datauristring', `Invoice_ABSS_${billId}.pdf`)
                    .then(pdfDataUri => {
                        formData.append('pdf_base64', pdfDataUri);
                        dispatchEmail(formData);
                    })
                    .catch(err => {
                        console.warn("Iframe PDF rendering fallback:", err);
                        dispatchEmail(formData);
                    });
            } else {
                dispatchEmail(formData);
            }

            return false;
        }

        function renderViewBillPdfViaIframe(billId, outputMode, filename) {
            return new Promise((resolve, reject) => {
                const iframe = document.createElement('iframe');
                iframe.style.cssText = 'position:fixed;left:0;top:0;width:880px;height:1200px;border:none;opacity:0.01;pointer-events:none;z-index:-1;background:#fff;';
                iframe.src = `view_bill.php?id=${encodeURIComponent(billId)}&embed=1`;

                const cleanup = () => {
                    if (iframe.parentNode) iframe.parentNode.removeChild(iframe);
                };

                iframe.onerror = () => {
                    cleanup();
                    reject(new Error('Failed to load view_bill.php'));
                };

                iframe.onload = () => {
                    const iWin = iframe.contentWindow;
                    const iDoc = iframe.contentDocument || iWin.document;
                    const fontsReady = (iDoc.fonts && iDoc.fonts.ready) ? iDoc.fonts.ready : Promise.resolve();

                    fontsReady.then(() => {
                        setTimeout(() => {
                            try {
                                const target = iDoc.getElementById('receiptContainer') || iDoc.querySelector('.receipt-container') || iDoc.body;
                                const pdfLib = (iWin && typeof iWin.html2pdf !== 'undefined') ? iWin.html2pdf : (typeof html2pdf !== 'undefined' ? html2pdf : null);
                                if (!target || !pdfLib) {
                                    cleanup();
                                    reject(new Error('Receipt container or html2pdf not available'));
                                    return;
                                }
                                const opt = {
                                    margin: [5, 5, 5, 5],
                                    filename: filename || `Invoice_ABSS_${billId}.pdf`,
                                    image: { type: 'jpeg', quality: 0.98 },
                                    html2canvas: { scale: 2, useCORS: true, logging: false },
                                    jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
                                };
                                const worker = pdfLib().set(opt).from(target);
                                if (outputMode === 'save') {
                                    worker.save().then(() => {
                                        cleanup();
                                        resolve(true);
                                    }).catch(err => { cleanup(); reject(err); });
                                } else {
                                    worker.outputPdf('datauristring').then(uri => {
                                        cleanup();
                                        resolve(uri);
                                    }).catch(err => { cleanup(); reject(err); });
                                }
                            } catch (e) {
                                cleanup();
                                reject(e);
                            }
                        }, 300);
                    });
                };

                document.body.appendChild(iframe);
            });
        }

        function downloadViewBillPdf(billId, studentName, btn) {
            const origHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            }
            const safeName = (studentName || 'Student').replace(/[^a-zA-Z0-9]+/g, '_');
            const filename = `Invoice_ABSS_${billId}_${safeName}.pdf`;

            renderViewBillPdfViaIframe(billId, 'save', filename)
                .then(() => {
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = origHtml;
                    }
                })
                .catch(err => {
                    console.error('ViewBill PDF download error:', err);
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = origHtml;
                    }
                    window.open(`ajax_send_due_email.php?action=download_bill_pdf&bill_id=${billId}`, '_blank');
                });
        }

        // Bulk Send Due Statements & Bill PDFs
        function bulkSendDueEmails() {
            const count = document.querySelectorAll('#duesTable tbody tr.dues-row').length;
            if (count === 0) {
                alert('No students with pending dues available to email.');
                return;
            }

            if (!confirm(`Are you sure you want to generate Bill PDFs and email official Dues Statements to all ${count} student parents/guardians with registered email addresses?`)) {
                return;
            }

            const overlay = document.createElement('div');
            overlay.id = 'bulkLoadingOverlay';
            overlay.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(15,23,42,0.85);backdrop-filter:blur(6px);z-index:99999;display:flex;flex-direction:column;align-items:center;justify-content:center;color:#fff;text-align:center;padding:20px;';
            overlay.innerHTML = `
                <i class="fas fa-paper-plane fa-spin fa-3x" style="color:#60a5fa;margin-bottom:16px;"></i>
                <h2 style="font-size:1.5rem;margin:0 0 8px 0;font-weight:800;">Generating PDFs &amp; Dispatched Emails...</h2>
                <p style="color:#cbd5e1;font-size:0.95rem;max-width:400px;margin:0;">Please wait while official A4 Bill PDFs are rendered and delivered to student parents via SMTP.</p>
            `;
            document.body.appendChild(overlay);

            const formData = new FormData();
            formData.append('action', 'bulk_send_due_emails');

            fetch('ajax_send_due_email.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                document.body.removeChild(overlay);
                if (data && data.success) {
                    alert('🎉 ' + data.message);
                } else {
                    alert('⚠️ ' + ((data && data.error) ? data.error : 'Bulk dispatch encountered an error.'));
                }
            })
            .catch(err => {
                if (document.getElementById('bulkLoadingOverlay')) {
                    document.body.removeChild(overlay);
                }
                alert('Connection or dispatch error: ' + err.message);
            });
        }
    </script>

    <!-- Email Due Statement & Bill PDF Modal -->
    <div class="modal-overlay" id="emailDueModal">
        <div class="modal-card">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-envelope-open-text" style="color:#2563eb;"></i> Email Fee Bill &amp; Statement
                </h3>
                <button type="button" class="modal-close-btn" onclick="closeEmailDuesModal()">&times;</button>
            </div>

            <div id="modalErrorBox" style="display:none;background:#fee2e2;color:#b91c1c;padding:10px 14px;border-radius:10px;font-size:0.85rem;font-weight:700;margin-bottom:15px;border:1px solid #fca5a5;"></div>

            <div class="modal-info-box">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;font-size:0.85rem;">
                    <div>
                        <span style="color:#64748b;font-weight:700;display:block;font-size:0.75rem;text-transform:uppercase;">Student</span>
                        <strong id="modalStudentName" style="color:#0f172a;font-size:0.95rem;">-</strong>
                    </div>
                    <div>
                        <span style="color:#64748b;font-weight:700;display:block;font-size:0.75rem;text-transform:uppercase;">Parent / Guardian</span>
                        <strong id="modalParentName" style="color:#0f172a;font-size:0.95rem;">-</strong>
                    </div>
                    <div>
                        <span style="color:#64748b;font-weight:700;display:block;font-size:0.75rem;text-transform:uppercase;">Total Due Amount</span>
                        <strong id="modalTotalDue" style="color:#dc2626;font-size:1.1rem;font-weight:900;">-</strong>
                    </div>
                    <div>
                        <span style="color:#64748b;font-weight:700;display:block;font-size:0.75rem;text-transform:uppercase;">Unpaid Bills</span>
                        <strong id="modalUnpaidCount" style="color:#2563eb;">-</strong>
                    </div>
                </div>
                <div style="margin-top:10px;padding-top:10px;border-top:1px solid #e2e8f0;font-size:0.82rem;color:#475569;">
                    <span style="font-weight:700;">Due For Months:</span> <span id="modalDueMonths" style="font-weight:800;color:#1e293b;">-</span>
                </div>
            </div>

            <form onsubmit="return submitEmailDueForm(event)">
                <input type="hidden" id="modalStudentId" value="">
                <input type="hidden" id="modalBillId" value="0">

                <div style="margin-bottom:18px;">
                    <label style="display:block;font-size:0.82rem;font-weight:800;color:#0f172a;text-transform:uppercase;margin-bottom:6px;">
                        Guardian / Parent Email Address <span style="color:#ef4444;">*</span>
                    </label>
                    <input type="email" id="modalRecipientEmail" required placeholder="parent@example.com" 
                           style="width:100%;padding:12px 14px;border-radius:12px;border:2px solid #cbd5e1;font-size:0.95rem;font-weight:600;color:#0f172a;box-sizing:border-box;outline:none;">
                    <small style="color:#64748b;font-size:0.76rem;margin-top:4px;display:block;">The generated official PDF Statement will be attached directly to this email.</small>
                </div>

                <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:12px;padding:12px 14px;margin-bottom:20px;font-size:0.82rem;color:#1e40af;display:flex;align-items:center;gap:10px;">
                    <i class="fas fa-file-pdf" style="font-size:1.4rem;color:#2563eb;"></i>
                    <div>
                        <b>Automated A4 PDF Attachment:</b> Includes complete itemized fee breakup, overdue fine calculation, and school bank/portal instructions.
                    </div>
                </div>

                <div style="display:flex;gap:10px;justify-content:flex-end;">
                    <button type="button" class="btn-portal" onclick="closeEmailDuesModal()" style="background:#f1f5f9;color:#475569;border:1px solid #cbd5e1;box-shadow:none;padding:10px 18px;">
                        Cancel
                    </button>
                    <button type="submit" id="btnSubmitEmailDue" class="btn-portal" style="background:linear-gradient(135deg, #2563eb, #1d4ed8);color:#fff;padding:10px 22px;border:none;">
                        <i class="fas fa-paper-plane"></i> Send Email with Bill PDF
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Realtime Dues SMS Modal -->
    <div class="modal-overlay" id="smsDueModal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.7); backdrop-filter: blur(4px); z-index: 9999; align-items: center; justify-content: center; padding: 20px;">
        <div class="modal-card" style="background: #ffffff; width: 100%; max-width: 520px; border-radius: 24px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); border: 1px solid #e2e8f0; overflow: hidden; animation: popIn 0.2s ease-out;">
            <div class="modal-header" style="background: #f8fafc; padding: 18px 24px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center;">
                <h3 class="modal-title" style="margin: 0; font-size: 1.12rem; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-sms" style="color: #0284c7; font-size: 1.25rem;"></i> Send Realtime Dues SMS
                </h3>
                <button type="button" class="modal-close-btn" onclick="closeSmsDuesModal()" style="background: none; border: none; font-size: 1.3rem; color: #94a3b8; cursor: pointer;">&times;</button>
            </div>

            <div style="padding: 24px;">
                <!-- Realtime Due Summary Card -->
                <div style="background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 14px; padding: 14px 18px; margin-bottom: 18px;">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; font-size: 0.85rem;">
                        <div>
                            <span style="color: #0369a1; font-weight: 700; font-size: 0.72rem; text-transform: uppercase;">Student</span>
                            <strong id="smsStudentName" style="color: #0f172a; font-size: 0.95rem; display: block;">-</strong>
                            <small id="smsStudentMeta" style="color: #64748b; font-weight: 600;">-</small>
                        </div>
                        <div>
                            <span style="color: #0369a1; font-weight: 700; font-size: 0.72rem; text-transform: uppercase;">Parent / Guardian</span>
                            <strong id="smsParentName" style="color: #0f172a; font-size: 0.95rem; display: block;">-</strong>
                        </div>
                        <div>
                            <span style="color: #0369a1; font-weight: 700; font-size: 0.72rem; text-transform: uppercase;">Realtime Total Due</span>
                            <strong id="smsTotalDue" style="color: #dc2626; font-size: 1.15rem; font-weight: 900; display: block;">₹ 0.00</strong>
                            <small id="smsFineBreakup" style="color: #ea580c; font-weight: 700; font-size: 0.72rem;"></small>
                        </div>
                        <div>
                            <span style="color: #0369a1; font-weight: 700; font-size: 0.72rem; text-transform: uppercase;">Due Months</span>
                            <strong id="smsDueMonths" style="color: #0f172a; font-size: 0.88rem; display: block;">-</strong>
                        </div>
                    </div>
                </div>

                <!-- Recipient Mobile Number -->
                <div style="margin-bottom: 15px;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 800; color: #334155; margin-bottom: 6px; text-transform: uppercase;">
                        Recipient Mobile Number (10 Digits) <span style="color: #ef4444;">*</span>
                    </label>
                    <div style="position: relative;">
                        <span style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); font-weight: 800; color: #64748b; font-size: 0.9rem;">+91</span>
                        <input type="tel" id="smsRecipientPhone" maxlength="10" placeholder="e.g. 9523012888" style="width: 100%; padding: 12px 14px 12px 50px; border: 2px solid #cbd5e1; border-radius: 12px; font-size: 0.95rem; font-weight: 800; font-family: monospace; color: #0f172a; outline: none; box-sizing: border-box;">
                    </div>
                </div>

                <!-- Live Editable SMS Message Body -->
                <div style="margin-bottom: 18px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <label style="font-size: 0.82rem; font-weight: 800; color: #334155; text-transform: uppercase;">
                            SMS Message Text (Realtime Pre-filled)
                        </label>
                        <span id="smsCharCount" style="font-size: 0.74rem; font-weight: 700; color: #64748b;">0 chars</span>
                    </div>
                    <textarea id="smsMessageText" oninput="updateCharCount()" rows="5" style="width: 100%; padding: 12px 14px; border: 2px solid #cbd5e1; border-radius: 12px; font-size: 0.86rem; font-family: inherit; font-weight: 600; color: #0f172a; line-height: 1.45; outline: none; box-sizing: border-box; resize: vertical;"></textarea>
                </div>

                <div id="smsStatusAlert" style="display: none; padding: 10px 14px; border-radius: 10px; font-size: 0.82rem; font-weight: 700; margin-bottom: 15px;"></div>

                <!-- Action Buttons Grid -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px;">
                    <!-- 1. Open SMS App -->
                    <button type="button" id="btnOpenSmsApp" onclick="triggerNativeSmsApp()" style="padding: 12px 14px; border-radius: 12px; border: none; background: #0284c7; color: #fff; font-weight: 800; font-size: 0.88rem; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 4px 12px rgba(2, 132, 199, 0.25);">
                        <i class="fas fa-paper-plane"></i> Open SMS App
                    </button>

                    <!-- 2. Copy Text -->
                    <button type="button" id="btnCopySms" onclick="copySmsTextToClipboard()" style="padding: 12px 14px; border-radius: 12px; border: 1px solid #cbd5e1; background: #f8fafc; color: #334155; font-weight: 800; font-size: 0.88rem; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px;">
                        <i class="fas fa-copy"></i> Copy SMS Text
                    </button>
                </div>

                <!-- 3. Also Send App Push Alert -->
                <button type="button" id="btnSendAppPushAlert" onclick="dispatchAppPushDueAlert()" style="width: 100%; padding: 10px 14px; border-radius: 12px; border: 1px solid #e9d5ff; background: #faf5ff; color: #7c3aed; font-weight: 800; font-size: 0.82rem; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px;">
                    <i class="fas fa-bell"></i> Also Send Push Alert to Parent Mobile App
                </button>
            </div>
        </div>
    </div>

    <script>
        let currentSmsStudentId = 0;
        let currentSmsData = {};

        function openSmsDuesModal(studentId, studentName, parentName, phone, totalDue, baseDue, fineAmount, dueMonths, regNo, className, fcmDeviceCount) {
            currentSmsStudentId = studentId;
            currentSmsData = {
                studentId: studentId,
                studentName: studentName,
                parentName: parentName,
                phone: phone,
                totalDue: Number(totalDue),
                baseDue: Number(baseDue),
                fineAmount: Number(fineAmount),
                dueMonths: dueMonths,
                regNo: regNo,
                className: className,
                fcmDeviceCount: Number(fcmDeviceCount || 0)
            };

            document.getElementById('smsStudentName').textContent = studentName;
            document.getElementById('smsStudentMeta').textContent = (regNo ? 'Reg: ' + regNo : '') + (className ? ' • ' + className : '');
            document.getElementById('smsParentName').textContent = parentName || 'Parent / Guardian';
            document.getElementById('smsTotalDue').textContent = '₹ ' + Number(totalDue).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            
            const fineEl = document.getElementById('smsFineBreakup');
            if (fineAmount > 0) {
                fineEl.textContent = `(Base: ₹${Number(baseDue).toLocaleString('en-IN', { minimumFractionDigits: 2 })} + Fine: ₹${Number(fineAmount).toLocaleString('en-IN', { minimumFractionDigits: 2 })})`;
                fineEl.style.display = 'block';
            } else {
                fineEl.style.display = 'none';
            }

            document.getElementById('smsDueMonths').textContent = dueMonths || 'Current Session';
            
            // Clean 10-digit phone
            const cleanPhone = (phone || '').replace(/[^0-9]/g, '');
            const tenDigit = cleanPhone.length > 10 ? cleanPhone.slice(-10) : cleanPhone;
            document.getElementById('smsRecipientPhone').value = tenDigit;

            // Generate Pre-filled Realtime Dues SMS Template
            generateDefaultSmsText();

            // Conditionally show or hide Push Alert button based on linked FCM tokens
            const pushBtn = document.getElementById('btnSendAppPushAlert');
            if (pushBtn) {
                const count = Number(fcmDeviceCount || 0);
                if (count > 0) {
                    pushBtn.style.display = 'flex';
                    pushBtn.innerHTML = `<i class="fas fa-bell"></i> Also Send Push Alert to Parent Mobile App (${count} Device${count > 1 ? 's' : ''})`;
                } else {
                    pushBtn.style.display = 'none';
                }
            }

            const statusAlert = document.getElementById('smsStatusAlert');
            if (statusAlert) statusAlert.style.display = 'none';

            document.getElementById('smsDueModal').style.display = 'flex';
        }

        function closeSmsDuesModal() {
            document.getElementById('smsDueModal').style.display = 'none';
        }

        function generateDefaultSmsText() {
            const d = currentSmsData;
            const dueFormatted = 'Rs. ' + d.totalDue.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const regStr = d.regNo ? ` (${d.regNo})` : '';
            const classStr = d.className ? `, ${d.className}` : '';
            
            const sms = `Dear ${d.parentName || 'Parent'},\n`
                      + `Outstanding fee of ${dueFormatted} for student ${d.studentName}${regStr}${classStr} is pending at ABSS Imamganj.\n`
                      + `Months: ${d.dueMonths || 'Current Session'}\n`
                      + `Kindly clear the dues at earliest.\n`
                      + `Pay online: <?php echo $parent_portal_url; ?>\n`
                      + `Help: +91 9523012888 - ABSS School`;

            document.getElementById('smsMessageText').value = sms;
            updateCharCount();
        }

        function updateCharCount() {
            const text = document.getElementById('smsMessageText').value || '';
            const len = text.length;
            const credits = Math.ceil(len / 160) || 1;
            document.getElementById('smsCharCount').textContent = `${len} chars (${credits} SMS)`;
        }

        function triggerNativeSmsApp() {
            const phone = (document.getElementById('smsRecipientPhone').value || '').trim();
            const text = (document.getElementById('smsMessageText').value || '').trim();

            if (!phone || phone.length < 10) {
                alert('Please enter a valid 10-digit mobile number.');
                document.getElementById('smsRecipientPhone').focus();
                return;
            }

            const encoded = encodeURIComponent(text);
            const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream;
            const sep = isIOS ? '&' : '?';
            const smsUrl = `sms:+91${phone}${sep}body=${encoded}`;

            window.location.href = smsUrl;

            // Log the event via AJAX in background
            fetch('ajax_send_due_email.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'log_due_sms',
                    student_id: currentSmsStudentId,
                    phone: phone,
                    amount: currentSmsData.totalDue || 0
                })
            }).catch(() => {});
        }

        function copySmsTextToClipboard() {
            const text = document.getElementById('smsMessageText').value || '';
            navigator.clipboard.writeText(text).then(function() {
                const btn = document.getElementById('btnCopySms');
                const orig = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check" style="color:#16a34a;"></i> Copied!';
                setTimeout(function() {
                    btn.innerHTML = orig;
                }, 2000);
            }).catch(function() {
                alert('Please select and copy the text manually.');
            });
        }

        function dispatchAppPushDueAlert() {
            const btn = document.getElementById('btnSendAppPushAlert');
            const alertBox = document.getElementById('smsStatusAlert');
            const origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Dispatching Push Alert...';

            const formData = new FormData();
            formData.append('action', 'send_student_due_push');
            formData.append('student_id', currentSmsStudentId);
            formData.append('amount', currentSmsData.totalDue || 0);
            formData.append('due_months', currentSmsData.dueMonths || '');

            fetch('ajax_send_due_email.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.innerHTML = origHtml;
                alertBox.style.display = 'block';
                if (data && data.success) {
                    alertBox.style.background = '#dcfce7';
                    alertBox.style.color = '#15803d';
                    alertBox.style.border = '1px solid #bbf7d0';
                    alertBox.innerHTML = '<i class="fas fa-check-circle"></i> ' + data.message;
                } else {
                    alertBox.style.background = '#fef3c7';
                    alertBox.style.color = '#b45309';
                    alertBox.style.border = '1px solid #fde68a';
                    alertBox.innerHTML = '<i class="fas fa-exclamation-triangle"></i> ' + ((data && data.error) ? data.error : 'Push notification could not be delivered.');
                }
            })
            .catch(err => {
                btn.disabled = false;
                btn.innerHTML = origHtml;
                alertBox.style.display = 'block';
                alertBox.style.background = '#fee2e2';
                alertBox.style.color = '#b91c1c';
                alertBox.style.border = '1px solid #fca5a5';
                alertBox.innerHTML = '<i class="fas fa-exclamation-circle"></i> Request error: ' + err.message;
            });
        }

        // Direct Push dispatch from table action button (Only available for linked devices)
        function directSendDuePush(studentId, studentName, amount, dueMonths) {
            const formattedAmt = '₹ ' + Number(amount).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            if (!confirm(`Send instant Realtime Due Push Notification to registered mobile app(s) for ${studentName} (${formattedAmt})?`)) {
                return;
            }

            const formData = new FormData();
            formData.append('action', 'send_student_due_push');
            formData.append('student_id', studentId);
            formData.append('amount', amount);
            formData.append('due_months', dueMonths);

            fetch('ajax_send_due_email.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data && data.success) {
                    alert('🔔 ' + data.message);
                } else {
                    alert('⚠️ ' + ((data && data.error) ? data.error : 'Could not dispatch push notification.'));
                }
            })
            .catch(err => {
                alert('Request error: ' + err.message);
            });
        }

        // Close on backdrop or escape
        document.addEventListener('click', function(e) {
            const smsModal = document.getElementById('smsDueModal');
            if (e.target === smsModal) {
                closeSmsDuesModal();
            }
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && document.getElementById('smsDueModal').style.display === 'flex') {
                closeSmsDuesModal();
            }
        });
    </script>
</body>
</html>
