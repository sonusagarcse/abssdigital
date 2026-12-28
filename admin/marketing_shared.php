<?php
// admin/marketing_shared.php — Branch Marketing Kit Viewer (Images with Dynamic Poster Generator, Videos, Audio + Drive Links)
require_once __DIR__ . '/includes/auth.php';

$mk_type = in_array($MK_TYPE ?? 'image', ['image', 'video', 'audio'], true) ? $MK_TYPE : 'image';
$meta_map = [
    'image' => [
        'title' => 'Marketing Kit — Images & Posters',
        'sub'   => 'Ready-to-share posters automatically personalized with your School Name, Email & Mobile.',
        'icon'  => 'fa-image',
        'color' => '#7c3aed',
        'bg'    => '#f5f3ff',
        'drive_key' => 'marketing_drive_image',
    ],
    'video' => [
        'title' => 'Marketing Kit — Videos',
        'sub'   => 'Promotional and admission campaign videos shared for your school.',
        'icon'  => 'fa-video',
        'color' => '#2563eb',
        'bg'    => '#eff6ff',
        'drive_key' => 'marketing_drive_video',
    ],
    'audio' => [
        'title' => 'Marketing Kit — Audio',
        'sub'   => 'Admission jingles, voice-overs, and announcement audio clips.',
        'icon'  => 'fa-headphones',
        'color' => '#059669',
        'bg'    => '#ecfdf5',
        'drive_key' => 'marketing_drive_audio',
    ],
];
$meta = $meta_map[$mk_type];

function mk_branch_youtube_id(string $url): ?string {
    if ($url === '') return null;
    if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~i', $url, $m)) {
        return $m[1];
    }
    return null;
}

// Fetch Logged-in Branch's Dynamic School Name, Address, Email & Mobile
// Priority: saas_tenants -> tenant_settings -> settings (for main branch id=1)
$branch_school_name = 'ABSS School';
$branch_address     = '';
$branch_email       = '';
$branch_mobile      = '';
$tid = (int)($current_tid ?? ($_SESSION['tenant_id'] ?? 1));
if ($tid > 0) {
    try {
        $tq = $conn->prepare("SELECT school_name, address, school_email, email, phone, principal_mobile FROM saas_tenants WHERE id = ? LIMIT 1");
        if ($tq) {
            $tq->bind_param("i", $tid);
            $tq->execute();
            $tres = $tq->get_result();
            if ($tres && ($tr = $tres->fetch_assoc())) {
                if (!empty($tr['school_name'])) $branch_school_name = trim((string)$tr['school_name']);
                $branch_address = trim((string)($tr['address'] ?? ''));
                $branch_email   = trim((string)($tr['school_email'] ?: $tr['email'] ?: ''));
                $branch_mobile  = trim((string)($tr['phone'] ?: $tr['principal_mobile'] ?: ''));
            }
            $tq->close();
        }
    } catch (Throwable $e) {
        error_log('marketing_shared saas_tenants lookup error: ' . $e->getMessage());
    }

    // Fallback to tenant_settings if any field is empty
    if ($branch_email === '' || $branch_mobile === '' || $branch_address === '' || $branch_school_name === 'ABSS School') {
        try {
            $tsq = $conn->prepare("SELECT setting_key, setting_value FROM tenant_settings WHERE tenant_id = ? AND setting_key IN ('school_name', 'school_address', 'school_email', 'school_phone')");
            if ($tsq) {
                $tsq->bind_param("i", $tid);
                $tsq->execute();
                $tsr = $tsq->get_result();
                if ($tsr) {
                    while ($row = $tsr->fetch_assoc()) {
                        $val = trim((string)($row['setting_value'] ?? ''));
                        if ($val === '') continue;
                        if ($row['setting_key'] === 'school_name' && $branch_school_name === 'ABSS School') $branch_school_name = $val;
                        if ($row['setting_key'] === 'school_address' && $branch_address === '') $branch_address = $val;
                        if ($row['setting_key'] === 'school_email' && $branch_email === '') $branch_email = $val;
                        if ($row['setting_key'] === 'school_phone' && $branch_mobile === '') $branch_mobile = $val;
                    }
                }
                $tsq->close();
            }
        } catch (Throwable $e) {
            error_log('marketing_shared tenant_settings lookup error: ' . $e->getMessage());
        }
    }

    // Final fallback to global settings table (for main branch id=1 or missing values)
    if ($tid === 1 && ($branch_email === '' || $branch_mobile === '' || $branch_address === '' || $branch_school_name === 'ABSS School')) {
        try {
            $gsr = $conn->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('school_name', 'address', 'contact_address', 'email', 'contact_email', 'phone', 'contact_phone')");
            if ($gsr) {
                $gmap = [];
                while ($row = $gsr->fetch_assoc()) {
                    $gmap[$row['setting_key']] = trim((string)($row['setting_value'] ?? ''));
                }
                if ($branch_school_name === 'ABSS School' && !empty($gmap['school_name'])) $branch_school_name = $gmap['school_name'];
                if ($branch_address === '') $branch_address = $gmap['address'] ?? ($gmap['contact_address'] ?? '');
                if ($branch_email === '')   $branch_email   = !empty($gmap['email']) ? $gmap['email'] : ($gmap['contact_email'] ?? '');
                if ($branch_mobile === '')  $branch_mobile  = !empty($gmap['phone']) ? $gmap['phone'] : ($gmap['contact_phone'] ?? '');
            }
        } catch (Throwable $e) {
            error_log('marketing_shared settings fallback error: ' . $e->getMessage());
        }
    }
}

// Fetch Shared Drive Folder Link for this category
$category_drive_link = '';
$dq = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1");
if ($dq) {
    $dq->bind_param("s", $meta['drive_key']);
    $dq->execute();
    if ($dr = $dq->get_result()->fetch_assoc()) {
        $category_drive_link = trim((string)($dr['setting_value'] ?? ''));
    }
    $dq->close();
}

$filter_school = trim((string)($_GET['school'] ?? ''));
$filter_q      = trim((string)($_GET['q'] ?? ''));

$schools = [];
$items = [];
$chk = $conn->query("SHOW TABLES LIKE 'marketing_resources'");
if ($chk && $chk->num_rows > 0) {
    $sq = $conn->prepare("SELECT DISTINCT target_school FROM marketing_resources WHERE resource_type = ? AND is_active = 1 AND target_school IS NOT NULL AND target_school != '' ORDER BY target_school ASC");
    if ($sq) {
        $sq->bind_param("s", $mk_type);
        $sq->execute();
        $res = $sq->get_result();
        while ($r = $res->fetch_assoc()) {
            if ($r['target_school'] !== 'All Schools') $schools[] = $r['target_school'];
        }
        $sq->close();
    }

    $sql = "SELECT * FROM marketing_resources WHERE resource_type = ? AND is_active = 1";
    $types = "s";
    $params = [$mk_type];
    if ($filter_school !== '' && $filter_school !== 'All Schools') {
        $sql .= " AND (target_school = ? OR target_school = 'All Schools')";
        $types .= "s";
        $params[] = $filter_school;
    }
    if ($filter_q !== '') {
        $like = '%' . $filter_q . '%';
        $sql .= " AND (title LIKE ? OR description LIKE ?)";
        $types .= "ss";
        $params[] = $like;
        $params[] = $like;
    }
    $sql .= " ORDER BY created_at DESC, id DESC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $items[] = $row;
        }
        $stmt->close();
    }
}

$default_cfg = [
    'show_name' => 1, 'show_address' => 1, 'show_email' => 1, 'show_mobile' => 1,
    'name_x' => 50, 'name_y' => 76, 'name_w' => 84,
    'address_x' => 50, 'address_y' => 84, 'address_w' => 84,
    'email_x' => 28, 'email_y' => 92, 'email_w' => 44,
    'mobile_x' => 76, 'mobile_y' => 92, 'mobile_w' => 36,
    'font_size' => 18, 'font_family' => 'Plus Jakarta Sans', 'font_weight' => '800', 'text_transform' => 'none', 'letter_spacing' => 0, 'border_radius' => 6, 'text_shadow' => 0, 'text_color' => '#ffffff', 'bg_color' => '#0f172a', 'use_bg' => 1,
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($meta['title']); ?> | ABSS Portal</title>
    <?php include 'includes/head_css.php'; ?>
    <?php if ($mk_type === 'image'): ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Merriweather:wght@700;900&family=Montserrat:wght@600;700;800;900&family=Oswald:wght@500;600;700&family=Playfair+Display:wght@600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Poppins:wght@500;600;700;800;900&family=Roboto+Slab:wght@600;700;800&display=swap" rel="stylesheet">
    <?php endif; ?>
    <style>
        .mk-wrap { max-width: 1260px; margin: 0 auto; }
        .mk-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; margin-bottom: 18px; }
        .mk-title-box { display: flex; align-items: center; gap: 14px; }
        .mk-icon-badge {
            width: 48px; height: 48px; border-radius: 14px;
            background: <?php echo $meta['bg']; ?>; color: <?php echo $meta['color']; ?>;
            display: flex; align-items: center; justify-content: center; font-size: 1.35rem; flex-shrink: 0;
        }
        .mk-drive-banner {
            background: linear-gradient(135deg, #eff6ff 0%, #f5f3ff 100%);
            border: 1px solid #bfdbfe; border-radius: 14px; padding: 13px 18px;
            display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;
            margin-bottom: 18px;
        }
        .mk-filter-card {
            background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px;
            padding: 14px 16px; margin-bottom: 18px;
        }
        .mk-filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; align-items: end; }
        .mk-label { display: block; font-size: 0.74rem; font-weight: 800; color: #475569; text-transform: uppercase; margin-bottom: 5px; }
        .mk-input { width: 100%; height: 38px; border: 1px solid #cbd5e1; border-radius: 10px; padding: 0 12px; font-size: 0.86rem; font-weight: 600; background: #f8fafc; }
        .mk-btn-dark {
            height: 38px; padding: 0 16px; border: none; border-radius: 10px; background: #0f172a;
            color: #ffffff; font-weight: 700; font-size: 0.84rem; cursor: pointer;
            display: inline-flex; align-items: center; justify-content: center; gap: 6px; text-decoration: none;
        }
        .mk-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(255px, 1fr)); gap: 14px; align-items: stretch; }
        .mk-card {
            background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden;
            display: flex; flex-direction: column; height: 100%;
            box-shadow: 0 3px 10px rgba(15, 23, 42, 0.04); transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .mk-card:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(15, 23, 42, 0.08); }
        .mk-preview-box {
            position: relative; width: 100%; height: 165px; background: #0f172a;
            border-bottom: 1px solid #e2e8f0; overflow: hidden; flex-shrink: 0;
            display: flex; align-items: center; justify-content: center;
        }
        .mk-poster-stage-sm {
            position: relative; display: inline-block; max-width: 100%; max-height: 100%; cursor: zoom-in;
        }
        .mk-poster-stage-sm img { max-width: 100%; max-height: 165px; display: block; }
        .mk-footer-bar {
            position: absolute; left: 0; right: 0; bottom: 0; pointer-events: none; z-index: 1; box-sizing: border-box;
        }
        .mk-dyn-tag {
            position: absolute; transform: translate(-50%, -50%);
            padding: 2px 6px; border-radius: 4px; font-weight: 800; white-space: nowrap;
            pointer-events: none; line-height: 1.2; z-index: 2;
        }
        .mk-preview-img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .mk-play-overlay {
            position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
            background: rgba(15, 23, 42, 0.24); cursor: pointer;
        }
        .mk-play-circle {
            width: 48px; height: 48px; border-radius: 50%; background: rgba(220, 38, 38, 0.94);
            color: #ffffff; display: flex; align-items: center; justify-content: center; font-size: 1.05rem;
        }
        .mk-preview-doc {
            width: 100%; height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px;
            background: linear-gradient(135deg, <?php echo $meta['bg']; ?> 0%, #f8fafc 100%);
            color: <?php echo $meta['color']; ?>; text-decoration: none;
        }
        .mk-preview-doc i { font-size: 2rem; }
        .mk-card-body { padding: 12px 14px 14px; display: flex; flex-direction: column; flex: 1; gap: 8px; }
        .mk-pill { font-size: 0.68rem; font-weight: 800; padding: 2px 8px; border-radius: 999px; background: #e0f2fe; color: #0369a1; display: inline-block; }
        .mk-card-title { font-size: 0.94rem; font-weight: 800; color: #0f172a; margin: 4px 0 3px; line-height: 1.3; }
        .mk-card-desc { font-size: 0.8rem; color: #64748b; margin: 0; line-height: 1.4; }
        .mk-actions { display: flex; align-items: center; justify-content: space-between; gap: 6px; padding-top: 8px; border-top: 1px solid #f1f5f9; flex-wrap: wrap; margin-top: auto; }
        .mk-btn {
            display: inline-flex; align-items: center; gap: 5px; padding: 6px 11px; border-radius: 8px;
            font-size: 0.78rem; font-weight: 700; text-decoration: none;
            background: <?php echo $meta['color']; ?>; color: #ffffff; border: none; cursor: pointer;
        }
        .mk-btn.outline { background: #f8fafc; color: #0f172a; border: 1px solid #cbd5e1; }
        .mk-empty { background: #ffffff; border: 1px dashed #cbd5e1; border-radius: 16px; padding: 46px 20px; text-align: center; color: #64748b; }
        .mk-modal {
            position: fixed; inset: 0; z-index: 9999; background: rgba(15, 23, 42, 0.84);
            display: none; align-items: center; justify-content: center; padding: 18px; backdrop-filter: blur(4px);
        }
        .mk-modal.open { display: flex; }
        .mk-modal-box { background: #ffffff; border-radius: 18px; max-width: 900px; width: 100%; max-height: 92vh; display: flex; flex-direction: column; overflow: hidden; }
        .mk-modal-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 13px 18px; border-bottom: 1px solid #e2e8f0; }
        .mk-modal-body { background: #0f172a; display: flex; align-items: center; justify-content: center; overflow: auto; max-height: calc(92vh - 64px); padding: 14px; }
        .mk-poster-stage-lg { position: relative; display: inline-block; max-width: 100%; }
        .mk-poster-stage-lg img { max-width: 100%; max-height: 76vh; display: block; border-radius: 8px; }
        .mk-video-modal-wrap { width: 100%; aspect-ratio: 16 / 9; background: #000000; border-radius: 10px; overflow: hidden; }
        .mk-video-modal-wrap iframe, .mk-video-modal-wrap video { width: 100%; height: 100%; border: 0; display: block; }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="mk-wrap">
            <div class="mk-header">
                <div class="mk-title-box">
                    <div class="mk-icon-badge"><i class="fas <?php echo $meta['icon']; ?>"></i></div>
                    <div>
                        <h1 style="font-size: 1.48rem; font-weight: 900; color: #0f172a; margin: 0;"><?php echo htmlspecialchars($meta['title']); ?></h1>
                        <p style="margin: 3px 0 0 0; color: #64748b; font-size: 0.86rem; font-weight: 500;"><?php echo htmlspecialchars($meta['sub']); ?></p>
                    </div>
                </div>
                <span style="font-size: 0.8rem; font-weight: 800; color: #475569; background: #ffffff; border: 1px solid #e2e8f0; padding: 6px 12px; border-radius: 999px;">
                    <?php echo count($items); ?> Item<?php echo count($items) === 1 ? '' : 's'; ?>
                </span>
            </div>

            <?php if ($category_drive_link !== ''): ?>
                <div class="mk-drive-banner">
                    <div style="display:flex; align-items:center; gap:10px;">
                        <i class="fab fa-google-drive" style="font-size:1.45rem; color:#2563eb;"></i>
                        <div>
                            <div style="font-size:0.88rem; font-weight:800; color:#0f172a;">Shared Google Drive Folder (<?php echo ucfirst($mk_type); ?>)</div>
                            <div style="font-size:0.78rem; color:#475569;">Access or download complete <?php echo $mk_type; ?> marketing files directly from Drive.</div>
                        </div>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <a href="<?php echo htmlspecialchars($category_drive_link); ?>" target="_blank" rel="noopener noreferrer" class="mk-btn" style="background:#2563eb;">
                            <i class="fas fa-arrow-up-right-from-square"></i> Open Drive Folder
                        </a>
                        <button type="button" class="mk-btn outline" onclick='copyDriveLink(<?php echo json_encode($category_drive_link); ?>, this)'>
                            <i class="fas fa-copy"></i> Copy Link
                        </button>
                    </div>
                </div>
            <?php endif; ?>

            <form method="GET" class="mk-filter-card">
                <div class="mk-filter-grid">
                    <div>
                        <label class="mk-label">School Name</label>
                        <select name="school" class="mk-input">
                            <option value="">All Schools</option>
                            <?php foreach ($schools as $sch): ?>
                                <option value="<?php echo htmlspecialchars($sch); ?>" <?php echo $filter_school === $sch ? 'selected' : ''; ?>><?php echo htmlspecialchars($sch); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="mk-label">Search</label>
                        <input type="text" name="q" class="mk-input" placeholder="Search title..." value="<?php echo htmlspecialchars($filter_q); ?>">
                    </div>
                    <div style="display:flex; gap:8px;">
                        <button type="submit" class="mk-btn-dark" style="flex:1;"><i class="fas fa-filter"></i> Filter</button>
                        <?php if ($filter_school !== '' || $filter_q !== ''): ?>
                            <a href="<?php echo htmlspecialchars(basename($_SERVER['PHP_SELF'], '.php')); ?>" class="mk-btn outline" style="height:38px;">Reset</a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>

            <?php if (empty($items)): ?>
                <div class="mk-empty">
                    <i class="fas <?php echo $meta['icon']; ?>" style="font-size: 2.3rem; color: #cbd5e1; margin-bottom: 10px;"></i>
                    <div style="font-size: 1.05rem; font-weight: 800; color: #334155; margin-bottom: 4px;">Coming Soon</div>
                    <div style="font-size: 0.86rem;">Marketing resources shared by Admin will appear here.</div>
                </div>
            <?php else: ?>
                <div class="mk-grid">
                    <?php foreach ($items as $item):
                        $file_url = !empty($item['file_path']) ? '../' . ltrim($item['file_path'], '/') : '';
                        $drv_url  = trim((string)($item['drive_link'] ?? ''));
                        $yt_id    = ($mk_type === 'video') ? mk_branch_youtube_id($drv_url) : null;
                        $cfg      = $default_cfg;
                        if ($mk_type === 'image' && !empty($item['poster_config'])) {
                            $dec = json_decode((string)$item['poster_config'], true);
                            if (is_array($dec)) $cfg = array_merge($cfg, $dec);
                        }
                        $bg_css = !empty($cfg['use_bg']) ? $cfg['bg_color'] : 'transparent';
                    ?>
                        <div class="mk-card">
                            <div class="mk-preview-box">
                                <?php if ($mk_type === 'image' && $file_url !== ''): ?>
                                    <div class="mk-poster-stage-sm" data-cfg='<?php echo htmlspecialchars(json_encode($cfg), ENT_QUOTES, "UTF-8"); ?>' onclick='openMkPoster(<?php echo json_encode($file_url); ?>, <?php echo json_encode($cfg); ?>, <?php echo json_encode($item["title"]); ?>)'>
                                        <img src="<?php echo htmlspecialchars($file_url); ?>" alt="<?php echo htmlspecialchars($item['title']); ?>" loading="lazy" onload="fitStageTags(this.parentElement)">
                                        <div class="mk-footer-bar"></div>
                                        <?php if (!empty($cfg['show_name']) && $branch_school_name !== ''): ?>
                                            <span class="mk-dyn-tag" data-role="name"><?php echo htmlspecialchars($branch_school_name); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($cfg['show_address']) && $branch_address !== ''): ?>
                                            <span class="mk-dyn-tag" data-role="address"><?php echo htmlspecialchars($branch_address); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($cfg['show_email']) && $branch_email !== ''): ?>
                                            <span class="mk-dyn-tag" data-role="email"><?php echo htmlspecialchars($branch_email); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($cfg['show_mobile']) && $branch_mobile !== ''): ?>
                                            <span class="mk-dyn-tag" data-role="mobile"><?php echo htmlspecialchars($branch_mobile); ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($mk_type === 'video' && $yt_id): ?>
                                    <img src="https://img.youtube.com/vi/<?php echo htmlspecialchars($yt_id); ?>/hqdefault.jpg" alt="<?php echo htmlspecialchars($item['title']); ?>" class="mk-preview-img" loading="lazy">
                                    <div class="mk-play-overlay" onclick='openMkVideo(<?php echo json_encode($yt_id); ?>, "", <?php echo json_encode($item["title"]); ?>, <?php echo json_encode($drv_url); ?>)'>
                                        <span class="mk-play-circle"><i class="fas fa-play" style="margin-left:2px;"></i></span>
                                    </div>
                                <?php elseif ($mk_type === 'video' && $file_url !== ''): ?>
                                    <a href="javascript:void(0)" onclick='openMkVideo("", <?php echo json_encode($file_url); ?>, <?php echo json_encode($item["title"]); ?>, <?php echo json_encode($drv_url); ?>)' class="mk-preview-doc">
                                        <i class="fas fa-circle-play"></i>
                                        <span style="font-size:0.72rem;font-weight:800;background:#fff;padding:2px 9px;border-radius:999px;border:1px solid #e2e8f0;color:#334155;">PLAY VIDEO</span>
                                    </a>
                                <?php else: ?>
                                    <div class="mk-preview-doc">
                                        <i class="fas <?php echo $meta['icon']; ?>"></i>
                                        <span style="font-size:0.72rem;font-weight:800;background:#fff;padding:2px 9px;border-radius:999px;border:1px solid #e2e8f0;color:#334155;"><?php echo strtoupper($mk_type); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="mk-card-body">
                                <div>
                                    <?php if (!empty($item['target_school'])): ?>
                                        <span class="mk-pill"><i class="fas fa-school"></i> <?php echo htmlspecialchars($item['target_school']); ?></span>
                                    <?php endif; ?>
                                    <h3 class="mk-card-title"><?php echo htmlspecialchars($item['title']); ?></h3>
                                    <?php if (!empty($item['description'])): ?>
                                        <p class="mk-card-desc"><?php echo nl2br(htmlspecialchars($item['description'])); ?></p>
                                    <?php endif; ?>
                                    <?php if ($mk_type === 'audio' && $file_url !== ''): ?>
                                        <audio controls preload="metadata" style="width:100%; margin-top:8px; height:34px;">
                                            <source src="<?php echo htmlspecialchars($file_url); ?>">
                                        </audio>
                                    <?php endif; ?>
                                </div>

                                <div class="mk-actions">
                                    <span style="font-size:0.74rem; color:#94a3b8; font-weight:600;"><?php echo date('d M Y', strtotime($item['created_at'])); ?></span>
                                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                        <?php if ($mk_type === 'image' && $file_url !== ''): ?>
                                            <button type="button" class="mk-btn" onclick='openMkPoster(<?php echo json_encode($file_url); ?>, <?php echo json_encode($cfg); ?>, <?php echo json_encode($item["title"]); ?>)'>
                                                <i class="fas fa-eye"></i> Preview
                                            </button>
                                            <button type="button" class="mk-btn outline" onclick='downloadPersonalizedPoster(<?php echo json_encode($file_url); ?>, <?php echo json_encode($cfg); ?>, <?php echo json_encode($item["title"]); ?>)'>
                                                <i class="fas fa-download"></i> Download
                                            </button>
                                        <?php elseif ($mk_type === 'video' && ($yt_id || $file_url !== '')): ?>
                                            <button type="button" class="mk-btn" onclick='openMkVideo(<?php echo json_encode($yt_id ?: ""); ?>, <?php echo json_encode($yt_id ? "" : $file_url); ?>, <?php echo json_encode($item["title"]); ?>, <?php echo json_encode($drv_url); ?>)'>
                                                <i class="fas fa-play"></i> Watch Video
                                            </button>
                                        <?php elseif ($file_url !== ''): ?>
                                            <a href="<?php echo htmlspecialchars($file_url); ?>" download class="mk-btn outline">
                                                <i class="fas fa-download"></i> Download
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($drv_url !== ''): ?>
                                            <a href="<?php echo htmlspecialchars($drv_url); ?>" target="_blank" rel="noopener noreferrer" class="mk-btn outline">
                                                <i class="fab fa-google-drive"></i> Drive
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <div id="mkPreviewModal" class="mk-modal" onclick="if(event.target === this) closeMkModal();">
        <div class="mk-modal-box">
            <div class="mk-modal-head">
                <strong id="mkModalTitle" style="font-size:1rem; color:#0f172a;">Preview</strong>
                <div style="display:flex; align-items:center; gap:8px;">
                    <button type="button" id="mkModalDownloadBtn" class="mk-btn" style="display:none;"><i class="fas fa-download"></i> Download Poster</button>
                    <a id="mkModalExtBtn" href="#" target="_blank" rel="noopener noreferrer" class="mk-btn outline" style="display:none;"><i class="fas fa-arrow-up-right-from-square"></i> Open Link</a>
                    <button type="button" onclick="closeMkModal()" style="border:none; background:#f1f5f9; color:#0f172a; width:34px; height:34px; border-radius:10px; font-weight:800; cursor:pointer;">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
            <div class="mk-modal-body">
                <div id="mkPosterModalStage" class="mk-poster-stage-lg" style="display:none;">
                    <img id="mkModalImg" src="" alt="Poster">
                    <div class="mk-footer-bar"></div>
                    <span id="mkLgName" class="mk-dyn-tag"></span>
                    <span id="mkLgAddress" class="mk-dyn-tag"></span>
                    <span id="mkLgEmail" class="mk-dyn-tag"></span>
                    <span id="mkLgMobile" class="mk-dyn-tag"></span>
                </div>
                <div id="mkVideoModalWrap" class="mk-video-modal-wrap" style="display:none;">
                    <iframe id="mkModalIframe" src="" title="Video" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen style="display:none;"></iframe>
                    <video id="mkModalVideo" src="" controls style="display:none;"></video>
                </div>
            </div>
        </div>
    </div>

    <script>
        var BRANCH_INFO = {
            name: <?php echo json_encode($branch_school_name); ?>,
            address: <?php echo json_encode($branch_address); ?>,
            email: <?php echo json_encode($branch_email); ?>,
            mobile: <?php echo json_encode($branch_mobile); ?>
        };

        function copyDriveLink(url, btn) {
            if (navigator.clipboard && url) {
                navigator.clipboard.writeText(url).then(function() {
                    var orig = btn.innerHTML;
                    btn.innerHTML = '<i class="fas fa-check"></i> Copied';
                    setTimeout(function() { btn.innerHTML = orig; }, 1600);
                });
            }
        }

        var _mkMeasureCtx = document.createElement('canvas').getContext('2d');
        function formatMkText(txt, tf) {
            if (tf === 'uppercase') return txt.toUpperCase();
            if (tf === 'capitalize') return txt.replace(/\b\w/g, function(ch) { return ch.toUpperCase(); });
            return txt;
        }
        function fitMkFont(rawTxt, fontFam, fontWt, txtTf, lSpacePx, targetFs, boxW) {
            var txt = formatMkText(rawTxt, txtTf);
            var fs = targetFs;
            var availW = Math.max(10, boxW - (fs * 1.2));
            _mkMeasureCtx.font = fontWt + ' ' + fs + 'px "' + fontFam + '", sans-serif';
            var w = _mkMeasureCtx.measureText(txt).width + Math.max(0, txt.length - 1) * lSpacePx;
            if (w > availW && w > 0) {
                fs = Math.max(4.5, fs * (availW / w));
                _mkMeasureCtx.font = fontWt + ' ' + fs + 'px "' + fontFam + '", sans-serif';
                w = _mkMeasureCtx.measureText(txt).width + Math.max(0, txt.length - 1) * lSpacePx;
                availW = Math.max(10, boxW - (fs * 1.2));
                if (w > availW && w > 0) fs = Math.max(4, fs * (availW / w));
            }
            return fs;
        }

        function mkHexToRgba(hex, opPct) {
            var h = (hex || '#0f172a').replace('#', '');
            if (h.length !== 6) return 'rgba(15,23,42,0.88)';
            var r = parseInt(h.substr(0,2), 16), g = parseInt(h.substr(2,2), 16), b = parseInt(h.substr(4,2), 16);
            return 'rgba(' + r + ',' + g + ',' + b + ',' + (Math.max(15, Math.min(100, opPct !== undefined ? opPct : 88)) / 100) + ')';
        }

        function fitStageTags(stageEl) {
            if (!stageEl) return;
            var raw = stageEl.getAttribute('data-cfg');
            if (!raw) return;
            var cfg;
            try { cfg = JSON.parse(raw); } catch (e) { return; }
            var stageW = stageEl.clientWidth;
            if (!stageW) return;

            var fBar = stageEl.querySelector('.mk-footer-bar');
            if (fBar) {
                if (cfg.footer_bar) {
                    var ht = Math.max(10, Math.min(42, parseFloat(cfg.footer_bar_height || 22)));
                    var linePx = Math.max(2, Math.round(3.5 * (stageW / 420)));
                    fBar.style.display = 'block';
                    fBar.style.height = ht + '%';
                    fBar.style.background = mkHexToRgba(cfg.footer_bar_color || '#0f172a', cfg.footer_bar_opacity !== undefined ? cfg.footer_bar_opacity : 94);
                    fBar.style.borderTop = linePx + 'px solid ' + (cfg.footer_accent_color || '#facc15');
                } else {
                    fBar.style.display = 'none';
                }
            }

            var baseFs = cfg.font_size || 18;
            var fontFam = cfg.font_family || 'Plus Jakarta Sans';
            var fontWt  = cfg.font_weight || '800';
            var txtTf   = cfg.text_transform || 'none';
            var lSpacePx = (cfg.letter_spacing || 0) * (stageW / 420);
            var stW      = parseFloat(cfg.stroke_width || 0);
            var stCol    = cfg.stroke_color || '#000000';

            var map = {
                name:    { show: cfg.show_name,    text: BRANCH_INFO.name,    x: cfg.name_x,    y: cfg.name_y,    w: cfg.name_w || 84,    fs: cfg.name_fs || baseFs,             col: cfg.name_color || cfg.text_color,    align: cfg.name_align || 'center' },
                address: { show: cfg.show_address, text: BRANCH_INFO.address, x: cfg.address_x, y: cfg.address_y, w: cfg.address_w || 84, fs: cfg.address_fs || (baseFs * 0.78), col: cfg.address_color || cfg.text_color, align: cfg.address_align || 'center' },
                email:   { show: cfg.show_email,   text: BRANCH_INFO.email,   x: cfg.email_x,   y: cfg.email_y,   w: cfg.email_w || 44,   fs: cfg.email_fs || (baseFs * 0.82),   col: cfg.email_color || cfg.text_color,   align: cfg.email_align || 'center' },
                mobile:  { show: cfg.show_mobile,  text: BRANCH_INFO.mobile,  x: cfg.mobile_x,  y: cfg.mobile_y,  w: cfg.mobile_w || 36,  fs: cfg.mobile_fs || (baseFs * 0.82),  col: cfg.mobile_color || cfg.text_color,  align: cfg.mobile_align || 'center' }
            };

            stageEl.querySelectorAll('.mk-dyn-tag').forEach(function(el) {
                var role = el.getAttribute('data-role');
                var m = map[role];
                if (!m || !m.show || !m.text) { el.style.display = 'none'; return; }

                var boxW = (Math.max(10, Math.min(98, m.w)) / 100) * stageW;
                var targetFs = Math.max(4.5, m.fs * (stageW / 420));
                var fittedFs = fitMkFont(m.text, fontFam, fontWt, txtTf, lSpacePx, targetFs, boxW);

                el.style.display = 'block';
                el.textContent = m.text;
                el.style.left = m.x + '%';
                el.style.top  = m.y + '%';
                el.style.width = boxW + 'px';
                el.style.maxWidth = boxW + 'px';
                el.style.overflow = 'hidden';
                el.style.textAlign = m.align || 'center';
                el.style.boxSizing = 'border-box';
                el.style.fontFamily = '"' + fontFam + '", sans-serif';
                el.style.fontWeight = fontWt;
                el.style.textTransform = txtTf;
                el.style.letterSpacing = lSpacePx + 'px';
                el.style.color = m.col || '#ffffff';
                el.style.background = cfg.use_bg ? mkHexToRgba(cfg.bg_color, cfg.bg_opacity) : 'transparent';
                el.style.textShadow = cfg.text_shadow ? '0 2px 6px rgba(0,0,0,0.65)' : 'none';
                el.style.webkitTextStroke = stW > 0 ? ((stW * (stageW / 420)) + 'px ' + stCol) : '';
                el.style.padding = '0.25em 0.55em';
                el.style.borderRadius = ((cfg.border_radius !== undefined ? cfg.border_radius : 6) * (stageW / 420)) + 'px';
                el.style.fontSize = fittedFs + 'px';
            });
        }

        function openMkPoster(src, cfg, title) {
            document.getElementById('mkVideoModalWrap').style.display = 'none';
            document.getElementById('mkModalIframe').src = '';
            document.getElementById('mkModalVideo').pause();
            document.getElementById('mkModalVideo').src = '';

            var stage = document.getElementById('mkPosterModalStage');
            var modalImg = document.getElementById('mkModalImg');
            stage.setAttribute('data-cfg', JSON.stringify(cfg));
            document.getElementById('mkLgName').setAttribute('data-role', 'name');
            document.getElementById('mkLgAddress').setAttribute('data-role', 'address');
            document.getElementById('mkLgEmail').setAttribute('data-role', 'email');
            document.getElementById('mkLgMobile').setAttribute('data-role', 'mobile');

            modalImg.onload = function() { fitStageTags(stage); };
            modalImg.src = src;
            stage.style.display = 'inline-block';

            var dlBtn = document.getElementById('mkModalDownloadBtn');
            dlBtn.style.display = 'inline-flex';
            dlBtn.onclick = function() { downloadPersonalizedPoster(src, cfg, title); };
            document.getElementById('mkModalExtBtn').style.display = 'none';
            document.getElementById('mkModalTitle').textContent = title || 'Poster Preview';
            document.getElementById('mkPreviewModal').classList.add('open');
            setTimeout(function() { fitStageTags(stage); }, 40);
        }

        window.addEventListener('resize', function() {
            document.querySelectorAll('.mk-poster-stage-sm, #mkPosterModalStage').forEach(fitStageTags);
        });
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.mk-poster-stage-sm').forEach(fitStageTags);
        });
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(function() {
                document.querySelectorAll('.mk-poster-stage-sm, #mkPosterModalStage').forEach(fitStageTags);
            });
        }

        function openMkVideo(ytId, fileUrl, title, extUrl) {
            document.getElementById('mkPosterModalStage').style.display = 'none';
            document.getElementById('mkModalDownloadBtn').style.display = 'none';

            var wrap = document.getElementById('mkVideoModalWrap');
            var ifr  = document.getElementById('mkModalIframe');
            var vid  = document.getElementById('mkModalVideo');
            wrap.style.display = 'block';

            if (ytId) {
                vid.pause(); vid.src = ''; vid.style.display = 'none';
                ifr.src = 'https://www.youtube.com/embed/' + encodeURIComponent(ytId) + '?autoplay=1&rel=0';
                ifr.style.display = 'block';
            } else {
                ifr.src = ''; ifr.style.display = 'none';
                vid.src = fileUrl;
                vid.style.display = 'block';
                vid.play().catch(function(){});
            }

            var extBtn = document.getElementById('mkModalExtBtn');
            if (extUrl || fileUrl) {
                extBtn.href = extUrl || fileUrl;
                extBtn.style.display = 'inline-flex';
            } else {
                extBtn.style.display = 'none';
            }
            document.getElementById('mkModalTitle').textContent = title || 'Video Player';
            document.getElementById('mkPreviewModal').classList.add('open');
        }

        function closeMkModal() {
            document.getElementById('mkPreviewModal').classList.remove('open');
            document.getElementById('mkModalIframe').src = '';
            var vid = document.getElementById('mkModalVideo');
            vid.pause();
            vid.src = '';
            document.getElementById('mkModalImg').src = '';
        }

        async function downloadPersonalizedPoster(src, cfg, title) {
            if (document.fonts && document.fonts.ready) {
                try { await document.fonts.ready; } catch (e) {}
            }
            var img = new Image();
            img.crossOrigin = 'anonymous';
            img.onerror = function() {
                alert('Unable to load poster image for download. Please open the poster directly.');
            };
            img.onload = function() {
                var canvas = document.createElement('canvas');
                canvas.width = img.naturalWidth || 1080;
                canvas.height = img.naturalHeight || 1350;
                var ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

                if (cfg.footer_bar) {
                    var htPct = Math.max(10, Math.min(42, parseFloat(cfg.footer_bar_height || 22)));
                    var barH = (htPct / 100) * canvas.height;
                    var barY = canvas.height - barH;
                    ctx.fillStyle = mkHexToRgba(cfg.footer_bar_color || '#0f172a', cfg.footer_bar_opacity !== undefined ? cfg.footer_bar_opacity : 94);
                    ctx.fillRect(0, barY, canvas.width, barH);
                    var lineH = Math.max(3, Math.round(3.5 * (canvas.width / 420)));
                    ctx.fillStyle = cfg.footer_accent_color || '#facc15';
                    ctx.fillRect(0, barY, canvas.width, lineH);
                }

                var baseFs = Math.max(12, (cfg.font_size || 18) * (canvas.width / 420));
                var fontFam = cfg.font_family || 'Plus Jakarta Sans';
                var fontWt  = cfg.font_weight || '800';
                var txtTf   = cfg.text_transform || 'none';
                var radiusScale = (cfg.border_radius !== undefined ? cfg.border_radius : 6) * (canvas.width / 420);

                function formatPosterText(txt) {
                    if (txtTf === 'uppercase') return txt.toUpperCase();
                    if (txtTf === 'capitalize') return txt.replace(/\b\w/g, function(ch) { return ch.toUpperCase(); });
                    return txt;
                }

                function drawBadge(show, rawText, xPct, yPct, wPct, fieldFs, fieldCol, fieldAlign) {
                    if (!show || !rawText) return;
                    var fs = Math.max(10, fieldFs * (canvas.width / 420));
                    var text = formatPosterText(rawText);
                    var maxBoxW = (Math.max(10, Math.min(98, wPct || 50)) / 100) * canvas.width;
                    ctx.font = fontWt + ' ' + fs + 'px "' + fontFam + '", sans-serif';
                    var measuredW = ctx.measureText(text).width;
                    var padX = fs * 0.55;
                    if ((measuredW + padX * 2) > maxBoxW && measuredW > 0) {
                        var scaleDown = Math.max(0.28, (maxBoxW / (measuredW + padX * 2)));
                        fs = Math.max(10, Math.floor(fs * scaleDown));
                        ctx.font = fontWt + ' ' + fs + 'px "' + fontFam + '", sans-serif';
                        measuredW = ctx.measureText(text).width;
                        padX = fs * 0.55;
                    }
                    var cx = (xPct / 100) * canvas.width;
                    var cy = (yPct / 100) * canvas.height;
                    var padY = fs * 0.38;
                    if (cfg.use_bg) {
                        var bw = maxBoxW;
                        var bh = fs + padY * 2;
                        ctx.fillStyle = mkHexToRgba(cfg.bg_color, cfg.bg_opacity);
                        ctx.beginPath();
                        if (ctx.roundRect) {
                            ctx.roundRect(cx - bw / 2, cy - bh / 2, bw, bh, Math.round(radiusScale));
                        } else {
                            ctx.rect(cx - bw / 2, cy - bh / 2, bw, bh);
                        }
                        ctx.fill();
                    }
                    if (cfg.text_shadow) {
                        ctx.shadowColor = 'rgba(0,0,0,0.65)';
                        ctx.shadowBlur = Math.max(4, fs * 0.25);
                        ctx.shadowOffsetY = Math.max(1, fs * 0.08);
                    } else {
                        ctx.shadowColor = 'transparent';
                        ctx.shadowBlur = 0;
                        ctx.shadowOffsetY = 0;
                    }
                    var aln = fieldAlign || 'center';
                    ctx.textAlign = aln;
                    ctx.textBaseline = 'middle';
                    var drawX = cx;
                    if (aln === 'left') drawX = cx - (maxBoxW / 2) + padX;
                    if (aln === 'right') drawX = cx + (maxBoxW / 2) - padX;

                    var stW = parseFloat(cfg.stroke_width || 0) * (canvas.width / 420);
                    if (stW > 0) {
                        ctx.lineWidth = stW * 2;
                        ctx.strokeStyle = cfg.stroke_color || '#000000';
                        ctx.lineJoin = 'round';
                        ctx.strokeText(text, drawX, cy, maxBoxW - padX * 1.5);
                    }
                    ctx.fillStyle = fieldCol || cfg.text_color || '#ffffff';
                    ctx.fillText(text, drawX, cy, maxBoxW - padX * 1.5);
                }

                var dFs = cfg.font_size || 18;
                drawBadge(cfg.show_name, BRANCH_INFO.name, cfg.name_x, cfg.name_y, cfg.name_w || 84, cfg.name_fs || dFs, cfg.name_color, cfg.name_align);
                drawBadge(cfg.show_address, BRANCH_INFO.address, cfg.address_x || 50, cfg.address_y || 84, cfg.address_w || 84, cfg.address_fs || (dFs * 0.78), cfg.address_color, cfg.address_align);
                drawBadge(cfg.show_email, BRANCH_INFO.email, cfg.email_x, cfg.email_y, cfg.email_w || 44, cfg.email_fs || (dFs * 0.82), cfg.email_color, cfg.email_align);
                drawBadge(cfg.show_mobile, BRANCH_INFO.mobile, cfg.mobile_x, cfg.mobile_y, cfg.mobile_w || 36, cfg.mobile_fs || (dFs * 0.82), cfg.mobile_color, cfg.mobile_align);

                var a = document.createElement('a');
                a.download = (title || 'poster').toLowerCase().replace(/[^a-z0-9]+/g, '-') + '.png';
                a.href = canvas.toDataURL('image/png');
                a.click();
            };
            img.src = src;
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') closeMkModal();
        });
    </script>
</body>
</html>
