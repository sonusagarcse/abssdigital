<?php
// admin/account_status.php — Pending Approval & Trial-Expired Hold / Pay-to-Continue Screen
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/cashfree_helper.php';

$tid = (int)($_SESSION['tenant_id'] ?? 1);
if ($tid <= 1) {
    header("Location: dashboard");
    exit();
}

$tq = $conn->prepare("SELECT * FROM saas_tenants WHERE id = ? LIMIT 1");
$tq->bind_param("i", $tid);
$tq->execute();
$tenant = $tq->get_result()->fetch_assoc();
$tq->close();

if (!$tenant) {
    session_destroy();
    header("Location: login?deleted=1");
    exit();
}

$is_trial_upgrade = ($tenant['subscription_status'] === 'trial' && (!empty($_GET['upgrade']) || isset($_POST['initiate_saas_payment'])));
if ($tenant['subscription_status'] === 'active' || ($tenant['subscription_status'] === 'trial' && !$is_trial_upgrade)) {
    header("Location: dashboard");
    exit();
}

$status = $tenant['subscription_status'];
$lifecycle = get_saas_lifecycle_config($conn);
$activation_amount = (float)$lifecycle['activation_amount'];
$delete_after_days = (int)$lifecycle['delete_after_days'];
$trial_days = (int)$lifecycle['trial_days'];

$hold_base = $tenant['hold_started_at'] ?: ($tenant['trial_ends_at'] ?: date('Y-m-d', strtotime($tenant['created_at'])));
$delete_date_raw = date('Y-m-d', strtotime($hold_base . " +{$delete_after_days} days"));
$delete_date_fmt = date('d M Y', strtotime($delete_date_raw));
$days_left_delete = max(0, (int)floor((strtotime($delete_date_raw) - strtotime(date('Y-m-d'))) / 86400));

$platform = getPlatformSettings($conn);
$active_gw = $platform['active_payment_gateway'] ?? 'razorpay';
$rzp_key = trim((string)($platform['razorpay_key_id'] ?? ''));
$rzp_secret = trim((string)($platform['razorpay_key_secret'] ?? ''));
$cf_app_id = trim((string)($platform['cashfree_app_id'] ?? ''));
$cf_secret = trim((string)($platform['cashfree_secret_key'] ?? ''));
$cf_env = trim((string)($platform['cashfree_env'] ?? 'sandbox'));

$pay_err = $_GET['err'] ?? '';
$rzp_order_id = '';
$cf_payment_session_id = '';

if (in_array($status, ['hold', 'trial'], true) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['initiate_saas_payment'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $pay_err = "Security token expired. Please refresh and try again.";
    } elseif ($active_gw === 'cashfree' && $cf_app_id !== '' && $cf_secret !== '') {
        $order_id = 'SAAS_' . $tid . '_' . time();
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base_path = (strpos($host, 'localhost') !== false) ? '/abss/branch' : '/branch';
        $return_url = "{$scheme}://{$host}{$base_path}/verify_saas_payment?gateway=cashfree&order_id={order_id}";
        $cf_res = cashfree_create_order(
            $platform,
            $order_id,
            $activation_amount,
            'TENANT_' . $tid,
            $tenant['principal_name'] ?: $tenant['school_name'],
            $tenant['phone'] ?: '9999999999',
            $tenant['email'] ?: 'noreply@abss.in',
            $return_url
        );
        if (!empty($cf_res['success']) && !empty($cf_res['payment_session_id'])) {
            $cf_payment_session_id = $cf_res['payment_session_id'];
        } else {
            $pay_err = $cf_res['error'] ?? 'Could not initialize Cashfree payment.';
        }
    } elseif ($active_gw === 'razorpay' && $rzp_key !== '' && $rzp_secret !== '') {
        $amount_paise = (int)round($activation_amount * 100);
        $ch = curl_init('https://api.razorpay.com/v1/orders');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_USERPWD => $rzp_key . ':' . $rzp_secret,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'amount' => $amount_paise,
                'currency' => 'INR',
                'receipt' => 'SAAS_' . $tid . '_' . time(),
                'notes' => ['tenant_id' => $tid, 'school_code' => $tenant['school_code']],
            ]),
            CURLOPT_TIMEOUT => 20,
        ]);
        $resp = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode((string)$resp, true);
        if ($http_code >= 200 && $http_code < 300 && !empty($data['id'])) {
            $rzp_order_id = $data['id'];
        } else {
            $pay_err = $data['error']['description'] ?? 'Could not initialize Razorpay order.';
        }
    } else {
        $pay_err = "Platform payment gateway is not configured yet. Please contact the Super Admin.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Status | <?php echo htmlspecialchars($tenant['school_name']); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; font-family: 'Outfit', sans-serif; }
        body {
            margin: 0; min-height: 100vh; padding: 24px 16px; display: flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, #161d52 0%, #1d2666 55%, #2b237a 100%);
        }
        .card { background: #fff; border-radius: 26px; padding: 34px; width: 100%; max-width: 560px; box-shadow: 0 30px 70px rgba(5,10,40,0.45); text-align: center; }
        .icon-circle { width: 74px; height: 74px; margin: 0 auto 16px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2rem; }
        .ic-pending { background: #fef3c7; color: #d97706; }
        .ic-hold { background: #fee2e2; color: #dc2626; }
        .info-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 16px; padding: 16px 18px; text-align: left; margin: 18px 0; font-size: 0.92rem; }
        .info-row { display: flex; justify-content: space-between; gap: 10px; padding: 6px 0; border-bottom: 1px dashed #e2e8f0; }
        .info-row:last-child { border-bottom: none; }
        .warn-box { background: #fff1f2; border: 1px solid #fecdd3; color: #be123c; border-radius: 14px; padding: 13px 15px; font-size: 0.86rem; font-weight: 700; margin-bottom: 18px; text-align: left; }
        .btn-pay { width: 100%; padding: 14px 18px; border: none; border-radius: 13px; font-weight: 800; font-size: 1rem; color: #fff; background: linear-gradient(90deg, #7c3aed, #6366f1); cursor: pointer; box-shadow: 0 10px 25px rgba(124,58,237,0.35); }
        .btn-out { display: inline-block; margin-top: 14px; color: #64748b; font-weight: 700; text-decoration: none; font-size: 0.88rem; }
    </style>
</head>
<body>
    <div class="card">
        <?php if ($status === 'pending'): ?>
            <div class="icon-circle ic-pending"><i class="fas fa-hourglass-half"></i></div>
            <h1 style="margin:0 0 8px; color:#131943; font-size:1.55rem;">Waiting for Admin Approval</h1>
            <p style="margin:0; color:#475569; font-size:0.95rem; line-height:1.5;">
                Your registration is currently under review. After a quick verification call, the Platform Admin will approve your
                <strong><?php echo $trial_days; ?>-Day Full Demo Trial</strong>.
            </p>
            <div class="info-box">
                <div class="info-row"><span>School Name</span><strong><?php echo htmlspecialchars($tenant['school_name']); ?></strong></div>
                <div class="info-row"><span>School Code</span><code><?php echo htmlspecialchars($tenant['school_code']); ?></code></div>
                <div class="info-row"><span>Principal</span><strong><?php echo htmlspecialchars($tenant['principal_name'] ?? ''); ?></strong></div>
                <div class="info-row"><span>Contact</span><strong><?php echo htmlspecialchars($tenant['phone'] ?: $tenant['email'] ?: '—'); ?></strong></div>
            </div>
            <a href="logout" class="btn-out"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
        <?php elseif ($status === 'trial'): ?>
            <div class="icon-circle" style="background:#ede9fe; color:#6d28d9;"><i class="fas fa-crown"></i></div>
            <h1 style="margin:0 0 8px; color:#131943; font-size:1.55rem;">Demo Account — One-Time Pay for Full Access</h1>
            <p style="margin:0; color:#475569; font-size:0.95rem; line-height:1.5;">
                Upgrade <strong><?php echo htmlspecialchars($tenant['school_name']); ?></strong> from Demo Trial to permanent <strong>Full Access</strong> with a single one-time payment.
            </p>

            <?php if ($pay_err !== ''): ?>
                <div class="warn-box" style="margin-top:14px;"><i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($pay_err); ?></div>
            <?php endif; ?>

            <div class="info-box">
                <div class="info-row"><span>Account Type</span><strong style="color:#b45309;">DEMO ACCOUNT</strong></div>
                <div class="info-row"><span>School Code</span><code><?php echo htmlspecialchars($tenant['school_code']); ?></code></div>
                <div class="info-row"><span>Demo Trial Ends</span><strong><?php echo $tenant['trial_ends_at'] ? date('d M Y', strtotime($tenant['trial_ends_at'])) : 'Active Trial'; ?></strong></div>
                <div class="info-row"><span>One-Time Activation Fee</span><strong style="color:#6d28d9; font-size:1.12rem;">₹<?php echo number_format($activation_amount, 2); ?></strong></div>
            </div>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <button type="submit" name="initiate_saas_payment" class="btn-pay">
                    <i class="fas fa-bolt"></i> Pay ₹<?php echo number_format($activation_amount, 0); ?> Once &amp; Unlock Full Access
                </button>
            </form>
            <a href="dashboard" class="btn-out"><i class="fas fa-arrow-left"></i> Back to Demo Dashboard</a>
        <?php elseif ($status === 'hold'): ?>
            <div class="icon-circle ic-hold"><i class="fas fa-lock"></i></div>
            <h1 style="margin:0 0 8px; color:#131943; font-size:1.55rem;">Account On Hold — Payment Required</h1>
            <p style="margin:0; color:#475569; font-size:0.95rem; line-height:1.5;">
                Your Demo Trial for <strong><?php echo htmlspecialchars($tenant['school_name']); ?></strong> has ended.
                Complete the activation payment to unlock full access immediately.
            </p>

            <?php if ($pay_err !== ''): ?>
                <div class="warn-box" style="margin-top:14px;"><i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($pay_err); ?></div>
            <?php endif; ?>

            <div class="info-box">
                <div class="info-row"><span>School Code</span><code><?php echo htmlspecialchars($tenant['school_code']); ?></code></div>
                <div class="info-row"><span>Activation Fee</span><strong style="color:#6d28d9; font-size:1.1rem;">₹<?php echo number_format($activation_amount, 2); ?></strong></div>
                <div class="info-row"><span>Trial Ended</span><strong><?php echo $tenant['trial_ends_at'] ? date('d M Y', strtotime($tenant['trial_ends_at'])) : 'Expired'; ?></strong></div>
                <div class="info-row"><span>Auto-Delete Date</span><strong style="color:#dc2626;"><?php echo $delete_date_fmt; ?> (<?php echo $days_left_delete; ?> days left)</strong></div>
            </div>

            <div class="warn-box">
                <i class="fas fa-triangle-exclamation"></i>
                If payment is not completed before <strong><?php echo $delete_date_fmt; ?></strong>, your workspace and all data will be permanently deleted (only your contact details will be retained for Admin follow-up).
            </div>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <button type="submit" name="initiate_saas_payment" class="btn-pay">
                    <i class="fas fa-credit-card"></i> Pay ₹<?php echo number_format($activation_amount, 0); ?> &amp; Continue
                </button>
            </form>
            <a href="logout" class="btn-out"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
        <?php else: ?>
            <div class="icon-circle ic-hold"><i class="fas fa-ban"></i></div>
            <h1 style="margin:0 0 8px; color:#131943; font-size:1.55rem;">Workspace <?php echo htmlspecialchars(ucfirst($status)); ?></h1>
            <p style="margin:0; color:#475569;">This school workspace is currently <?php echo htmlspecialchars($status); ?>. Please contact platform support.</p>
            <a href="logout" class="btn-out"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
        <?php endif; ?>
    </div>

    <?php if ($rzp_order_id !== ''): ?>
        <form id="rzpVerifyForm" method="POST" action="verify_saas_payment" style="display:none;">
            <input type="hidden" name="gateway" value="razorpay">
            <input type="hidden" name="razorpay_payment_id" id="rzp_payment_id">
            <input type="hidden" name="razorpay_order_id" id="rzp_order_id">
            <input type="hidden" name="razorpay_signature" id="rzp_signature">
        </form>
        <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
        <script>
            (function() {
                var options = {
                    key: <?php echo json_encode($rzp_key); ?>,
                    amount: <?php echo (int)round($activation_amount * 100); ?>,
                    currency: "INR",
                    name: "ABSS SaaS Platform",
                    description: "School Workspace Activation - <?php echo htmlspecialchars($tenant['school_code'], ENT_QUOTES); ?>",
                    order_id: <?php echo json_encode($rzp_order_id); ?>,
                    prefill: {
                        name: <?php echo json_encode($tenant['principal_name'] ?: $tenant['school_name']); ?>,
                        email: <?php echo json_encode($tenant['email'] ?: ''); ?>,
                        contact: <?php echo json_encode($tenant['phone'] ?: ''); ?>
                    },
                    handler: function(response) {
                        document.getElementById('rzp_payment_id').value = response.razorpay_payment_id;
                        document.getElementById('rzp_order_id').value = response.razorpay_order_id;
                        document.getElementById('rzp_signature').value = response.razorpay_signature;
                        document.getElementById('rzpVerifyForm').submit();
                    }
                };
                var rzp = new Razorpay(options);
                rzp.open();
            })();
        </script>
    <?php elseif ($cf_payment_session_id !== ''): ?>
        <script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
        <script>
            (function() {
                const cashfree = Cashfree({ mode: <?php echo json_encode($cf_env === 'production' ? 'production' : 'sandbox'); ?> });
                cashfree.checkout({
                    paymentSessionId: <?php echo json_encode($cf_payment_session_id); ?>,
                    redirectTarget: "_self"
                });
            })();
        </script>
    <?php endif; ?>
</body>
</html>
