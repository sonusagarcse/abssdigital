<?php
// parent/cashfree_verify.php - Verify Cashfree PG v3 Order & Record Parent Fee Payment
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/cashfree_helper.php';

$bill_id = (int)($_GET['bill_id'] ?? 0);
$order_id = trim($_GET['order_id'] ?? '');

if ($bill_id <= 0 || empty($order_id)) {
    die("Invalid payment verification request.");
}

$settings = getAllSettings();
$order = cashfree_fetch_order($settings, $order_id);

if (!$order || ($order['order_status'] ?? '') !== 'PAID') {
    $status_txt = $order['order_status'] ?? 'UNKNOWN';
    die("<div style='font-family:sans-serif;text-align:center;padding:50px;'><h2>Payment Not Completed</h2><p>Cashfree Order Status: " . htmlspecialchars($status_txt) . "</p><a href='view_bill.php?id=$bill_id'>Back to Invoice</a></div>");
}

$paid_amount = (float)($order['order_amount'] ?? 0);

// Fetch Bill belonging to this parent
$b_stmt = $conn->prepare("
    SELECT fg.*, s.name AS student_name
    FROM fees_generated fg
    JOIN students s ON fg.student_id = s.id
    WHERE fg.id = ? AND s.parent_id = ?
    LIMIT 1
");
$b_stmt->bind_param("ii", $bill_id, $_SESSION['parent_id']);
$b_stmt->execute();
$bill = $b_stmt->get_result()->fetch_assoc();
$b_stmt->close();

if (!$bill) {
    die("Invoice not found or unauthorized.");
}

if ($bill['status'] !== 'paid') {
    $conn->begin_transaction();
    try {
        $today = date('Y-m-d');
        $method = 'Cashfree Online';
        $remarks = "Online Fee Payment via Cashfree (Order: $order_id) for " . $bill['month_for'];

        $p_stmt = $conn->prepare("INSERT INTO fee_payments (student_id, amount, payment_date, payment_method, remarks) VALUES (?, ?, ?, ?, ?)");
        $p_stmt->bind_param("idsss", $bill['student_id'], $paid_amount, $today, $method, $remarks);
        $p_stmt->execute();
        $rcpt_id = $conn->insert_id;
        $p_stmt->close();

        $new_remark = trim(($bill['remark'] ?? '') . " | Paid Online via Cashfree (Order: $order_id, Rcpt #$rcpt_id)", " |");
        $u_stmt = $conn->prepare("UPDATE fees_generated SET status = 'paid', paid_amount = total_amount, paid_date = ?, remark = ? WHERE id = ?");
        $u_stmt->bind_param("ssi", $today, $new_remark, $bill_id);
        $u_stmt->execute();
        $u_stmt->close();

        $conn->commit();
        log_activity('parent_cashfree_payment', "Parent paid Bill #$bill_id (₹$paid_amount) via Cashfree Order $order_id");
    } catch (Exception $e) {
        $conn->rollback();
        die("Error recording payment: " . htmlspecialchars($e->getMessage()));
    }
}

header("Location: view_bill.php?id=$bill_id&paid=1");
exit();
