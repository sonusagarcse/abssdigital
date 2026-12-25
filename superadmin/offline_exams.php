<?php
// superadmin/offline_exams.php — Super Admin Upload & Management for Offline Exam Question PDFs
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/exam_helper.php';

ensure_exam_tables($conn);

$base_app_url = defined('APP_URL') ? rtrim(APP_URL, '/') : '/abss';
$msg = '';
$err = '';

function save_offline_exam_pdf(array $file, string $prefix, string &$err): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['name'])) {
        return ['path' => '', 'size' => ''];
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $bytes = (int)($file['size'] ?? 0);
    if ($ext !== 'pdf') {
        $err = 'Only PDF files (.pdf) are allowed.';
        return ['path' => '', 'size' => ''];
    }
    if ($bytes > 25 * 1024 * 1024) {
        $err = 'PDF size must be under 25 MB.';
        return ['path' => '', 'size' => ''];
    }
    $dir = __DIR__ . '/../uploads/offline_exams/';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $name = $prefix . '-' . time() . '-' . random_int(100, 999) . '.pdf';
    if (!move_uploaded_file($file['tmp_name'], $dir . $name)) {
        $err = 'Failed to save uploaded PDF file.';
        return ['path' => '', 'size' => ''];
    }
    $size_str = $bytes >= 1048576 ? round($bytes / 1048576, 2) . ' MB' : round($bytes / 1024, 1) . ' KB';
    return ['path' => 'uploads/offline_exams/' . $name, 'size' => $size_str];
}

// Delete PDF paper
if (isset($_GET['delete']) && isset($_GET['token']) && validate_csrf_token($_GET['token'])) {
    $del_id = (int)$_GET['delete'];
    $fq = $conn->prepare("SELECT file_path, answer_key_path FROM offline_exam_papers WHERE id = ? LIMIT 1");
    $fq->bind_param('i', $del_id);
    $fq->execute();
    $row = $fq->get_result()->fetch_assoc();
    $fq->close();
    if ($row) {
        foreach (['file_path', 'answer_key_path'] as $col) {
            if (!empty($row[$col]) && file_exists(__DIR__ . '/../' . $row[$col])) {
                @unlink(__DIR__ . '/../' . $row[$col]);
            }
        }
        $ds = $conn->prepare("DELETE FROM offline_exam_papers WHERE id = ?");
        $ds->bind_param('i', $del_id);
        $ds->execute();
        $ds->close();
        $msg = 'Offline Exam PDF deleted successfully.';
    }
}

// Toggle Active / Inactive
if (isset($_GET['toggle']) && isset($_GET['token']) && validate_csrf_token($_GET['token'])) {
    $tid = (int)$_GET['toggle'];
    $conn->query("UPDATE offline_exam_papers SET status = IF(status='active','inactive','active') WHERE id = $tid");
    $msg = 'Paper visibility status updated.';
}

// Add / Update PDF paper
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_offline_pdf'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = 'Invalid security token. Please refresh and try again.';
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $subject = trim($_POST['subject'] ?? 'Full Paper');
        $target_group = in_array($_POST['target_group'] ?? '', exam_valid_groups(), true) ? $_POST['target_group'] : 'All Groups';
        $exam_date = !empty($_POST['exam_date']) ? trim($_POST['exam_date']) : null;
        $duration = max(5, (int)($_POST['duration_minutes'] ?? 60));
        $total_marks = max(1, (float)($_POST['total_marks'] ?? 100));
        $description = trim($_POST['description'] ?? '');
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $file_path = trim($_POST['existing_file'] ?? '');
        $file_size = trim($_POST['existing_size'] ?? '');
        $answer_key_path = trim($_POST['existing_answer_key'] ?? '');

        if ($title === '') {
            $err = 'Exam Paper Title is required.';
        } else {
            if (!empty($_FILES['question_pdf']['name'])) {
                $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-') ?: 'offline-exam';
                $up = save_offline_exam_pdf($_FILES['question_pdf'], substr($slug, 0, 40), $err);
                if ($err === '' && $up['path'] !== '') {
                    if ($file_path !== '' && file_exists(__DIR__ . '/../' . $file_path)) {
                        @unlink(__DIR__ . '/../' . $file_path);
                    }
                    $file_path = $up['path'];
                    $file_size = $up['size'];
                }
            } elseif ($id === 0 && $file_path === '') {
                $err = 'Please upload a Question Paper PDF file.';
            }

            if ($err === '' && !empty($_FILES['answer_key_pdf']['name'])) {
                $upAns = save_offline_exam_pdf($_FILES['answer_key_pdf'], 'answer-key', $err);
                if ($err === '' && $upAns['path'] !== '') {
                    if ($answer_key_path !== '' && file_exists(__DIR__ . '/../' . $answer_key_path)) {
                        @unlink(__DIR__ . '/../' . $answer_key_path);
                    }
                    $answer_key_path = $upAns['path'];
                }
            }

            if ($err === '') {
                $sa_id = (int)($_SESSION['super_admin_id'] ?? 0);
                if ($id > 0) {
                    $st = $conn->prepare("UPDATE offline_exam_papers SET title=?, subject=?, target_group=?, exam_date=?, duration_minutes=?, total_marks=?, description=?, file_path=?, file_size=?, answer_key_path=?, status=? WHERE id=?");
                    $st->bind_param('ssssidsssssi', $title, $subject, $target_group, $exam_date, $duration, $total_marks, $description, $file_path, $file_size, $answer_key_path, $status, $id);
                    $st->execute();
                    $st->close();
                    $msg = 'Offline Exam PDF updated successfully!';
                } else {
                    $st = $conn->prepare("INSERT INTO offline_exam_papers (title, subject, target_group, exam_date, duration_minutes, total_marks, description, file_path, file_size, answer_key_path, status, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $st->bind_param('ssssidsssssi', $title, $subject, $target_group, $exam_date, $duration, $total_marks, $description, $file_path, $file_size, $answer_key_path, $status, $sa_id);
                    $st->execute();
                    $st->close();
                    $msg = 'Offline Exam PDF uploaded! All branches can now view & download it.';
                }
            }
        }
    }
}

$edit_paper = null;
if (isset($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $eq = $conn->prepare("SELECT * FROM offline_exam_papers WHERE id = ? LIMIT 1");
    $eq->bind_param('i', $eid);
    $eq->execute();
    $edit_paper = $eq->get_result()->fetch_assoc();
    $eq->close();
}

$papers = $conn->query("SELECT * FROM offline_exam_papers ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC);
$csrf = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Offline Exam PDFs | ABSS Super Admin</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <style>
        .sa-grid { display: grid; grid-template-columns: 380px 1fr; gap: 22px; align-items: start; }
        @media (max-width: 1080px) { .sa-grid { grid-template-columns: 1fr; } }
        .sa-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 22px; box-shadow: 0 6px 20px rgba(15,23,42,0.04); }
        .sa-label { display: block; font-size: 0.78rem; font-weight: 700; color: #334155; margin-bottom: 5px; }
        .sa-input { width: 100%; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 0.85rem; margin-bottom: 12px; box-sizing: border-box; font-family: inherit; }
        .sa-btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 16px; border-radius: 10px; border: none; font-weight: 700; font-size: 0.83rem; cursor: pointer; text-decoration: none; }
        .sa-btn-primary { background: linear-gradient(135deg, #6366f1, #8b5cf6); color: #fff; }
        .sa-btn-sm { padding: 5px 10px; font-size: 0.75rem; border-radius: 8px; }
        .sa-table { width: 100%; border-collapse: collapse; font-size: 0.83rem; }
        .sa-table th { text-align: left; padding: 10px; background: #f8fafc; color: #475569; font-weight: 700; border-bottom: 1px solid #e2e8f0; }
        .sa-table td { padding: 11px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        .sa-alert { padding: 12px 16px; border-radius: 12px; margin-bottom: 18px; font-size: 0.86rem; font-weight: 600; }
        .sa-alert-ok { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .sa-alert-err { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
    </style>
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<main class="sa-main">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:20px;">
        <div>
            <h1 style="margin:0; font-size:1.5rem; font-weight:800; color:#0f172a;"><i class="fas fa-file-pdf" style="color:#7c3aed;"></i> Offline Exam PDF Manager</h1>
            <p style="margin:4px 0 0; color:#64748b; font-size:0.86rem;">Upload printable Question Paper PDFs (and optional Answer Keys) for all Branch Panels.</p>
        </div>
        <span style="background:#eef2ff; color:#4338ca; padding:6px 14px; border-radius:999px; font-size:0.78rem; font-weight:700;"><?php echo count($papers); ?> Total PDFs</span>
    </div>

    <?php if ($msg !== ''): ?><div class="sa-alert sa-alert-ok"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
    <?php if ($err !== ''): ?><div class="sa-alert sa-alert-err"><i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($err); ?></div><?php endif; ?>

    <div class="sa-grid">
        <div class="sa-card">
            <h3 style="margin:0 0 14px; font-size:1.05rem; font-weight:800; color:#0f172a;">
                <?php echo $edit_paper ? 'Edit Offline Exam PDF' : 'Upload New Question PDF'; ?>
            </h3>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                <input type="hidden" name="save_offline_pdf" value="1">
                <input type="hidden" name="id" value="<?php echo (int)($edit_paper['id'] ?? 0); ?>">
                <input type="hidden" name="existing_file" value="<?php echo htmlspecialchars($edit_paper['file_path'] ?? ''); ?>">
                <input type="hidden" name="existing_size" value="<?php echo htmlspecialchars($edit_paper['file_size'] ?? ''); ?>">
                <input type="hidden" name="existing_answer_key" value="<?php echo htmlspecialchars($edit_paper['answer_key_path'] ?? ''); ?>">

                <label class="sa-label">Paper Title *</label>
                <input type="text" name="title" class="sa-input" required placeholder="e.g. Weekly Mock Test #5 — Navodaya" value="<?php echo htmlspecialchars($edit_paper['title'] ?? ''); ?>">

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                    <div>
                        <label class="sa-label">Subject</label>
                        <input type="text" name="subject" class="sa-input" value="<?php echo htmlspecialchars($edit_paper['subject'] ?? 'Full Paper'); ?>">
                    </div>
                    <div>
                        <label class="sa-label">Target Group</label>
                        <select name="target_group" class="sa-input">
                            <?php foreach (exam_valid_groups() as $g): ?>
                                <option value="<?php echo $g; ?>" <?php echo ($edit_paper['target_group'] ?? 'All Groups') === $g ? 'selected' : ''; ?>><?php echo $g; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px;">
                    <div>
                        <label class="sa-label">Exam Date</label>
                        <input type="date" name="exam_date" class="sa-input" value="<?php echo htmlspecialchars($edit_paper['exam_date'] ?? ''); ?>">
                    </div>
                    <div>
                        <label class="sa-label">Duration (min)</label>
                        <input type="number" name="duration_minutes" min="5" class="sa-input" value="<?php echo (int)($edit_paper['duration_minutes'] ?? 60); ?>">
                    </div>
                    <div>
                        <label class="sa-label">Total Marks</label>
                        <input type="number" name="total_marks" min="1" step="0.5" class="sa-input" value="<?php echo htmlspecialchars($edit_paper['total_marks'] ?? '100'); ?>">
                    </div>
                </div>

                <label class="sa-label">Question Paper PDF <?php echo $edit_paper ? '(leave blank to keep current)' : '*'; ?></label>
                <input type="file" name="question_pdf" accept=".pdf,application/pdf" class="sa-input" <?php echo $edit_paper ? '' : 'required'; ?>>

                <label class="sa-label">Answer Key PDF (Optional)</label>
                <input type="file" name="answer_key_pdf" accept=".pdf,application/pdf" class="sa-input">

                <label class="sa-label">Instructions / Notes</label>
                <textarea name="description" rows="2" class="sa-input" placeholder="Print guidelines or OMR notes for branches..."><?php echo htmlspecialchars($edit_paper['description'] ?? ''); ?></textarea>

                <label class="sa-label">Status</label>
                <select name="status" class="sa-input">
                    <option value="active" <?php echo ($edit_paper['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>>Active (Visible to Branches)</option>
                    <option value="inactive" <?php echo ($edit_paper['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Hidden / Draft</option>
                </select>

                <div style="display:flex; gap:8px;">
                    <button type="submit" class="sa-btn sa-btn-primary" style="flex:1; justify-content:center;">
                        <i class="fas fa-cloud-upload-alt"></i> <?php echo $edit_paper ? 'Update PDF' : 'Upload PDF'; ?>
                    </button>
                    <?php if ($edit_paper): ?>
                        <a href="offline_exams" class="sa-btn" style="background:#f1f5f9; color:#334155;">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="sa-card">
            <h3 style="margin:0 0 14px; font-size:1.05rem; font-weight:800; color:#0f172a;">Uploaded Offline Exam Papers</h3>
            <div style="overflow-x:auto;">
                <table class="sa-table">
                    <thead>
                        <tr>
                            <th>Paper</th>
                            <th>Group</th>
                            <th>Date / Marks</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($papers)): ?>
                            <tr><td colspan="5" style="text-align:center; padding:32px; color:#94a3b8;">No offline exam PDFs uploaded yet.</td></tr>
                        <?php else: foreach ($papers as $p):
                            $pdf_url = $base_app_url . '/' . ltrim($p['file_path'], '/');
                            $ans_url = !empty($p['answer_key_path']) ? ($base_app_url . '/' . ltrim($p['answer_key_path'], '/')) : '';
                        ?>
                            <tr>
                                <td>
                                    <div style="font-weight:700; color:#0f172a;"><?php echo htmlspecialchars($p['title']); ?></div>
                                    <div style="font-size:0.75rem; color:#64748b;"><?php echo htmlspecialchars($p['subject']); ?> &bull; <?php echo htmlspecialchars($p['file_size'] ?: 'PDF'); ?></div>
                                </td>
                                <td><span style="background:#eef2ff; color:#4338ca; padding:3px 9px; border-radius:999px; font-size:0.73rem; font-weight:700;"><?php echo htmlspecialchars($p['target_group']); ?></span></td>
                                <td>
                                    <div><?php echo !empty($p['exam_date']) ? date('d M Y', strtotime($p['exam_date'])) : '—'; ?></div>
                                    <div style="font-size:0.74rem; color:#64748b;"><?php echo (int)$p['duration_minutes']; ?>m &bull; <?php echo rtrim(rtrim(number_format((float)$p['total_marks'], 2), '0'), '.'); ?> marks</div>
                                </td>
                                <td>
                                    <a href="?toggle=<?php echo (int)$p['id']; ?>&token=<?php echo urlencode($csrf); ?>"
                                       style="padding:3px 10px; border-radius:999px; font-size:0.72rem; font-weight:700; text-decoration:none; background:<?php echo $p['status']==='active' ? '#dcfce7;color:#166534' : '#f1f5f9;color:#475569'; ?>;">
                                        <?php echo ucfirst($p['status']); ?>
                                    </a>
                                </td>
                                <td>
                                    <div style="display:flex; gap:5px; flex-wrap:wrap;">
                                        <a href="<?php echo htmlspecialchars($pdf_url); ?>" target="_blank" class="sa-btn sa-btn-sm" style="background:#f1f5f9; color:#334155;" title="Preview Question PDF"><i class="fas fa-eye"></i></a>
                                        <?php if ($ans_url !== ''): ?>
                                            <a href="<?php echo htmlspecialchars($ans_url); ?>" target="_blank" class="sa-btn sa-btn-sm" style="background:#ecfdf5; color:#047857;" title="Answer Key"><i class="fas fa-key"></i></a>
                                        <?php endif; ?>
                                        <a href="?edit=<?php echo (int)$p['id']; ?>" class="sa-btn sa-btn-sm" style="background:#eef2ff; color:#4338ca;" title="Edit"><i class="fas fa-edit"></i></a>
                                        <a href="?delete=<?php echo (int)$p['id']; ?>&token=<?php echo urlencode($csrf); ?>" onclick="return confirm('Delete this exam PDF permanently?');" class="sa-btn sa-btn-sm" style="background:#fef2f2; color:#dc2626;" title="Delete"><i class="fas fa-trash"></i></a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>
</body>
</html>
