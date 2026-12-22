<?php
// superadmin/archived_contacts.php — Contact Details Retained from Auto-Deleted Unpaid Trial Accounts
require_once __DIR__ . '/includes/auth.php';

$msg = '';
if (isset($_GET['remove']) && is_numeric($_GET['remove'])) {
    $rid = (int)$_GET['remove'];
    $del = $conn->prepare("DELETE FROM saas_archived_contacts WHERE id = ?");
    if ($del) {
        $del->bind_param("i", $rid);
        $del->execute();
        $del->close();
        $msg = "Archived contact record removed.";
    }
}

$search = trim((string)($_GET['q'] ?? ''));
if ($search !== '') {
    $like = '%' . $search . '%';
    $stmt = $conn->prepare("
        SELECT * FROM saas_archived_contacts
        WHERE school_name LIKE ? OR branch_name LIKE ? OR principal_name LIKE ? OR phone LIKE ? OR email LIKE ? OR school_code LIKE ?
        ORDER BY deleted_at DESC
    ");
    $stmt->bind_param("ssssss", $like, $like, $like, $like, $like, $like);
    $stmt->execute();
    $contacts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $contacts = $conn->query("SELECT * FROM saas_archived_contacts ORDER BY deleted_at DESC")->fetch_all(MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Archived Contacts | Super Admin Console</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <style>
        .panel { background: #fff; border-radius: 20px; border: 1px solid #e5eaf5; padding: 24px; box-shadow: 0 10px 26px rgba(15,23,66,0.05); }
        .panel table { width: 100%; border-collapse: collapse; }
        .panel th { text-align: left; padding: 12px 14px; font-size: 0.76rem; text-transform: uppercase; color: #64748b; background: #f8fafd; border-bottom: 2px solid #e6ebf5; }
        .panel td { padding: 14px; border-bottom: 1px solid #f1f5f9; font-size: 0.88rem; vertical-align: middle; }
        .search-bar { display: flex; gap: 10px; margin-bottom: 18px; flex-wrap: wrap; }
        .search-bar input { flex: 1; min-width: 220px; padding: 10px 14px; border: 1.5px solid #cbd5e1; border-radius: 11px; font-family: inherit; font-weight: 600; }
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
                        <h1>Archived School Contacts</h1>
                        <p>Contact details preserved after unpaid hold accounts &amp; workspace data are automatically deleted</p>
                    </div>
                </div>
                <div class="sa-topbar-right">
                    <a href="dashboard" class="sa-btn sa-btn-outline sa-btn-sm"><i class="fas fa-arrow-left"></i> Back to Schools</a>
                </div>
            </div>

            <?php if ($msg): ?>
                <div class="sa-alert sa-alert-success"><?php echo htmlspecialchars($msg); ?></div>
            <?php endif; ?>

            <div class="panel">
                <form method="GET" class="search-bar">
                    <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search by school, principal, phone, email or code...">
                    <button type="submit" class="sa-btn sa-btn-primary"><i class="fas fa-search"></i> Search</button>
                    <?php if ($search !== ''): ?>
                        <a href="archived_contacts" class="sa-btn sa-btn-outline">Reset</a>
                    <?php endif; ?>
                </form>

                <div style="overflow-x:auto;">
                    <table>
                        <thead>
                            <tr>
                                <th>School &amp; Branch</th>
                                <th>Principal</th>
                                <th>Contact Details</th>
                                <th>Timeline</th>
                                <th>Reason</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($contacts)): ?>
                                <tr>
                                    <td colspan="6" style="text-align:center; padding:34px; color:#64748b;">
                                        No archived contacts yet. Contact details of auto-deleted unpaid hold accounts will appear here.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($contacts as $c): ?>
                                <tr>
                                    <td>
                                        <strong style="color:#131943;"><?php echo htmlspecialchars($c['school_name']); ?></strong>
                                        <div style="font-size:0.78rem; color:#6d28d9;">
                                            <?php echo htmlspecialchars($c['branch_name'] ?: 'Main Branch'); ?> &bull;
                                            <code><?php echo htmlspecialchars($c['school_code'] ?: '—'); ?></code>
                                        </div>
                                        <?php if (!empty($c['address'])): ?>
                                            <div style="font-size:0.75rem; color:#64748b; margin-top:2px;"><?php echo htmlspecialchars($c['address']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?php echo htmlspecialchars($c['principal_name'] ?: '—'); ?></strong></td>
                                    <td>
                                        <?php if (!empty($c['phone'])): ?>
                                            <div><i class="fas fa-phone" style="color:#16a34a;"></i> <a href="tel:<?php echo htmlspecialchars($c['phone']); ?>" style="color:#131943; font-weight:700; text-decoration:none;"><?php echo htmlspecialchars($c['phone']); ?></a></div>
                                        <?php endif; ?>
                                        <?php if (!empty($c['email'])): ?>
                                            <div style="font-size:0.82rem;"><i class="fas fa-envelope" style="color:#6366f1;"></i> <a href="mailto:<?php echo htmlspecialchars($c['email']); ?>" style="color:#475569; text-decoration:none;"><?php echo htmlspecialchars($c['email']); ?></a></div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-size:0.78rem; color:#475569;">
                                        <div>Reg: <?php echo $c['registered_at'] ? date('d M Y', strtotime($c['registered_at'])) : '—'; ?></div>
                                        <div>Trial End: <?php echo $c['trial_ended_at'] ? date('d M Y', strtotime($c['trial_ended_at'])) : '—'; ?></div>
                                        <div style="color:#dc2626; font-weight:700;">Deleted: <?php echo date('d M Y', strtotime($c['deleted_at'])); ?></div>
                                    </td>
                                    <td style="font-size:0.8rem; color:#64748b;"><?php echo htmlspecialchars($c['notes'] ?: '—'); ?></td>
                                    <td>
                                        <a href="?remove=<?php echo (int)$c['id']; ?>" onclick="return confirm('Remove this archived contact permanently?');" style="padding:6px 10px; border-radius:8px; background:#fee2e2; color:#dc2626; text-decoration:none; font-size:0.76rem; font-weight:700;">Remove</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
