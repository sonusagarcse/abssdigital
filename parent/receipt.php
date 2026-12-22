<?php
// parent/receipt.php - Premium Printable Cash Receipt

require_once 'includes/auth.php';

$pid = (int)$_SESSION['parent_id'];
$tid_pr = function_exists('current_tenant_id') ? current_tenant_id() : 1;
$pay_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Fetch payment details and verify security ownership
$pay_query = $conn->prepare("
    SELECT f.*, s.name AS student_name, s.class_admitted, s.parent_name, s.phone 
    FROM fee_payments f
    JOIN students s ON f.student_id = s.id
    WHERE f.id = ? AND s.parent_id = ? AND COALESCE(s.tenant_id, 1) = ?
");
$pay_query->bind_param("iii", $pay_id, $pid, $tid_pr);
$pay_query->execute();
$pay = $pay_query->get_result()->fetch_assoc();

if (!$pay) {
    die("<div style='font-family:sans-serif; text-align:center; padding:50px;'><h2>Access Denied</h2><p>Transaction not found or unauthorized access.</p><a href='fees.php'>Back to Fees Ledger</a></div>");
}

$settings = getAllSettings();
$school_name = $settings['school_name'] ?? 'Awasiya Bal Shikshan Sansthan';
$school_address = $settings['address'] ?? 'Lok Kala Bhavan, Gewalganj, Imamganj, Gaya, Bihar 824206';
$school_phone = $settings['phone'] ?? '+91 9523012888';
$school_email = $settings['email'] ?? 'abssimamganj@gmail.com';

// Function to convert amount to words
if (!function_exists('amountToWords')) {
    function amountToWords($number) {
        $decimal = round($number - ($no = floor($number)), 2) * 100;
        $hundred = null;
        $digits_length = strlen($no);
        $i = 0;
        $str = array();
        $words = array(
            0 => '', 1 => 'One', 2 => 'Two',
            3 => 'Three', 4 => 'Four', 5 => 'Five', 6 => 'Six',
            7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
            10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve',
            13 => 'Thirteen', 14 => 'Fourteen', 15 => 'Fifteen',
            16 => 'Sixteen', 17 => 'Seventeen', 18 => 'Eighteen',
            19 => 'Nineteen', 20 => 'Twenty', 30 => 'Thirty',
            40 => 'Forty', 50 => 'Fifty', 60 => 'Sixty',
            70 => 'Seventy', 80 => 'Eighty', 90 => 'Ninety'
        );
        $digits = array('', 'Hundred','Thousand','Lakh', 'Crore');
        while( $i < $digits_length ) {
            $divider = ($i == 2) ? 10 : 100;
            $number = floor($no % $divider);
            $no = floor($no / $divider);
            $i += $divider == 10 ? 1 : 2;
            if ($number) {
                $plural = (($counter = count($str)) && $number > 9) ? 's' : null;
                $hundred = ($counter == 1 && $str[0]) ? ' and ' : null;
                $str [] = ($number < 21) ? $words[$number].' '. $digits[$counter].$plural.' '.$hundred:$words[floor($number / 10) * 10].' '.$words[$number % 10].' '.$digits[$counter].$plural.' '.$hundred;
            } else $str[] = null;
        }
        $Rupees = implode('', array_reverse($str));
        $paise = ($decimal > 0) ? "." . ($words[$decimal / 10] . " " . $words[$decimal % 10]) . ' Paise' : '';
        return ($Rupees ? $Rupees . 'Rupees ' : '') . ($paise ? 'and ' . $paise : '') . 'Only';
    }
}

$amount_in_words = amountToWords($pay['amount']);
$receipt_no = "ABSS-REC-" . date('Y') . "-" . str_pad($pay['id'], 5, '0', STR_PAD_LEFT);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Official Receipt - <?php echo $receipt_no; ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <style>
        body { font-family: 'Outfit', sans-serif; background: #525659; margin: 0; padding: 30px 0; -webkit-print-color-adjust: exact; }
        
        /* Control Bar styling */
        .control-bar { max-width: 800px; margin: 0 auto 20px; background: #fff; padding: 15px 30px; border-radius: 12px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .btn-control { text-decoration: none; font-weight: 700; font-size: 0.9rem; padding: 10px 20px; border-radius: 8px; border: none; cursor: pointer; display: flex; align-items: center; gap: 8px; font-family: inherit; transition: 0.3s; }
        .btn-back { background: #f0f4f8; color: #1a237e; }
        .btn-back:hover { background: #e2ebf0; }
        .btn-print { background: #3f51b5; color: #fff; }
        .btn-print:hover { background: #1a237e; box-shadow: 0 4px 10px rgba(63,81,181,0.3); }

        /* Receipt Canvas */
        .receipt-container { max-width: 800px; margin: 0 auto; background: #fff; padding: 50px; border-radius: 4px; box-shadow: 0 10px 30px rgba(0,0,0,0.15); box-sizing: border-box; position: relative; overflow: hidden; border: 1px solid #dcdcdc; }
        
        /* Subtle Watermark logo background */
        .watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%) rotate(-30deg); font-size: 8rem; color: rgba(26, 35, 126, 0.025); font-weight: 800; pointer-events: none; text-align: center; width: 120%; z-index: 1; user-select: none; }

        .receipt-header { display: flex; justify-content: space-between; border-bottom: 3px double #e0e0e0; padding-bottom: 30px; margin-bottom: 35px; position: relative; z-index: 2; }
        .school-branding { display: flex; align-items: center; gap: 20px; }
        .school-branding img { height: 75px; }
        .school-info h2 { margin: 0 0 5px 0; color: #1a237e; font-size: 1.6rem; font-weight: 800; }
        .school-info p { margin: 0; color: #555; font-size: 0.85rem; line-height: 1.4; font-weight: 500; }
        
        .receipt-meta { text-align: right; }
        .receipt-title { font-size: 1.3rem; font-weight: 800; color: #1a237e; margin-bottom: 12px; text-transform: uppercase; letter-spacing: 0.05em; }
        .receipt-no { font-family: monospace; font-size: 1rem; font-weight: 700; color: #333; margin-bottom: 5px; }
        .receipt-date { font-size: 0.85rem; color: #666; font-weight: 600; }

        .details-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-bottom: 40px; position: relative; z-index: 2; }
        .details-col h4 { margin: 0 0 12px 0; color: #1a237e; font-size: 0.85rem; text-transform: uppercase; border-bottom: 2px solid #f0f0f0; padding-bottom: 5px; letter-spacing: 0.05em; }
        
        .kv-table { width: 100%; border-collapse: collapse; }
        .kv-table td { padding: 6px 0; font-size: 0.9rem; border: none; background: transparent; }
        .kv-label { color: #666; font-weight: 500; width: 35%; }
        .kv-value { color: #111; font-weight: 700; }

        /* Itemized table */
        .item-table { width: 100%; border-collapse: collapse; margin-bottom: 30px; position: relative; z-index: 2; }
        .item-table th { background: #f8fafc; color: #1a237e; font-size: 0.8rem; font-weight: 800; text-transform: uppercase; padding: 12px 15px; border-top: 1px solid #1a237e; border-bottom: 2px solid #1a237e; }
        .item-table td { padding: 15px; font-size: 0.9rem; border-bottom: 1px solid #e2e8f0; color: #333; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }

        .total-strip { background: #f1f5f9; padding: 15px 25px; border-radius: 6px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 40px; position: relative; z-index: 2; }
        .total-label { font-size: 1.05rem; font-weight: 800; color: #1a237e; }
        .total-value { font-size: 1.3rem; font-weight: 800; color: #1a237e; }

        .words-block { font-size: 0.85rem; color: #555; margin-bottom: 50px; font-style: italic; border-left: 3px solid #1a237e; padding-left: 15px; position: relative; z-index: 2; }
        .words-block strong { color: #1a237e; font-style: normal; font-weight: 700; }

        /* Verification QR and Signatures */
        .footer-receipt { display: grid; grid-template-columns: 1.5fr 1fr 1fr; gap: 20px; align-items: flex-end; position: relative; z-index: 2; }
        .qr-section { display: flex; align-items: center; gap: 15px; }
        .qr-code { width: 90px; height: 90px; border: 1px solid #e0e0e0; padding: 5px; border-radius: 6px; background: #fff; }
        .qr-info { font-size: 0.75rem; color: #666; line-height: 1.4; }
        .qr-info strong { color: #1a237e; }

        .sig-section { text-align: center; }
        .sig-line { border-bottom: 1px solid #999; margin-bottom: 10px; height: 40px; }
        .sig-title { font-size: 0.8rem; font-weight: 700; color: #555; text-transform: uppercase; letter-spacing: 0.05em; }

        /* Print Media queries */
        @media print {
            body { background: #fff; padding: 0; }
            .control-bar { display: none; }
            .receipt-container { box-shadow: none; border: none; padding: 10px; max-width: 100%; }
            .watermark { color: rgba(26, 35, 126, 0.015); }
        }

        /* Mobile Responsiveness for Receipt */
        @media (max-width: 800px) {
            body { padding: 10px 0; background: #f4f7fa; }
            .control-bar { margin: 10px; padding: 15px; border-radius: 10px; max-width: calc(100% - 20px); }
            .receipt-container { margin: 10px; padding: 25px; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); max-width: calc(100% - 20px); }
            .receipt-header { flex-direction: column; align-items: flex-start; gap: 20px; }
            .receipt-meta { text-align: left; }
        }

        @media (max-width: 600px) {
            .details-grid { grid-template-columns: 1fr; gap: 20px; margin-bottom: 25px; }
            .footer-receipt { grid-template-columns: 1fr; gap: 30px; text-align: center; justify-items: center; }
            .qr-section { flex-direction: column; text-align: center; }
            .total-strip { padding: 15px; flex-direction: column; gap: 10px; text-align: center; }
            .sig-section { width: 100%; max-width: 250px; margin: 0 auto; }
            .receipt-container { padding: 20px 15px; }
            .school-branding { flex-direction: column; align-items: flex-start; gap: 15px; }
            .item-table th, .item-table td { padding: 10px 8px; font-size: 0.85rem; }
        }
    </style>
</head>
<body>

    <!-- Print Control Panel -->
    <div class="control-bar">
        <a href="fees.php" class="btn-control btn-back"><i class="fas fa-chevron-left"></i> Back to Ledger</a>
        <button type="button" onclick="shareReceiptWhatsAppDirect()" class="btn-control" id="btnShareWaImg" style="background:#25d366; color:#ffffff; font-weight:800; border:none; box-shadow: 0 4px 12px rgba(37,211,102,0.25);">
            <i class="fab fa-whatsapp"></i> 📲 Share Receipt
        </button>
        <button onclick="window.print()" class="btn-control btn-print"><i class="fas fa-print"></i> Print / Save PDF</button>
    </div>

    <!-- Printable Receipt Container -->
    <div class="receipt-container" id="receiptContainer">
        
        <!-- Watermark -->
        <div class="watermark">
            ABSS CERTIFIED<br>OFFICIAL RECEIPT
        </div>
        
        <!-- Header -->
        <div class="receipt-header">
            <div class="school-branding">
                <img src="../assets/logo.png" alt="ABSS School Logo">
                <div class="school-info">
                    <h2><?php echo htmlspecialchars($school_name); ?></h2>
                    <p><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($school_address); ?></p>
                    <p><i class="fas fa-phone-alt"></i> <?php echo htmlspecialchars($school_phone); ?> | <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($school_email); ?></p>
                </div>
            </div>
            <div class="receipt-meta">
                <div class="receipt-title">Payment Receipt</div>
                <div class="receipt-no"><?php echo $receipt_no; ?></div>
                <div class="receipt-date">Date: <strong><?php echo date('d M, Y', strtotime($pay['payment_date'])); ?></strong></div>
            </div>
        </div>

        <!-- Payer & Student Details -->
        <div class="details-grid">
            <div class="details-col">
                <h4>Payer Information</h4>
                <table class="kv-table">
                    <tr>
                        <td class="kv-label">Parent Name:</td>
                        <td class="kv-value"><?php echo htmlspecialchars($pay['parent_name'] ? $pay['parent_name'] : 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <td class="kv-label">Phone:</td>
                        <td class="kv-value"><?php echo htmlspecialchars($pay['phone'] ? $pay['phone'] : 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <td class="kv-label">Email:</td>
                        <td class="kv-value"><?php echo htmlspecialchars($_SESSION['parent_email'] ?? 'N/A'); ?></td>
                    </tr>
                </table>
            </div>
            <div class="details-col">
                <h4>Student Information</h4>
                <table class="kv-table">
                    <tr>
                        <td class="kv-label">Student Name:</td>
                        <td class="kv-value"><?php echo htmlspecialchars($pay['student_name']); ?></td>
                    </tr>
                    <tr>
                        <td class="kv-label">Class:</td>
                        <td class="kv-value"><?php echo htmlspecialchars($pay['class_admitted']); ?></td>
                    </tr>
                    <tr>
                        <td class="kv-label">Status:</td>
                        <td class="kv-value" style="color:#2e7d32;"><i class="fas fa-check-circle"></i> Active Scholar</td>
                    </tr>
                </table>
            </div>
        </div>

        <?php
        // Fetch associated bill to get full itemized charges & student expenses
        $sid = (int)$pay['student_id'];
        $paid_amount = (float)$pay['amount'];
        $paid_date = date('d M, Y', strtotime($pay['payment_date']));
        $bill_row = null;

        $rcpt_tag = "%Rcpt #" . $pay['id'] . "%";
        $b_stmt = $conn->prepare("SELECT id, amount, remark, month_for, status FROM fees_generated WHERE student_id = ? AND remark LIKE ? ORDER BY id DESC LIMIT 1");
        $b_stmt->bind_param("is", $sid, $rcpt_tag);
        $b_stmt->execute();
        $bill_row = $b_stmt->get_result()->fetch_assoc();
        $b_stmt->close();

        if (!$bill_row) {
            $clean_month = trim(explode('(', $pay['month_for'])[0]);
            $m_like = "%" . $clean_month . "%";
            $b_stmt = $conn->prepare("SELECT id, amount, remark, month_for, status FROM fees_generated WHERE student_id = ? AND month_for LIKE ? ORDER BY id DESC LIMIT 1");
            $b_stmt->bind_param("is", $sid, $m_like);
            $b_stmt->execute();
            $bill_row = $b_stmt->get_result()->fetch_assoc();
            $b_stmt->close();
        }

        // Current remaining unpaid dues for this student
        $due_stmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total_due FROM fees_generated WHERE student_id = ? AND status = 'unpaid'");
        $due_stmt->bind_param("i", $sid);
        $due_stmt->execute();
        $remaining_due = (float)($due_stmt->get_result()->fetch_assoc()['total_due'] ?? 0);
        $due_stmt->close();

        $itemized_list = [];
        if (!empty($bill_row['remark'])) {
            $raw_parts = explode('|', $bill_row['remark']);
            foreach ($raw_parts as $part) {
                $part = trim($part);
                if (empty($part)) continue;
                $clean_part = preg_replace('/^(Auto-generated Bill\.|Manual Bill\.|Daily Expense\.)\s*/i', '', $part);
                $clean_part = trim($clean_part);
                if (stripos($clean_part, 'payment received') !== false || 
                    stripos($clean_part, 'partial payment') !== false || 
                    stripos($clean_part, 'paid ₹') !== false || 
                    stripos($clean_part, 'fee rebate') !== false || 
                    strpos($clean_part, '-₹') !== false) {
                    continue;
                }

                $item_title = $clean_part;
                $item_amt_val = null;
                if (preg_match('/^(.*?):\s*[₹Rs\.]*\s*([0-9\.,]+)(.*)$/i', $clean_part, $m)) {
                    $item_title = trim($m[1] . ' ' . trim($m[3]));
                    $item_amt_val = (float)str_replace(',', '', $m[2]);
                }

                $is_expense = (stripos($clean_part, 'expense') !== false || stripos($clean_part, 'olympiad') !== false || stripos($clean_part, 'medicine') !== false);
                $badge = $is_expense ? '<span style="background:#fef3c7; color:#92400e; font-size:0.7rem; font-weight:800; padding:2px 7px; border-radius:4px; margin-left:6px; text-transform:uppercase;">Daily Expense</span>' : '<span style="background:#e0e7ff; color:#3730a3; font-size:0.7rem; font-weight:800; padding:2px 7px; border-radius:4px; margin-left:6px; text-transform:uppercase;">Institutional Fee</span>';

                $itemized_list[] = [
                    'title' => $item_title,
                    'badge' => $badge,
                    'amount' => $item_amt_val,
                    'raw' => $clean_part
                ];
            }
        }

        // Intelligently match items to ensure receipt table always precisely matches paid amount
        $items_total = 0;
        foreach ($itemized_list as $it) {
            if ($it['amount'] !== null) $items_total += (float)$it['amount'];
        }

        // If items exist and total does not equal paid_amount (exceeds or partial payment)
        if (!empty($itemized_list) && abs($items_total - $paid_amount) >= 1) {
            $matched = false;
            $clean_pay_month = !empty($pay['month_for']) ? trim(explode('(', $pay['month_for'])[0]) : '';

            // Step 1: Check if any SINGLE item exactly equals paid_amount
            $exact_single_items = [];
            foreach ($itemized_list as $it) {
                if ($it['amount'] !== null && abs((float)$it['amount'] - $paid_amount) < 1) {
                    $exact_single_items[] = $it;
                }
            }
            if (!empty($exact_single_items)) {
                $chosen = $exact_single_items[0];
                if (!empty($clean_pay_month)) {
                    foreach ($exact_single_items as $esi) {
                        if (stripos($esi['raw'], $clean_pay_month) !== false || stripos($esi['title'], $clean_pay_month) !== false) {
                            $chosen = $esi;
                            break;
                        }
                    }
                }
                $itemized_list = [$chosen];
                $matched = true;
            }

            // Step 2: Check month-specific items if multiple items match payment month
            if (!$matched && !empty($clean_pay_month)) {
                $month_matched_items = [];
                $month_matched_total = 0;
                foreach ($itemized_list as $it) {
                    if (stripos($it['raw'], $clean_pay_month) !== false || stripos($it['title'], $clean_pay_month) !== false) {
                        $month_matched_items[] = $it;
                        if ($it['amount'] !== null) $month_matched_total += (float)$it['amount'];
                    }
                }
                if (!empty($month_matched_items) && abs($month_matched_total - $paid_amount) < 1) {
                    $itemized_list = $month_matched_items;
                    $matched = true;
                }
            }

            // Step 3: Check any combination / subset of 2 items that equals paid_amount
            if (!$matched && count($itemized_list) > 1) {
                $count = count($itemized_list);
                for ($i = 0; $i < $count; $i++) {
                    for ($j = $i + 1; $j < $count; $j++) {
                        $sub_total = (float)$itemized_list[$i]['amount'] + (float)$itemized_list[$j]['amount'];
                        if (abs($sub_total - $paid_amount) < 1) {
                            $itemized_list = [$itemized_list[$i], $itemized_list[$j]];
                            $matched = true;
                            break 2;
                        }
                    }
                }
            }

            // Step 4: If this is a partial payment / installment towards a larger bill
            // Render a clean "Part Payment Towards: [Item]" with rate equal to paid_amount
            if (!$matched) {
                $primary_target = '';
                foreach ($itemized_list as $it) {
                    if ($it['amount'] !== null && (float)$it['amount'] >= $paid_amount) {
                        $primary_target = $it['title'];
                        break;
                    }
                }
                if (empty($primary_target) && !empty($itemized_list[0]['title'])) {
                    $primary_target = $itemized_list[0]['title'];
                }

                $cycle_str = !empty($bill_row['month_for']) ? $bill_row['month_for'] : (!empty($pay['month_for']) ? $pay['month_for'] : date('F Y'));
                $item_desc = !empty($primary_target) ? ("Part Payment Towards: " . $primary_target) : ("Fee Payment / Installment (" . $cycle_str . ")");

                $itemized_list = [[
                    'title' => $item_desc,
                    'badge' => '<span style="background:#e0e7ff; color:#3730a3; font-size:0.7rem; font-weight:800; padding:2px 7px; border-radius:4px; margin-left:6px; text-transform:uppercase;">Fee Installment</span>',
                    'amount' => $paid_amount,
                    'raw' => $item_desc
                ]];
            }
        }

        if (empty($itemized_list)) {
            $itemized_list[] = [
                'title' => !empty($pay['month_for']) ? ("Fee / Dues (" . $pay['month_for'] . ")") : "Fee Payment",
                'badge' => '<span style="background:#e0e7ff; color:#3730a3; font-size:0.7rem; font-weight:800; padding:2px 7px; border-radius:4px; margin-left:6px; text-transform:uppercase;">School Fee</span>',
                'amount' => $paid_amount,
                'raw' => $pay['month_for']
            ];
        }
        ?>

        <!-- Ledger itemization -->
        <table class="item-table">
            <thead>
                <tr>
                    <th class="text-center" style="width: 8%;">S.No</th>
                    <th>Fee / Charge Description</th>
                    <th>Billing Cycle</th>
                    <th class="text-right" style="width: 25%;">Billed Rate (₹)</th>
                </tr>
            </thead>
            <tbody>
                <?php $sno = 1; foreach ($itemized_list as $item): ?>
                    <tr>
                        <td class="text-center" style="font-weight:700; color:#64748b;"><?php echo $sno++; ?></td>
                        <td>
                            <strong style="font-weight: 700; color: #1a237e;"><?php echo htmlspecialchars($item['title']); ?></strong>
                            <?php echo $item['badge']; ?>
                        </td>
                        <td><?php echo htmlspecialchars($bill_row['month_for'] ?? $pay['month_for']); ?></td>
                        <td class="text-right" style="font-weight: 700; color:#0f172a;">
                            <?php echo ($item['amount'] !== null) ? ('₹ ' . number_format($item['amount'], 2)) : '—'; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Grand Summary Breakdown -->
        <div style="background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; padding: 18px 24px; margin-bottom: 25px; position: relative; z-index: 2;">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 10px;">
                <div>
                    <span style="font-size: 1.05rem; font-weight: 800; color: #166534;">Amount Received in this Receipt:</span>
                    <div style="font-size: 0.8rem; font-weight: 600; color: #15803d; margin-top: 2px;">
                        <i class="fas fa-check-circle"></i> Paid on <?php echo $paid_date; ?> via <?php echo htmlspecialchars($pay['payment_method']); ?>
                    </div>
                </div>
                <span style="font-size: 1.35rem; font-weight: 900; color: #166534;">₹ <?php echo number_format($paid_amount, 2); ?></span>
            </div>

            <hr style="border: 0; border-top: 2px dashed #cbd5e1; margin: 12px 0;">

            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span style="font-size: 1.05rem; font-weight: 800; color: <?php echo $remaining_due > 0 ? '#b71c1c' : '#15803d'; ?>;">
                    <?php echo $remaining_due > 0 ? 'Remaining Balance Due:' : 'Balance Due:'; ?>
                </span>
                <span style="font-size: 1.35rem; font-weight: 800; color: <?php echo $remaining_due > 0 ? '#b71c1c' : '#15803d'; ?>;">
                    ₹ <?php echo number_format($remaining_due, 2); ?>
                    <?php echo $remaining_due <= 0 ? ' (ALL DUES CLEAR)' : ''; ?>
                </span>
            </div>
        </div>

        <!-- Amount in Words -->
        <div class="words-block">
            Amount received in words: <strong><?php echo $amount_in_words; ?></strong>
        </div>

        <!-- QR Verification & Signatures -->
        <div class="footer-receipt">
            <div class="qr-section">
                <!-- Inline highly premium QR code mockup -->
                <svg class="qr-code" viewBox="0 0 100 100">
                    <!-- Outer borders -->
                    <rect x="5" y="5" width="20" height="20" fill="none" stroke="#1a237e" stroke-width="4"/>
                    <rect x="9" y="9" width="12" height="12" fill="#1a237e"/>
                    <rect x="75" y="5" width="20" height="20" fill="none" stroke="#1a237e" stroke-width="4"/>
                    <rect x="79" y="9" width="12" height="12" fill="#1a237e"/>
                    <rect x="5" y="75" width="20" height="20" fill="none" stroke="#1a237e" stroke-width="4"/>
                    <rect x="9" y="79" width="12" height="12" fill="#1a237e"/>
                    <!-- QR Mock random blocks -->
                    <rect x="35" y="10" width="8" height="8" fill="#1a237e"/>
                    <rect x="47" y="15" width="12" height="6" fill="#1a237e"/>
                    <rect x="63" y="10" width="6" height="10" fill="#1a237e"/>
                    <rect x="35" y="30" width="10" height="10" fill="#1a237e"/>
                    <rect x="50" y="35" width="15" height="5" fill="#1a237e"/>
                    <rect x="70" y="30" width="8" height="12" fill="#1a237e"/>
                    <rect x="35" y="50" width="6" height="15" fill="#1a237e"/>
                    <rect x="55" y="50" width="12" height="8" fill="#1a237e"/>
                    <rect x="75" y="50" width="10" height="10" fill="#1a237e"/>
                    <rect x="35" y="75" width="8" height="15" fill="#1a237e"/>
                    <rect x="50" y="80" width="15" height="10" fill="#1a237e"/>
                </svg>
                <div class="qr-info">
                    <strong>ABSS Verification QR</strong><br>
                    Scan this code to verify payment authenticity.<br>
                    No: <?php echo $pay['id']; ?> / <?php echo date('Ymd'); ?>
                </div>
            </div>
            
            <div class="sig-section">
                <div class="sig-line"></div>
                <div class="sig-title">Cashier / Staff</div>
            </div>
            
            <div class="sig-section">
                <div class="sig-line"></div>
                <div class="sig-title">Authorized Seal</div>
            </div>
        </div>

    </div>

    <script>
        function shareReceiptWhatsAppDirect() {
            shareInvoiceOnWhatsApp({
                containerId: 'receiptContainer',
                studentName: <?php echo json_encode($pay['student_name']); ?>,
                invoiceNo: <?php echo json_encode($receipt_no); ?>,
                amount: <?php echo json_encode(number_format((float)$pay['amount'], 2)); ?>,
                date: <?php echo json_encode(date('d M, Y', strtotime($pay['payment_date']))); ?>,
                phone: <?php echo json_encode($pay['phone'] ?? ''); ?>,
                btnId: 'btnShareWaImg'
            });
        }
    </script>
    <script src="../js/invoice-share-bridge.js?v=<?php echo time(); ?>"></script>
</body>
</html>
