<?php
// pyq/verify_payment.php - Verify Razorpay Signature & Unlock Paid PYQ Download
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
$key_secret = trim($settings['razorpay_key_secret'] ?? '');

$pyq_id = (int)($_POST['pyq_id'] ?? 0);
$download_token = trim($_POST['download_token'] ?? '');
$rzp_order_id = trim($_POST['razorpay_order_id'] ?? '');
$rzp_payment_id = trim($_POST['razorpay_payment_id'] ?? '');
$rzp_signature = trim($_POST['razorpay_signature'] ?? '');

if ($pyq_id <= 0 || empty($download_token) || empty($rzp_order_id) || empty($rzp_payment_id) || empty($rzp_signature)) {
    echo json_encode(['success' => false, 'message' => 'Incomplete payment verification data.']);
    exit();
}

$expected_sig = hash_hmac('sha256', $rzp_order_id . '|' . $rzp_payment_id, $key_secret);
if (!hash_equals($expected_sig, $rzp_signature)) {
    $fail = $conn->prepare("UPDATE pyq_orders SET status = 'failed' WHERE razorpay_order_id = ? AND download_token = ?");
    $fail->bind_param("ss", $rzp_order_id, $download_token);
    $fail->execute();
    $fail->close();
    echo json_encode(['success' => false, 'message' => 'Payment signature verification failed.']);
    exit();
}

$upd = $conn->prepare("UPDATE pyq_orders SET status = 'paid', razorpay_payment_id = ? WHERE razorpay_order_id = ? AND download_token = ? AND pyq_id = ?");
$upd->bind_param("sssi", $rzp_payment_id, $rzp_order_id, $download_token, $pyq_id);
$upd->execute();
$upd->close();

if (!isset($_SESSION['unlocked_pyqs'])) $_SESSION['unlocked_pyqs'] = [];
if (!in_array($pyq_id, $_SESSION['unlocked_pyqs'])) $_SESSION['unlocked_pyqs'][] = $pyq_id;
$_SESSION['unlocked_pyq_tokens'][$pyq_id] = $download_token;

log_activity('pyq_paid_unlock', "Unlocked paid PYQ #$pyq_id (Order: $rzp_order_id, Payment: $rzp_payment_id)");

echo json_encode([
    'success' => true,
    'download_url' => 'pyq/download?id=' . $pyq_id . '&token=' . urlencode($download_token)
]);
