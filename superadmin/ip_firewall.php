<?php
// superadmin/ip_firewall.php — Platform-Wide IP Firewall & Threat Defense Console
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../security/includes/block_engine.php';

// Expire stale blocks before reading stats
$conn->query("UPDATE ip_blocked SET is_active = 0 WHERE is_active = 1 AND expires_at <= NOW()");

$active_blocks = [];
$res = $conn->query("SELECT *, TIMESTAMPDIFF(MINUTE, NOW(), expires_at) AS mins_left FROM ip_blocked WHERE is_active = 1 AND expires_at > NOW() ORDER BY blocked_at DESC");
if ($res) {
    while ($r = $res->fetch_assoc()) $active_blocks[] = $r;
}

$expired_blocks = [];
$res2 = $conn->query("SELECT * FROM ip_blocked WHERE is_active = 0 ORDER BY blocked_at DESC LIMIT 50");
if ($res2) {
    while ($r = $res2->fetch_assoc()) $expired_blocks[] = $r;
}

$whitelist = [];
$res3 = $conn->query("SELECT * FROM ip_whitelist ORDER BY created_at DESC");
if ($res3) {
    while ($r = $res3->fetch_assoc()) $whitelist[] = $r;
}

$threat_stats = [];
$res4 = $conn->query(
    "SELECT ip_address,
            COUNT(*) AS total_requests,
            COUNT(DISTINCT request_uri) AS unique_urls,
            COALESCE(SUM(is_suspicious), 0) AS suspicious_count,
            MAX(created_at) AS last_seen
     FROM ip_threat_log
     WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
     GROUP BY ip_address
     ORDER BY unique_urls DESC, total_requests DESC
     LIMIT 30"
);
if ($res4) {
    while ($r = $res4->fetch_assoc()) $threat_stats[] = $r;
}

$total_log_count = 0;
$res5 = $conn->query("SELECT COUNT(*) AS cnt FROM ip_threat_log WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)");
if ($res5) {
    $total_log_count = (int)($res5->fetch_assoc()['cnt'] ?? 0);
}

$csrf_token = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>IP Firewall Control | Super Admin Console</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <style>
        .sim-banner {
            background: linear-gradient(135deg, #161d52 0%, #252270 100%);
            color: #ffffff;
            border-radius: 18px;
            padding: 20px 24px;
            margin-bottom: 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
        }
        .sim-banner h3 { margin: 0 0 5px; font-size: 1rem; font-weight: 800; }
        .sim-banner p { margin: 0; font-size: 0.82rem; color: #cbd5f5; max-width: 680px; }
        .sim-banner code { background: rgba(255,255,255,0.14); padding: 2px 6px; border-radius: 6px; color: #fde68a; }
        .ip-badge {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-weight: 800;
            color: #161d52;
            background: #f1f5f9;
            padding: 4px 9px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            font-size: 0.84rem;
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
                        <h1>IP Firewall &amp; Threat Defense</h1>
                        <p>Global 5-minute automated IP blocking and rapid URL scan defense across all schools</p>
                    </div>
                </div>
                <div class="sa-topbar-right">
                    <span class="sa-pill sa-pill-green"><i class="fas fa-shield-halved"></i> Defense Active</span>
                    <div class="sa-user-pill">
                        <span class="sa-user-avatar"><i class="fas fa-crown"></i></span>
                        <span><?php echo htmlspecialchars($_SESSION['super_admin_name'] ?? 'Super Admin'); ?></span>
                    </div>
                </div>
            </div>

            <div class="sim-banner">
                <div>
                    <h3><i class="fas fa-bolt" style="color:#fbbf24;"></i> Live Scanning Detection Test Simulator</h3>
                    <p>Verify the IP blocker live: simulates rapid scans to <code>/abss/serverhost/xyz</code>, triggers auto-blocking within the 60s window, and applies the 5-minute restriction.</p>
                </div>
                <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                    <input type="text" id="simIp" value="198.51.100.88" class="sa-input" style="width:165px; background:#fff;" placeholder="Test IP">
                    <button class="sa-btn sa-btn-primary" onclick="runSimulatedScan()"><i class="fas fa-play"></i> Run Test Scan</button>
                </div>
            </div>

            <div class="sa-kpi-grid">
                <div class="sa-kpi-card sa-kpi-amber">
                    <div class="sa-kpi-icon"><i class="fas fa-ban"></i></div>
                    <div>
                        <div class="sa-kpi-label">Currently Blocked</div>
                        <div class="sa-kpi-val"><?php echo count($active_blocks); ?></div>
                    </div>
                </div>
                <div class="sa-kpi-card sa-kpi-lavender">
                    <div class="sa-kpi-icon"><i class="fas fa-user-secret"></i></div>
                    <div>
                        <div class="sa-kpi-label">Suspicious IPs (1h)</div>
                        <div class="sa-kpi-val"><?php echo count($threat_stats); ?></div>
                    </div>
                </div>
                <div class="sa-kpi-card sa-kpi-sky">
                    <div class="sa-kpi-icon"><i class="fas fa-chart-line"></i></div>
                    <div>
                        <div class="sa-kpi-label">Requests Logged (1h)</div>
                        <div class="sa-kpi-val"><?php echo number_format($total_log_count); ?></div>
                    </div>
                </div>
                <div class="sa-kpi-card sa-kpi-emerald">
                    <div class="sa-kpi-icon"><i class="fas fa-shield"></i></div>
                    <div>
                        <div class="sa-kpi-label">Whitelisted IPs</div>
                        <div class="sa-kpi-val"><?php echo count($whitelist); ?></div>
                    </div>
                </div>
            </div>

            <!-- Manual IP Rule -->
            <div class="sa-card">
                <div class="sa-card-header">
                    <h2 class="sa-card-title"><i class="fas fa-sliders" style="color:#7c3aed;"></i> Enforce Manual IP Rule</h2>
                </div>
                <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end;">
                    <div style="width:190px;">
                        <label class="sa-label">Target IP Address</label>
                        <input type="text" id="manualIp" class="sa-input" placeholder="e.g. 203.0.113.45">
                    </div>
                    <div style="width:130px;">
                        <label class="sa-label">Duration (Mins)</label>
                        <input type="number" id="manualMinutes" class="sa-input" value="5" min="1" max="10080">
                    </div>
                    <div style="flex:1; min-width:220px;">
                        <label class="sa-label">Reason / Label</label>
                        <input type="text" id="manualReason" class="sa-input" value="Manual Super Admin restriction">
                    </div>
                    <button class="sa-btn" style="background:#dc2626; color:#fff;" onclick="firewallAction('block_ip', 'manual')"><i class="fas fa-ban"></i> Block IP</button>
                    <button class="sa-btn" style="background:#10b981; color:#fff;" onclick="firewallAction('whitelist_ip', 'manual')"><i class="fas fa-check"></i> Whitelist IP</button>
                </div>
            </div>

            <!-- Active Blocks -->
            <div class="sa-card">
                <div class="sa-card-header">
                    <h2 class="sa-card-title"><i class="fas fa-ban" style="color:#dc2626;"></i> Active Blocked IPs <span class="sa-pill sa-pill-red"><?php echo count($active_blocks); ?></span></h2>
                </div>
                <?php if (empty($active_blocks)): ?>
                    <p style="color:#64748b; margin:6px 0;">No IP addresses are currently blocked. Network traffic is healthy.</p>
                <?php else: ?>
                    <div class="sa-table-wrap">
                        <table class="sa-table">
                            <thead>
                                <tr>
                                    <th>Client IP</th>
                                    <th>Source</th>
                                    <th>Reason</th>
                                    <th>Blocked At</th>
                                    <th>Time Remaining</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($active_blocks as $b): $m = (int)$b['mins_left']; ?>
                                <tr>
                                    <td><span class="ip-badge"><?php echo htmlspecialchars($b['ip_address']); ?></span></td>
                                    <td><span class="sa-pill <?php echo $b['blocked_by'] === 'auto' ? 'sa-pill-red' : 'sa-pill-violet'; ?>"><?php echo ucfirst(htmlspecialchars($b['blocked_by'])); ?></span></td>
                                    <td><?php echo htmlspecialchars($b['reason']); ?></td>
                                    <td><?php echo htmlspecialchars(date('d M, H:i:s', strtotime($b['blocked_at']))); ?></td>
                                    <td><strong><?php echo $m > 0 ? "{$m} mins" : 'Expiring'; ?></strong></td>
                                    <td style="white-space:nowrap;">
                                        <button class="sa-btn sa-btn-sm" style="background:#10b981; color:#fff;" onclick="firewallAction('unblock_ip', '<?php echo htmlspecialchars($b['ip_address']); ?>')">Unblock</button>
                                        <button class="sa-btn sa-btn-sm sa-btn-outline" onclick="firewallAction('whitelist_ip', '<?php echo htmlspecialchars($b['ip_address']); ?>')">Whitelist</button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Live Threat Radar -->
            <?php if (!empty($threat_stats)): ?>
            <div class="sa-card">
                <div class="sa-card-header">
                    <h2 class="sa-card-title"><i class="fas fa-satellite-dish" style="color:#ea580c;"></i> Live Threat Radar (Last 1 Hour)</h2>
                </div>
                <div class="sa-table-wrap">
                    <table class="sa-table">
                        <thead>
                            <tr>
                                <th>Client IP</th>
                                <th>Hits</th>
                                <th>Unique URLs</th>
                                <th>Suspicious / 404</th>
                                <th>Last Seen</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $blocked_ips = array_column($active_blocks, 'ip_address');
                            foreach ($threat_stats as $t): $is_blk = in_array($t['ip_address'], $blocked_ips, true); ?>
                            <tr>
                                <td><span class="ip-badge"><?php echo htmlspecialchars($t['ip_address']); ?></span></td>
                                <td><?php echo number_format($t['total_requests']); ?></td>
                                <td><strong><?php echo (int)$t['unique_urls']; ?></strong></td>
                                <td><span class="sa-pill <?php echo (int)$t['suspicious_count'] > 0 ? 'sa-pill-amber' : 'sa-pill-slate'; ?>"><?php echo (int)$t['suspicious_count']; ?> hits</span></td>
                                <td><?php echo htmlspecialchars(date('H:i:s', strtotime($t['last_seen']))); ?></td>
                                <td><span class="sa-pill <?php echo $is_blk ? 'sa-pill-red' : 'sa-pill-green'; ?>"><?php echo $is_blk ? 'Blocked' : 'Allowed'; ?></span></td>
                                <td style="white-space:nowrap;">
                                    <?php if (!$is_blk): ?>
                                        <button class="sa-btn sa-btn-sm" style="background:#dc2626; color:#fff;" onclick="firewallAction('block_ip', '<?php echo htmlspecialchars($t['ip_address']); ?>')">Block</button>
                                    <?php else: ?>
                                        <button class="sa-btn sa-btn-sm" style="background:#10b981; color:#fff;" onclick="firewallAction('unblock_ip', '<?php echo htmlspecialchars($t['ip_address']); ?>')">Unblock</button>
                                    <?php endif; ?>
                                    <button class="sa-btn sa-btn-sm sa-btn-outline" onclick="firewallAction('whitelist_ip', '<?php echo htmlspecialchars($t['ip_address']); ?>')">Whitelist</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <!-- Whitelist & Expired History -->
            <div class="sa-grid-2">
                <div class="sa-card">
                    <div class="sa-card-header">
                        <h2 class="sa-card-title"><i class="fas fa-shield" style="color:#10b981;"></i> Trusted Whitelist <span class="sa-pill sa-pill-green"><?php echo count($whitelist); ?></span></h2>
                    </div>
                    <?php if (empty($whitelist)): ?>
                        <p style="color:#64748b; margin:6px 0;">No whitelisted IPs configured.</p>
                    <?php else: ?>
                        <div class="sa-table-wrap">
                            <table class="sa-table">
                                <thead><tr><th>IP</th><th>Label</th><th>Action</th></tr></thead>
                                <tbody>
                                    <?php foreach ($whitelist as $w): ?>
                                    <tr>
                                        <td><span class="ip-badge"><?php echo htmlspecialchars($w['ip_address']); ?></span></td>
                                        <td><?php echo htmlspecialchars($w['label']); ?></td>
                                        <td><button class="sa-btn sa-btn-sm" style="background:#dc2626; color:#fff;" onclick="firewallAction('remove_whitelist', '<?php echo htmlspecialchars($w['ip_address']); ?>')">Remove</button></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="sa-card">
                    <div class="sa-card-header">
                        <h2 class="sa-card-title"><i class="fas fa-clock-rotate-left" style="color:#64748b;"></i> Recent Historical Blocks</h2>
                    </div>
                    <?php if (empty($expired_blocks)): ?>
                        <p style="color:#64748b; margin:6px 0;">No expired or unblocked history entries yet.</p>
                    <?php else: ?>
                        <div class="sa-table-wrap">
                            <table class="sa-table">
                                <thead><tr><th>IP</th><th>Reason</th><th>Blocked</th></tr></thead>
                                <tbody>
                                    <?php foreach ($expired_blocks as $e): ?>
                                    <tr>
                                        <td><span class="ip-badge"><?php echo htmlspecialchars($e['ip_address']); ?></span></td>
                                        <td><?php echo htmlspecialchars($e['reason']); ?></td>
                                        <td><?php echo htmlspecialchars(date('d M, H:i', strtotime($e['blocked_at']))); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <script>
    const CSRF_TOKEN = '<?php echo htmlspecialchars($csrf_token); ?>';
    const AJAX_URL = '../security/ajax_firewall.php';

    function firewallAction(action, ipSource) {
        let ip = '', minutes = 5, reason = 'Manual Super Admin restriction', label = 'Trusted IP';
        if (ipSource === 'manual') {
            ip = document.getElementById('manualIp').value.trim();
            minutes = parseInt(document.getElementById('manualMinutes').value, 10) || 5;
            reason = document.getElementById('manualReason').value.trim() || reason;
            label = reason;
            if (!ip) { alert('Please enter a valid IP address.'); return; }
        } else {
            ip = ipSource;
        }
        if (!confirm('Proceed with firewall action on ' + ip + '?')) return;

        const fd = new FormData();
        fd.append('action', action);
        fd.append('ip', ip);
        fd.append('minutes', minutes);
        fd.append('reason', reason);
        fd.append('label', label);
        fd.append('csrf_token', CSRF_TOKEN);

        fetch(AJAX_URL, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                alert(data.message || 'Done');
                if (data.success) location.reload();
            })
            .catch(() => alert('Network error while processing firewall command.'));
    }

    function runSimulatedScan() {
        const testIp = document.getElementById('simIp').value.trim() || '198.51.100.88';
        if (!confirm('Run rapid URL scanning simulation for test IP: ' + testIp + '?')) return;

        const fd = new FormData();
        fd.append('action', 'simulate_test_scan');
        fd.append('test_ip', testIp);
        fd.append('csrf_token', CSRF_TOKEN);

        fetch(AJAX_URL, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                alert(data.message || 'Done');
                if (data.success) location.reload();
            })
            .catch(() => alert('Error running simulation.'));
    }
    </script>
</body>
</html>
