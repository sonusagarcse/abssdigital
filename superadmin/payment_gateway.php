<?php
// superadmin/payment_gateway.php — Global Payment Gateway Configuration (Super Admin Only)
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/tenant_helper.php';

$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_branch_gateway'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_msg = "Security token expired. Please refresh and try again.";
    } else {
        $target_tid = (int)($_POST['tenant_id'] ?? 0);
        $use_global = (int)($_POST['use_global_gateway'] ?? 0) === 1 ? 1 : 0;
        if ($target_tid > 0) {
            $u = $conn->prepare("UPDATE saas_tenants SET use_global_gateway = ? WHERE id = ?");
            if ($u) {
                $u->bind_param("ii", $use_global, $target_tid);
                $u->execute();
                $u->close();
                $success_msg = "Updated branch #$target_tid gateway mode to: " . ($use_global ? "Global Platform Gateway" : "Own Branch Razorpay");
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_gateway_settings'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_msg = "Security token expired. Please refresh and try again.";
    } else {
        $active_gw = in_array($_POST['active_payment_gateway'] ?? '', ['razorpay', 'cashfree'], true)
            ? $_POST['active_payment_gateway']
            : 'razorpay';
        savePlatformSetting('active_payment_gateway', $active_gw, $conn);

        $allowed_keys = [
            'razorpay_key_id',
            'razorpay_key_secret',
            'razorpay_webhook_secret',
            'cashfree_env',
            'cashfree_app_id',
            'cashfree_secret_key',
        ];
        if (!empty($_POST['settings']) && is_array($_POST['settings'])) {
            foreach ($allowed_keys as $k) {
                if (array_key_exists($k, $_POST['settings'])) {
                    $val = trim((string)$_POST['settings'][$k]);
                    if ($k === 'cashfree_env' && !in_array($val, ['sandbox', 'production'], true)) {
                        $val = 'sandbox';
                    }
                    savePlatformSetting($k, $val, $conn);
                }
            }
        }
        $success_msg = "Global payment gateway settings saved across all branches! Active live gateway: " . strtoupper($active_gw);
    }
}

$settings = getPlatformSettings($conn);
$active_gw = $settings['active_payment_gateway'] ?? 'razorpay';

$razorpay_key_id = $settings['razorpay_key_id'] ?? '';
$razorpay_key_secret = $settings['razorpay_key_secret'] ?? '';
$razorpay_webhook_secret = $settings['razorpay_webhook_secret'] ?? '';

$cashfree_env = $settings['cashfree_env'] ?? 'sandbox';
$cashfree_app_id = $settings['cashfree_app_id'] ?? '';
$cashfree_secret_key = $settings['cashfree_secret_key'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Payment Gateways | Super Admin Console</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <style>
        .gw-selector-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }
        .gw-radio-card {
            border: 2px solid #e2e8f0;
            border-radius: 16px;
            padding: 18px 20px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            background: #f8fafc;
            transition: all 0.18s ease;
        }
        .gw-radio-card.selected {
            border-color: #7c3aed;
            background: linear-gradient(145deg, #f5f3ff 0%, #eef2ff 100%);
            box-shadow: 0 8px 20px rgba(109, 74, 255, 0.12);
        }
        .gw-badge-live {
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 800;
            background: #dcfce7;
            color: #166534;
        }
        .gw-badge-idle {
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            background: #e2e8f0;
            color: #475569;
        }
        .secret-wrap {
            position: relative;
        }
        .secret-wrap .sa-input {
            padding-right: 42px;
        }
        .secret-eye {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #64748b;
            cursor: pointer;
            padding: 5px;
        }
        @media (max-width: 760px) {
            .gw-selector-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="sa-layout">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <main class="sa-main">
            <div class="sa-topbar">
                <div class="sa-topbar-left">
                    <button type="button" class="sa-menu-btn" onclick="toggleSaSidebar()"><i class="fas fa-bars"></i></button>
                    <div class="sa-page-heading">
                        <h1>Global Payment Gateways</h1>
                        <p>Platform-wide Razorpay &amp; Cashfree PG v3 credentials inherited by all schools</p>
                    </div>
                </div>
                <div class="sa-topbar-right">
                    <span class="sa-pill sa-pill-violet">Live: <?php echo strtoupper(htmlspecialchars($active_gw)); ?></span>
                    <div class="sa-user-pill">
                        <span class="sa-user-avatar"><i class="fas fa-crown"></i></span>
                        <span><?php echo htmlspecialchars($_SESSION['super_admin_name'] ?? 'Super Admin'); ?></span>
                    </div>
                </div>
            </div>

            <?php if ($success_msg): ?>
                <div class="sa-alert sa-alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="sa-alert sa-alert-error"><i class="fas fa-circle-exclamation"></i> <?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(get_csrf_token()); ?>">

                <div class="sa-card">
                    <div class="sa-card-header">
                        <h2 class="sa-card-title"><i class="fas fa-toggle-on" style="color:#7c3aed;"></i> Active Live Gateway</h2>
                        <small style="color:#64748b;">Select which gateway handles Parent Fee, Admission &amp; PYQ online checkouts</small>
                    </div>
                    <div class="gw-selector-grid">
                        <label class="gw-radio-card <?php echo $active_gw === 'razorpay' ? 'selected' : ''; ?>" onclick="selectGw(this)">
                            <div style="display:flex; align-items:center; gap:12px;">
                                <input type="radio" name="active_payment_gateway" value="razorpay" <?php echo $active_gw === 'razorpay' ? 'checked' : ''; ?> style="width:18px; height:18px; accent-color:#7c3aed;">
                                <div>
                                    <div style="font-weight:800; color:#161d52; font-size:0.98rem;">Razorpay</div>
                                    <div style="font-size:0.78rem; color:#64748b;">UPI, Cards, NetBanking &amp; Auto Webhooks</div>
                                </div>
                            </div>
                            <span class="<?php echo $active_gw === 'razorpay' ? 'gw-badge-live' : 'gw-badge-idle'; ?>">
                                <?php echo $active_gw === 'razorpay' ? 'ACTIVE' : 'STANDBY'; ?>
                            </span>
                        </label>

                        <label class="gw-radio-card <?php echo $active_gw === 'cashfree' ? 'selected' : ''; ?>" onclick="selectGw(this)">
                            <div style="display:flex; align-items:center; gap:12px;">
                                <input type="radio" name="active_payment_gateway" value="cashfree" <?php echo $active_gw === 'cashfree' ? 'checked' : ''; ?> style="width:18px; height:18px; accent-color:#7c3aed;">
                                <div>
                                    <div style="font-weight:800; color:#161d52; font-size:0.98rem;">Cashfree Payments</div>
                                    <div style="font-size:0.78rem; color:#64748b;">Cashfree PG v3 Drop-in &amp; Instant Settlement</div>
                                </div>
                            </div>
                            <span class="<?php echo $active_gw === 'cashfree' ? 'gw-badge-live' : 'gw-badge-idle'; ?>">
                                <?php echo $active_gw === 'cashfree' ? 'ACTIVE' : 'STANDBY'; ?>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="sa-grid-2">
                    <div class="sa-card">
                        <div class="sa-card-header">
                            <h2 class="sa-card-title"><i class="fas fa-bolt" style="color:#2563eb;"></i> Razorpay API Credentials</h2>
                        </div>
                        <div style="margin-bottom:14px;">
                            <label class="sa-label" for="razorpay_key_id">Razorpay Key ID</label>
                            <div class="secret-wrap">
                                <input class="sa-input" type="password" name="settings[razorpay_key_id]" id="razorpay_key_id" value="<?php echo htmlspecialchars($razorpay_key_id); ?>" placeholder="rzp_test_... or rzp_live_..." autocomplete="off">
                                <button type="button" class="secret-eye" onclick="toggleSecret('razorpay_key_id', this)"><i class="fas fa-eye"></i></button>
                            </div>
                        </div>
                        <div style="margin-bottom:14px;">
                            <label class="sa-label" for="razorpay_key_secret">Razorpay Key Secret</label>
                            <div class="secret-wrap">
                                <input class="sa-input" type="password" name="settings[razorpay_key_secret]" id="razorpay_key_secret" value="<?php echo htmlspecialchars($razorpay_key_secret); ?>" placeholder="Enter Razorpay Key Secret" autocomplete="off">
                                <button type="button" class="secret-eye" onclick="toggleSecret('razorpay_key_secret', this)"><i class="fas fa-eye"></i></button>
                            </div>
                        </div>
                        <div>
                            <label class="sa-label" for="razorpay_webhook_secret">Razorpay Webhook Secret</label>
                            <div class="secret-wrap">
                                <input class="sa-input" type="password" name="settings[razorpay_webhook_secret]" id="razorpay_webhook_secret" value="<?php echo htmlspecialchars($razorpay_webhook_secret); ?>" placeholder="Enter Webhook Secret" autocomplete="off">
                                <button type="button" class="secret-eye" onclick="toggleSecret('razorpay_webhook_secret', this)"><i class="fas fa-eye"></i></button>
                            </div>
                        </div>
                    </div>

                    <div class="sa-card">
                        <div class="sa-card-header">
                            <h2 class="sa-card-title"><i class="fas fa-wallet" style="color:#059669;"></i> Cashfree PG v3 Credentials</h2>
                        </div>
                        <div style="margin-bottom:14px;">
                            <label class="sa-label" for="cashfree_env">Environment Mode</label>
                            <select class="sa-select" id="cashfree_env" name="settings[cashfree_env]">
                                <option value="sandbox" <?php echo $cashfree_env === 'sandbox' ? 'selected' : ''; ?>>Sandbox (Testing)</option>
                                <option value="production" <?php echo $cashfree_env === 'production' ? 'selected' : ''; ?>>Production (Live Money)</option>
                            </select>
                        </div>
                        <div style="margin-bottom:14px;">
                            <label class="sa-label" for="cashfree_app_id">Cashfree App ID (Client ID)</label>
                            <div class="secret-wrap">
                                <input class="sa-input" type="password" name="settings[cashfree_app_id]" id="cashfree_app_id" value="<?php echo htmlspecialchars($cashfree_app_id); ?>" placeholder="Enter Cashfree App ID" autocomplete="off">
                                <button type="button" class="secret-eye" onclick="toggleSecret('cashfree_app_id', this)"><i class="fas fa-eye"></i></button>
                            </div>
                        </div>
                        <div>
                            <label class="sa-label" for="cashfree_secret_key">Cashfree Secret Key</label>
                            <div class="secret-wrap">
                                <input class="sa-input" type="password" name="settings[cashfree_secret_key]" id="cashfree_secret_key" value="<?php echo htmlspecialchars($cashfree_secret_key); ?>" placeholder="Enter Cashfree Secret Key" autocomplete="off">
                                <button type="button" class="secret-eye" onclick="toggleSecret('cashfree_secret_key', this)"><i class="fas fa-eye"></i></button>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="display:flex; justify-content:flex-end; margin-bottom:26px;">
                    <button type="submit" name="save_gateway_settings" class="sa-btn sa-btn-primary">
                        <i class="fas fa-save"></i> Save Global Gateway Settings
                    </button>
                </div>
            </form>

            <!-- Per-Branch Payment Gateway Assignment -->
            <div class="sa-card">
                <div class="sa-card-header">
                    <h2 class="sa-card-title"><i class="fas fa-code-branch" style="color:#6366f1;"></i> Branch Gateway Control (Own Razorpay vs Global Gateway)</h2>
                </div>
                <p style="font-size:0.84rem; color:#64748b; margin-top:-6px; margin-bottom:14px;">
                    By default every branch uses <strong>Own Razorpay</strong> (their own credentials set under <code>/branch/payment_gateway</code>). Switch any branch to <strong>Global Gateway</strong> to process their student fees through your centralized Razorpay / Cashfree account.
                </p>
                <div style="overflow-x:auto;">
                    <table style="width:100%; border-collapse:collapse; font-size:0.88rem;">
                        <thead>
                            <tr style="border-bottom:2px solid #e2e8f0; text-align:left; color:#475569;">
                                <th style="padding:10px 12px;">Branch / School</th>
                                <th style="padding:10px 12px;">Own Razorpay Key</th>
                                <th style="padding:10px 12px;">Active Mode</th>
                                <th style="padding:10px 12px; text-align:right;">Switch Mode</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $branches_q = $conn->query("
                                SELECT t.id, t.school_code, t.school_name, t.branch_name, t.use_global_gateway,
                                       ts.setting_value AS own_rzp_key
                                FROM saas_tenants t
                                LEFT JOIN tenant_settings ts ON ts.tenant_id = t.id AND ts.setting_key = 'razorpay_key_id'
                                ORDER BY t.id ASC
                            ");
                            if ($branches_q):
                                while ($br = $branches_q->fetch_assoc()):
                                    $is_glob = (int)($br['use_global_gateway'] ?? 0) === 1;
                                    $has_own = !empty(trim((string)($br['own_rzp_key'] ?? '')));
                            ?>
                            <tr style="border-bottom:1px solid #f1f5f9;">
                                <td style="padding:12px;">
                                    <strong style="color:#161d52;"><?php echo htmlspecialchars($br['branch_name'] ?: $br['school_name']); ?></strong>
                                    <div style="font-size:0.74rem; color:#64748b;"><?php echo htmlspecialchars($br['school_code']); ?> &bull; <?php echo htmlspecialchars($br['school_name']); ?></div>
                                </td>
                                <td style="padding:12px; font-family:monospace; font-size:0.8rem;">
                                    <?php if ($has_own): ?>
                                        <span style="color:#15803d; font-weight:700;"><?php echo htmlspecialchars(substr($br['own_rzp_key'], 0, 14) . '...'); ?></span>
                                    <?php else: ?>
                                        <span style="color:#94a3b8;">Not set yet</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding:12px;">
                                    <?php if ($is_glob): ?>
                                        <span style="background:#ede9fe; color:#6d28d9; padding:4px 10px; border-radius:999px; font-size:0.76rem; font-weight:800;"><i class="fas fa-globe"></i> Global Gateway</span>
                                    <?php else: ?>
                                        <span style="background:#dcfce7; color:#15803d; padding:4px 10px; border-radius:999px; font-size:0.76rem; font-weight:800;"><i class="fas fa-building"></i> Own Razorpay (Default)</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding:12px; text-align:right;">
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(get_csrf_token()); ?>">
                                        <input type="hidden" name="tenant_id" value="<?php echo (int)$br['id']; ?>">
                                        <input type="hidden" name="use_global_gateway" value="<?php echo $is_glob ? '0' : '1'; ?>">
                                        <button type="submit" name="toggle_branch_gateway" class="sa-btn-ghost" style="padding:7px 14px; font-size:0.78rem; cursor:pointer;">
                                            <i class="fas fa-right-left"></i> <?php echo $is_glob ? 'Use Own Razorpay' : 'Use Global Gateway'; ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php
                                endwhile;
                            endif;
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <script>
        function toggleSecret(id, btn) {
            var input = document.getElementById(id);
            var icon = btn.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }
        function selectGw(card) {
            document.querySelectorAll('.gw-radio-card').forEach(function (el) {
                el.classList.remove('selected');
            });
            card.classList.add('selected');
        }
    </script>
</body>
</html>
