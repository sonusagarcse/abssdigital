<?php
// pyq/cashfree_verify.php - Verify Cashfree Payment & Redirect to PYQ Download
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/cashfree_helper.php';

$conn = getDB();
$settings = getAllSettings();
$order_id = trim($_GET['order_id'] ?? '');
$token = trim($_GET['token'] ?? '');

if (empty($order_id) || empty($token)) {
    header("Location: index?locked=1");
    exit();
}

$order = cashfree_fetch_order($settings, $order_id);
if (!$order || ($order['order_status'] ?? '') !== 'PAID') {
    $fail = $conn->prepare("UPDATE pyq_orders SET status = 'failed' WHERE razorpay_order_id = ? AND download_token = ?");
    $fail->bind_param("ss", $order_id, $token);
    $fail->execute();
    $fail->close();
    header("Location: index?locked=1");
    exit();
}

$q = $conn->prepare("SELECT id, pyq_id FROM pyq_orders WHERE razorpay_order_id = ? AND download_token = ? LIMIT 1");
$q->bind_param("ss", $order_id, $token);
$q->execute();
$row = $q->get_result()->fetch_assoc();
$q->close();

if ($row) {
    $pyq_id = (int)$row['pyq_id'];
    $cf_pay_id = 'CF_' . ($order['cf_order_id'] ?? $order_id);
    $upd = $conn->prepare("UPDATE pyq_orders SET status = 'paid', razorpay_payment_id = ? WHERE id = ?");
    $upd->bind_param("si", $cf_pay_id, $row['id']);
    $upd->execute();
    $upd->close();

    if (!isset($_SESSION['unlocked_pyqs'])) $_SESSION['unlocked_pyqs'] = [];
    if (!in_array($pyq_id, $_SESSION['unlocked_pyqs'])) $_SESSION['unlocked_pyqs'][] = $pyq_id;
    $_SESSION['unlocked_pyq_tokens'][$pyq_id] = $token;

    header("Location: download?id=" . $pyq_id . "&token=" . urlencode($token));
    exit();
}

header("Location: index?locked=1");
exit();
