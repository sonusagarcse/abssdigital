<?php
// superadmin/banners.php — Manage Branch Dashboard Hero Banner Slider
require_once __DIR__ . '/includes/auth.php';

$msg = '';
$err = '';
$upload_dir = __DIR__ . '/../uploads/banners/';
if (!is_dir($upload_dir)) {
    @mkdir($upload_dir, 0755, true);
}

// Toggle Active Status
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $bid = (int)$_GET['toggle'];
    $conn->query("UPDATE dashboard_banners SET is_active = IF(is_active = 1, 0, 1) WHERE id = $bid");
    $msg = "Banner visibility updated.";
}

// Delete Banner
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $bid = (int)$_GET['delete'];
    $bq = $conn->prepare("SELECT image_path FROM dashboard_banners WHERE id = ? LIMIT 1");
    if ($bq) {
        $bq->bind_param("i", $bid);
        $bq->execute();
        if ($br = $bq->get_result()->fetch_assoc()) {
            if (!empty($br['image_path'])) {
                $abs = __DIR__ . '/../' . ltrim($br['image_path'], '/');
                if (is_file($abs)) @unlink($abs);
            }
        }
        $bq->close();
    }
    $del = $conn->prepare("DELETE FROM dashboard_banners WHERE id = ?");
    if ($del) {
        $del->bind_param("i", $bid);
        $del->execute();
        $del->close();
        $msg = "Banner slide deleted.";
    }
}

// Add New Banner Slide
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_banner'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $err = "Security token expired. Please refresh and try again.";
    } else {
        $title = trim((string)($_POST['title'] ?? 'Dashboard Banner'));
        $subtitle = '';
        $badge = '';
        $cta_label = '';
        $cta_url = '';
        $sort_order = (int)($_POST['sort_order'] ?? 0);
        $is_active = !empty($_POST['is_active']) ? 1 : 0;
        $img_path = '';

        if (!empty($_FILES['banner_image']['name']) && $_FILES['banner_image']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['banner_image']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) && $_FILES['banner_image']['size'] <= 5 * 1024 * 1024) {
                $fname = 'banner_' . time() . '_' . random_int(100, 999) . '.' . $ext;
                if (move_uploaded_file($_FILES['banner_image']['tmp_name'], $upload_dir . $fname)) {
                    $img_path = 'uploads/banners/' . $fname;
                }
            } else {
                $err = "Banner image must be JPG, PNG, or WEBP (max 5MB).";
            }
        } else {
            $err = "Please upload a banner image.";
        }

        if ($err === '') {
            $ins = $conn->prepare("
                INSERT INTO dashboard_banners (title, subtitle, badge_text, cta_label, cta_url, image_path, sort_order, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($ins) {
                $ins->bind_param("ssssssii", $title, $subtitle, $badge, $cta_label, $cta_url, $img_path, $sort_order, $is_active);
                if ($ins->execute()) {
                    $msg = "Banner slide added! It will appear on all Branch Dashboards.";
                } else {
                    $err = "Database error: " . $ins->error;
                }
                $ins->close();
            }
        }
    }
}

$banners = [];
$bres = $conn->query("SELECT * FROM dashboard_banners ORDER BY sort_order ASC, id DESC");
if ($bres) {
    $banners = $bres->fetch_all(MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Dashboard Banners | Super Admin Console</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <style>
        .bn-grid { display: grid; grid-template-columns: minmax(0, 380px) minmax(0, 1fr); gap: 22px; }
        @media (max-width: 980px) { .bn-grid { grid-template-columns: 1fr; } }
        .panel { background: #fff; border-radius: 20px; border: 1px solid #e5eaf5; padding: 22px; box-shadow: 0 10px 26px rgba(15,23,66,0.05); }
        .fg { margin-bottom: 13px; }
        .fg label { display: block; font-size: 0.74rem; font-weight: 800; text-transform: uppercase; color: #334155; margin-bottom: 5px; }
        .fg input, .fg textarea { width: 100%; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-family: inherit; font-weight: 600; font-size: 0.9rem; }
        .banner-item { display: flex; gap: 14px; align-items: center; padding: 14px; border: 1px solid #e5eaf5; border-radius: 14px; margin-bottom: 12px; flex-wrap: wrap; }
        .banner-thumb { width: 150px; height: 78px; border-radius: 10px; object-fit: cover; background: linear-gradient(120deg, #e0e7ff, #f5f3ff); flex-shrink: 0; }
        .badge-on { background: #dcfce7; color: #15803d; padding: 3px 9px; border-radius: 999px; font-size: 0.72rem; font-weight: 800; }
        .badge-off { background: #f1f5f9; color: #64748b; padding: 3px 9px; border-radius: 999px; font-size: 0.72rem; font-weight: 800; }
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
                        <h1>Dashboard Banner Slider</h1>
                        <p>Upload &amp; manage promotional / announcement banner slides shown on every Branch Dashboard</p>
                    </div>
                </div>
            </div>

            <?php if ($msg): ?>
                <div class="sa-alert sa-alert-success"><?php echo htmlspecialchars($msg); ?></div>
            <?php endif; ?>
            <?php if ($err): ?>
                <div class="sa-alert sa-alert-error"><?php echo htmlspecialchars($err); ?></div>
            <?php endif; ?>

            <div class="bn-grid">
                <div class="panel">
                    <h3 style="margin:0 0 16px; color:#131943;"><i class="fas fa-plus-circle" style="color:#7c3aed;"></i> Add Banner Slide</h3>
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(get_csrf_token()); ?>">
                        <div class="fg">
                            <label>Banner Image (JPG/PNG/WEBP) *</label>
                            <input type="file" name="banner_image" accept="image/*" required>
                            <small style="display:block; margin-top:5px; color:#64748b; font-size:0.74rem; line-height:1.4;">
                                Recommended size: <strong>1200 &times; 300 px</strong> (or <strong>1600 &times; 400 px</strong>, 4:1 wide ratio) &bull; Max <strong>5 MB</strong>. Image-only slide (no text overlay).
                            </small>
                        </div>
                        <div style="display:grid; grid-template-columns:2fr 1fr; gap:10px;">
                            <div class="fg">
                                <label>Label (Admin Reference Only)</label>
                                <input type="text" name="title" placeholder="e.g. Admission Banner 1">
                            </div>
                            <div class="fg">
                                <label>Sort Order</label>
                                <input type="number" name="sort_order" value="0">
                            </div>
                        </div>
                        <label style="display:flex; align-items:center; gap:8px; font-size:0.84rem; font-weight:700; margin-bottom:14px; cursor:pointer;">
                            <input type="checkbox" name="is_active" value="1" checked> Active (Show on Branch Dashboards)
                        </label>
                        <button type="submit" name="save_banner" class="sa-btn sa-btn-primary" style="width:100%; justify-content:center;">
                            <i class="fas fa-upload"></i> Add Banner Slide
                        </button>
                    </form>
                </div>

                <div class="panel">
                    <h3 style="margin:0 0 16px; color:#131943;"><i class="fas fa-images" style="color:#7c3aed;"></i> Active &amp; Saved Slides (<?php echo count($banners); ?>)</h3>
                    <?php if (empty($banners)): ?>
                        <div style="text-align:center; padding:38px 16px; color:#94a3b8; font-weight:600;">
                            <i class="fas fa-panorama" style="font-size:2.4rem; margin-bottom:10px; opacity:0.4;"></i>
                            <p style="margin:0;">No custom slides yet. Branch dashboards currently show the default Welcome Banner.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($banners as $b): ?>
                        <div class="banner-item">
                            <?php if (!empty($b['image_path'])): ?>
                                <img src="../<?php echo htmlspecialchars(ltrim($b['image_path'], '/')); ?>" alt="Slide" class="banner-thumb">
                            <?php else: ?>
                                <div class="banner-thumb" style="display:flex; align-items:center; justify-content:center; color:#6366f1; font-size:1.5rem;"><i class="fas fa-image"></i></div>
                            <?php endif; ?>
                            <div style="flex:1; min-width:180px;">
                                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                    <strong style="color:#131943; font-size:0.96rem;"><?php echo htmlspecialchars($b['title']); ?></strong>
                                    <span class="<?php echo !empty($b['is_active']) ? 'badge-on' : 'badge-off'; ?>"><?php echo !empty($b['is_active']) ? 'ACTIVE' : 'HIDDEN'; ?></span>
                                    <small style="color:#64748b; font-weight:700;">Order: <?php echo (int)$b['sort_order']; ?></small>
                                </div>
                                <?php if (!empty($b['subtitle'])): ?>
                                    <div style="font-size:0.82rem; color:#475569; margin-top:3px;"><?php echo htmlspecialchars($b['subtitle']); ?></div>
                                <?php endif; ?>
                                <div style="margin-top:8px; display:flex; gap:8px; flex-wrap:wrap;">
                                    <a href="?toggle=<?php echo (int)$b['id']; ?>" class="sa-btn sa-btn-outline sa-btn-sm"><?php echo !empty($b['is_active']) ? 'Hide' : 'Show'; ?></a>
                                    <a href="?delete=<?php echo (int)$b['id']; ?>" onclick="return confirm('Delete this banner slide?');" style="padding:5px 11px; border-radius:8px; background:#fee2e2; color:#dc2626; font-size:0.78rem; font-weight:800; text-decoration:none;">Delete</a>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
