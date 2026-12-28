<?php
// admin/pyqs.php - Previous Year Question Papers (PYQ) Upload & Paid Access Manager
require_once 'includes/auth.php';

$msg = '';
$err = '';

$preset_exams = [
    'Netarhat Vidyalaya',
    'Sainik School (AISSEE)',
    'Navodaya Vidyalaya (JNVST)',
    'Simultala Awasiya Vidyalaya'
];

// 1. Handle Add / Update PYQ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_pyq'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch. Please refresh and try again.";
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $exam_select = trim($_POST['exam_select'] ?? '');
        $exam_custom = trim($_POST['exam_custom'] ?? '');
        $exam_name = ($exam_select === 'Other' && !empty($exam_custom)) ? $exam_custom : $exam_select;
        $exam_year = (int)($_POST['exam_year'] ?? date('Y'));
        $class_level = trim($_POST['class_level'] ?? 'Class 6');
        $subject = trim($_POST['subject'] ?? 'Full Paper');
        $description = trim($_POST['description'] ?? '');
        $is_paid = (isset($_POST['is_paid']) && $_POST['is_paid'] == '1') ? 1 : 0;
        $price = $is_paid ? max(1, (float)($_POST['price'] ?? 0)) : 0.00;
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

        if (empty($title) || empty($exam_name) || $exam_year < 1990) {
            $err = "Title, Exam Name, and valid Exam Year are required.";
        } else {
            $file_path = trim($_POST['existing_file'] ?? '');
            $file_size = trim($_POST['existing_size'] ?? '');

            if (isset($_FILES['pyq_file']) && $_FILES['pyq_file']['error'] === UPLOAD_ERR_OK && !empty($_FILES['pyq_file']['name'])) {
                $upload_dir = __DIR__ . '/../uploads/pyqs/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                $ext = strtolower(pathinfo($_FILES['pyq_file']['name'], PATHINFO_EXTENSION));
                $allowed_ext = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
                $bytes = (int)$_FILES['pyq_file']['size'];

                if (!in_array($ext, $allowed_ext)) {
                    $err = "Invalid file format. Allowed: PDF, JPG, PNG, WEBP.";
                } elseif ($bytes > 20 * 1024 * 1024) {
                    $err = "File size must be under 20MB.";
                } else {
                    $safe_slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($exam_name . '-' . $exam_year)), '-');
                    $new_name = $safe_slug . '-' . time() . '-' . rand(100, 999) . '.' . $ext;
                    if (move_uploaded_file($_FILES['pyq_file']['tmp_name'], $upload_dir . $new_name)) {
                        if (!empty($file_path) && file_exists(__DIR__ . '/../' . $file_path)) {
                            @unlink(__DIR__ . '/../' . $file_path);
                        }
                        $file_path = 'uploads/pyqs/' . $new_name;
                        $file_size = ($bytes >= 1048576) ? round($bytes / 1048576, 2) . ' MB' : round($bytes / 1024, 1) . ' KB';
                    } else {
                        $err = "Failed to save uploaded PYQ file.";
                    }
                }
            } elseif ($id === 0 && empty($file_path)) {
                $err = "Please upload a Question Paper file (PDF or Image).";
            }

            if (empty($err)) {
                $tid_pyq = function_exists('current_tenant_id') ? current_tenant_id() : 1;
                if ($id > 0) {
                    $stmt = $conn->prepare("UPDATE pyqs SET title=?, exam_name=?, exam_year=?, class_level=?, subject=?, description=?, file_path=?, file_size=?, is_paid=?, price=?, status=? WHERE id=? AND COALESCE(tenant_id, 1)=?");
                    $stmt->bind_param("ssisssssidsii", $title, $exam_name, $exam_year, $class_level, $subject, $description, $file_path, $file_size, $is_paid, $price, $status, $id, $tid_pyq);
                    if ($stmt->execute()) {
                        $msg = "PYQ paper updated successfully!";
                        log_activity('pyq_updated', "Updated PYQ: $title ($exam_name $exam_year)");
                    } else {
                        $err = "Error updating PYQ record.";
                    }
                    $stmt->close();
                } else {
                    $stmt = $conn->prepare("INSERT INTO pyqs (tenant_id, title, exam_name, exam_year, class_level, subject, description, file_path, file_size, is_paid, price, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("ississsssids", $tid_pyq, $title, $exam_name, $exam_year, $class_level, $subject, $description, $file_path, $file_size, $is_paid, $price, $status);
                    if ($stmt->execute()) {
                        $msg = "PYQ question paper uploaded successfully!";
                        log_activity('pyq_created', "Uploaded PYQ: $title ($exam_name $exam_year)");
                    } else {
                        $err = "Error saving PYQ record.";
                    }
                    $stmt->close();
                }
            }
        }
    }
}

// 2. Toggle Status
if (isset($_GET['toggle_status']) && validate_csrf_token($_GET['token'] ?? '')) {
    $tid = (int)$_GET['toggle_status'];
    $stmt = $conn->prepare("UPDATE pyqs SET status = IF(status='active','inactive','active') WHERE id = ?");
    $stmt->bind_param("i", $tid);
    $stmt->execute();
    $stmt->close();
    header("Location: pyqs?msg=status_updated");
    exit();
}

// 3. Delete PYQ
if (isset($_GET['delete']) && validate_csrf_token($_GET['token'] ?? '')) {
    $did = (int)$_GET['delete'];
    $stmt = $conn->prepare("SELECT title, file_path FROM pyqs WHERE id = ?");
    $stmt->bind_param("i", $did);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        if (!empty($row['file_path']) && file_exists(__DIR__ . '/../' . $row['file_path'])) {
            @unlink(__DIR__ . '/../' . $row['file_path']);
        }
        $del = $conn->prepare("DELETE FROM pyqs WHERE id = ?");
        $del->bind_param("i", $did);
        $del->execute();
        $del->close();
        log_activity('pyq_deleted', "Deleted PYQ: " . $row['title']);
    }
    $stmt->close();
    header("Location: pyqs?msg=deleted");
    exit();
}

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'status_updated') $msg = "PYQ visibility updated.";
    if ($_GET['msg'] === 'deleted') $msg = "PYQ paper deleted permanently.";
}

// Fetch Stats & Records
$stats_res = $conn->query("SELECT COUNT(*) AS total, SUM(is_paid=0) AS free_cnt, SUM(is_paid=1) AS paid_cnt, COALESCE(SUM(downloads),0) AS total_dl FROM pyqs");
$stats = $stats_res ? $stats_res->fetch_assoc() : ['total' => 0, 'free_cnt' => 0, 'paid_cnt' => 0, 'total_dl' => 0];
$rev_res = $conn->query("SELECT COALESCE(SUM(amount),0) AS rev FROM pyq_orders WHERE status = 'paid'");
$total_rev = $rev_res ? (float)($rev_res->fetch_assoc()['rev'] ?? 0) : 0;

$filter_exam = trim($_GET['exam'] ?? '');
$filter_year = (int)($_GET['year'] ?? 0);

$sql = "SELECT * FROM pyqs WHERE 1=1";
$types = "";
$params = [];
if (!empty($filter_exam)) {
    $sql .= " AND exam_name = ?";
    $types .= "s";
    $params[] = $filter_exam;
}
if ($filter_year > 0) {
    $sql .= " AND exam_year = ?";
    $types .= "i";
    $params[] = $filter_year;
}
$sql .= " ORDER BY exam_year DESC, created_at DESC";
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$pyqs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$edit_pyq = null;
if (isset($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $estmt = $conn->prepare("SELECT * FROM pyqs WHERE id = ?");
    $estmt->bind_param("i", $eid);
    $estmt->execute();
    $edit_pyq = $estmt->get_result()->fetch_assoc();
    $estmt->close();
}

$base_app_url = defined('APP_URL') ? rtrim(APP_URL, '/') : '/abss';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PYQ Question Bank | ABSS Admin</title>
    <?php include 'includes/head_css.php'; ?>
    <style>
        .pyq-stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 16px; margin-bottom: 24px; }
        .pyq-stat-card { background: #fff; border-radius: 18px; padding: 18px 20px; border: 1px solid #e2e8f0; display: flex; align-items: center; gap: 14px; box-shadow: 0 4px 14px rgba(15,23,42,0.03); }
        .pyq-stat-icon { width: 46px; height: 46px; border-radius: 13px; display: flex; align-items: center; justify-content: center; font-size: 1.15rem; flex-shrink: 0; }
        .pyq-layout { display: grid; grid-template-columns: 380px 1fr; gap: 24px; align-items: start; }
        .pyq-card { background: #fff; border-radius: 22px; padding: 24px; border: 1px solid #e2e8f0; box-shadow: 0 8px 24px rgba(15,23,42,0.03); }
        .badge-free { background: #dcfce7; color: #15803d; padding: 4px 10px; border-radius: 50px; font-size: 0.74rem; font-weight: 800; }
        .badge-paid { background: #fef3c7; color: #b45309; padding: 4px 10px; border-radius: 50px; font-size: 0.74rem; font-weight: 800; }
        @media (max-width: 1050px) { .pyq-layout { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <header style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; flex-wrap:wrap; gap:14px;">
            <div>
                <h1 style="margin:0 0 4px 0;">PYQ Question Bank</h1>
                <p style="margin:0; color:#64748b;">Upload Previous Year Question Papers by Exam &amp; Year with Free or Paid Download options.</p>
            </div>
            <a href="<?php echo $base_app_url; ?>/pyq" target="_blank" class="btn-glass" style="text-decoration:none; display:inline-flex; align-items:center; gap:8px;">
                <i class="fas fa-external-link-alt"></i> View Public PYQ Store
            </a>
        </header>

        <?php if ($msg): ?>
            <div style="background:#f0fdf4; border:1px solid #86efac; color:#166534; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700;">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($msg); ?>
            </div>
        <?php endif; ?>
        <?php if ($err): ?>
            <div style="background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700;">
                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($err); ?>
            </div>
        <?php endif; ?>

        <!-- STATS -->
        <div class="pyq-stats-grid">
            <div class="pyq-stat-card">
                <div class="pyq-stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="fas fa-file-pdf"></i></div>
                <div>
                    <div style="font-size:1.45rem; font-weight:900; color:#0f172a;"><?php echo (int)$stats['total']; ?></div>
                    <div style="font-size:0.78rem; font-weight:700; color:#64748b;">Total PYQ Papers</div>
                </div>
            </div>
            <div class="pyq-stat-card">
                <div class="pyq-stat-icon" style="background:#dcfce7; color:#16a34a;"><i class="fas fa-unlock"></i></div>
                <div>
                    <div style="font-size:1.45rem; font-weight:900; color:#0f172a;"><?php echo (int)$stats['free_cnt']; ?></div>
                    <div style="font-size:0.78rem; font-weight:700; color:#64748b;">Free Papers</div>
                </div>
            </div>
            <div class="pyq-stat-card">
                <div class="pyq-stat-icon" style="background:#fef3c7; color:#d97706;"><i class="fas fa-lock"></i></div>
                <div>
                    <div style="font-size:1.45rem; font-weight:900; color:#0f172a;"><?php echo (int)$stats['paid_cnt']; ?></div>
                    <div style="font-size:0.78rem; font-weight:700; color:#64748b;">Paid Papers</div>
                </div>
            </div>
            <div class="pyq-stat-card">
                <div class="pyq-stat-icon" style="background:#f5f3ff; color:#7c3aed;"><i class="fas fa-download"></i></div>
                <div>
                    <div style="font-size:1.45rem; font-weight:900; color:#0f172a;"><?php echo number_format((int)$stats['total_dl']); ?> <small style="font-size:0.75rem; color:#16a34a;">(₹<?php echo number_format($total_rev, 0); ?>)</small></div>
                    <div style="font-size:0.78rem; font-weight:700; color:#64748b;">Downloads &amp; Sales</div>
                </div>
            </div>
        </div>

        <div class="pyq-layout">
            <!-- LEFT: UPLOAD / EDIT FORM -->
            <div class="pyq-card">
                <h2 style="margin:0 0 18px 0; font-size:1.15rem;">
                    <i class="fas fa-cloud-upload-alt" style="color:#2563eb;"></i> <?php echo $edit_pyq ? 'Edit PYQ Paper' : 'Upload New PYQ'; ?>
                </h2>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="id" value="<?php echo (int)($edit_pyq['id'] ?? 0); ?>">
                    <input type="hidden" name="existing_file" value="<?php echo htmlspecialchars($edit_pyq['file_path'] ?? ''); ?>">
                    <input type="hidden" name="existing_size" value="<?php echo htmlspecialchars($edit_pyq['file_size'] ?? ''); ?>">

                    <div class="portal-input-group" style="margin-bottom:14px;">
                        <label>Question Paper Title <span style="color:#ef4444;">*</span></label>
                        <input type="text" name="title" value="<?php echo htmlspecialchars($edit_pyq['title'] ?? ''); ?>" placeholder="e.g. Netarhat Entrance Question Paper 2025" required>
                    </div>

                    <?php
                    $cur_exam = $edit_pyq['exam_name'] ?? 'Netarhat Vidyalaya';
                    $is_custom_exam = !in_array($cur_exam, $preset_exams) && !empty($edit_pyq);
                    ?>
                    <div style="display:grid; grid-template-columns:1.4fr 1fr; gap:12px; margin-bottom:14px;">
                        <div class="portal-input-group" style="margin-bottom:0;">
                            <label>Exam Name <span style="color:#ef4444;">*</span></label>
                            <select name="exam_select" id="examSelect" onchange="toggleCustomExam()">
                                <?php foreach ($preset_exams as $ex): ?>
                                    <option value="<?php echo htmlspecialchars($ex); ?>" <?php echo ($cur_exam === $ex) ? 'selected' : ''; ?>><?php echo htmlspecialchars($ex); ?></option>
                                <?php endforeach; ?>
                                <option value="Other" <?php echo $is_custom_exam ? 'selected' : ''; ?>>Other (Custom)</option>
                            </select>
                        </div>
                        <div class="portal-input-group" style="margin-bottom:0;">
                            <label>Exam Year <span style="color:#ef4444;">*</span></label>
                            <select name="exam_year">
                                <?php for ($y = (int)date('Y'); $y >= 2005; $y--): ?>
                                    <option value="<?php echo $y; ?>" <?php echo ((int)($edit_pyq['exam_year'] ?? date('Y')) === $y) ? 'selected' : ''; ?>><?php echo $y; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>

                    <div class="portal-input-group" id="customExamBox" style="margin-bottom:14px; display:<?php echo $is_custom_exam ? 'block' : 'none'; ?>;">
                        <label>Custom Exam Name</label>
                        <input type="text" name="exam_custom" value="<?php echo $is_custom_exam ? htmlspecialchars($cur_exam) : ''; ?>" placeholder="Enter exam name">
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
                        <div class="portal-input-group" style="margin-bottom:0;">
                            <label>Class / Level</label>
                            <select name="class_level">
                                <?php foreach (['Class 5', 'Class 6', 'Class 9', 'All Classes'] as $cl): ?>
                                    <option value="<?php echo $cl; ?>" <?php echo (($edit_pyq['class_level'] ?? 'Class 6') === $cl) ? 'selected' : ''; ?>><?php echo $cl; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="portal-input-group" style="margin-bottom:0;">
                            <label>Subject</label>
                            <input type="text" name="subject" value="<?php echo htmlspecialchars($edit_pyq['subject'] ?? 'Full Paper'); ?>" placeholder="Full Paper / Maths">
                        </div>
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
                        <div class="portal-input-group" style="margin-bottom:0;">
                            <label>Download Type</label>
                            <select name="is_paid" id="isPaidSelect" onchange="togglePriceBox()">
                                <option value="0" <?php echo ((int)($edit_pyq['is_paid'] ?? 0) === 0) ? 'selected' : ''; ?>>Free Download</option>
                                <option value="1" <?php echo ((int)($edit_pyq['is_paid'] ?? 0) === 1) ? 'selected' : ''; ?>>Paid Download (₹)</option>
                            </select>
                        </div>
                        <div class="portal-input-group" id="priceBox" style="margin-bottom:0; display:<?php echo ((int)($edit_pyq['is_paid'] ?? 0) === 1) ? 'block' : 'none'; ?>;">
                            <label>Price (₹ INR)</label>
                            <input type="number" name="price" step="1" min="1" value="<?php echo htmlspecialchars($edit_pyq['price'] ?? '29'); ?>" placeholder="e.g. 29">
                        </div>
                    </div>

                    <div class="portal-input-group" style="margin-bottom:14px;">
                        <label>Question Paper File (PDF / Image) <?php echo $edit_pyq ? '<small style="color:#64748b;">(optional to replace)</small>' : '<span style="color:#ef4444;">*</span>'; ?></label>
                        <input type="file" name="pyq_file" accept=".pdf,.jpg,.jpeg,.png,.webp" <?php echo $edit_pyq ? '' : 'required'; ?>>
                        <?php if (!empty($edit_pyq['file_path'])): ?>
                            <small style="color:#16a34a; display:block; margin-top:4px; font-weight:700;">Current file: <?php echo basename($edit_pyq['file_path']); ?> (<?php echo htmlspecialchars($edit_pyq['file_size'] ?? ''); ?>)</small>
                        <?php endif; ?>
                    </div>

                    <div class="portal-input-group" style="margin-bottom:14px;">
                        <label>Short Note / Description <small style="color:#64748b;">(optional)</small></label>
                        <textarea name="description" rows="2" placeholder="Includes answer key / solution hints..."><?php echo htmlspecialchars($edit_pyq['description'] ?? ''); ?></textarea>
                    </div>

                    <div class="portal-input-group" style="margin-bottom:18px;">
                        <label>Visibility Status</label>
                        <select name="status">
                            <option value="active" <?php echo (($edit_pyq['status'] ?? 'active') === 'active') ? 'selected' : ''; ?>>Active (Visible on Website)</option>
                            <option value="inactive" <?php echo (($edit_pyq['status'] ?? '') === 'inactive') ? 'selected' : ''; ?>>Inactive (Hidden)</option>
                        </select>
                    </div>

                    <div style="display:flex; gap:10px;">
                        <button type="submit" name="save_pyq" class="btn-portal" style="flex:1; justify-content:center;">
                            <i class="fas fa-save"></i> <?php echo $edit_pyq ? 'Update PYQ' : 'Upload PYQ'; ?>
                        </button>
                        <?php if ($edit_pyq): ?>
                            <a href="pyqs" class="btn-glass" style="text-decoration:none; display:inline-flex; align-items:center;">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- RIGHT: PYQ LIST -->
            <div class="pyq-card">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:18px;">
                    <h2 style="margin:0; font-size:1.15rem;">Uploaded Question Papers (<?php echo count($pyqs); ?>)</h2>
                    <form method="GET" style="display:flex; gap:8px; flex-wrap:wrap;">
                        <select name="exam" style="padding:8px 12px; border:1px solid #cbd5e1; border-radius:10px; font-size:0.84rem;">
                            <option value="">All Exams</option>
                            <?php foreach ($preset_exams as $ex): ?>
                                <option value="<?php echo htmlspecialchars($ex); ?>" <?php echo ($filter_exam === $ex) ? 'selected' : ''; ?>><?php echo htmlspecialchars($ex); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn-portal" style="padding:8px 14px; font-size:0.84rem;">Filter</button>
                        <?php if (!empty($filter_exam) || $filter_year > 0): ?>
                            <a href="pyqs" class="btn-glass" style="padding:8px 12px; text-decoration:none; font-size:0.84rem;">Reset</a>
                        <?php endif; ?>
                    </form>
                </div>

                <?php if (empty($pyqs)): ?>
                    <div style="text-align:center; padding:50px 20px; color:#64748b;">
                        <i class="fas fa-file-alt" style="font-size:2.8rem; color:#cbd5e1; margin-bottom:10px;"></i>
                        <h3 style="margin:0 0 6px 0; color:#334155;">No PYQ Papers Uploaded Yet</h3>
                        <p style="margin:0;">Upload your first Previous Year Question Paper using the form on the left.</p>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table style="width:100%; border-collapse:collapse;">
                            <thead>
                                <tr style="border-bottom:2px solid #f1f5f9; text-align:left; font-size:0.74rem; text-transform:uppercase; color:#64748b;">
                                    <th style="padding:10px;">Paper &amp; Exam</th>
                                    <th style="padding:10px;">Year</th>
                                    <th style="padding:10px;">Pricing</th>
                                    <th style="padding:10px;">Downloads</th>
                                    <th style="padding:10px;">Status</th>
                                    <th style="padding:10px; text-align:right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pyqs as $p): ?>
                                <tr style="border-bottom:1px solid #f1f5f9;">
                                    <td style="padding:12px 10px;">
                                        <div style="font-weight:800; color:#0f172a; font-size:0.92rem;"><?php echo htmlspecialchars($p['title']); ?></div>
                                        <div style="font-size:0.76rem; color:#64748b; margin-top:2px;">
                                            <span style="color:#2563eb; font-weight:700;"><?php echo htmlspecialchars($p['exam_name']); ?></span> • <?php echo htmlspecialchars($p['class_level']); ?> • <?php echo htmlspecialchars($p['file_size'] ?: 'PDF'); ?>
                                        </div>
                                    </td>
                                    <td style="padding:12px 10px; font-weight:800; color:#0f172a;"><?php echo (int)$p['exam_year']; ?></td>
                                    <td style="padding:12px 10px; white-space:nowrap;">
                                        <?php if ((int)$p['is_paid'] === 1): ?>
                                            <span class="badge-paid">₹<?php echo number_format((float)$p['price'], 0); ?> Paid</span>
                                        <?php else: ?>
                                            <span class="badge-free">Free</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding:12px 10px; font-weight:800; color:#334155;"><?php echo number_format((int)$p['downloads']); ?></td>
                                    <td style="padding:12px 10px;">
                                        <a href="?toggle_status=<?php echo $p['id']; ?>&token=<?php echo urlencode(get_csrf_token()); ?>" style="text-decoration:none; font-size:0.75rem; font-weight:800; padding:4px 10px; border-radius:50px; <?php echo $p['status'] === 'active' ? 'background:#dcfce7; color:#15803d;' : 'background:#f1f5f9; color:#64748b;'; ?>">
                                            <?php echo ucfirst($p['status']); ?>
                                        </a>
                                    </td>
                                    <td style="padding:12px 10px; text-align:right; white-space:nowrap;">
                                        <a href="../pyq/download?id=<?php echo $p['id']; ?>&admin_preview=1" target="_blank" style="color:#0284c7; font-weight:700; margin-right:10px; text-decoration:none;" title="Download File"><i class="fas fa-download"></i></a>
                                        <a href="pyqs?edit=<?php echo $p['id']; ?>" style="color:#2563eb; font-weight:700; margin-right:10px; text-decoration:none;" title="Edit"><i class="fas fa-edit"></i></a>
                                        <a href="?delete=<?php echo $p['id']; ?>&token=<?php echo urlencode(get_csrf_token()); ?>" style="color:#dc2626; font-weight:700; text-decoration:none;" onclick="return confirm('Delete this PYQ paper permanently?')" title="Delete"><i class="fas fa-trash"></i></a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script>
        function toggleCustomExam() {
            var sel = document.getElementById('examSelect').value;
            document.getElementById('customExamBox').style.display = (sel === 'Other') ? 'block' : 'none';
        }
        function togglePriceBox() {
            var val = document.getElementById('isPaidSelect').value;
            document.getElementById('priceBox').style.display = (val === '1') ? 'block' : 'none';
        }
    </script>
</body>
</html>
