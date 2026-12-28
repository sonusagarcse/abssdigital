<?php
// admin/blog_categories.php - Manage Blog Categories
require_once 'includes/auth.php';

$msg = '';
$err = '';

// AJAX Quick Add Category (from Blog Editor)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_add_category'])) {
    header('Content-Type: application/json; charset=utf-8');
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
        exit();
    }
    $name = trim($_POST['name'] ?? '');
    if (empty($name)) {
        echo json_encode(['success' => false, 'message' => 'Category name is required.']);
        exit();
    }
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    if (empty($slug)) $slug = 'cat-' . time();

    $tid_bc = function_exists('current_tenant_id') ? current_tenant_id() : 1;
    $stmt = $conn->prepare("INSERT IGNORE INTO blog_categories (tenant_id, name, slug) VALUES (?, ?, ?)");
    $stmt->bind_param("iss", $tid_bc, $name, $slug);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => $ok, 'name' => $name]);
    exit();
}

// Add / Update Category
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_category'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch. Please refresh and try again.";
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
        if (empty($slug)) $slug = 'cat-' . time();

        if (empty($name)) {
            $err = "Category name is required.";
        } else {
            if ($id > 0) {
                $old_stmt = $conn->prepare("SELECT name FROM blog_categories WHERE id = ?");
                $old_stmt->bind_param("i", $id);
                $old_stmt->execute();
                $old_row = $old_stmt->get_result()->fetch_assoc();
                $old_stmt->close();

                $stmt = $conn->prepare("UPDATE blog_categories SET name = ?, slug = ?, description = ? WHERE id = ?");
                $stmt->bind_param("sssi", $name, $slug, $description, $id);
                if ($stmt->execute()) {
                    if ($old_row && $old_row['name'] !== $name) {
                        $sync = $conn->prepare("UPDATE blogs SET category = ? WHERE category = ?");
                        $sync->bind_param("ss", $name, $old_row['name']);
                        $sync->execute();
                        $sync->close();
                    }
                    $msg = "Category updated successfully!";
                } else {
                    $err = "Category already exists or could not be updated.";
                }
                $stmt->close();
            } else {
                $tid_bc = function_exists('current_tenant_id') ? current_tenant_id() : 1;
                $stmt = $conn->prepare("INSERT INTO blog_categories (tenant_id, name, slug, description) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("isss", $tid_bc, $name, $slug, $description);
                if ($stmt->execute()) {
                    $msg = "Category added successfully!";
                } else {
                    $err = "Category already exists.";
                }
                $stmt->close();
            }
        }
    }
}

// Delete Category
if (isset($_GET['delete']) && validate_csrf_token($_GET['token'] ?? '')) {
    $did = (int)$_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM blog_categories WHERE id = ?");
    $stmt->bind_param("i", $did);
    $stmt->execute();
    $stmt->close();
    header("Location: blog_categories?msg=deleted");
    exit();
}

if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $msg = "Category deleted.";
}

$edit_cat = null;
if (isset($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM blog_categories WHERE id = ?");
    $stmt->bind_param("i", $eid);
    $stmt->execute();
    $edit_cat = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$categories = [];
$res = $conn->query("SELECT bc.*, (SELECT COUNT(*) FROM blogs b WHERE b.category = bc.name) AS post_count FROM blog_categories bc ORDER BY bc.name ASC");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $categories[] = $r;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blog Categories | ABSS Admin</title>
    <?php include 'includes/head_css.php'; ?>
    <style>
        .cat-grid { display: grid; grid-template-columns: 1fr 1.6fr; gap: 24px; align-items: start; }
        .cat-card { background: #fff; border-radius: 24px; padding: 26px; border: 1px solid #e2e8f0; box-shadow: 0 8px 25px rgba(15,23,42,0.03); }
        @media (max-width: 900px) { .cat-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <header style="display:flex; justify-content:space-between; align-items:center; margin-bottom:26px; flex-wrap:wrap; gap:14px;">
            <div>
                <h1 style="margin:0 0 4px 0;">Blog Categories</h1>
                <p style="margin:0; color:#64748b;">Organize articles into SEO-friendly topic categories.</p>
            </div>
            <div style="display:flex; gap:10px;">
                <a href="blogs" class="btn-glass" style="text-decoration:none; display:inline-flex; align-items:center; gap:8px;">
                    <i class="fas fa-list-ul"></i> All Blogs
                </a>
                <a href="new_blog" class="btn-portal" style="text-decoration:none; display:inline-flex; align-items:center; gap:8px;">
                    <i class="fas fa-plus"></i> New Blog
                </a>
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

        <div class="cat-grid">
            <!-- ADD / EDIT FORM -->
            <div class="cat-card">
                <h2 style="margin:0 0 18px 0; font-size:1.15rem;">
                    <?php echo $edit_cat ? 'Edit Category' : 'Add New Category'; ?>
                </h2>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="id" value="<?php echo (int)($edit_cat['id'] ?? 0); ?>">

                    <div class="portal-input-group" style="margin-bottom:15px;">
                        <label>Category Name <span style="color:#ef4444;">*</span></label>
                        <input type="text" name="name" value="<?php echo htmlspecialchars($edit_cat['name'] ?? ''); ?>" placeholder="e.g. Scholarship Alerts" required>
                    </div>

                    <div class="portal-input-group" style="margin-bottom:20px;">
                        <label>Short Description <small style="color:#64748b;">(optional)</small></label>
                        <textarea name="description" rows="3" placeholder="Brief summary of articles in this category..."><?php echo htmlspecialchars($edit_cat['description'] ?? ''); ?></textarea>
                    </div>

                    <div style="display:flex; gap:10px;">
                        <button type="submit" name="save_category" class="btn-portal" style="flex:1; justify-content:center;">
                            <i class="fas fa-save"></i> <?php echo $edit_cat ? 'Update Category' : 'Add Category'; ?>
                        </button>
                        <?php if ($edit_cat): ?>
                            <a href="blog_categories" class="btn-glass" style="text-decoration:none; display:inline-flex; align-items:center;">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- CATEGORIES LIST -->
            <div class="cat-card">
                <h2 style="margin:0 0 18px 0; font-size:1.15rem;">Existing Categories (<?php echo count($categories); ?>)</h2>
                <div style="overflow-x:auto;">
                    <table style="width:100%; border-collapse:collapse;">
                        <thead>
                            <tr style="border-bottom:2px solid #f1f5f9; text-align:left; font-size:0.76rem; text-transform:uppercase; color:#64748b;">
                                <th style="padding:10px;">Category</th>
                                <th style="padding:10px;">Posts</th>
                                <th style="padding:10px; text-align:right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categories as $c): ?>
                            <tr style="border-bottom:1px solid #f1f5f9;">
                                <td style="padding:12px 10px;">
                                    <div style="font-weight:800; color:#0f172a;"><?php echo htmlspecialchars($c['name']); ?></div>
                                    <div style="font-size:0.75rem; color:#64748b;"><code><?php echo htmlspecialchars($c['slug']); ?></code></div>
                                </td>
                                <td style="padding:12px 10px;">
                                    <span style="background:#eff6ff; color:#2563eb; padding:4px 10px; border-radius:50px; font-size:0.76rem; font-weight:800;"><?php echo (int)$c['post_count']; ?> posts</span>
                                </td>
                                <td style="padding:12px 10px; text-align:right; white-space:nowrap;">
                                    <a href="blog_categories?edit=<?php echo $c['id']; ?>" style="color:#2563eb; font-weight:700; font-size:0.85rem; text-decoration:none; margin-right:12px;"><i class="fas fa-edit"></i> Edit</a>
                                    <a href="?delete=<?php echo $c['id']; ?>&token=<?php echo urlencode(get_csrf_token()); ?>" style="color:#dc2626; font-weight:700; font-size:0.85rem; text-decoration:none;" onclick="return confirm('Delete this category?')"><i class="fas fa-trash"></i></a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
