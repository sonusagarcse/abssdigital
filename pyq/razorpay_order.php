<?php
// pyq/razorpay_order.php - Create Razorpay Order for Paid PYQ Download
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../config/db.php';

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

$key_id = trim($settings['razorpay_key_id'] ?? '');
$key_secret = trim($settings['razorpay_key_secret'] ?? '');
if (empty($key_id) || empty($key_secret)) {
    echo json_encode(['success' => false, 'message' => 'Online payment gateway is not configured yet. Please contact admin.']);
    exit();
}

$amount = (float)$pyq['price'];
$amount_paise = (int)round($amount * 100);
$download_token = bin2hex(random_bytes(24));

$ch = curl_init('https://api.razorpay.com/v1/orders');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_USERPWD => $key_id . ':' . $key_secret,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode([
        'amount' => $amount_paise,
        'currency' => 'INR',
        'receipt' => 'PYQ_' . $pyq_id . '_' . time(),
        'notes' => [
            'pyq_id' => $pyq_id,
            'buyer_name' => $buyer_name,
            'buyer_phone' => $buyer_phone
        ]
    ]),
    CURLOPT_TIMEOUT => 30
]);
$res = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$order_data = json_decode((string)$res, true);
if ($http_code >= 400 || empty($order_data['id'])) {
    $err_msg = $order_data['error']['description'] ?? 'Failed to create Razorpay order.';
    echo json_encode(['success' => false, 'message' => $err_msg]);
    exit();
}

$rzp_order_id = $order_data['id'];
$ins = $conn->prepare("INSERT INTO pyq_orders (pyq_id, buyer_name, buyer_phone, buyer_email, amount, razorpay_order_id, download_token, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')");
$ins->bind_param("isssdss", $pyq_id, $buyer_name, $buyer_phone, $buyer_email, $amount, $rzp_order_id, $download_token);
$ins->execute();
$ins->close();

echo json_encode([
    'success' => true,
    'pyq_id' => $pyq_id,
    'pyq_title' => $pyq['title'],
    'order_id' => $rzp_order_id,
    'key_id' => $key_id,
    'amount_paise' => $amount_paise,
    'download_token' => $download_token
]);
