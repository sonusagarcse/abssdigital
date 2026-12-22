<?php
// admin/verify_saas_payment.php — Verify Razorpay / Cashfree Payment & Activate Held Tenant
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/cashfree_helper.php';

$tid = (int)($_SESSION['tenant_id'] ?? 1);
if ($tid <= 1) {
    header("Location: dashboard");
    exit();
}

$platform = getPlatformSettings($conn);
$lifecycle = get_saas_lifecycle_config($conn);
$activation_amount = (float)$lifecycle['activation_amount'];

$gateway = $_REQUEST['gateway'] ?? 'razorpay';
$verified = false;
$payment_ref = '';

if ($gateway === 'cashfree' && !empty($_GET['order_id'])) {
    $order_id = trim((string)$_GET['order_id']);
    $cf_res = cashfree_verify_order($platform, $order_id);
    if (!empty($cf_res['success']) && strtoupper((string)($cf_res['order_status'] ?? '')) === 'PAID') {
        $verified = true;
        $payment_ref = 'CF:' . $order_id;
    } else {
        $err_msg = urlencode($cf_res['error'] ?? 'Cashfree payment not completed.');
        header("Location: account_status?err=$err_msg");
        exit();
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['razorpay_payment_id']) && !empty($_POST['razorpay_order_id'])) {
    $payment_id = trim((string)$_POST['razorpay_payment_id']);
    $order_id = trim((string)$_POST['razorpay_order_id']);
    $signature = trim((string)$_POST['razorpay_signature']);
    $rzp_secret = trim((string)($platform['razorpay_key_secret'] ?? ''));

    $expected = hash_hmac('sha256', $order_id . '|' . $payment_id, $rzp_secret);
    if ($rzp_secret !== '' && hash_equals($expected, $signature)) {
        $verified = true;
        $payment_ref = 'RZP:' . $payment_id;
    } else {
        header("Location: account_status?err=" . urlencode("Razorpay signature verification failed."));
        exit();
    }
} else {
    header("Location: account_status");
    exit();
}

if ($verified) {
    $u = $conn->prepare("
        UPDATE saas_tenants
        SET subscription_status = 'active',
            hold_started_at = NULL,
            paid_at = NOW(),
            payment_amount = ?,
            payment_ref = ?
        WHERE id = ?
    ");
    if ($u) {
        $u->bind_param("dsi", $activation_amount, $payment_ref, $tid);
        $u->execute();
        $u->close();
    }
    header("Location: dashboard?activated=1");
    exit();
}
