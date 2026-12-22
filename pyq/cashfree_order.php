<?php
// pyq/cashfree_order.php - Create Cashfree PG v3 Order for Paid PYQ Download
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/cashfree_helper.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit();
}

$conn = getDB();
$settings = getAllSettings();

$pyq_id = (int)($_POST['pyq_id'] ?? 0);
$buyer_name = trim($_POST['buyer_name'] ?? '');
$buyer_phone = trim($_POST['buyer_phone'] ?? '');
$buyer_email = trim($_POST['buyer_email'] ?? '');

if ($pyq_id <= 0 || empty($buyer_name) || empty($buyer_phone)) {
    echo json_encode(['success' => false, 'message' => 'Please enter your name and mobile number.']);
    exit();
}

$stmt = $conn->prepare("SELECT id, title, is_paid, price, status FROM pyqs WHERE id = ? AND status = 'active' LIMIT 1");
$stmt->bind_param("i", $pyq_id);
$stmt->execute();
$pyq = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pyq || (int)$pyq['is_paid'] !== 1 || (float)$pyq['price'] <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid paid PYQ item.']);
    exit();
}

$amount = (float)$pyq['price'];
$download_token = bin2hex(random_bytes(24));
$cf_order_id = 'PYQ_' . $pyq_id . '_' . time() . '_' . rand(100, 999);

$proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base_url = (strpos($host, 'localhost') !== false) ? "http://localhost/abss" : "$proto://$host";
$return_url = $base_url . "/pyq/cashfree_verify.php?order_id={order_id}&token=" . urlencode($download_token);

$res = cashfree_create_order($settings, $cf_order_id, $amount, 'PYQ_' . $buyer_phone, $buyer_name, $buyer_phone, $buyer_email, $return_url);
if (!$res['success']) {
    echo json_encode(['success' => false, 'message' => $res['error']]);
    exit();
}

$ins = $conn->prepare("INSERT INTO pyq_orders (pyq_id, buyer_name, buyer_phone, buyer_email, amount, razorpay_order_id, download_token, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')");
$ins->bind_param("isssdss", $pyq_id, $buyer_name, $buyer_phone, $buyer_email, $amount, $cf_order_id, $download_token);
$ins->execute();
$ins->close();

echo json_encode([
    'success' => true,
    'payment_session_id' => $res['payment_session_id'],
    'mode' => $res['mode'],
    'order_id' => $cf_order_id,
    'download_token' => $download_token
]);
