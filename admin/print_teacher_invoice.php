<?php
// admin/print_teacher_invoice.php - Detailed Teacher Fee/Payout Invoice View
require_once 'includes/auth.php';

if (!isset($_GET['id'])) {
    header("Location: teacher_invoices.php");
    exit();
}

$invoice_id = (int)$_GET['id'];
$tid_pti = function_exists('current_tenant_id') ? current_tenant_id() : 1;

// Fetch invoice details
$stmt = $conn->prepare("
    SELECT i.*, t.name as teacher_name, t.phone, t.email, t.department, t.designation, t.salary 
    FROM teacher_invoices i
    JOIN teachers t ON i.teacher_id = t.id
    WHERE i.id = ? AND COALESCE(t.tenant_id, 1) = ?
");
$stmt->bind_param("ii", $invoice_id, $tid_pti);
$stmt->execute();
$invoice = $stmt->get_result()->fetch_assoc();

if (!$invoice) {
    die("<div style='font-family:sans-serif; text-align:center; padding:50px;'><h2>Access Denied</h2><p>Invoice not found or unauthorized access.</p><a href='teacher_invoices.php'>Back to Invoices</a></div>");
}

$expenses = [];
$exp_res = $conn->prepare("SELECT * FROM teacher_expenses WHERE invoice_id = ?");
$exp_res->bind_param("i", $invoice_id);
$exp_res->execute();
$res = $exp_res->get_result();
while ($e = $res->fetch_assoc()) {
    $expenses[] = $e;
}

$payments = [];
$pay_stmt = $conn->prepare("SELECT * FROM teacher_invoice_payments WHERE invoice_id = ? ORDER BY payment_date ASC, id ASC");
if ($pay_stmt) {
    $pay_stmt->bind_param("i", $invoice_id);
    $pay_stmt->execute();
    $pay_res = $pay_stmt->get_result();
    while ($p = $pay_res->fetch_assoc()) {
        $payments[] = $p;
    }
}

// Fetch Attendance Details for Billing Month
$month_for = !empty($invoice['month_for']) ? $invoice['month_for'] : date('Y-m', strtotime($invoice['issue_date']));
$m_start = $month_for . '-01';
$m_end = date('Y-m-t', strtotime($m_start));
$days_in_month = (int)date('t', strtotime($m_start));
$teacher_salary = (float)$invoice['salary'];
$per_day_rate = $days_in_month > 0 ? round($teacher_salary / $days_in_month, 2) : 0;

$t_id = (int)$invoice['teacher_id'];
$att_res = $conn->query("
    SELECT status, date, remarks 
    FROM teacher_attendance 
    WHERE teacher_id = $t_id AND date BETWEEN '$m_start' AND '$m_end'
    ORDER BY date ASC
");

$absent_records = [];
$half_day_records = [];
$leave_records = [];
$present_count = 0;

if ($att_res) {
    while ($ar = $att_res->fetch_assoc()) {
        if ($ar['status'] === 'absent') $absent_records[] = $ar;
        elseif ($ar['status'] === 'half_day') $half_day_records[] = $ar;
        elseif ($ar['status'] === 'on_leave') $leave_records[] = $ar;
        elseif ($ar['status'] === 'present') $present_count++;
    }
}

$absent_days = count($absent_records);
$half_days = count($half_day_records);
$leave_days = count($leave_records);
$att_deduction = round(($absent_days * $per_day_rate) + ($half_days * ($per_day_rate / 2)), 2);

require_once __DIR__ . '/../config/db.php';
$settings = getAllSettings();
$school_name = $settings['school_name'] ?? 'Awasiya Bal Shikshan Sansthan';
$school_address = $settings['address'] ?? 'Lok Kala Bhavan, Gewalganj, Imamganj, Gaya, Bihar 824206';
$school_phone = $settings['phone'] ?? '+91 9523012888';
$school_email = $settings['email'] ?? 'abssimamganj@gmail.com';

// Function to convert amount to words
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

$amount_in_words = amountToWords($invoice['amount']);
$invoice_no = $invoice['invoice_number'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Payout - <?php echo $invoice_no; ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Outfit', sans-serif; background: #525659; margin: 0; padding: 30px 0; -webkit-print-color-adjust: exact; }
        
        /* Control Bar styling */
        .control-bar { max-width: 800px; margin: 0 auto 20px; background: #fff; padding: 15px 30px; border-radius: 12px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .btn-control { text-decoration: none; font-weight: 700; font-size: 0.9rem; padding: 10px 20px; border-radius: 8px; border: none; cursor: pointer; display: flex; align-items: center; gap: 8px; font-family: inherit; transition: 0.3s; }
        .btn-back { background: #f0f4f8; color: #1a237e; }
        .btn-back:hover { background: #e2ebf0; }

        /* Receipt Canvas */
        .receipt-container { max-width: 800px; margin: 0 auto; background: #fff; padding: 50px; border-radius: 4px; box-shadow: 0 10px 30px rgba(0,0,0,0.15); box-sizing: border-box; position: relative; overflow: hidden; border: 1px solid #dcdcdc; }
        
        /* Subtle Watermark logo background */
        .watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%) rotate(-30deg); font-size: 8rem; color: rgba(211, 47, 47, 0.05); font-weight: 800; pointer-events: none; text-align: center; width: 120%; z-index: 1; user-select: none; border: 15px double rgba(211, 47, 47, 0.05); padding: 20px; }

        .receipt-header { display: flex; justify-content: space-between; border-bottom: 3px double #e0e0e0; padding-bottom: 30px; margin-bottom: 35px; position: relative; z-index: 2; }
        .school-branding { display: flex; align-items: center; gap: 20px; }
        .school-branding img { height: 75px; }
        .school-info h2 { margin: 0 0 5px 0; color: #1a237e; font-size: 1.6rem; font-weight: 800; }
        .school-info p { margin: 0; color: #555; font-size: 0.85rem; line-height: 1.4; font-weight: 500; }
        
        .receipt-meta { text-align: right; }
        .receipt-title { font-size: 1.3rem; font-weight: 800; color: #d32f2f; margin-bottom: 12px; text-transform: uppercase; letter-spacing: 0.05em; }
        .receipt-no { font-family: monospace; font-size: 1rem; font-weight: 700; color: #333; margin-bottom: 5px; }
        .receipt-date { font-size: 0.85rem; color: #666; font-weight: 600; }

        .details-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-bottom: 40px; position: relative; z-index: 2; }
        .details-col h4 { margin: 0 0 12px 0; color: #1a237e; font-size: 0.85rem; text-transform: uppercase; border-bottom: 2px solid #f0f0f0; padding-bottom: 5px; letter-spacing: 0.05em; }
        
        .kv-table { width: 100%; border-collapse: collapse; }
        .kv-table td { padding: 6px 0; font-size: 0.9rem; border: none; background: transparent; }
        .kv-label { color: #666; font-weight: 500; width: 35%; }
        .kv-value { color: #111; font-weight: 700; }

        /* Itemized table */
        .item-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; position: relative; z-index: 2; }
        .item-table th { background: #feeef2; color: #d32f2f; font-size: 0.8rem; font-weight: 800; text-transform: uppercase; padding: 8px 12px; border-top: 1px solid #d32f2f; border-bottom: 2px solid #d32f2f; }
        .item-table td { padding: 10px 15px; font-size: 0.9rem; border-bottom: 1px solid #e2e8f0; color: #333; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }

        .total-strip { background: #feeef2; padding: 12px 25px; border-radius: 6px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; position: relative; z-index: 2; border: 1px solid #ffcdd2; }
        .total-label { font-size: 1.05rem; font-weight: 800; color: #b71c1c; }
        .total-value { font-size: 1.3rem; font-weight: 800; color: #b71c1c; }

        .words-block { font-size: 0.85rem; color: #555; margin-bottom: 50px; font-style: italic; border-left: 3px solid #d32f2f; padding-left: 15px; position: relative; z-index: 2; }
        .words-block strong { color: #d32f2f; font-style: normal; font-weight: 700; }

        /* Print Media queries */
        @media print {
            body { background: #fff; padding: 0; }
            .control-bar { display: none; }
            .receipt-container { box-shadow: none; border: none; padding: 10px; max-width: 100%; }
            .watermark { color: rgba(211, 47, 47, 0.05); }
        }
    </style>
</head>
<body>

    <!-- Control Panel -->
    <div class="control-bar">
        <div style="display:flex; gap: 10px;">
            <a href="teacher_invoices.php" class="btn-control btn-back"><i class="fas fa-chevron-left"></i> Back to Ledger</a>
            <button onclick="window.print()" class="btn-control btn-back"><i class="fas fa-print"></i> Print / Download PDF</button>
        </div>
    </div>

    <!-- Printable Invoice Container -->
    <div class="receipt-container">
        
        <!-- Watermark -->
        <div class="watermark">
            <?php echo strtoupper($invoice['status']); ?><br>PAYOUT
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
                <div class="receipt-title">TEACHER PAYOUT</div>
                <div class="receipt-no"><?php echo $invoice_no; ?></div>
                <div class="receipt-date">Issued On: <strong><?php echo date('d M, Y', strtotime($invoice['issue_date'])); ?></strong></div>
            </div>
        </div>

        <!-- Payer & Student Details -->
        <div class="details-grid">
            <div class="details-col">
                <h4>Teacher Information</h4>
                <table class="kv-table">
                    <tr>
                        <td class="kv-label">Teacher Name:</td>
                        <td class="kv-value"><?php echo htmlspecialchars($invoice['teacher_name']); ?></td>
                    </tr>
                    <tr>
                        <td class="kv-label">Phone:</td>
                        <td class="kv-value"><?php echo htmlspecialchars($invoice['phone'] ? $invoice['phone'] : 'N/A'); ?></td>
                    </tr>
                </table>
            </div>
            <div class="details-col">
                <h4>Role Information</h4>
                <table class="kv-table">
                    <tr>
                        <td class="kv-label">Department:</td>
                        <td class="kv-value"><?php echo htmlspecialchars($invoice['department']); ?></td>
                    </tr>
                    <tr>
                        <td class="kv-label">Designation:</td>
                        <td class="kv-value"><?php echo htmlspecialchars($invoice['designation']); ?></td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Ledger itemization -->
        <table class="item-table">
            <thead>
                <tr>
                    <th class="text-center" style="width: 8%;">S.No</th>
                    <th>Fee Description</th>
                    <th>Billing Month</th>
                    <th class="text-right" style="width: 25%;">Amount Due</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td colspan="4" style="background:#f8fafc; color:#1a237e; font-weight:800; font-size:0.85rem; text-transform:uppercase;">Payout Items</td>
                </tr>
                <tr>
                    <td class="text-center">1</td>
                    <td style="font-weight: 700; color: #1a237e;">
                        Base Payout / Salary
                        <br><small style="color: #666; font-weight: normal;">(Standard Monthly Calculation)</small>
                    </td>
                    <td><?php echo !empty($invoice['month_for']) ? date('F Y', strtotime($invoice['month_for'].'-01')) : '-'; ?></td>
                    <td class="text-right" style="font-weight: 700; color:#2e7d32;">₹ <?php echo number_format($invoice['salary'], 2); ?></td>
                </tr>
                
                <!-- Display Deductions -->
                <tr>
                    <td colspan="4" style="background:#fef2f2; color:#b91c1c; font-weight:800; font-size:0.85rem; text-transform:uppercase; border-top: 2px solid #e2e8f0;">Deductions & Advances (Reduces from Base)</td>
                </tr>

                <?php 
                $sno = 2;
                $total_deducted = 0;

                // Attendance Deduction Row (if absent or half days recorded)
                if ($att_deduction > 0 || $absent_days > 0 || $half_days > 0): 
                    $total_deducted += $att_deduction;
                    $att_desc_parts = [];
                    if ($absent_days > 0) $att_desc_parts[] = $absent_days . ' Absent ' . ($absent_days > 1 ? 'Days' : 'Day');
                    if ($half_days > 0) $att_desc_parts[] = $half_days . ' Half ' . ($half_days > 1 ? 'Days' : 'Day');
                    if ($leave_days > 0) $att_desc_parts[] = $leave_days . ' On Leave';

                    // Collect specific absent dates for clear transparency
                    $abs_dates_str = '';
                    if (!empty($absent_records)) {
                        $formatted_abs_dates = array_map(function($r) { 
                            return date('d M', strtotime($r['date'])) . (!empty($r['remarks']) ? ' (' . $r['remarks'] . ')' : ''); 
                        }, $absent_records);
                        $abs_dates_str = 'Off Dates: ' . implode(', ', $formatted_abs_dates);
                    }
                ?>
                <tr>
                    <td class="text-center"><?php echo $sno++; ?></td>
                    <td style="font-weight: 700; color: #b91c1c;">
                        <i class="fas fa-user-times"></i> Attendance Deduction (<?php echo implode(', ', $att_desc_parts); ?>)
                        <?php if ($abs_dates_str): ?>
                            <br><small style="color: #ef4444; font-weight: 600;"><?php echo htmlspecialchars($abs_dates_str); ?></small>
                        <?php endif; ?>
                        <br><small style="color: #64748b; font-weight: normal;">(Rate: ₹<?php echo number_format($per_day_rate, 2); ?>/day based on <?php echo $days_in_month; ?> days in month)</small>
                    </td>
                    <td><?php echo !empty($invoice['month_for']) ? date('F Y', strtotime($invoice['month_for'].'-01')) : '-'; ?></td>
                    <td class="text-right" style="font-weight: 700; color:#b91c1c;">-₹ <?php echo number_format($att_deduction, 2); ?></td>
                </tr>
                <?php endif; ?>
                <?php 
                if(!empty($expenses)): 
                    foreach($expenses as $e): 
                        $total_deducted += $e['amount'];
                ?>
                <tr>
                    <td class="text-center"><?php echo $sno++; ?></td>
                    <td style="font-weight: 700; color: #b91c1c;">
                        <?php echo htmlspecialchars($e['expense_type']); ?>
                        <?php if($e['description']) echo '<br><small style="color: #ef4444; font-weight: normal;">' . htmlspecialchars($e['description']) . '</small>'; ?>
                    </td>
                    <td><?php echo date('d M Y', strtotime($e['expense_date'])); ?></td>
                    <td class="text-right" style="font-weight: 700; color:#b91c1c;">-₹ <?php echo number_format($e['amount'], 2); ?></td>
                </tr>
                <?php endforeach; elseif ($total_deducted == 0): ?>
                <tr>
                    <td colspan="4" style="text-align: center; color: #666; font-style: italic;">No deductions, absentees, or advances recorded for this payout.</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if (!empty($payments)): ?>
        <!-- Payment Installments Breakdown -->
        <table class="item-table" style="margin-top: 20px;">
            <thead>
                <tr>
                    <th class="text-center" style="width: 8%;">#</th>
                    <th>Payment Date</th>
                    <th>Payment Method</th>
                    <th>Notes / Ref</th>
                    <th class="text-right" style="width: 25%;">Amount Paid</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td colspan="5" style="background:#f0fdf4; color:#166534; font-weight:800; font-size:0.85rem; text-transform:uppercase;">
                        Payment Transactions (<?php echo count($payments); ?> <?php echo count($payments) > 1 ? 'Installments' : 'Payment'; ?>)
                    </td>
                </tr>
                <?php 
                $p_sno = 1;
                foreach($payments as $p): 
                ?>
                <tr>
                    <td class="text-center"><?php echo $p_sno++; ?></td>
                    <td style="font-weight: 700; color: #1e293b;">
                        <?php echo date('d M, Y', strtotime($p['payment_date'])); ?>
                    </td>
                    <td><span style="font-weight: 600; color: #475569;"><?php echo htmlspecialchars($p['payment_method'] ?? 'Cash'); ?></span></td>
                    <td style="color: #64748b;"><?php echo !empty($p['notes']) ? htmlspecialchars($p['notes']) : '-'; ?></td>
                    <td class="text-right" style="font-weight: 700; color: #15803d;">₹ <?php echo number_format($p['amount'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <!-- Grand Payout Summary -->
        <div style="background: #f8fafc; border: 1px solid #ffcdd2; border-radius: 8px; padding: 20px 25px; margin-bottom: 25px; position: relative; z-index: 2;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                <span style="font-size: 1rem; font-weight: 700; color: #555;">Net Salary Payable:</span>
                <span style="font-size: 1.1rem; font-weight: 700; color: #111;">₹ <?php echo number_format($invoice['amount'], 2); ?></span>
            </div>
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                <span style="font-size: 1rem; font-weight: 700; color: #2e7d32;">Amount Paid:</span>
                <span style="font-size: 1.1rem; font-weight: 700; color: #2e7d32;">
                    ₹ <?php echo number_format($invoice['paid_amount'], 2); ?>
                    <?php if (!empty($invoice['paid_date'])): ?>
                        <small style="font-size: 0.8rem; color: #15803d; font-weight: 600; margin-left: 6px;">(Paid on <?php echo date('d M Y', strtotime($invoice['paid_date'])); ?>)</small>
                    <?php endif; ?>
                </span>
            </div>
            <hr style="border: 0; border-top: 2px dashed #cbd5e1; margin: 12px 0;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span style="font-size: 1.1rem; font-weight: 800; color: #b71c1c;">Remaining Balance Due:</span>
                <span style="font-size: 1.4rem; font-weight: 800; color: #b71c1c;">₹ <?php echo number_format(max(0, $invoice['amount'] - $invoice['paid_amount']), 2); ?></span>
            </div>
        </div>

        <!-- Amount in Words -->
        <div class="words-block">
            Net salary payable in words: <strong><?php echo $amount_in_words; ?></strong>
        </div>

    </div>

</body>
</html>
