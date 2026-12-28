<?php
// superadmin/study_resources_shared.php — Shared CRUD Controller/UI for PDFs, ToolKits & Videos
require_once __DIR__ . '/includes/auth.php';

$resource_type = in_array($SR_TYPE ?? 'pdf', ['pdf', 'toolkit', 'video'], true) ? $SR_TYPE : 'pdf';
$meta_map = [
    'pdf' => ['title' => 'PDF Study Material', 'sub' => 'Upload & share school/group-wise PDF notes across all branches', 'icon' => 'fa-file-pdf', 'accept' => '.pdf,application/pdf', 'btn' => 'Upload PDF'],
    'toolkit' => ['title' => 'Study ToolKit', 'sub' => 'Share downloadable toolkits, templates, charts & resource links to all branches', 'icon' => 'fa-toolbox', 'accept' => '.pdf,.zip,.rar,.doc,.docx,.ppt,.pptx,image/*', 'btn' => 'Add ToolKit'],
    'video' => ['title' => 'Study Videos', 'sub' => 'Share group/school-wise YouTube or video lecture links to all branches', 'icon' => 'fa-circle-play', 'accept' => '', 'btn' => 'Add Video'],
];
$meta = $meta_map[$resource_type];

$msg = '';
$err = '';
$upload_dir = __DIR__ . '/../uploads/study_material/';
if (!is_dir($upload_dir)) {
    @mkdir($upload_dir, 0755, true);
}

// Toggle Active Status (CSRF protected)
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    if (!validate_csrf_token($_GET['token'] ?? '')) {
        $err = "Security token expired. Please refresh and try again.";
    } else {
        $rid = (int)$_GET['toggle'];
        $tq = $conn->prepare("UPDATE study_resources SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?");
        if ($tq) {
            $tq->bind_param("i", $rid);
            $tq->execute();
            $tq->close();
            $msg = "Resource visibility updated.";
        }
    }
}

// Delete Resource (CSRF protected)
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    if (!validate_csrf_token($_GET['token'] ?? '')) {
        $err = "Security token expired. Please refresh and try again.";
    } else {
        $rid = (int)$_GET['delete'];
        $fq = $conn->prepare("SELECT file_path FROM study_resources WHERE id = ? LIMIT 1");
        if ($fq) {
            $fq->bind_param("i", $rid);
            $fq->execute();
            if ($fr = $fq->get_result()->fetch_assoc()) {
                if (!empty($fr['file_path'])) {
                    $abs = __DIR__ . '/../' . ltrim($fr['file_path'], '/');
                    if (is_file($abs)) @unlink($abs);
                }
            }
            $fq->close();
        }
        $del = $conn->prepare("DELETE FROM study_resources WHERE id = ?");
        if ($del) {
            $del->bind_param("i", $rid);
            $del->execute();
            $del->close();
            $msg = "Resource deleted successfully.";
        }
    }
}

// Helper: extract YouTube video ID
function sr_sa_youtube_id(string $url): ?string {
    if ($url === '') return null;
    if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~i', $url, $m)) {
        return $m[1];
    }
    return null;
}

// Add or Update Resource
$edit_item = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_study_resource'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $err = "Security token expired. Please refresh and try again.";
    } else {
        $edit_id = (int)($_POST['edit_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $school = trim((string)($_POST['target_school'] ?? 'All Schools'));
        $group = trim((string)($_POST['target_group'] ?? 'All Groups'));
        $subject = trim((string)($_POST['subject'] ?? ''));
        $ext_url = trim((string)($_POST['external_url'] ?? ''));
        $is_active = !empty($_POST['is_active']) ? 1 : 0;
        $file_path = '';
        $old_file_path = '';

        if ($edit_id > 0) {
            $eq = $conn->prepare("SELECT * FROM study_resources WHERE id = ? AND resource_type = ? LIMIT 1");
            if ($eq) {
                $eq->bind_param("is", $edit_id, $resource_type);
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

        if ($err === '' && $resource_type !== 'video' && !empty($_FILES['resource_file']['name']) && $_FILES['resource_file']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['resource_file']['name'], PATHINFO_EXTENSION));
            $allowed = ($resource_type === 'pdf') ? ['pdf'] : ['pdf', 'zip', 'rar', 'doc', 'docx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'webp'];
            $mime_ok = true;
            if (function_exists('finfo_open')) {
                $finfo = @finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo) {
                    $mime = (string)@finfo_file($finfo, $_FILES['resource_file']['tmp_name']);
                    finfo_close($finfo);
                    if (preg_match('/^(text\/x-php|application\/x-php|application\/x-httpd-php|application\/x-executable|application\/x-sh)/i', $mime)) {
                        $mime_ok = false;
                    }
                    if ($resource_type === 'pdf' && $mime !== '' && stripos($mime, 'pdf') === false && $mime !== 'application/octet-stream') {
                        $mime_ok = false;
                    }
                }
            }
            if ($mime_ok && in_array($ext, $allowed, true) && $_FILES['resource_file']['size'] <= 25 * 1024 * 1024) {
                $fname = $resource_type . '_' . time() . '_' . random_int(100, 999) . '.' . $ext;
                if (move_uploaded_file($_FILES['resource_file']['tmp_name'], $upload_dir . $fname)) {
                    if ($old_file_path !== '') {
                        $old_abs = __DIR__ . '/../' . ltrim($old_file_path, '/');
                        if (is_file($old_abs)) @unlink($old_abs);
                    }
                    $file_path = 'uploads/study_material/' . $fname;
                }
            } else {
                $err = "Invalid file type or size > 25MB.";
            }
        }

        if ($err === '' && $title === '') {
            $err = "Title is required.";
        } elseif ($err === '' && $resource_type === 'video' && $ext_url === '') {
            $err = "Video URL is required.";
        } elseif ($err === '' && $resource_type !== 'video' && $file_path === '' && $ext_url === '') {
            $err = "Please upload a file or provide an external link.";
        }

        if ($err === '') {
            if ($edit_id > 0) {
                $upd = $conn->prepare("
                    UPDATE study_resources
                    SET title = ?, description = ?, target_school = ?, target_group = ?, subject = ?, file_path = ?, external_url = ?, is_active = ?
                    WHERE id = ? AND resource_type = ?
                ");
                if ($upd) {
                    $upd->bind_param("sssssssiis", $title, $desc, $school, $group, $subject, $file_path, $ext_url, $is_active, $edit_id, $resource_type);
                    if ($upd->execute()) {
                        $msg = "Resource updated successfully!";
                    } else {
                        $err = "Database error: " . $upd->error;
                    }
                    $upd->close();
                }
            } else {
                $ins = $conn->prepare("
                    INSERT INTO study_resources (resource_type, title, description, target_school, target_group, subject, file_path, external_url, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                if ($ins) {
                    $ins->bind_param("ssssssssi", $resource_type, $title, $desc, $school, $group, $subject, $file_path, $ext_url, $is_active);
                    if ($ins->execute()) {
                        $msg = "Shared with all branches successfully!";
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
    $eq = $conn->prepare("SELECT * FROM study_resources WHERE id = ? AND resource_type = ? LIMIT 1");
    if ($eq) {
        $eq->bind_param("is", $eid, $resource_type);
        $eq->execute();
        $edit_item = $eq->get_result()->fetch_assoc() ?: null;
        $eq->close();
    }
}

// Target Schools List (from schools table + defaults)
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
    // Fallback to default school options if schools table is unavailable
}
$group_opts = ['All Groups', 'Group A', 'Group B', 'Group C', 'Group D'];

$items = [];
$iq = $conn->prepare("SELECT * FROM study_resources WHERE resource_type = ? ORDER BY id DESC");
if ($iq) {
    $iq->bind_param("s", $resource_type);
    $iq->execute();
    $items = $iq->get_result()->fetch_all(MYSQLI_ASSOC);
    $iq->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title><?php echo htmlspecialchars($meta['title']); ?> | Super Admin</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <style>
        .sr-grid { display: grid; grid-template-columns: minmax(0, 380px) minmax(0, 1fr); gap: 20px; }
        @media (max-width: 980px) { .sr-grid { grid-template-columns: 1fr; } }
        .panel { background: #fff; border-radius: 18px; border: 1px solid #e6ebf5; padding: 22px; box-shadow: 0 2px 12px rgba(15,23,66,0.03); }
        .fg { margin-bottom: 13px; }
        .fg label { display: block; font-size: 0.74rem; font-weight: 800; text-transform: uppercase; color: #334155; margin-bottom: 5px; }
        .fg input, .fg select, .fg textarea { width: 100%; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-family: inherit; font-weight: 600; font-size: 0.88rem; background: #f8fafc; }
        .sr-item { border: 1px solid #e6ebf5; border-radius: 14px; padding: 14px 16px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; }
        .sr-tag { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 0.71rem; font-weight: 800; }
        .sr-yt-box { width: 220px; aspect-ratio: 16 / 9; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; background: #0f172a; flex-shrink: 0; }
        .sr-yt-box iframe { width: 100%; height: 100%; border: 0; display: block; }
        @media (max-width: 640px) { .sr-yt-box { width: 100%; } }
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

            <div class="sr-grid">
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
                            <input type="text" name="title" required placeholder="e.g. Sainik Math Chapter 1 Notes" value="<?php echo htmlspecialchars((string)($edit_item['title'] ?? '')); ?>">
                        </div>
                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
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
                                <label>Target Group</label>
                                <select name="target_group">
                                    <?php $sel_group = (string)($edit_item['target_group'] ?? 'All Groups'); ?>
                                    <?php foreach ($group_opts as $go): ?>
                                        <option value="<?php echo htmlspecialchars($go); ?>" <?php echo $sel_group === $go ? 'selected' : ''; ?>><?php echo htmlspecialchars($go); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="fg">
                            <label>Subject (Optional)</label>
                            <input type="text" name="subject" placeholder="e.g. Mathematics, Reasoning, GK" value="<?php echo htmlspecialchars((string)($edit_item['subject'] ?? '')); ?>">
                        </div>
                        <?php if ($resource_type !== 'video'): ?>
                            <div class="fg">
                                <label><?php echo $is_editing && !empty($edit_item['file_path']) ? 'Replace File (Optional, Max 25MB)' : 'Upload File (Max 25MB)'; ?></label>
                                <input type="file" name="resource_file" accept="<?php echo htmlspecialchars($meta['accept']); ?>">
                                <?php if ($is_editing && !empty($edit_item['file_path'])): ?>
                                    <div style="font-size:0.74rem; color:#64748b; margin-top:4px;">Current file: <a href="../<?php echo htmlspecialchars(ltrim($edit_item['file_path'], '/')); ?>" target="_blank">View Current</a></div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div class="fg">
                            <label><?php echo $resource_type === 'video' ? 'YouTube / Video URL *' : 'Or External Link (Optional)'; ?></label>
                            <input type="url" name="external_url" <?php echo $resource_type === 'video' ? 'required' : ''; ?> placeholder="https://..." value="<?php echo htmlspecialchars((string)($edit_item['external_url'] ?? '')); ?>">
                        </div>
                        <div class="fg">
                            <label>Description (Optional)</label>
                            <textarea name="description" rows="2" placeholder="Short instructions or topic summary"><?php echo htmlspecialchars((string)($edit_item['description'] ?? '')); ?></textarea>
                        </div>
                        <label style="display:flex; align-items:center; gap:8px; font-size:0.83rem; font-weight:700; margin-bottom:14px; cursor:pointer;">
                            <input type="checkbox" name="is_active" value="1" <?php echo (!$is_editing || !empty($edit_item['is_active'])) ? 'checked' : ''; ?>> Active (Visible to all branches)
                        </label>
                        <div style="display:flex; gap:8px;">
                            <button type="submit" name="save_study_resource" class="sa-btn sa-btn-primary" style="flex:1; justify-content:center;">
                                <i class="fas <?php echo $is_editing ? 'fa-save' : 'fa-share-nodes'; ?>"></i> <?php echo $is_editing ? 'Update Resource' : 'Share to All Branches'; ?>
                            </button>
                            <?php if ($is_editing): ?>
                                <a href="<?php echo htmlspecialchars(basename($_SERVER['PHP_SELF'], '.php')); ?>" class="sa-btn sa-btn-outline" style="justify-content:center;">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <div class="panel">
                    <h3 style="margin:0 0 15px; color:#0f172a;">Shared Resources (<?php echo count($items); ?>)</h3>
                    <?php if (empty($items)): ?>
                        <div style="text-align:center; padding:36px; color:#94a3b8; font-weight:600;">No items uploaded yet.</div>
                    <?php else: foreach ($items as $it):
                        $href = !empty($it['file_path']) ? '../' . ltrim($it['file_path'], '/') : ($it['external_url'] ?? '#');
                        $yt_id = ($resource_type === 'video') ? sr_sa_youtube_id((string)($it['external_url'] ?? '')) : null;
                    ?>
                        <div class="sr-item">
                            <?php if ($yt_id): ?>
                                <div class="sr-yt-box">
                                    <iframe src="https://www.youtube.com/embed/<?php echo htmlspecialchars($yt_id); ?>" title="<?php echo htmlspecialchars($it['title']); ?>" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen loading="lazy"></iframe>
                                </div>
                            <?php endif; ?>
                            <div style="flex:1; min-width:200px;">
                                <div style="display:flex; align-items:center; gap:7px; flex-wrap:wrap;">
                                    <strong style="color:#0f172a;"><?php echo htmlspecialchars($it['title']); ?></strong>
                                    <span class="sr-tag" style="background:#eef2ff; color:#4338ca;"><?php echo htmlspecialchars($it['target_school'] ?: 'All Schools'); ?></span>
                                    <span class="sr-tag" style="background:#f3e8ff; color:#6d28d9;"><?php echo htmlspecialchars($it['target_group'] ?: 'All Groups'); ?></span>
                                    <?php if (!empty($it['subject'])): ?>
                                        <span class="sr-tag" style="background:#ecfdf5; color:#047857;"><?php echo htmlspecialchars($it['subject']); ?></span>
                                    <?php endif; ?>
                                    <span class="sr-tag" style="background:<?php echo !empty($it['is_active']) ? '#dcfce7;color:#15803d' : '#f1f5f9;color:#64748b'; ?>;">
                                        <?php echo !empty($it['is_active']) ? 'ACTIVE' : 'HIDDEN'; ?>
                                    </span>
                                </div>
                                <?php if (!empty($it['description'])): ?>
                                    <div style="font-size:0.8rem; color:#64748b; margin-top:4px;"><?php echo htmlspecialchars($it['description']); ?></div>
                                <?php endif; ?>
                            </div>
                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                <a href="?edit=<?php echo (int)$it['id']; ?>" class="sa-btn sa-btn-outline sa-btn-sm"><i class="fas fa-pen"></i> Edit</a>
                                <a href="<?php echo htmlspecialchars($href); ?>" target="_blank" class="sa-btn sa-btn-outline sa-btn-sm">Open</a>
                                <a href="?toggle=<?php echo (int)$it['id']; ?>&token=<?php echo urlencode(get_csrf_token()); ?>" class="sa-btn sa-btn-outline sa-btn-sm"><?php echo !empty($it['is_active']) ? 'Hide' : 'Show'; ?></a>
                                <a href="?delete=<?php echo (int)$it['id']; ?>&token=<?php echo urlencode(get_csrf_token()); ?>" onclick="return confirm('Delete this shared resource?');" style="padding:5px 10px; border-radius:8px; background:#fee2e2; color:#dc2626; font-size:0.76rem; font-weight:800; text-decoration:none;">Delete</a>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
