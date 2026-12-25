<?php
// admin/study_resources_shared.php — Branch Viewer for Shared PDFs, ToolKits & Videos
require_once __DIR__ . '/includes/auth.php';

$resource_type = in_array($SR_TYPE ?? 'pdf', ['pdf', 'toolkit', 'video'], true) ? $SR_TYPE : 'pdf';
$meta_map = [
    'pdf' => [
        'title' => 'Study Material — PDF Notes',
        'sub'   => 'Access school-wise and group-wise PDF notes shared by the central academic team.',
        'icon'  => 'fa-file-pdf',
        'color' => '#dc2626',
        'bg'    => '#fef2f2',
        'empty' => 'No PDF notes match your selected school, group, or search filter.',
    ],
    'toolkit' => [
        'title' => 'Study Material — ToolKit',
        'sub'   => 'Downloadable toolkits, templates, charts, and practical resource kits shared from Admin.',
        'icon'  => 'fa-toolbox',
        'color' => '#7c3aed',
        'bg'    => '#f5f3ff',
        'empty' => 'No ToolKits are available for the selected filter yet.',
    ],
    'video' => [
        'title' => 'Study Material — Videos',
        'sub'   => 'Curated video lectures organized by School Name and Group.',
        'icon'  => 'fa-circle-play',
        'color' => '#2563eb',
        'bg'    => '#eff6ff',
        'empty' => 'No study videos match your selected school, group, or search filter.',
    ],
];
$meta = $meta_map[$resource_type];

// Helper: extract YouTube video ID if URL is YouTube
function sr_extract_youtube_id(string $url): ?string {
    if ($url === '') return null;
    if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~i', $url, $m)) {
        return $m[1];
    }
    return null;
}

$filter_school = trim((string)($_GET['school'] ?? ''));
$filter_group  = trim((string)($_GET['group'] ?? ''));
$filter_q      = trim((string)($_GET['q'] ?? ''));

// Fetch distinct schools & groups for filter dropdowns
$schools = [];
$groups  = [];
$table_exists = false;
$chk = $conn->query("SHOW TABLES LIKE 'study_resources'");
if ($chk && $chk->num_rows > 0) {
    $table_exists = true;
    $sq = $conn->prepare("SELECT DISTINCT target_school FROM study_resources WHERE resource_type = ? AND is_active = 1 AND target_school IS NOT NULL AND target_school != '' ORDER BY target_school ASC");
    if ($sq) {
        $sq->bind_param("s", $resource_type);
        $sq->execute();
        $res = $sq->get_result();
        while ($r = $res->fetch_assoc()) {
            if ($r['target_school'] !== 'All Schools') {
                $schools[] = $r['target_school'];
            }
        }
        $sq->close();
    }
    $gq = $conn->prepare("SELECT DISTINCT target_group FROM study_resources WHERE resource_type = ? AND is_active = 1 AND target_group IS NOT NULL AND target_group != '' ORDER BY target_group ASC");
    if ($gq) {
        $gq->bind_param("s", $resource_type);
        $gq->execute();
        $res = $gq->get_result();
        while ($r = $res->fetch_assoc()) {
            if ($r['target_group'] !== 'All Groups') {
                $groups[] = $r['target_group'];
            }
        }
        $gq->close();
    }
}

$items = [];
if ($table_exists) {
    $sql = "SELECT * FROM study_resources WHERE resource_type = ? AND is_active = 1";
    $types = "s";
    $params = [$resource_type];

    if ($filter_school !== '' && $filter_school !== 'All Schools') {
        $sql .= " AND (target_school = ? OR target_school = 'All Schools')";
        $types .= "s";
        $params[] = $filter_school;
    }
    if ($filter_group !== '' && $filter_group !== 'All Groups') {
        $sql .= " AND (target_group = ? OR target_group = 'All Groups')";
        $types .= "s";
        $params[] = $filter_group;
    }
    if ($filter_q !== '') {
        $like = '%' . $filter_q . '%';
        $sql .= " AND (title LIKE ? OR description LIKE ? OR subject LIKE ?)";
        $types .= "sss";
        $params[] = $like;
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($meta['title']); ?> | ABSS Portal</title>
    <?php include 'includes/head_css.php'; ?>
    <style>
        .sr-wrap { max-width: 1260px; margin: 0 auto; }
        .sr-header {
            display: flex; justify-content: space-between; align-items: center;
            flex-wrap: wrap; gap: 14px; margin-bottom: 22px;
        }
        .sr-title-box { display: flex; align-items: center; gap: 14px; }
        .sr-icon-badge {
            width: 48px; height: 48px; border-radius: 14px;
            background: <?php echo $meta['bg']; ?>; color: <?php echo $meta['color']; ?>;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.35rem; flex-shrink: 0;
        }
        .sr-filter-card {
            background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px;
            padding: 16px 18px; margin-bottom: 22px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03);
        }
        .sr-filter-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 12px; align-items: end;
        }
        .sr-label {
            display: block; font-size: 0.75rem; font-weight: 800;
            color: #475569; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px;
        }
        .sr-input {
            width: 100%; height: 40px; border: 1px solid #cbd5e1; border-radius: 10px;
            padding: 0 12px; font-size: 0.88rem; font-weight: 600; color: #0f172a;
            background: #f8fafc;
        }
        .sr-input:focus { outline: none; border-color: #2563eb; background: #ffffff; }
        .sr-btn-primary {
            height: 40px; padding: 0 18px; border: none; border-radius: 10px;
            background: #0f172a; color: #ffffff; font-weight: 700; font-size: 0.88rem;
            cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 7px;
            text-decoration: none;
        }
        .sr-btn-reset {
            height: 40px; padding: 0 14px; border: 1px solid #cbd5e1; border-radius: 10px;
            background: #ffffff; color: #475569; font-weight: 700; font-size: 0.85rem;
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            text-decoration: none;
        }
        .sr-grid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 14px; align-items: stretch;
        }
        .sr-card {
            background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px;
            overflow: hidden; display: flex; flex-direction: column; height: 100%;
            box-shadow: 0 3px 10px rgba(15, 23, 42, 0.04);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .sr-card:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(15, 23, 42, 0.08); }
        .sr-preview-box {
            position: relative; width: 100%; height: 145px; background: #f8fafc;
            border-bottom: 1px solid #e2e8f0; overflow: hidden; flex-shrink: 0;
            display: flex; align-items: center; justify-content: center;
        }
        .sr-preview-img {
            width: 100%; height: 100%; object-fit: cover; display: block; cursor: zoom-in;
            transition: transform 0.25s ease;
        }
        .sr-card:hover .sr-preview-img { transform: scale(1.03); }
        .sr-preview-badge {
            position: absolute; right: 8px; bottom: 8px; background: rgba(15, 23, 42, 0.78);
            color: #ffffff; font-size: 0.68rem; font-weight: 700; padding: 3px 8px;
            border-radius: 999px; display: inline-flex; align-items: center; gap: 4px;
            pointer-events: none; backdrop-filter: blur(4px);
        }
        .sr-preview-doc {
            width: 100%; height: 100%; display: flex; flex-direction: column;
            align-items: center; justify-content: center; gap: 6px;
            background: linear-gradient(135deg, <?php echo $meta['bg']; ?> 0%, #f8fafc 100%);
            color: <?php echo $meta['color']; ?>; text-decoration: none;
        }
        .sr-preview-doc i { font-size: 2rem; }
        .sr-preview-doc span {
            font-size: 0.68rem; font-weight: 800; letter-spacing: 0.5px; text-transform: uppercase;
            background: #ffffff; color: #334155; padding: 2px 8px; border-radius: 999px;
            border: 1px solid #e2e8f0;
        }
        .sr-preview-box iframe { width: 100%; height: 100%; border: 0; display: block; }
        .sr-play-overlay {
            position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
            background: rgba(15, 23, 42, 0.22); cursor: pointer; transition: background 0.2s ease;
        }
        .sr-preview-box:hover .sr-play-overlay { background: rgba(15, 23, 42, 0.38); }
        .sr-play-circle {
            width: 52px; height: 52px; border-radius: 50%; background: rgba(220, 38, 38, 0.94);
            color: #ffffff; display: flex; align-items: center; justify-content: center;
            font-size: 1.15rem; box-shadow: 0 8px 20px rgba(0, 0, 0, 0.32);
            transition: transform 0.2s ease;
        }
        .sr-preview-box:hover .sr-play-circle { transform: scale(1.08); }
        .sr-video-modal-wrap {
            width: 100%; aspect-ratio: 16 / 9; background: #000000; border-radius: 10px; overflow: hidden;
        }
        .sr-video-modal-wrap iframe { width: 100%; height: 100%; border: 0; display: block; }
        .sr-card-body {
            padding: 12px 14px 14px; display: flex; flex-direction: column; flex: 1; gap: 8px;
        }
        .sr-badges { display: flex; flex-wrap: wrap; gap: 5px; margin-bottom: 5px; }
        .sr-pill {
            font-size: 0.68rem; font-weight: 800; padding: 2px 8px; border-radius: 999px;
            background: #f1f5f9; color: #334155;
        }
        .sr-pill.school { background: #e0f2fe; color: #0369a1; }
        .sr-pill.group  { background: #ede9fe; color: #6d28d9; }
        .sr-pill.subj   { background: #dcfce7; color: #15803d; }
        .sr-card-title {
            font-size: 0.94rem; font-weight: 800; color: #0f172a; margin: 0 0 4px 0; line-height: 1.3;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
            min-height: 2.5em;
        }
        .sr-card-desc {
            font-size: 0.8rem; color: #64748b; margin: 0; line-height: 1.45;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
        }
        .sr-actions {
            display: flex; align-items: center; justify-content: space-between; gap: 6px;
            padding-top: 8px; border-top: 1px solid #f1f5f9; flex-wrap: wrap; margin-top: auto;
        }
        .sr-action-btn {
            display: inline-flex; align-items: center; gap: 5px; padding: 6px 11px;
            border-radius: 8px; font-size: 0.78rem; font-weight: 700; text-decoration: none;
            background: <?php echo $meta['color']; ?>; color: #ffffff; border: none; cursor: pointer;
        }
        .sr-action-btn.outline {
            background: #f8fafc; color: #0f172a; border: 1px solid #cbd5e1;
        }
        .sr-modal {
            position: fixed; inset: 0; z-index: 9999; background: rgba(15, 23, 42, 0.82);
            display: none; align-items: center; justify-content: center; padding: 20px;
            backdrop-filter: blur(4px);
        }
        .sr-modal.open { display: flex; }
        .sr-modal-box {
            background: #ffffff; border-radius: 18px; max-width: 920px; width: 100%;
            max-height: 90vh; display: flex; flex-direction: column; overflow: hidden;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.35);
        }
        .sr-modal-head {
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            padding: 14px 18px; border-bottom: 1px solid #e2e8f0;
        }
        .sr-modal-body {
            background: #0f172a; display: flex; align-items: center; justify-content: center;
            overflow: auto; max-height: calc(90vh - 64px); padding: 12px;
        }
        .sr-modal-body img { max-width: 100%; max-height: 76vh; border-radius: 10px; object-fit: contain; }
        .sr-empty {
            background: #ffffff; border: 1px dashed #cbd5e1; border-radius: 16px;
            padding: 46px 20px; text-align: center; color: #64748b;
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="sr-wrap">
            <div class="sr-header">
                <div class="sr-title-box">
                    <div class="sr-icon-badge"><i class="fas <?php echo $meta['icon']; ?>"></i></div>
                    <div>
                        <h1 style="font-size: 1.5rem; font-weight: 900; color: #0f172a; margin: 0;">
                            <?php echo htmlspecialchars($meta['title']); ?>
                        </h1>
                        <p style="margin: 3px 0 0 0; color: #64748b; font-size: 0.88rem; font-weight: 500;">
                            <?php echo htmlspecialchars($meta['sub']); ?>
                        </p>
                    </div>
                </div>
                <span style="font-size: 0.82rem; font-weight: 800; color: #475569; background: #ffffff; border: 1px solid #e2e8f0; padding: 7px 13px; border-radius: 999px;">
                    <?php echo count($items); ?> Resource<?php echo count($items) === 1 ? '' : 's'; ?>
                </span>
            </div>

            <form method="GET" class="sr-filter-card">
                <div class="sr-filter-grid">
                    <div>
                        <label class="sr-label">School Name</label>
                        <select name="school" class="sr-input">
                            <option value="">All Schools</option>
                            <?php foreach ($schools as $sch): ?>
                                <option value="<?php echo htmlspecialchars($sch); ?>" <?php echo $filter_school === $sch ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($sch); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="sr-label">Group / Class</label>
                        <select name="group" class="sr-input">
                            <option value="">All Groups</option>
                            <?php foreach ($groups as $grp): ?>
                                <option value="<?php echo htmlspecialchars($grp); ?>" <?php echo $filter_group === $grp ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($grp); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="sr-label">Search Title / Subject</label>
                        <input type="text" name="q" class="sr-input" placeholder="Search keyword..." value="<?php echo htmlspecialchars($filter_q); ?>">
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button type="submit" class="sr-btn-primary" style="flex: 1;">
                            <i class="fas fa-filter"></i> Filter
                        </button>
                        <?php if ($filter_school !== '' || $filter_group !== '' || $filter_q !== ''): ?>
                            <a href="<?php echo htmlspecialchars(basename($_SERVER['PHP_SELF'], '.php')); ?>" class="sr-btn-reset">
                                Reset
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>

            <?php if (empty($items)): ?>
                <div class="sr-empty">
                    <i class="fas <?php echo $meta['icon']; ?>" style="font-size: 2.4rem; color: #cbd5e1; margin-bottom: 12px;"></i>
                    <div style="font-size: 1.05rem; font-weight: 800; color: #334155; margin-bottom: 4px;">Coming Soon</div>
                    <div style="font-size: 0.88rem;"><?php echo htmlspecialchars($meta['empty']); ?></div>
                </div>
            <?php else: ?>
                <div class="sr-grid">
                    <?php foreach ($items as $item):
                        $file_url = !empty($item['file_path']) ? '../' . ltrim($item['file_path'], '/') : '';
                        $ext_url  = trim((string)($item['external_url'] ?? ''));
                        $yt_id    = ($resource_type === 'video') ? sr_extract_youtube_id($ext_url) : null;
                        $file_ext = strtolower(pathinfo((string)($item['file_path'] ?? ''), PATHINFO_EXTENSION));
                        $ext_path_ext = strtolower(pathinfo((string)(parse_url($ext_url, PHP_URL_PATH) ?? ''), PATHINFO_EXTENSION));
                        $img_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];
                        $preview_img_url = '';
                        if ($file_url !== '' && in_array($file_ext, $img_exts, true)) {
                            $preview_img_url = $file_url;
                        } elseif ($ext_url !== '' && in_array($ext_path_ext, $img_exts, true)) {
                            $preview_img_url = $ext_url;
                        }
                        $doc_ext_label = strtoupper($file_ext !== '' ? $file_ext : ($resource_type === 'video' ? 'VIDEO' : 'LINK'));
                    ?>
                        <div class="sr-card">
                            <div class="sr-preview-box">
                                <?php if ($yt_id):
                                    $yt_thumb = 'https://img.youtube.com/vi/' . rawurlencode($yt_id) . '/hqdefault.jpg';
                                ?>
                                    <img
                                        src="<?php echo htmlspecialchars($yt_thumb); ?>"
                                        alt="<?php echo htmlspecialchars($item['title']); ?>"
                                        class="sr-preview-img"
                                        loading="lazy"
                                    >
                                    <div class="sr-play-overlay" onclick='openSrVideo(<?php echo json_encode($yt_id); ?>, <?php echo json_encode($item["title"]); ?>, <?php echo json_encode($ext_url); ?>)'>
                                        <span class="sr-play-circle"><i class="fas fa-play" style="margin-left: 2px;"></i></span>
                                    </div>
                                    <span class="sr-preview-badge"><i class="fab fa-youtube"></i> Video</span>
                                <?php elseif ($preview_img_url !== ''): ?>
                                    <img
                                        src="<?php echo htmlspecialchars($preview_img_url); ?>"
                                        alt="<?php echo htmlspecialchars($item['title']); ?>"
                                        class="sr-preview-img"
                                        loading="lazy"
                                        onclick='openSrPreview(<?php echo json_encode($preview_img_url); ?>, <?php echo json_encode($item["title"]); ?>)'
                                    >
                                    <span class="sr-preview-badge"><i class="fas fa-expand"></i> Click to Preview</span>
                                <?php else: ?>
                                    <a href="<?php echo htmlspecialchars($file_url !== '' ? $file_url : ($ext_url !== '' ? $ext_url : '#')); ?>" target="_blank" rel="noopener noreferrer" class="sr-preview-doc">
                                        <i class="fas <?php echo $meta['icon']; ?>"></i>
                                        <span><?php echo htmlspecialchars($doc_ext_label); ?></span>
                                    </a>
                                <?php endif; ?>
                            </div>

                            <div class="sr-card-body">
                                <div>
                                    <div class="sr-badges">
                                        <?php if (!empty($item['target_school'])): ?>
                                            <span class="sr-pill school"><i class="fas fa-school"></i> <?php echo htmlspecialchars($item['target_school']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($item['target_group'])): ?>
                                            <span class="sr-pill group"><i class="fas fa-layer-group"></i> <?php echo htmlspecialchars($item['target_group']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($item['subject'])): ?>
                                            <span class="sr-pill subj"><?php echo htmlspecialchars($item['subject']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <h3 class="sr-card-title"><?php echo htmlspecialchars($item['title']); ?></h3>
                                    <?php if (!empty($item['description'])): ?>
                                        <p class="sr-card-desc"><?php echo nl2br(htmlspecialchars($item['description'])); ?></p>
                                    <?php endif; ?>
                                </div>

                                <div class="sr-actions">
                                    <span style="font-size: 0.76rem; color: #94a3b8; font-weight: 600;">
                                        <?php echo date('d M Y', strtotime($item['created_at'])); ?>
                                    </span>
                                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                        <?php if ($preview_img_url !== ''): ?>
                                            <button type="button" class="sr-action-btn" onclick='openSrPreview(<?php echo json_encode($preview_img_url); ?>, <?php echo json_encode($item["title"]); ?>)'>
                                                <i class="fas fa-eye"></i> Preview
                                            </button>
                                            <a href="<?php echo htmlspecialchars($preview_img_url); ?>" download class="sr-action-btn outline">
                                                <i class="fas fa-download"></i> Download
                                            </a>
                                        <?php else: ?>
                                            <?php if ($file_url !== ''): ?>
                                                <a href="<?php echo htmlspecialchars($file_url); ?>" target="_blank" class="sr-action-btn">
                                                    <i class="fas fa-eye"></i> Open
                                                </a>
                                                <a href="<?php echo htmlspecialchars($file_url); ?>" download class="sr-action-btn outline">
                                                    <i class="fas fa-download"></i> Download
                                                </a>
                                            <?php endif; ?>
                                            <?php if ($yt_id): ?>
                                                <button type="button" class="sr-action-btn" onclick='openSrVideo(<?php echo json_encode($yt_id); ?>, <?php echo json_encode($item["title"]); ?>, <?php echo json_encode($ext_url); ?>)'>
                                                    <i class="fas fa-play"></i> Watch Video
                                                </button>
                                            <?php elseif ($ext_url !== ''): ?>
                                                <a href="<?php echo htmlspecialchars($ext_url); ?>" target="_blank" rel="noopener noreferrer" class="sr-action-btn">
                                                    <i class="fas <?php echo $resource_type === 'video' ? 'fa-play' : 'fa-arrow-up-right-from-square'; ?>"></i>
                                                    <?php echo $resource_type === 'video' ? 'Watch Video' : 'Open Link'; ?>
                                                </a>
                                            <?php endif; ?>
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

    <div id="srPreviewModal" class="sr-modal" onclick="if(event.target === this) closeSrPreview();">
        <div class="sr-modal-box">
            <div class="sr-modal-head">
                <strong id="srModalTitle" style="font-size: 1rem; color: #0f172a;">Preview</strong>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <a id="srModalDownload" href="#" download class="sr-action-btn outline" style="padding: 6px 12px;">
                        <i class="fas fa-download"></i> Download
                    </a>
                    <button type="button" onclick="closeSrPreview()" style="border: none; background: #f1f5f9; color: #0f172a; width: 34px; height: 34px; border-radius: 10px; font-weight: 800; cursor: pointer;">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
            <div class="sr-modal-body">
                <img id="srModalImg" src="" alt="Preview" style="display: none;">
                <div id="srVideoContainer" class="sr-video-modal-wrap" style="display: none;">
                    <iframe id="srModalIframe" src="" title="Video Player" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>
            </div>
        </div>
    </div>

    <script>
        function openSrPreview(src, title) {
            var imgEl = document.getElementById('srModalImg');
            var vidWrap = document.getElementById('srVideoContainer');
            var iframeEl = document.getElementById('srModalIframe');
            var dlBtn = document.getElementById('srModalDownload');

            iframeEl.src = '';
            vidWrap.style.display = 'none';
            imgEl.src = src;
            imgEl.style.display = 'block';

            dlBtn.href = src;
            dlBtn.setAttribute('download', '');
            dlBtn.removeAttribute('target');
            dlBtn.innerHTML = '<i class="fas fa-download"></i> Download';

            document.getElementById('srModalTitle').textContent = title || 'Preview';
            document.getElementById('srPreviewModal').classList.add('open');
        }
        function openSrVideo(ytId, title, extUrl) {
            var imgEl = document.getElementById('srModalImg');
            var vidWrap = document.getElementById('srVideoContainer');
            var iframeEl = document.getElementById('srModalIframe');
            var dlBtn = document.getElementById('srModalDownload');

            imgEl.src = '';
            imgEl.style.display = 'none';
            iframeEl.src = 'https://www.youtube.com/embed/' + encodeURIComponent(ytId) + '?autoplay=1&rel=0';
            vidWrap.style.display = 'block';

            dlBtn.href = extUrl || ('https://www.youtube.com/watch?v=' + encodeURIComponent(ytId));
            dlBtn.removeAttribute('download');
            dlBtn.setAttribute('target', '_blank');
            dlBtn.setAttribute('rel', 'noopener noreferrer');
            dlBtn.innerHTML = '<i class="fab fa-youtube"></i> Open on YouTube';

            document.getElementById('srModalTitle').textContent = title || 'Video Player';
            document.getElementById('srPreviewModal').classList.add('open');
        }
        function closeSrPreview() {
            document.getElementById('srPreviewModal').classList.remove('open');
            document.getElementById('srModalImg').src = '';
            document.getElementById('srModalIframe').src = '';
        }
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') closeSrPreview();
        });
    </script>
</body>
</html>
