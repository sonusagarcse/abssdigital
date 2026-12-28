<?php
// admin/blogs.php - SEO-Friendly Blog & Article Management System
require_once 'includes/auth.php';
require_once __DIR__ . '/../includes/blog_helper.php';

$msg = '';
$err = '';

// Helper: Generate clean URL-safe slug
function create_blog_slug($conn, $text, $exclude_id = 0) {
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');
    if (empty($slug)) {
        $slug = 'post-' . time();
    }

    $base_slug = $slug;
    $counter = 2;
    while (true) {
        if ($exclude_id > 0) {
            $stmt = $conn->prepare("SELECT id FROM blogs WHERE slug = ? AND id != ?");
            $stmt->bind_param("si", $slug, $exclude_id);
        } else {
            $stmt = $conn->prepare("SELECT id FROM blogs WHERE slug = ?");
            $stmt->bind_param("s", $slug);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows === 0) {
            $stmt->close();
            break;
        }
        $stmt->close();
        $slug = $base_slug . '-' . $counter;
        $counter++;
    }
    return $slug;
}

// 0. Handle Sidebar Advertisement Banner Settings
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_blog_ad'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch. Please refresh and try again.";
    } else {
        $ad_enabled = isset($_POST['blog_ad_enabled']) ? '1' : '0';
        $ad_title = trim($_POST['blog_ad_title'] ?? 'Admissions Open 2026-27');
        $ad_link = trim($_POST['blog_ad_link'] ?? 'admission.php');
        $ad_image = trim($_POST['existing_ad_image'] ?? '');

        if (isset($_POST['remove_ad_image']) && !empty($ad_image)) {
            if (file_exists(__DIR__ . '/../' . $ad_image)) {
                @unlink(__DIR__ . '/../' . $ad_image);
            }
            $ad_image = '';
        }

        if (isset($_FILES['blog_ad_image']) && $_FILES['blog_ad_image']['error'] === UPLOAD_ERR_OK && !empty($_FILES['blog_ad_image']['name'])) {
            $upload_dir = __DIR__ . '/../uploads/blogs/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            $ext = strtolower(pathinfo($_FILES['blog_ad_image']['name'], PATHINFO_EXTENSION));
            $allowed_ext = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            $img_info = @getimagesize($_FILES['blog_ad_image']['tmp_name']);

            if (!in_array($ext, $allowed_ext) || !$img_info) {
                $err = "Invalid ad image format. Allowed: JPG, PNG, WEBP, GIF.";
            } elseif ($_FILES['blog_ad_image']['size'] > 5 * 1024 * 1024) {
                $err = "Ad image must be under 5MB.";
            } else {
                $new_ad_file = 'ad-banner-' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['blog_ad_image']['tmp_name'], $upload_dir . $new_ad_file)) {
                    if (!empty($ad_image) && file_exists(__DIR__ . '/../' . $ad_image)) {
                        @unlink(__DIR__ . '/../' . $ad_image);
                    }
                    $ad_image = 'uploads/blogs/' . $new_ad_file;
                } else {
                    $err = "Failed to upload advertisement image.";
                }
            }
        }

        if (empty($err)) {
            $ad_settings = [
                'blog_ad_enabled' => $ad_enabled,
                'blog_ad_title' => $ad_title,
                'blog_ad_link' => $ad_link,
                'blog_ad_image' => $ad_image
            ];
            $s_stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
            foreach ($ad_settings as $k => $v) {
                $s_stmt->bind_param("ss", $k, $v);
                $s_stmt->execute();
            }
            $s_stmt->close();
            $msg = "Blog sidebar advertisement settings saved!";
            log_activity('blog_ad_updated', "Updated blog sidebar advertisement banner");
        }
    }
}

// 1. Handle Create / Update Blog Post
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_blog'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch. Please refresh and try again.";
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $blog_data = extract_blog_form_payload($_POST);
        $title = $blog_data['title'];
        $raw_slug = $blog_data['slug'];
        $category = $blog_data['category'];
        $excerpt = $blog_data['excerpt'];
        $content = $blog_data['content'];
        $image_alt = $blog_data['image_alt'];
        $author_name = $blog_data['author_name'];
        $meta_title = $blog_data['meta_title'];
        $meta_description = $blog_data['meta_description'];
        $meta_keywords = $blog_data['meta_keywords'];
        $status = $blog_data['status'];

        if (empty($title) || empty(strip_tags($content))) {
            $err = "Article Title and Content are required.";
        } else {
            $slug = create_blog_slug($conn, !empty($raw_slug) ? $raw_slug : $title, $id);
            $word_count = str_word_count(strip_tags($content));
            $reading_time = max(1, (int)ceil($word_count / 200));

            if (empty($excerpt)) {
                $plain = trim(preg_replace('/\s+/', ' ', strip_tags($content)));
                $p_len = function_exists('mb_strlen') ? mb_strlen($plain, 'UTF-8') : strlen($plain);
                $excerpt = (function_exists('mb_substr') ? mb_substr($plain, 0, 180, 'UTF-8') : substr($plain, 0, 180)) . ($p_len > 180 ? '...' : '');
            }

            // Handle Featured Image Upload
            $featured_image = trim($_POST['existing_image'] ?? '');
            if (isset($_FILES['featured_image']) && $_FILES['featured_image']['error'] === UPLOAD_ERR_OK && !empty($_FILES['featured_image']['name'])) {
                $upload_dir = __DIR__ . '/../uploads/blogs/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                $ext = strtolower(pathinfo($_FILES['featured_image']['name'], PATHINFO_EXTENSION));
                $allowed_ext = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
                $img_info = @getimagesize($_FILES['featured_image']['tmp_name']);

                if (!in_array($ext, $allowed_ext) || !$img_info) {
                    $err = "Invalid featured image. Allowed formats: JPG, PNG, WEBP, GIF.";
                } elseif ($_FILES['featured_image']['size'] > 5 * 1024 * 1024) {
                    $err = "Featured image must be under 5MB.";
                } else {
                    $new_filename = $slug . '-' . time() . '.' . $ext;
                    if (move_uploaded_file($_FILES['featured_image']['tmp_name'], $upload_dir . $new_filename)) {
                        // Remove old image if replaced
                        if (!empty($featured_image) && file_exists(__DIR__ . '/../' . $featured_image)) {
                            @unlink(__DIR__ . '/../' . $featured_image);
                        }
                        $featured_image = 'uploads/blogs/' . $new_filename;
                    } else {
                        $err = "Failed to save uploaded image.";
                    }
                }
            }

            if (empty($err)) {
                if ($id > 0) {
                    $stmt = $conn->prepare("UPDATE blogs SET title=?, slug=?, category=?, excerpt=?, content=?, featured_image=?, image_alt=?, author_name=?, reading_time=?, meta_title=?, meta_description=?, meta_keywords=?, status=?, published_at = CASE WHEN status='published' AND published_at IS NULL THEN NOW() ELSE published_at END WHERE id=?");
                    $stmt->bind_param(
                        "ssssssssissssi",
                        $title, $slug, $category, $excerpt, $content, $featured_image, $image_alt,
                        $author_name, $reading_time, $meta_title, $meta_description, $meta_keywords, $status, $id
                    );
                    if ($stmt->execute()) {
                        $msg = "Blog article updated successfully!";
                        log_activity('blog_updated', "Updated blog post: $title ($slug)");
                    } else {
                        $err = "Database error updating blog post.";
                    }
                    $stmt->close();
                } else {
                    $tid_blg = function_exists('current_tenant_id') ? current_tenant_id() : 1;
                    $pub_at = ($status === 'published') ? date('Y-m-d H:i:s') : null;
                    $stmt = $conn->prepare("INSERT INTO blogs (tenant_id, title, slug, category, excerpt, content, featured_image, image_alt, author_name, reading_time, meta_title, meta_description, meta_keywords, status, published_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param(
                        "issssssssisssss",
                        $tid_blg, $title, $slug, $category, $excerpt, $content, $featured_image, $image_alt,
                        $author_name, $reading_time, $meta_title, $meta_description, $meta_keywords, $status, $pub_at
                    );
                    if ($stmt->execute()) {
                        $msg = ($status === 'published') ? "Blog article published successfully!" : "Blog draft saved successfully!";
                        log_activity('blog_created', "Created blog post: $title ($slug)");
                        $stmt->close();
                        header("Location: blogs?msg=created");
                        exit();
                    } else {
                        $err = "Database error creating blog post.";
                        $stmt->close();
                    }
                }
            }
        }
    }
}

// 2. Handle Status Toggle
if (isset($_GET['toggle_status']) && validate_csrf_token($_GET['token'] ?? '')) {
    $tid = (int)$_GET['toggle_status'];
    $stmt = $conn->prepare("UPDATE blogs SET status = IF(status='published','draft','published'), published_at = IF(status='draft' AND published_at IS NULL, NOW(), published_at) WHERE id = ?");
    $stmt->bind_param("i", $tid);
    $stmt->execute();
    $stmt->close();
    header("Location: blogs.php?msg=status_updated");
    exit();
}

// 3. Handle Delete
if (isset($_GET['delete']) && validate_csrf_token($_GET['token'] ?? '')) {
    $did = (int)$_GET['delete'];
    $stmt = $conn->prepare("SELECT title, featured_image FROM blogs WHERE id = ?");
    $stmt->bind_param("i", $did);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        if (!empty($row['featured_image']) && file_exists(__DIR__ . '/../' . $row['featured_image'])) {
            @unlink(__DIR__ . '/../' . $row['featured_image']);
        }
        $del = $conn->prepare("DELETE FROM blogs WHERE id = ?");
        $del->bind_param("i", $did);
        $del->execute();
        $del->close();
        log_activity('blog_deleted', "Deleted blog post: " . $row['title']);
    }
    $stmt->close();
    header("Location: blogs.php?msg=deleted");
    exit();
}

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'created') $msg = "Blog article saved successfully!";
    if ($_GET['msg'] === 'status_updated') $msg = "Article visibility updated.";
    if ($_GET['msg'] === 'deleted') $msg = "Article deleted permanently.";
}

// Determine Mode: List vs Editor
$is_editor = !empty($force_new_blog_editor) || (isset($_GET['write']) && $_GET['write'] === '1') || (isset($_GET['compose']) && $_GET['compose'] === '1') || (isset($_GET['action']) && $_GET['action'] === 'new');
$edit_post = null;
if (isset($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM blogs WHERE id = ?");
    $stmt->bind_param("i", $eid);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows > 0) {
        $edit_post = $res->fetch_assoc();
        $is_editor = true;
    }
    $stmt->close();
}

// Fetch Blog List & Stats
$filter_status = $_GET['status'] ?? 'all';
$search_q = trim($_GET['q'] ?? '');

$tid_blg_list = function_exists('current_tenant_id') ? current_tenant_id() : 1;
$stats_res = $conn->query("SELECT COUNT(*) AS total, SUM(status='published') AS published, SUM(status='draft') AS drafts, COALESCE(SUM(views),0) AS total_views FROM blogs WHERE COALESCE(tenant_id, 1) = $tid_blg_list");
$stats = $stats_res ? $stats_res->fetch_assoc() : ['total' => 0, 'published' => 0, 'drafts' => 0, 'total_views' => 0];

$posts = [];
if (!$is_editor) {
    $sql = "SELECT * FROM blogs WHERE COALESCE(tenant_id, 1) = $tid_blg_list";
    $types = "";
    $params = [];
    if ($filter_status === 'published' || $filter_status === 'draft') {
        $sql .= " AND status = ?";
        $types .= "s";
        $params[] = $filter_status;
    }
    if (!empty($search_q)) {
        $sql .= " AND (title LIKE ? OR category LIKE ? OR slug LIKE ?)";
        $like = "%$search_q%";
        $types .= "sss";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    $sql .= " ORDER BY created_at DESC";
    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $posts[] = $r;
    }
    $stmt->close();
}

$categories = [];
$cat_q = $conn->query("SELECT name FROM blog_categories ORDER BY name ASC");
if ($cat_q && $cat_q->num_rows > 0) {
    while ($cr = $cat_q->fetch_assoc()) {
        $categories[] = $cr['name'];
    }
}
if (empty($categories)) {
    $categories = ['Exam Tips', 'Netarhat Guide', 'Sainik School', 'Navodaya Vidyalaya', 'Simultala', 'Campus News', 'Parenting & Study'];
}
$base_app_url = defined('APP_URL') ? rtrim(APP_URL, '/') : '/abss';
$site_settings = getAllSettings(true);
$blog_ad_enabled = ($site_settings['blog_ad_enabled'] ?? '1') === '1';
$blog_ad_image = $site_settings['blog_ad_image'] ?? '';
$blog_ad_link = $site_settings['blog_ad_link'] ?? 'admission.php';
$blog_ad_title = $site_settings['blog_ad_title'] ?? 'Admissions Open 2026-27';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blog &amp; SEO Manager | ABSS Admin</title>
    <?php include 'includes/head_css.php'; ?>
    <?php if ($is_editor): ?>
    <link href="https://cdn.quilljs.com/1.3.7/quill.snow.css" rel="stylesheet">
    <?php endif; ?>
    <style>
        .blog-stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 18px; margin-bottom: 28px; }
        .blog-stat-card { background: #fff; border-radius: 20px; padding: 20px 22px; border: 1px solid #e2e8f0; display: flex; align-items: center; gap: 16px; box-shadow: 0 4px 16px rgba(15,23,42,0.03); }
        .blog-stat-icon { width: 48px; height: 48px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; flex-shrink: 0; }
        .blog-card { background: #fff; border-radius: 24px; padding: 26px; border: 1px solid #e2e8f0; box-shadow: 0 8px 25px rgba(15,23,42,0.03); }
        .status-pill { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 50px; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; text-decoration: none; }
        .status-published { background: #dcfce7; color: #15803d; }
        .status-draft { background: #fef3c7; color: #b45309; }
        .editor-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 24px; align-items: start; }
        .seo-box { background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 20px; padding: 22px; margin-top: 24px; }
        .google-preview { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 16px; margin-top: 14px; font-family: Arial, sans-serif; }
        .gp-url { color: #202124; font-size: 0.78rem; margin-bottom: 3px; word-break: break-all; }
        .gp-title { color: #1a0dab; font-size: 1.05rem; font-weight: 600; margin-bottom: 4px; line-height: 1.3; }
        .gp-desc { color: #4d5156; font-size: 0.84rem; line-height: 1.45; }
        .char-counter { font-size: 0.75rem; font-weight: 700; float: right; }
        .char-ok { color: #16a34a; }
        .char-warn { color: #d97706; }
        .char-bad { color: #dc2626; }
        #quillEditor { height: 380px; background: #fff; border-bottom-left-radius: 12px; border-bottom-right-radius: 12px; font-family: inherit; font-size: 0.95rem; }
        .ql-toolbar.ql-snow { border-top-left-radius: 12px; border-top-right-radius: 12px; background: #f8fafc; border-color: #cbd5e1; }
        .ql-container.ql-snow { border-color: #cbd5e1; }
        .blog-thumb { width: 64px; height: 48px; object-fit: cover; border-radius: 10px; border: 1px solid #e2e8f0; background: #f1f5f9; flex-shrink: 0; }
        .blogs-table-wrap { width: 100%; overflow-x: auto; }
        .blogs-table { width: 100%; border-collapse: collapse; table-layout: fixed; min-width: 860px; }
        .blogs-table th { padding: 12px 12px; border-bottom: 2px solid #f1f5f9; text-align: left; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; font-weight: 800; white-space: nowrap; }
        .blogs-table td { padding: 14px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        .blogs-table tr:hover td { background: #f8fafc; }
        .col-article { width: 42%; }
        .col-category { width: 14%; white-space: nowrap; }
        .col-seo { width: 12%; white-space: nowrap; }
        .col-status { width: 13%; white-space: nowrap; }
        .col-views { width: 7%; white-space: nowrap; text-align: center !important; }
        .col-actions { width: 12%; white-space: nowrap; text-align: right !important; }
        .article-cell-info { min-width: 0; flex: 1; }
        .article-cell-title { font-weight: 800; color: #0f172a; font-size: 0.94rem; margin-bottom: 4px; line-height: 1.35; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .article-cell-meta { font-size: 0.75rem; color: #64748b; display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
        .article-cell-meta code { background: #f1f5f9; padding: 2px 7px; border-radius: 6px; color: #475569; max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: inline-block; vertical-align: middle; }
        .action-icon-btn { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 8px; text-decoration: none; font-size: 0.85rem; transition: all 0.15s; }
        .action-icon-btn:hover { transform: translateY(-1px); }
        @media (max-width: 992px) {
            .editor-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 28px; flex-wrap: wrap; gap: 15px;">
            <div>
                <h1 style="margin:0 0 4px 0;">Blog &amp; SEO Articles</h1>
                <p style="margin:0; color:#64748b;">Publish exam guides, study tips, and campus stories optimized for Google Search.</p>
            </div>
            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <?php if ($is_editor): ?>
                    <a href="blogs.php" class="btn-glass" style="text-decoration:none; display:inline-flex; align-items:center; gap:8px;">
                        <i class="fas fa-arrow-left"></i> Back to All Posts
                    </a>
                <?php else: ?>
                    <button type="button" onclick="toggleAdPanel()" class="btn-glass" style="display:inline-flex; align-items:center; gap:8px; cursor:pointer;">
                        <i class="fas fa-ad" style="color:#ea580c;"></i> Sidebar Ad Banner
                    </button>
                    <a href="<?php echo $base_app_url; ?>/blog" target="_blank" class="btn-glass" style="text-decoration:none; display:inline-flex; align-items:center; gap:8px;">
                        <i class="fas fa-external-link-alt"></i> View Public Blog
                    </a>
                    <a href="new_blog" class="btn-portal" style="text-decoration:none; display:inline-flex; align-items:center; gap:8px;">
                        <i class="fas fa-plus"></i> Write New Article
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <?php if ($msg): ?>
            <div style="background:#f0fdf4; border:1px solid #86efac; color:#166534; padding:14px 20px; border-radius:14px; margin-bottom:22px; font-weight:700;">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($msg); ?>
            </div>
        <?php endif; ?>
        <?php if ($err): ?>
            <div style="background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; padding:14px 20px; border-radius:14px; margin-bottom:22px; font-weight:700;">
                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($err); ?>
            </div>
        <?php endif; ?>

        <?php if (!$is_editor): ?>
            <!-- SIDEBAR ADVERTISEMENT BANNER CONFIG PANEL -->
            <div id="adConfigPanel" class="blog-card" style="display:none; margin-bottom:24px; border:1.5px solid #fed7aa; background:#fffbeb;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
                    <div style="display:flex; align-items:center; gap:10px;">
                        <i class="fas fa-bullhorn" style="color:#ea580c; font-size:1.2rem;"></i>
                        <h3 style="margin:0; font-size:1.08rem; color:#0f172a;">Blog Sidebar Advertisement Banner</h3>
                    </div>
                    <button type="button" onclick="toggleAdPanel()" style="background:none; border:none; color:#64748b; font-size:1.1rem; cursor:pointer;"><i class="fas fa-times"></i></button>
                </div>
                <form method="POST" enctype="multipart/form-data" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:16px; align-items:end;">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="existing_ad_image" value="<?php echo htmlspecialchars($blog_ad_image); ?>">

                    <div class="portal-input-group" style="margin-bottom:0;">
                        <label>Upload Ad Image (300x250 / 4:5 / Square)</label>
                        <input type="file" name="blog_ad_image" accept="image/*">
                        <?php if (!empty($blog_ad_image)): ?>
                            <div style="margin-top:8px; display:flex; align-items:center; gap:10px;">
                                <img src="../<?php echo htmlspecialchars($blog_ad_image); ?>" alt="Current Ad" style="height:44px; border-radius:8px; border:1px solid #cbd5e1;">
                                <label style="font-size:0.78rem; color:#dc2626; font-weight:700; display:flex; align-items:center; gap:4px; margin:0; cursor:pointer;">
                                    <input type="checkbox" name="remove_ad_image" value="1"> Remove Image
                                </label>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="portal-input-group" style="margin-bottom:0;">
                        <label>Ad Title / Alt Text</label>
                        <input type="text" name="blog_ad_title" value="<?php echo htmlspecialchars($blog_ad_title); ?>" placeholder="Admissions Open 2026-27">
                    </div>

                    <div class="portal-input-group" style="margin-bottom:0;">
                        <label>Click Destination URL</label>
                        <input type="text" name="blog_ad_link" value="<?php echo htmlspecialchars($blog_ad_link); ?>" placeholder="admission.php or https://...">
                    </div>

                    <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap;">
                        <label style="display:flex; align-items:center; gap:6px; font-weight:800; font-size:0.86rem; color:#0f172a; cursor:pointer; margin:0;">
                            <input type="checkbox" name="blog_ad_enabled" value="1" <?php echo $blog_ad_enabled ? 'checked' : ''; ?>> Show Ad on Blog
                        </label>
                        <button type="submit" name="save_blog_ad" class="btn-portal" style="padding:10px 20px;">
                            <i class="fas fa-save"></i> Save Ad Settings
                        </button>
                    </div>
                </form>
            </div>
            <script>
                function toggleAdPanel() {
                    var p = document.getElementById('adConfigPanel');
                    if (p) p.style.display = (p.style.display === 'none' || p.style.display === '') ? 'block' : 'none';
                }
            </script>

            <!-- STATS -->
            <div class="blog-stats-grid">
                <div class="blog-stat-card">
                    <div class="blog-stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="fas fa-newspaper"></i></div>
                    <div>
                        <div style="font-size:1.5rem; font-weight:900; color:#0f172a;"><?php echo (int)$stats['total']; ?></div>
                        <div style="font-size:0.8rem; font-weight:700; color:#64748b;">Total Articles</div>
                    </div>
                </div>
                <div class="blog-stat-card">
                    <div class="blog-stat-icon" style="background:#f0fdf4; color:#16a34a;"><i class="fas fa-globe"></i></div>
                    <div>
                        <div style="font-size:1.5rem; font-weight:900; color:#0f172a;"><?php echo (int)$stats['published']; ?></div>
                        <div style="font-size:0.8rem; font-weight:700; color:#64748b;">Published Live</div>
                    </div>
                </div>
                <div class="blog-stat-card">
                    <div class="blog-stat-icon" style="background:#fef3c7; color:#d97706;"><i class="fas fa-pencil-ruler"></i></div>
                    <div>
                        <div style="font-size:1.5rem; font-weight:900; color:#0f172a;"><?php echo (int)$stats['drafts']; ?></div>
                        <div style="font-size:0.8rem; font-weight:700; color:#64748b;">Saved Drafts</div>
                    </div>
                </div>
                <div class="blog-stat-card">
                    <div class="blog-stat-icon" style="background:#f5f3ff; color:#7c3aed;"><i class="fas fa-eye"></i></div>
                    <div>
                        <div style="font-size:1.5rem; font-weight:900; color:#0f172a;"><?php echo number_format((int)$stats['total_views']); ?></div>
                        <div style="font-size:0.8rem; font-weight:700; color:#64748b;">Total Readers</div>
                    </div>
                </div>
            </div>

            <!-- FILTER & TABLE -->
            <div class="blog-card">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px; margin-bottom:20px;">
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <a href="blogs.php?status=all" class="status-pill" style="<?php echo $filter_status === 'all' ? 'background:#0f172a; color:#fff;' : 'background:#f1f5f9; color:#475569;'; ?>">All</a>
                        <a href="blogs.php?status=published" class="status-pill" style="<?php echo $filter_status === 'published' ? 'background:#16a34a; color:#fff;' : 'background:#f1f5f9; color:#475569;'; ?>">Published</a>
                        <a href="blogs.php?status=draft" class="status-pill" style="<?php echo $filter_status === 'draft' ? 'background:#d97706; color:#fff;' : 'background:#f1f5f9; color:#475569;'; ?>">Drafts</a>
                    </div>
                    <form method="GET" style="display:flex; gap:8px;">
                        <input type="hidden" name="status" value="<?php echo htmlspecialchars($filter_status); ?>">
                        <input type="text" name="q" value="<?php echo htmlspecialchars($search_q); ?>" placeholder="Search title or slug..." style="padding:9px 14px; border:1px solid #cbd5e1; border-radius:10px; font-size:0.85rem;">
                        <button type="submit" class="btn-portal" style="padding:9px 16px;">Search</button>
                    </form>
                </div>

                <?php if (empty($posts)): ?>
                    <div style="text-align:center; padding:50px 20px; color:#64748b;">
                        <i class="fas fa-feather-alt" style="font-size:2.8rem; color:#cbd5e1; margin-bottom:12px;"></i>
                        <h3 style="margin:0 0 6px 0; color:#334155;">No Blog Articles Yet</h3>
                        <p style="margin:0 0 18px 0;">Start publishing SEO-optimized articles to drive organic traffic from Google.</p>
                        <a href="new_blog" class="btn-portal" style="text-decoration:none;">Write First Article</a>
                    </div>
                <?php else: ?>
                    <div class="blogs-table-wrap">
                        <table class="blogs-table">
                            <thead>
                                <tr>
                                    <th class="col-article">Article</th>
                                    <th class="col-category">Category</th>
                                    <th class="col-seo">SEO Health</th>
                                    <th class="col-status">Status</th>
                                    <th class="col-views">Views</th>
                                    <th class="col-actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($posts as $p): 
                                    $seo_ok = !empty($p['meta_title']) && !empty($p['meta_description']) && !empty($p['image_alt']);
                                ?>
                                <tr>
                                    <td class="col-article">
                                        <div style="display:flex; align-items:center; gap:12px; min-width:0;">
                                            <?php if (!empty($p['featured_image'])): ?>
                                                <img src="../<?php echo htmlspecialchars($p['featured_image']); ?>" alt="" class="blog-thumb">
                                            <?php else: ?>
                                                <div class="blog-thumb" style="display:flex; align-items:center; justify-content:center; color:#94a3b8;"><i class="fas fa-image"></i></div>
                                            <?php endif; ?>
                                            <div class="article-cell-info">
                                                <div class="article-cell-title" title="<?php echo htmlspecialchars($p['title']); ?>"><?php echo htmlspecialchars($p['title']); ?></div>
                                                <div class="article-cell-meta">
                                                    <code title="/blog/<?php echo htmlspecialchars($p['slug']); ?>">/blog/<?php echo htmlspecialchars($p['slug']); ?></code>
                                                    <span>• <?php echo (int)$p['reading_time']; ?> min read</span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="col-category">
                                        <span style="background:#eff6ff; color:#2563eb; padding:5px 11px; border-radius:8px; font-size:0.76rem; font-weight:800; display:inline-block;"><?php echo htmlspecialchars($p['category']); ?></span>
                                    </td>
                                    <td class="col-seo">
                                        <?php if ($seo_ok): ?>
                                            <span style="color:#16a34a; font-weight:800; font-size:0.8rem;"><i class="fas fa-check-circle"></i> Optimized</span>
                                        <?php else: ?>
                                            <span style="color:#d97706; font-weight:700; font-size:0.8rem;"><i class="fas fa-exclamation-circle"></i> Basic</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-status">
                                        <a href="?toggle_status=<?php echo $p['id']; ?>&token=<?php echo urlencode(get_csrf_token()); ?>" class="status-pill <?php echo $p['status'] === 'published' ? 'status-published' : 'status-draft'; ?>" title="Click to toggle visibility">
                                            <i class="fas <?php echo $p['status'] === 'published' ? 'fa-check-circle' : 'fa-clock'; ?>"></i>
                                            <?php echo ucfirst($p['status']); ?>
                                        </a>
                                    </td>
                                    <td class="col-views" style="font-weight:800; color:#334155;">
                                        <?php echo number_format((int)$p['views']); ?>
                                    </td>
                                    <td class="col-actions">
                                        <div style="display:inline-flex; gap:6px; align-items:center; justify-content:flex-end;">
                                            <a href="<?php echo $base_app_url; ?>/blog/<?php echo urlencode($p['slug']); ?>" target="_blank" class="action-icon-btn" style="background:#e0f2fe; color:#0284c7;" title="View Live"><i class="fas fa-eye"></i></a>
                                            <a href="blogs.php?edit=<?php echo $p['id']; ?>" class="action-icon-btn" style="background:#eff6ff; color:#2563eb;" title="Edit Article"><i class="fas fa-edit"></i></a>
                                            <a href="?delete=<?php echo $p['id']; ?>&token=<?php echo urlencode(get_csrf_token()); ?>" class="action-icon-btn" style="background:#fef2f2; color:#dc2626;" onclick="return confirm('Delete this blog article permanently?')" title="Delete"><i class="fas fa-trash"></i></a>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

        <?php else: ?>
            <!-- CREATE / EDIT BLOG FORM -->
            <form method="POST" action="blogs" enctype="multipart/form-data" id="blogForm">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="id" value="<?php echo (int)($edit_post['id'] ?? 0); ?>">
                <input type="hidden" name="existing_image" value="<?php echo htmlspecialchars($edit_post['featured_image'] ?? ''); ?>">
                <input type="hidden" name="payload_enc" id="blogPayloadEnc" value="">
                <input type="hidden" name="save_blog" value="1">

                <div class="editor-grid">
                    <!-- LEFT: MAIN CONTENT -->
                    <div class="blog-card">
                        <div class="portal-input-group" style="margin-bottom:18px;">
                            <label>Article Title (H1) <span style="color:#ef4444;">*</span></label>
                            <input type="text" name="title" id="blogTitle" value="<?php echo htmlspecialchars($edit_post['title'] ?? ''); ?>" placeholder="e.g. How to Crack Netarhat Vidyalaya Entrance Exam 2027" required>
                            <input type="hidden" name="title_b64" id="blogTitleB64" value="">
                        </div>

                        <div class="portal-input-group" style="margin-bottom:18px;">
                            <label>SEO URL Slug <small style="color:#64748b; font-weight:500;">(lowercase, hyphens only)</small></label>
                            <div style="display:flex; align-items:center; background:#f8fafc; border:1px solid #cbd5e1; border-radius:12px; overflow:hidden;">
                                <span style="padding:10px 12px; color:#64748b; font-size:0.82rem; font-weight:700; border-right:1px solid #cbd5e1; background:#f1f5f9;">/blog/</span>
                                <input type="text" name="slug" id="blogSlug" value="<?php echo htmlspecialchars($edit_post['slug'] ?? ''); ?>" placeholder="auto-generated-from-title" style="border:none; background:transparent; flex:1; padding:10px 12px; outline:none;">
                            </div>
                        </div>

                        <div class="portal-input-group" style="margin-bottom:18px;">
                            <label>Article Content <span style="color:#ef4444;">*</span></label>
                            <div id="quillEditor"><?php echo $edit_post['content'] ?? ''; ?></div>
                            <textarea name="content" id="blogContent" style="display:none;"></textarea>
                            <input type="hidden" name="content_b64" id="blogContentB64" value="">
                        </div>

                        <div class="portal-input-group" style="margin-bottom:10px;">
                            <label>Short Excerpt / Summary <small style="color:#64748b; font-weight:500;">(shown on blog cards)</small></label>
                            <textarea name="excerpt" id="blogExcerpt" rows="3" placeholder="Brief 1-2 sentence summary of the article..."><?php echo htmlspecialchars($edit_post['excerpt'] ?? ''); ?></textarea>
                            <input type="hidden" name="excerpt_b64" id="blogExcerptB64" value="">
                        </div>

                        <!-- SEO SETTINGS BOX -->
                        <div class="seo-box">
                            <div style="display:flex; align-items:center; gap:10px; margin-bottom:16px;">
                                <i class="fab fa-google" style="color:#2563eb; font-size:1.2rem;"></i>
                                <h3 style="margin:0; font-size:1.05rem; color:#0f172a;">Search Engine Optimization (SEO)</h3>
                            </div>

                            <div class="portal-input-group" style="margin-bottom:15px;">
                                <label>
                                    SEO Meta Title
                                    <span class="char-counter" id="metaTitleCount">0 / 60</span>
                                </label>
                                <input type="text" name="meta_title" id="metaTitle" value="<?php echo htmlspecialchars($edit_post['meta_title'] ?? ''); ?>" placeholder="Recommended: 50-60 characters">
                                <input type="hidden" name="meta_title_b64" id="metaTitleB64" value="">
                            </div>

                            <div class="portal-input-group" style="margin-bottom:15px;">
                                <label>
                                    SEO Meta Description
                                    <span class="char-counter" id="metaDescCount">0 / 160</span>
                                </label>
                                <textarea name="meta_description" id="metaDesc" rows="2" placeholder="Compelling summary for Google search results (120-160 characters)..."><?php echo htmlspecialchars($edit_post['meta_description'] ?? ''); ?></textarea>
                                <input type="hidden" name="meta_description_b64" id="metaDescB64" value="">
                            </div>

                            <div class="portal-input-group" style="margin-bottom:15px;">
                                <label>Focus Keywords <small style="color:#64748b; font-weight:500;">(comma separated)</small></label>
                                <input type="text" name="meta_keywords" id="metaKeywords" value="<?php echo htmlspecialchars($edit_post['meta_keywords'] ?? ''); ?>" placeholder="e.g. Netarhat exam tips, ABSS Imamganj, residential coaching">
                                <input type="hidden" name="meta_keywords_b64" id="metaKeywordsB64" value="">
                            </div>

                            <!-- LIVE GOOGLE PREVIEW -->
                            <div class="google-preview">
                                <div style="font-size:0.7rem; font-weight:800; text-transform:uppercase; color:#64748b; margin-bottom:6px;">Live Google Search Snippet Preview</div>
                                <div class="gp-url" id="gpUrl"><?php echo htmlspecialchars($base_app_url); ?>/blog/<span id="gpSlug"><?php echo htmlspecialchars($edit_post['slug'] ?? 'article-slug'); ?></span></div>
                                <div class="gp-title" id="gpTitle"><?php echo htmlspecialchars(!empty($edit_post['meta_title']) ? $edit_post['meta_title'] : ($edit_post['title'] ?? 'Your SEO Article Title Appears Here')); ?></div>
                                <div class="gp-desc" id="gpDesc"><?php echo htmlspecialchars(!empty($edit_post['meta_description']) ? $edit_post['meta_description'] : ($edit_post['excerpt'] ?? 'Your compelling meta description will appear here on Google search results to attract clicks.')); ?></div>
                            </div>
                        </div>
                    </div>

                    <!-- RIGHT: SIDEBAR OPTIONS -->
                    <div style="display:flex; flex-direction:column; gap:20px;">
                        <div class="blog-card">
                            <h3 style="margin:0 0 18px 0; font-size:1.05rem;">Publish Settings</h3>

                            <div class="portal-input-group" style="margin-bottom:15px;">
                                <label>Status</label>
                                <select name="status">
                                    <option value="published" <?php echo ($edit_post['status'] ?? 'published') === 'published' ? 'selected' : ''; ?>>Published (Public)</option>
                                    <option value="draft" <?php echo ($edit_post['status'] ?? '') === 'draft' ? 'selected' : ''; ?>>Draft (Hidden)</option>
                                </select>
                            </div>

                            <div class="portal-input-group" style="margin-bottom:15px;">
                                <label style="display:flex; justify-content:space-between; align-items:center;">
                                    <span>Category</span>
                                    <button type="button" onclick="toggleQuickCat()" style="background:none; border:none; color:#2563eb; font-size:0.76rem; font-weight:800; cursor:pointer; padding:0;">+ New Category</button>
                                </label>
                                <select name="category" id="blogCategorySelect">
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($edit_post['category'] ?? 'Exam Tips') === $cat ? 'selected' : ''; ?>><?php echo htmlspecialchars($cat); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div id="quickCatBox" style="display:none; margin-top:8px; gap:6px; align-items:center;">
                                    <input type="text" id="quickCatInput" placeholder="New category name" style="flex:1; padding:7px 10px; font-size:0.82rem;">
                                    <button type="button" onclick="addQuickCategory('blog_categories')" class="btn-portal" style="padding:7px 12px; font-size:0.78rem;">Add</button>
                                </div>
                            </div>

                            <div class="portal-input-group" style="margin-bottom:20px;">
                                <label>Author Name</label>
                                <input type="text" name="author_name" value="<?php echo htmlspecialchars($edit_post['author_name'] ?? 'ABSS Editorial Team'); ?>">
                            </div>

                            <button type="submit" name="save_blog" class="btn-portal w-100" style="width:100%; justify-content:center;">
                                <i class="fas fa-save"></i> <?php echo $edit_post ? 'Update Article' : 'Publish Article'; ?>
                            </button>
                        </div>

                        <div class="blog-card">
                            <h3 style="margin:0 0 16px 0; font-size:1.05rem;">Featured Image</h3>
                            <?php if (!empty($edit_post['featured_image'])): ?>
                                <img src="../<?php echo htmlspecialchars($edit_post['featured_image']); ?>" alt="" id="imgPreview" style="width:100%; height:170px; object-fit:cover; border-radius:14px; margin-bottom:12px; border:1px solid #e2e8f0;">
                            <?php else: ?>
                                <img src="" alt="" id="imgPreview" style="width:100%; height:170px; object-fit:cover; border-radius:14px; margin-bottom:12px; border:1px solid #e2e8f0; display:none;">
                            <?php endif; ?>

                            <div class="portal-input-group" style="margin-bottom:14px;">
                                <input type="file" name="featured_image" accept="image/*" onchange="previewFeatured(this)">
                                <small style="color:#64748b; display:block; margin-top:4px;">Recommended: 1200x630px (JPG/PNG/WEBP, Max 5MB)</small>
                            </div>

                            <div class="portal-input-group" style="margin-bottom:0;">
                                <label>Image Alt Text <small style="color:#64748b; font-weight:500;">(for Image SEO)</small></label>
                                <input type="text" name="image_alt" value="<?php echo htmlspecialchars($edit_post['image_alt'] ?? ''); ?>" placeholder="Describe the image for Google">
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </main>

    <?php if ($is_editor): ?>
    <script src="https://cdn.quilljs.com/1.3.7/quill.min.js"></script>
    <script>
        var quill = new Quill('#quillEditor', {
            theme: 'snow',
            placeholder: 'Write your SEO-friendly article here... Use H2/H3 headings for better Google ranking.',
            modules: {
                toolbar: [
                    [{ 'header': [2, 3, false] }],
                    ['bold', 'italic', 'underline', 'strike'],
                    [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                    ['blockquote', 'link'],
                    ['clean']
                ]
            }
        });

        <?php render_blog_form_encoder_script(); ?>

        // Auto slug & live Google preview
        var titleInput = document.getElementById('blogTitle');
        var slugInput = document.getElementById('blogSlug');
        var metaTitleInput = document.getElementById('metaTitle');
        var metaDescInput = document.getElementById('metaDesc');
        var slugManuallyEdited = slugInput.value.trim().length > 0;

        slugInput.addEventListener('input', function() {
            slugManuallyEdited = this.value.trim().length > 0;
            updatePreview();
        });

        titleInput.addEventListener('input', function() {
            if (!slugManuallyEdited) {
                slugInput.value = this.value.toLowerCase().trim()
                    .replace(/[^a-z0-9]+/g, '-')
                    .replace(/^-+|-+$/g, '');
            }
            updatePreview();
        });

        metaTitleInput.addEventListener('input', updatePreview);
        metaDescInput.addEventListener('input', updatePreview);

        function updatePreview() {
            var mt = metaTitleInput.value.trim();
            var md = metaDescInput.value.trim();
            var t = titleInput.value.trim();
            var s = slugInput.value.trim() || 'article-slug';

            document.getElementById('gpSlug').textContent = s;
            document.getElementById('gpTitle').textContent = mt || t || 'Your SEO Article Title Appears Here';
            document.getElementById('gpDesc').textContent = md || 'Your compelling meta description will appear here on Google search results to attract clicks.';

            var tc = document.getElementById('metaTitleCount');
            tc.textContent = mt.length + ' / 60';
            tc.className = 'char-counter ' + (mt.length === 0 ? '' : (mt.length <= 60 ? 'char-ok' : (mt.length <= 70 ? 'char-warn' : 'char-bad')));

            var dc = document.getElementById('metaDescCount');
            dc.textContent = md.length + ' / 160';
            dc.className = 'char-counter ' + (md.length === 0 ? '' : (md.length <= 160 ? 'char-ok' : 'char-bad'));
        }
        updatePreview();

        function previewFeatured(input) {
            if (input.files && input.files[0]) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    var img = document.getElementById('imgPreview');
                    img.src = e.target.result;
                    img.style.display = 'block';
                };
                reader.readAsDataURL(input.files[0]);
            }
        }
        function toggleQuickCat() {
            var box = document.getElementById('quickCatBox');
            if (!box) return;
            box.style.display = (box.style.display === 'none' || box.style.display === '') ? 'flex' : 'none';
            if (box.style.display === 'flex') document.getElementById('quickCatInput')?.focus();
        }
        function addQuickCategory(endpoint) {
            var inp = document.getElementById('quickCatInput');
            var name = inp ? inp.value.trim() : '';
            if (!name) return;
            var fd = new FormData();
            fd.append('ajax_add_category', '1');
            fd.append('name', name);
            fd.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);
            fetch(endpoint, { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        var sel = document.getElementById('blogCategorySelect');
                        var opt = document.createElement('option');
                        opt.value = data.name;
                        opt.textContent = data.name;
                        opt.selected = true;
                        sel.appendChild(opt);
                        inp.value = '';
                        toggleQuickCat();
                    } else {
                        alert(data.message || 'Could not add category');
                    }
                });
        }
    </script>
    <?php endif; ?>
</body>
</html>
