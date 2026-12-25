<?php
// superadmin/marketing_shared.php — Super Admin Marketing Kit (Images + Visual Poster Builder, Videos, Audio + Drive Links)
require_once __DIR__ . '/includes/auth.php';

$mk_type = in_array($MK_TYPE ?? 'image', ['image', 'video', 'audio'], true) ? $MK_TYPE : 'image';
$meta_map = [
    'image' => [
        'title'  => 'Marketing Kit — Images & Dynamic Posters',
        'sub'    => 'Create 1 poster with visual School Name, Email & Mobile placement — auto-personalized for every branch.',
        'icon'   => 'fa-image',
        'accept' => '.jpg,.jpeg,.png,.webp,image/*',
        'btn'    => 'Add Poster / Image',
        'drive_key' => 'marketing_drive_image',
        'drive_label' => 'Shared Google Drive Folder Link (Images)',
    ],
    'video' => [
        'title'  => 'Marketing Kit — Videos',
        'sub'    => 'Share promotional & admission videos (upload MP4, YouTube, or Google Drive links) for all schools.',
        'icon'   => 'fa-video',
        'accept' => '.mp4,.webm,.mov,video/*',
        'btn'    => 'Add Marketing Video',
        'drive_key' => 'marketing_drive_video',
        'drive_label' => 'Shared Google Drive Folder Link (Videos)',
    ],
    'audio' => [
        'title'  => 'Marketing Kit — Audio',
        'sub'    => 'Share admission jingles, voice-overs & announcements (MP3/WAV/M4A or Google Drive links) for all schools.',
        'icon'   => 'fa-headphones',
        'accept' => '.mp3,.wav,.ogg,.m4a,audio/*',
        'btn'    => 'Add Marketing Audio',
        'drive_key' => 'marketing_drive_audio',
        'drive_label' => 'Shared Google Drive Folder Link (Audio)',
    ],
];
$meta = $meta_map[$mk_type];

function mk_sa_youtube_id(string $url): ?string {
    if ($url === '') return null;
    if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~i', $url, $m)) {
        return $m[1];
    }
    return null;
}

function mk_default_poster_config(): array {
    return [
        'show_name'   => 1,
        'show_email'  => 1,
        'show_mobile' => 1,
        'name_x'      => 50,
        'name_y'      => 80,
        'name_w'      => 84,
        'email_x'     => 28,
        'email_y'     => 91,
        'email_w'     => 44,
        'mobile_x'    => 76,
        'mobile_y'    => 91,
        'mobile_w'    => 36,
        'font_size'      => 18,
        'font_family'    => 'Plus Jakarta Sans',
        'font_weight'    => '800',
        'text_transform' => 'none',
        'letter_spacing' => 0,
        'border_radius'  => 6,
        'text_shadow'    => 0,
        'text_color'     => '#ffffff',
        'bg_color'       => '#0f172a',
        'use_bg'         => 1,
    ];
}

$msg = '';
$err = '';
$upload_dir = __DIR__ . '/../uploads/marketing_kit/';
if (!is_dir($upload_dir)) {
    @mkdir($upload_dir, 0755, true);
}

// Save Category Drive Link
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_drive_folder'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $err = "Security token expired. Please refresh and try again.";
    } else {
        $dkey = $meta['drive_key'];
        $dval = trim((string)($_POST['category_drive_link'] ?? ''));
        $chk = $conn->prepare("SELECT id FROM settings WHERE setting_key = ? LIMIT 1");
        $existing_id = 0;
        if ($chk) {
            $chk->bind_param("s", $dkey);
            $chk->execute();
            if ($row = $chk->get_result()->fetch_assoc()) {
                $existing_id = (int)$row['id'];
            }
            $chk->close();
        }
        if ($existing_id > 0) {
            $u = $conn->prepare("UPDATE settings SET setting_value = ?, category = 'marketing' WHERE id = ?");
            if ($u) {
                $u->bind_param("si", $dval, $existing_id);
                $u->execute();
                $u->close();
            }
        } else {
            $i = $conn->prepare("INSERT INTO settings (setting_key, setting_value, category) VALUES (?, ?, 'marketing')");
            if ($i) {
                $i->bind_param("ss", $dkey, $dval);
                $i->execute();
                $i->close();
            }
        }
        $msg = "Shared Drive Link updated for " . ucfirst($mk_type) . "!";
    }
}

// Fetch Category Drive Link
$category_drive_link = '';
$dq = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1");
if ($dq) {
    $dq->bind_param("s", $meta['drive_key']);
    $dq->execute();
    if ($dr = $dq->get_result()->fetch_assoc()) {
        $category_drive_link = (string)($dr['setting_value'] ?? '');
    }
    $dq->close();
}

// Toggle Active Status
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $rid = (int)$_GET['toggle'];
    $tq = $conn->prepare("UPDATE marketing_resources SET is_active = IF(is_active = 1, 0, 1) WHERE id = ? AND resource_type = ?");
    if ($tq) {
        $tq->bind_param("is", $rid, $mk_type);
        $tq->execute();
        $tq->close();
        $msg = "Resource visibility updated.";
    }
}

// Delete Resource
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $rid = (int)$_GET['delete'];
    $fq = $conn->prepare("SELECT file_path FROM marketing_resources WHERE id = ? AND resource_type = ? LIMIT 1");
    if ($fq) {
        $fq->bind_param("is", $rid, $mk_type);
        $fq->execute();
        if ($fr = $fq->get_result()->fetch_assoc()) {
            if (!empty($fr['file_path'])) {
                $abs = __DIR__ . '/../' . ltrim($fr['file_path'], '/');
                if (is_file($abs)) @unlink($abs);
            }
        }
        $fq->close();
    }
    $del = $conn->prepare("DELETE FROM marketing_resources WHERE id = ? AND resource_type = ?");
    if ($del) {
        $del->bind_param("is", $rid, $mk_type);
        $del->execute();
        $del->close();
        $msg = "Resource deleted successfully.";
    }
}

// Add or Update Resource
$edit_item = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_marketing_resource'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $err = "Security token expired. Please refresh and try again.";
    } else {
        $edit_id = (int)($_POST['edit_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $school = trim((string)($_POST['target_school'] ?? 'All Schools'));
        $drive_link = trim((string)($_POST['drive_link'] ?? ''));
        $is_active = !empty($_POST['is_active']) ? 1 : 0;
        $file_path = '';
        $old_file_path = '';

        if ($edit_id > 0) {
            $eq = $conn->prepare("SELECT * FROM marketing_resources WHERE id = ? AND resource_type = ? LIMIT 1");
            if ($eq) {
                $eq->bind_param("is", $edit_id, $mk_type);
                $eq->execute();
                $existing = $eq->get_result()->fetch_assoc();
                $eq->close();
                if ($existing) {
                    $old_file_path = (string)($existing['file_path'] ?? '');
                    $file_path = $old_file_path;
                } else {
                    $err = "Resource not found for editing.";
                }
            }
        }

        if ($err === '' && !empty($_FILES['resource_file']['name']) && $_FILES['resource_file']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['resource_file']['name'], PATHINFO_EXTENSION));
            $allowed_map = [
                'image' => ['jpg', 'jpeg', 'png', 'webp'],
                'video' => ['mp4', 'webm', 'mov'],
                'audio' => ['mp3', 'wav', 'ogg', 'm4a'],
            ];
            $allowed = $allowed_map[$mk_type];
            $max_bytes = ($mk_type === 'image') ? (15 * 1024 * 1024) : (60 * 1024 * 1024);
            if (in_array($ext, $allowed, true) && $_FILES['resource_file']['size'] <= $max_bytes) {
                $fname = 'mk_' . $mk_type . '_' . time() . '_' . random_int(100, 999) . '.' . $ext;
                if (move_uploaded_file($_FILES['resource_file']['tmp_name'], $upload_dir . $fname)) {
                    if ($old_file_path !== '') {
                        $old_abs = __DIR__ . '/../' . ltrim($old_file_path, '/');
                        if (is_file($old_abs)) @unlink($old_abs);
                    }
                    $file_path = 'uploads/marketing_kit/' . $fname;
                }
            } else {
                $err = "Invalid file type or size limit exceeded.";
            }
        }

        $poster_cfg_json = null;
        if ($mk_type === 'image') {
            $cfg = [
                'show_name'   => !empty($_POST['show_name']) ? 1 : 0,
                'show_email'  => !empty($_POST['show_email']) ? 1 : 0,
                'show_mobile' => !empty($_POST['show_mobile']) ? 1 : 0,
                'name_x'      => max(5, min(95, (float)($_POST['name_x'] ?? 50))),
                'name_y'      => max(5, min(95, (float)($_POST['name_y'] ?? 80))),
                'name_w'      => max(15, min(96, (float)($_POST['name_w'] ?? 84))),
                'email_x'     => max(5, min(95, (float)($_POST['email_x'] ?? 28))),
                'email_y'     => max(5, min(95, (float)($_POST['email_y'] ?? 91))),
                'email_w'     => max(15, min(96, (float)($_POST['email_w'] ?? 44))),
                'mobile_x'    => max(5, min(95, (float)($_POST['mobile_x'] ?? 76))),
                'mobile_y'    => max(5, min(95, (float)($_POST['mobile_y'] ?? 91))),
                'mobile_w'    => max(15, min(96, (float)($_POST['mobile_w'] ?? 36))),
                'font_size'      => max(10, min(48, (int)($_POST['font_size'] ?? 18))),
                'font_family'    => in_array($_POST['font_family'] ?? '', ['Plus Jakarta Sans', 'Poppins', 'Montserrat', 'Playfair Display', 'Merriweather', 'Bebas Neue', 'Oswald', 'Roboto Slab'], true) ? $_POST['font_family'] : 'Plus Jakarta Sans',
                'font_weight'    => in_array((string)($_POST['font_weight'] ?? '800'), ['500', '600', '700', '800', '900'], true) ? (string)$_POST['font_weight'] : '800',
                'text_transform' => in_array($_POST['text_transform'] ?? '', ['none', 'uppercase', 'capitalize'], true) ? $_POST['text_transform'] : 'none',
                'letter_spacing' => max(0, min(6, (int)($_POST['letter_spacing'] ?? 0))),
                'border_radius'  => max(0, min(24, (int)($_POST['border_radius'] ?? 6))),
                'text_shadow'    => !empty($_POST['text_shadow']) ? 1 : 0,
                'text_color'     => preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_POST['text_color'] ?? '')) ? $_POST['text_color'] : '#ffffff',
                'bg_color'       => preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_POST['bg_color'] ?? '')) ? $_POST['bg_color'] : '#0f172a',
                'use_bg'         => !empty($_POST['use_bg']) ? 1 : 0,
            ];
            $poster_cfg_json = json_encode($cfg);
        }

        if ($err === '' && $title === '') {
            $err = "Title is required.";
        } elseif ($err === '' && $file_path === '' && $drive_link === '') {
            $err = "Please upload a file or provide a Google Drive / external link.";
        }

        if ($err === '') {
            if ($edit_id > 0) {
                $upd = $conn->prepare("
                    UPDATE marketing_resources
                    SET title = ?, description = ?, target_school = ?, file_path = ?, drive_link = ?, poster_config = ?, is_active = ?
                    WHERE id = ? AND resource_type = ?
                ");
                if ($upd) {
                    $upd->bind_param("ssssssiis", $title, $desc, $school, $file_path, $drive_link, $poster_cfg_json, $is_active, $edit_id, $mk_type);
                    if ($upd->execute()) {
                        $msg = "Marketing resource updated successfully!";
                    } else {
                        $err = "Database error: " . $upd->error;
                    }
                    $upd->close();
                }
            } else {
                $ins = $conn->prepare("
                    INSERT INTO marketing_resources (resource_type, title, description, target_school, file_path, drive_link, poster_config, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                if ($ins) {
                    $ins->bind_param("sssssssi", $mk_type, $title, $desc, $school, $file_path, $drive_link, $poster_cfg_json, $is_active);
                    if ($ins->execute()) {
                        $msg = "Added to Marketing Kit & shared with schools!";
                    } else {
                        $err = "Database error: " . $ins->error;
                    }
                    $ins->close();
                }
            }
        }
    }
}

if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $eq = $conn->prepare("SELECT * FROM marketing_resources WHERE id = ? AND resource_type = ? LIMIT 1");
    if ($eq) {
        $eq->bind_param("is", $eid, $mk_type);
        $eq->execute();
        $edit_item = $eq->get_result()->fetch_assoc() ?: null;
        $eq->close();
    }
}

$school_opts = ['All Schools', 'Navodaya Vidyalaya', 'Sainik School', 'Netarhat', 'Simultala', 'BHU (CHS)', 'General Coaching'];
try {
    $sq = $conn->query("SELECT DISTINCT school_name FROM schools WHERE COALESCE(school_name, '') != '' ORDER BY school_name ASC");
    if ($sq) {
        while ($sr = $sq->fetch_assoc()) {
            $nm = trim((string)$sr['school_name']);
            if ($nm !== '' && !in_array($nm, $school_opts, true)) $school_opts[] = $nm;
        }
    }
} catch (Throwable $e) {
}

$items = [];
$iq = $conn->prepare("SELECT * FROM marketing_resources WHERE resource_type = ? ORDER BY id DESC");
if ($iq) {
    $iq->bind_param("s", $mk_type);
    $iq->execute();
    $items = $iq->get_result()->fetch_all(MYSQLI_ASSOC);
    $iq->close();
}

$active_cfg = mk_default_poster_config();
if (!empty($edit_item['poster_config'])) {
    $decoded = json_decode((string)$edit_item['poster_config'], true);
    if (is_array($decoded)) {
        $active_cfg = array_merge($active_cfg, $decoded);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($meta['title']); ?> | Super Admin</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <?php if ($mk_type === 'image'): ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Merriweather:wght@700;900&family=Montserrat:wght@600;700;800;900&family=Oswald:wght@500;600;700&family=Playfair+Display:wght@600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Poppins:wght@500;600;700;800;900&family=Roboto+Slab:wght@600;700;800&display=swap" rel="stylesheet">
    <?php endif; ?>
    <style>
        .mk-drive-bar {
            background: #ffffff; border: 1px solid #dbeafe; border-radius: 16px;
            padding: 16px 20px; margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(37, 99, 235, 0.05);
        }
        .mk-drive-form {
            display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-top: 8px;
        }
        .mk-drive-form input {
            flex: 1; min-width: 240px; height: 42px; border: 1.5px solid #cbd5e1; border-radius: 10px;
            padding: 0 13px; font-weight: 600; font-size: 0.88rem; background: #f8fafc;
        }
        .mk-grid { display: grid; grid-template-columns: minmax(0, 440px) minmax(0, 1fr); gap: 20px; }
        @media (max-width: 1050px) { .mk-grid { grid-template-columns: 1fr; } }
        .panel { background: #fff; border-radius: 18px; border: 1px solid #e6ebf5; padding: 22px; box-shadow: 0 2px 12px rgba(15,23,66,0.03); }
        .fg { margin-bottom: 12px; }
        .fg label { display: block; font-size: 0.74rem; font-weight: 800; text-transform: uppercase; color: #334155; margin-bottom: 5px; }
        .fg input[type="text"], .fg input[type="url"], .fg input[type="number"], .fg input[type="file"], .fg select, .fg textarea {
            width: 100%; padding: 9px 12px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-family: inherit; font-weight: 600; font-size: 0.86rem; background: #f8fafc;
        }
        .mk-item {
            border: 1px solid #e6ebf5; border-radius: 14px; padding: 14px; margin-bottom: 12px;
            display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap;
        }
        .mk-tag { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 0.71rem; font-weight: 800; }
        .mk-poster-outer {
            width: 100%; min-height: 240px; background: #0f172a;
            border-radius: 14px; border: 2px dashed #cbd5e1;
            display: flex; align-items: center; justify-content: center;
            padding: 8px; margin-bottom: 12px; overflow: hidden;
        }
        .mk-poster-stage {
            position: relative; display: inline-block; max-width: 100%;
            user-select: none; line-height: 0;
        }
        .mk-poster-stage img {
            max-width: 100%; max-height: 400px; width: auto; height: auto; display: block; pointer-events: none;
        }
        .mk-drag-badge {
            position: absolute; transform: translate(-50%, -50%);
            padding: 0.25em 0.55em; border-radius: 6px; font-weight: 800; white-space: nowrap;
            cursor: grab; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
            border: 1.5px dashed rgba(56, 189, 248, 0.9); line-height: 1.25;
            text-align: center; box-sizing: border-box; overflow: visible;
            display: flex; align-items: center; justify-content: center;
            z-index: 3;
        }
        .mk-drag-badge span.mk-badge-txt {
            display: block; width: 100%; overflow: hidden; text-overflow: clip; pointer-events: none;
        }
        .mk-resize-handle {
            position: absolute; right: -6px; top: 50%; transform: translateY(-50%);
            width: 10px; height: 70%; min-height: 16px; border-radius: 4px;
            background: #38bdf8; border: 1.5px solid #0f172a; cursor: ew-resize;
            z-index: 5;
        }
        .mk-drag-badge:active { cursor: grabbing; }
        .mk-coord-grid {
            display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px;
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 10px; margin-bottom: 12px;
        }
        .mk-coord-box { font-size: 0.74rem; font-weight: 700; color: #334155; }
        .mk-coord-box input[type="number"] { padding: 5px 7px; font-size: 0.78rem; margin-top: 3px; }
        .mk-thumb { width: 120px; height: 120px; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; background: #f8fafc; flex-shrink: 0; position: relative; }
        .mk-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .mk-yt-box { width: 220px; aspect-ratio: 16 / 9; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; background: #0f172a; flex-shrink: 0; }
        .mk-yt-box iframe, .mk-yt-box video { width: 100%; height: 100%; border: 0; display: block; object-fit: cover; }
        @media (max-width: 640px) { .mk-yt-box { width: 100%; } }
        .mk-big-modal {
            position: fixed; inset: 0; z-index: 9999; background: rgba(15, 23, 42, 0.85);
            display: none; align-items: center; justify-content: center; padding: 18px; backdrop-filter: blur(4px);
        }
        .mk-big-modal.open { display: flex; }
        .mk-big-box {
            background: #ffffff; border-radius: 18px; max-width: 980px; width: 100%;
            max-height: 94vh; display: flex; flex-direction: column; overflow: hidden;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.35);
        }
        .mk-big-head {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            padding: 13px 18px; border-bottom: 1px solid #e2e8f0;
        }
        .mk-big-body {
            background: #0f172a; padding: 16px; display: flex; align-items: center; justify-content: center;
            overflow: auto; max-height: calc(94vh - 62px);
        }
        .mk-poster-stage-big {
            position: relative; display: inline-block; max-width: 100%; user-select: none; line-height: 0;
        }
        .mk-poster-stage-big img {
            max-width: 100%; max-height: 74vh; width: auto; height: auto; display: block; pointer-events: none;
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
                        <h1><i class="fas <?php echo $meta['icon']; ?>" style="color:#6d28d9;"></i> <?php echo htmlspecialchars($meta['title']); ?></h1>
                        <p><?php echo htmlspecialchars($meta['sub']); ?></p>
                    </div>
                </div>
            </div>

            <?php if ($msg): ?><div class="sa-alert sa-alert-success"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
            <?php if ($err): ?><div class="sa-alert sa-alert-error"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

            <!-- Separate Google Drive Folder Link for This Category -->
            <div class="mk-drive-bar">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                    <strong style="font-size:0.88rem; color:#0f172a;">
                        <i class="fab fa-google-drive" style="color:#2563eb;"></i> <?php echo htmlspecialchars($meta['drive_label']); ?>
                    </strong>
                    <?php if ($category_drive_link !== ''): ?>
                        <a href="<?php echo htmlspecialchars($category_drive_link); ?>" target="_blank" rel="noopener noreferrer" class="sa-btn sa-btn-outline sa-btn-sm">
                            <i class="fas fa-arrow-up-right-from-square"></i> Open Shared Drive
                        </a>
                    <?php endif; ?>
                </div>
                <form method="POST" class="mk-drive-form">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(get_csrf_token()); ?>">
                    <input type="url" name="category_drive_link" placeholder="https://drive.google.com/drive/folders/..." value="<?php echo htmlspecialchars($category_drive_link); ?>">
                    <button type="submit" name="save_drive_folder" class="sa-btn sa-btn-primary">
                        <i class="fas fa-save"></i> Save Drive Link
                    </button>
                </form>
            </div>

            <div class="mk-grid">
                <div class="panel">
                    <?php $is_editing = !empty($edit_item); ?>
                    <h3 style="margin:0 0 15px; color:#0f172a;">
                        <i class="fas <?php echo $is_editing ? 'fa-pen-to-square' : 'fa-plus-circle'; ?>" style="color:#7c3aed;"></i>
                        <?php echo $is_editing ? 'Edit ' . htmlspecialchars($meta['title']) : htmlspecialchars($meta['btn']); ?>
                    </h3>
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(get_csrf_token()); ?>">
                        <input type="hidden" name="edit_id" value="<?php echo $is_editing ? (int)$edit_item['id'] : 0; ?>">

                        <div class="fg">
                            <label>Title *</label>
                            <input type="text" name="title" required placeholder="e.g. Admission Open 2027 Poster" value="<?php echo htmlspecialchars((string)($edit_item['title'] ?? '')); ?>">
                        </div>

                        <div class="fg">
                            <label>Target School</label>
                            <select name="target_school">
                                <?php $sel_school = (string)($edit_item['target_school'] ?? 'All Schools'); ?>
                                <?php foreach ($school_opts as $so): ?>
                                    <option value="<?php echo htmlspecialchars($so); ?>" <?php echo $sel_school === $so ? 'selected' : ''; ?>><?php echo htmlspecialchars($so); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="fg">
                            <label><?php echo $is_editing && !empty($edit_item['file_path']) ? 'Replace File (Optional)' : 'Upload ' . ucfirst($mk_type) . ' File'; ?></label>
                            <input type="file" name="resource_file" id="mkFileInput" accept="<?php echo htmlspecialchars($meta['accept']); ?>">
                            <?php if ($is_editing && !empty($edit_item['file_path'])): ?>
                                <div style="font-size:0.74rem; color:#64748b; margin-top:4px;">Current file: <a href="../<?php echo htmlspecialchars(ltrim($edit_item['file_path'], '/')); ?>" target="_blank">View Current</a></div>
                            <?php endif; ?>
                        </div>

                        <div class="fg">
                            <label>Google Drive / Resource Link (Optional if file uploaded)</label>
                            <input type="url" name="drive_link" placeholder="https://drive.google.com/..." value="<?php echo htmlspecialchars((string)($edit_item['drive_link'] ?? '')); ?>">
                        </div>

                        <?php if ($mk_type === 'image'):
                            $preview_src = !empty($edit_item['file_path']) ? '../' . ltrim($edit_item['file_path'], '/') : '';
                        ?>
                            <div class="fg" style="margin-top:14px;">
                                <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:6px; flex-wrap:wrap;">
                                    <label style="margin-bottom:0;"><i class="fas fa-crosshairs" style="color:#7c3aed;"></i> Visual Dynamic Placement</label>
                                    <button type="button" id="btnOpenBigEditor" class="sa-btn sa-btn-outline sa-btn-sm" style="padding:4px 10px; font-size:0.74rem;">
                                        <i class="fas fa-expand"></i> Big Image Preview
                                    </button>
                                </div>
                                <div class="mk-poster-outer">
                                    <div class="mk-poster-stage" id="mkPosterStage">
                                        <img id="mkPosterPreviewImg" src="<?php echo htmlspecialchars($preview_src); ?>" alt="" style="<?php echo $preview_src === '' ? 'display:none;' : ''; ?>">
                                        <div id="mkPosterEmptyHint" style="<?php echo $preview_src !== '' ? 'display:none;' : ''; ?> width:320px; height:220px; display:flex; align-items:center; justify-content:center; color:#cbd5e1; font-size:0.82rem; font-weight:700; text-align:center; padding:16px; line-height:1.4;">
                                            Select a poster image above to preview &amp; drag School Name, Email &amp; Mobile
                                        </div>
                                        <div class="mk-drag-badge" data-field="name" id="badge_name"><span class="mk-badge-txt">ABSS Model School</span><span class="mk-resize-handle" data-resize="name" title="Drag to resize box width"></span></div>
                                        <div class="mk-drag-badge" data-field="email" id="badge_email"><span class="mk-badge-txt">school@abss.in</span><span class="mk-resize-handle" data-resize="email" title="Drag to resize box width"></span></div>
                                        <div class="mk-drag-badge" data-field="mobile" id="badge_mobile"><span class="mk-badge-txt">+91 9876543210</span><span class="mk-resize-handle" data-resize="mobile" title="Drag to resize box width"></span></div>
                                    </div>
                                </div>

                                <div class="mk-coord-grid">
                                    <div class="mk-coord-box">
                                        <label style="display:flex;align-items:center;gap:5px;text-transform:none;margin-bottom:4px;">
                                            <input type="checkbox" name="show_name" id="chk_name" value="1" <?php echo !empty($active_cfg['show_name']) ? 'checked' : ''; ?>> School Name
                                        </label>
                                        X%: <input type="number" name="name_x" id="in_name_x" min="5" max="95" value="<?php echo (int)$active_cfg['name_x']; ?>">
                                        Y%: <input type="number" name="name_y" id="in_name_y" min="5" max="95" value="<?php echo (int)$active_cfg['name_y']; ?>">
                                        Box W%: <input type="number" name="name_w" id="in_name_w" min="15" max="96" value="<?php echo (int)($active_cfg['name_w'] ?? 84); ?>">
                                    </div>
                                    <div class="mk-coord-box">
                                        <label style="display:flex;align-items:center;gap:5px;text-transform:none;margin-bottom:4px;">
                                            <input type="checkbox" name="show_email" id="chk_email" value="1" <?php echo !empty($active_cfg['show_email']) ? 'checked' : ''; ?>> Email
                                        </label>
                                        X%: <input type="number" name="email_x" id="in_email_x" min="5" max="95" value="<?php echo (int)$active_cfg['email_x']; ?>">
                                        Y%: <input type="number" name="email_y" id="in_email_y" min="5" max="95" value="<?php echo (int)$active_cfg['email_y']; ?>">
                                        Box W%: <input type="number" name="email_w" id="in_email_w" min="15" max="96" value="<?php echo (int)($active_cfg['email_w'] ?? 44); ?>">
                                    </div>
                                    <div class="mk-coord-box">
                                        <label style="display:flex;align-items:center;gap:5px;text-transform:none;margin-bottom:4px;">
                                            <input type="checkbox" name="show_mobile" id="chk_mobile" value="1" <?php echo !empty($active_cfg['show_mobile']) ? 'checked' : ''; ?>> Mobile
                                        </label>
                                        X%: <input type="number" name="mobile_x" id="in_mobile_x" min="5" max="95" value="<?php echo (int)$active_cfg['mobile_x']; ?>">
                                        Y%: <input type="number" name="mobile_y" id="in_mobile_y" min="5" max="95" value="<?php echo (int)$active_cfg['mobile_y']; ?>">
                                        Box W%: <input type="number" name="mobile_w" id="in_mobile_w" min="15" max="96" value="<?php echo (int)($active_cfg['mobile_w'] ?? 36); ?>">
                                    </div>
                                </div>

                                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:8px;">
                                    <div class="fg" style="margin-bottom:0;">
                                        <label>Poster Font Family</label>
                                        <?php
                                        $font_opts = ['Plus Jakarta Sans', 'Poppins', 'Montserrat', 'Playfair Display', 'Merriweather', 'Bebas Neue', 'Oswald', 'Roboto Slab'];
                                        $sel_font = (string)($active_cfg['font_family'] ?? 'Plus Jakarta Sans');
                                        ?>
                                        <select name="font_family" id="in_font_family">
                                            <?php foreach ($font_opts as $fo): ?>
                                                <option value="<?php echo htmlspecialchars($fo); ?>" <?php echo $sel_font === $fo ? 'selected' : ''; ?>><?php echo htmlspecialchars($fo); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="fg" style="margin-bottom:0;">
                                        <label>Font Weight &amp; Case</label>
                                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px;">
                                            <?php $sel_wt = (string)($active_cfg['font_weight'] ?? '800'); ?>
                                            <select name="font_weight" id="in_font_weight">
                                                <option value="500" <?php echo $sel_wt === '500' ? 'selected' : ''; ?>>Medium</option>
                                                <option value="600" <?php echo $sel_wt === '600' ? 'selected' : ''; ?>>SemiBold</option>
                                                <option value="700" <?php echo $sel_wt === '700' ? 'selected' : ''; ?>>Bold</option>
                                                <option value="800" <?php echo $sel_wt === '800' ? 'selected' : ''; ?>>ExtraBold</option>
                                                <option value="900" <?php echo $sel_wt === '900' ? 'selected' : ''; ?>>Black</option>
                                            </select>
                                            <?php $sel_tf = (string)($active_cfg['text_transform'] ?? 'none'); ?>
                                            <select name="text_transform" id="in_text_transform">
                                                <option value="none" <?php echo $sel_tf === 'none' ? 'selected' : ''; ?>>Normal</option>
                                                <option value="uppercase" <?php echo $sel_tf === 'uppercase' ? 'selected' : ''; ?>>UPPER</option>
                                                <option value="capitalize" <?php echo $sel_tf === 'capitalize' ? 'selected' : ''; ?>>Title</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px; align-items:end; margin-bottom:8px;">
                                    <div class="fg" style="margin-bottom:0;">
                                        <label>Font Size (px)</label>
                                        <input type="number" name="font_size" id="in_font_size" min="10" max="48" value="<?php echo (int)$active_cfg['font_size']; ?>">
                                    </div>
                                    <div class="fg" style="margin-bottom:0;">
                                        <label>Letter Spacing</label>
                                        <input type="number" name="letter_spacing" id="in_letter_spacing" min="0" max="6" value="<?php echo (int)($active_cfg['letter_spacing'] ?? 0); ?>">
                                    </div>
                                    <div class="fg" style="margin-bottom:0;">
                                        <label>Pill Radius (px)</label>
                                        <input type="number" name="border_radius" id="in_border_radius" min="0" max="24" value="<?php echo (int)($active_cfg['border_radius'] ?? 6); ?>">
                                    </div>
                                </div>

                                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px; align-items:end;">
                                    <div class="fg" style="margin-bottom:0;">
                                        <label>Text Color</label>
                                        <input type="color" name="text_color" id="in_text_color" value="<?php echo htmlspecialchars($active_cfg['text_color']); ?>" style="width:100%; height:38px; border-radius:8px; border:1px solid #cbd5e1; padding:2px;">
                                    </div>
                                    <div class="fg" style="margin-bottom:0;">
                                        <label style="display:flex;align-items:center;gap:5px;">
                                            <input type="checkbox" name="use_bg" id="chk_use_bg" value="1" <?php echo !empty($active_cfg['use_bg']) ? 'checked' : ''; ?>> Pill Bg
                                        </label>
                                        <input type="color" name="bg_color" id="in_bg_color" value="<?php echo htmlspecialchars($active_cfg['bg_color']); ?>" style="width:100%; height:38px; border-radius:8px; border:1px solid #cbd5e1; padding:2px;">
                                    </div>
                                    <div class="fg" style="margin-bottom:0;">
                                        <label style="display:flex;align-items:center;gap:5px;text-transform:none;height:38px;">
                                            <input type="checkbox" name="text_shadow" id="chk_text_shadow" value="1" <?php echo !empty($active_cfg['text_shadow']) ? 'checked' : ''; ?>> Text Shadow
                                        </label>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="fg">
                            <label>Description (Optional)</label>
                            <textarea name="description" rows="2" placeholder="Campaign notes or instructions"><?php echo htmlspecialchars((string)($edit_item['description'] ?? '')); ?></textarea>
                        </div>

                        <label style="display:flex; align-items:center; gap:8px; font-size:0.83rem; font-weight:700; margin-bottom:14px; cursor:pointer;">
                            <input type="checkbox" name="is_active" value="1" <?php echo (!$is_editing || !empty($edit_item['is_active'])) ? 'checked' : ''; ?>> Active (Visible to all schools)
                        </label>

                        <div style="display:flex; gap:8px;">
                            <button type="submit" name="save_marketing_resource" class="sa-btn sa-btn-primary" style="flex:1; justify-content:center;">
                                <i class="fas <?php echo $is_editing ? 'fa-save' : 'fa-share-nodes'; ?>"></i> <?php echo $is_editing ? 'Update Resource' : 'Share to Schools'; ?>
                            </button>
                            <?php if ($is_editing): ?>
                                <a href="<?php echo htmlspecialchars(basename($_SERVER['PHP_SELF'], '.php')); ?>" class="sa-btn sa-btn-outline" style="justify-content:center;">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <div class="panel">
                    <h3 style="margin:0 0 15px; color:#0f172a;">Shared <?php echo ucfirst($mk_type); ?> Resources (<?php echo count($items); ?>)</h3>
                    <?php if (empty($items)): ?>
                        <div style="text-align:center; padding:36px; color:#94a3b8; font-weight:600;">No items uploaded yet.</div>
                    <?php else: foreach ($items as $it):
                        $file_url = !empty($it['file_path']) ? '../' . ltrim($it['file_path'], '/') : '';
                        $drv_url  = trim((string)($it['drive_link'] ?? ''));
                        $yt_id    = ($mk_type === 'video') ? mk_sa_youtube_id($drv_url) : null;
                    ?>
                        <div class="mk-item">
                            <?php if ($mk_type === 'image' && $file_url !== ''): ?>
                                <div class="mk-thumb">
                                    <img src="<?php echo htmlspecialchars($file_url); ?>" alt="<?php echo htmlspecialchars($it['title']); ?>" loading="lazy">
                                </div>
                            <?php elseif ($mk_type === 'video' && ($yt_id || $file_url !== '')): ?>
                                <div class="mk-yt-box">
                                    <?php if ($yt_id): ?>
                                        <iframe src="https://www.youtube.com/embed/<?php echo htmlspecialchars($yt_id); ?>" title="<?php echo htmlspecialchars($it['title']); ?>" allowfullscreen loading="lazy"></iframe>
                                    <?php else: ?>
                                        <video src="<?php echo htmlspecialchars($file_url); ?>" controls preload="metadata"></video>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <div style="flex:1; min-width:200px;">
                                <div style="display:flex; align-items:center; gap:7px; flex-wrap:wrap;">
                                    <strong style="color:#0f172a;"><?php echo htmlspecialchars($it['title']); ?></strong>
                                    <span class="mk-tag" style="background:#eef2ff; color:#4338ca;"><?php echo htmlspecialchars($it['target_school'] ?: 'All Schools'); ?></span>
                                    <span class="mk-tag" style="background:<?php echo !empty($it['is_active']) ? '#dcfce7;color:#15803d' : '#f1f5f9;color:#64748b'; ?>;">
                                        <?php echo !empty($it['is_active']) ? 'ACTIVE' : 'HIDDEN'; ?>
                                    </span>
                                </div>
                                <?php if (!empty($it['description'])): ?>
                                    <div style="font-size:0.8rem; color:#64748b; margin-top:4px;"><?php echo htmlspecialchars($it['description']); ?></div>
                                <?php endif; ?>
                                <?php if ($mk_type === 'audio' && $file_url !== ''): ?>
                                    <audio controls preload="metadata" style="width:100%; margin-top:10px; height:36px;">
                                        <source src="<?php echo htmlspecialchars($file_url); ?>">
                                    </audio>
                                <?php endif; ?>
                            </div>

                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                <a href="?edit=<?php echo (int)$it['id']; ?>" class="sa-btn sa-btn-outline sa-btn-sm"><i class="fas fa-pen"></i> Edit</a>
                                <?php if ($drv_url !== ''): ?>
                                    <a href="<?php echo htmlspecialchars($drv_url); ?>" target="_blank" rel="noopener noreferrer" class="sa-btn sa-btn-outline sa-btn-sm"><i class="fab fa-google-drive"></i> Drive</a>
                                <?php elseif ($file_url !== ''): ?>
                                    <a href="<?php echo htmlspecialchars($file_url); ?>" target="_blank" class="sa-btn sa-btn-outline sa-btn-sm">Open</a>
                                <?php endif; ?>
                                <a href="?toggle=<?php echo (int)$it['id']; ?>" class="sa-btn sa-btn-outline sa-btn-sm"><?php echo !empty($it['is_active']) ? 'Hide' : 'Show'; ?></a>
                                <a href="?delete=<?php echo (int)$it['id']; ?>" onclick="return confirm('Delete this marketing resource?');" style="padding:5px 10px; border-radius:8px; background:#fee2e2; color:#dc2626; font-size:0.76rem; font-weight:800; text-decoration:none;">Delete</a>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </main>
    </div>

    <?php if ($mk_type === 'image'): ?>
    <div id="mkBigEditorModal" class="mk-big-modal" onclick="if(event.target === this) closeBigEditor();">
        <div class="mk-big-box">
            <div class="mk-big-head">
                <div>
                    <strong style="font-size:1rem; color:#0f172a;"><i class="fas fa-crosshairs" style="color:#7c3aed;"></i> Big Image Preview — Drag Tags to Position</strong>
                    <span style="font-size:0.78rem; color:#64748b; margin-left:8px;">Changes sync automatically to the form</span>
                </div>
                <button type="button" onclick="closeBigEditor()" class="sa-btn sa-btn-primary sa-btn-sm"><i class="fas fa-check"></i> Done</button>
            </div>
            <div class="mk-big-body">
                <div class="mk-poster-stage-big" id="mkPosterStageBig">
                    <img id="mkPosterPreviewImgBig" src="<?php echo htmlspecialchars($preview_src); ?>" alt="">
                    <div class="mk-drag-badge" data-field="name" id="big_badge_name"><span class="mk-badge-txt">ABSS Model School</span><span class="mk-resize-handle" data-resize="name" title="Drag to resize box width"></span></div>
                    <div class="mk-drag-badge" data-field="email" id="big_badge_email"><span class="mk-badge-txt">school@abss.in</span><span class="mk-resize-handle" data-resize="email" title="Drag to resize box width"></span></div>
                    <div class="mk-drag-badge" data-field="mobile" id="big_badge_mobile"><span class="mk-badge-txt">+91 9876543210</span><span class="mk-resize-handle" data-resize="mobile" title="Drag to resize box width"></span></div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function closeBigEditor() {
            var m = document.getElementById('mkBigEditorModal');
            if (m) m.classList.remove('open');
        }
        (function() {
            var stage = document.getElementById('mkPosterStage');
            var stageBig = document.getElementById('mkPosterStageBig');
            var fileIn = document.getElementById('mkFileInput');
            var previewImg = document.getElementById('mkPosterPreviewImg');
            var previewImgBig = document.getElementById('mkPosterPreviewImgBig');
            var emptyHint = document.getElementById('mkPosterEmptyHint');
            var btnBig = document.getElementById('btnOpenBigEditor');
            var bigModal = document.getElementById('mkBigEditorModal');
            if (!stage) return;

            if (fileIn) {
                fileIn.addEventListener('change', function() {
                    if (this.files && this.files[0]) {
                        var r = new FileReader();
                        r.onload = function(ev) {
                            previewImg.onload = syncBadges;
                            previewImg.src = ev.target.result;
                            previewImg.style.display = 'block';
                            if (previewImgBig) previewImgBig.src = ev.target.result;
                            if (emptyHint) emptyHint.style.display = 'none';
                        };
                        r.readAsDataURL(this.files[0]);
                    }
                });
            }
            if (previewImg) {
                previewImg.addEventListener('load', syncBadges);
            }
            if (previewImgBig) {
                previewImgBig.addEventListener('load', syncBadges);
            }
            if (btnBig && bigModal) {
                btnBig.addEventListener('click', function() {
                    if (!previewImg.getAttribute('src')) {
                        alert('Please select or upload a poster image first.');
                        return;
                    }
                    if (previewImgBig) previewImgBig.src = previewImg.src;
                    bigModal.classList.add('open');
                    setTimeout(syncBadges, 40);
                });
            }

            var _measureCtx = document.createElement('canvas').getContext('2d');
            function formatPosterTxt(txt, tf) {
                if (tf === 'uppercase') return txt.toUpperCase();
                if (tf === 'capitalize') return txt.replace(/\b\w/g, function(c) { return c.toUpperCase(); });
                return txt;
            }
            function fitFontToBox(rawTxt, fontFam, fontWt, txtTf, lSpacePx, targetFs, boxW) {
                var txt = formatPosterTxt(rawTxt, txtTf);
                var fs = targetFs;
                var availW = Math.max(12, boxW - (fs * 1.2));
                _measureCtx.font = fontWt + ' ' + fs + 'px "' + fontFam + '", sans-serif';
                var w = _measureCtx.measureText(txt).width + Math.max(0, txt.length - 1) * lSpacePx;
                if (w > availW && w > 0) {
                    fs = Math.max(6, fs * (availW / w));
                    _measureCtx.font = fontWt + ' ' + fs + 'px "' + fontFam + '", sans-serif';
                    w = _measureCtx.measureText(txt).width + Math.max(0, txt.length - 1) * lSpacePx;
                    availW = Math.max(12, boxW - (fs * 1.2));
                    if (w > availW && w > 0) fs = Math.max(5.5, fs * (availW / w));
                }
                return fs;
            }

            var fields = [
                { key: 'name', ratio: 1.0, sample: 'ABSS Model School' },
                { key: 'email', ratio: 0.82, sample: 'school@abss.in' },
                { key: 'mobile', ratio: 0.82, sample: '+91 9876543210' }
            ];
            function renderStageBadges(targetStage, prefix) {
                if (!targetStage) return;
                var stageW = targetStage.clientWidth || 360;
                var baseFs = parseInt(document.getElementById('in_font_size').value || '18', 10);
                var fontFam = document.getElementById('in_font_family').value || 'Plus Jakarta Sans';
                var fontWt  = document.getElementById('in_font_weight').value || '800';
                var txtTf   = document.getElementById('in_text_transform').value || 'none';
                var lSpace  = parseInt(document.getElementById('in_letter_spacing').value || '0', 10);
                var bRad    = parseInt(document.getElementById('in_border_radius').value || '6', 10);
                var tc      = document.getElementById('in_text_color').value || '#ffffff';
                var bc      = document.getElementById('in_bg_color').value || '#0f172a';
                var useBg   = document.getElementById('chk_use_bg').checked;
                var useShad = document.getElementById('chk_text_shadow').checked;
                var lSpaceScaled = lSpace * (stageW / 420);

                fields.forEach(function(item) {
                    var f = item.key;
                    var badge = document.getElementById(prefix + f);
                    var chk = document.getElementById('chk_' + f);
                    var xIn = document.getElementById('in_' + f + '_x');
                    var yIn = document.getElementById('in_' + f + '_y');
                    var wIn = document.getElementById('in_' + f + '_w');
                    if (!badge || !chk || !xIn || !yIn) return;
                    badge.style.display = chk.checked ? 'flex' : 'none';
                    if (!chk.checked) return;

                    var wPct = wIn ? Math.max(15, Math.min(96, parseFloat(wIn.value || '50'))) : 50;
                    var boxW = (wPct / 100) * stageW;
                    var targetFs = Math.max(7, baseFs * item.ratio * (stageW / 420));
                    var fittedFs = fitFontToBox(item.sample, fontFam, fontWt, txtTf, lSpaceScaled, targetFs, boxW);

                    badge.style.left = Math.max(5, Math.min(95, parseFloat(xIn.value || '50'))) + '%';
                    badge.style.top  = Math.max(5, Math.min(95, parseFloat(yIn.value || '50'))) + '%';
                    badge.style.width = boxW + 'px';
                    badge.style.fontFamily = '"' + fontFam + '", sans-serif';
                    badge.style.fontWeight = fontWt;
                    badge.style.textTransform = txtTf;
                    badge.style.letterSpacing = lSpaceScaled + 'px';
                    badge.style.borderRadius = (bRad * (stageW / 420)) + 'px';
                    badge.style.color = tc;
                    badge.style.background = useBg ? bc : 'transparent';
                    badge.style.textShadow = useShad ? '0 2px 6px rgba(0,0,0,0.65)' : 'none';
                    badge.style.fontSize = fittedFs + 'px';
                });
            }

            function syncBadges() {
                renderStageBadges(stage, 'badge_');
                if (bigModal && bigModal.classList.contains('open')) {
                    renderStageBadges(stageBig, 'big_badge_');
                }
            }

            ['chk_name','chk_email','chk_mobile','in_name_x','in_name_y','in_name_w','in_email_x','in_email_y','in_email_w','in_mobile_x','in_mobile_y','in_mobile_w','in_font_size','in_font_family','in_font_weight','in_text_transform','in_letter_spacing','in_border_radius','in_text_color','in_bg_color','chk_use_bg','chk_text_shadow'].forEach(function(id) {
                var el = document.getElementById(id);
                if (el) el.addEventListener('input', syncBadges);
                if (el) el.addEventListener('change', syncBadges);
            });
            window.addEventListener('resize', syncBadges);

            var dragging = null;
            var resizing = null;
            var activeStage = null;
            function bindDrag(container) {
                if (!container) return;
                container.querySelectorAll('.mk-resize-handle').forEach(function(h) {
                    h.addEventListener('mousedown', function(e) {
                        resizing = h.getAttribute('data-resize');
                        activeStage = container;
                        e.stopPropagation();
                        e.preventDefault();
                    });
                    h.addEventListener('touchstart', function(e) {
                        resizing = h.getAttribute('data-resize');
                        activeStage = container;
                        e.stopPropagation();
                    }, { passive: true });
                });
                container.querySelectorAll('.mk-drag-badge').forEach(function(b) {
                    b.addEventListener('mousedown', function(e) {
                        if (e.target && e.target.classList.contains('mk-resize-handle')) return;
                        dragging = b.getAttribute('data-field');
                        activeStage = container;
                        e.preventDefault();
                    });
                    b.addEventListener('touchstart', function(e) {
                        if (e.target && e.target.classList.contains('mk-resize-handle')) return;
                        dragging = b.getAttribute('data-field');
                        activeStage = container;
                    }, { passive: true });
                });
            }
            bindDrag(stage);
            bindDrag(stageBig);

            function moveTo(clientX, clientY) {
                if ((!dragging && !resizing) || !activeStage) return;
                var rect = activeStage.getBoundingClientRect();
                if (resizing) {
                    var cx = parseFloat(document.getElementById('in_' + resizing + '_x').value || '50');
                    var rightPct = ((clientX - rect.left) / rect.width) * 100;
                    var newW = Math.round(Math.abs(rightPct - cx) * 2);
                    newW = Math.max(15, Math.min(96, newW));
                    document.getElementById('in_' + resizing + '_w').value = newW;
                    syncBadges();
                    return;
                }
                var px = Math.round(((clientX - rect.left) / rect.width) * 100);
                var py = Math.round(((clientY - rect.top) / rect.height) * 100);
                px = Math.max(5, Math.min(95, px));
                py = Math.max(5, Math.min(95, py));
                document.getElementById('in_' + dragging + '_x').value = px;
                document.getElementById('in_' + dragging + '_y').value = py;
                syncBadges();
            }

            window.addEventListener('mousemove', function(e) { if (dragging || resizing) moveTo(e.clientX, e.clientY); });
            window.addEventListener('mouseup', function() { dragging = null; resizing = null; activeStage = null; });
            window.addEventListener('touchmove', function(e) {
                if ((dragging || resizing) && e.touches[0]) moveTo(e.touches[0].clientX, e.touches[0].clientY);
            }, { passive: true });
            window.addEventListener('touchend', function() { dragging = null; resizing = null; activeStage = null; });
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') closeBigEditor();
            });

            if (document.fonts && document.fonts.ready) {
                document.fonts.ready.then(syncBadges);
            }
            syncBadges();
        })();
    </script>
    <?php endif; ?>
</body>
</html>
