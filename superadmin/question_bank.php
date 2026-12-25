<?php
// superadmin/question_bank.php — Super Admin Generalized Question Bank (Visible to ALL Branches)
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/exam_helper.php';

ensure_exam_tables($conn);

$csrf = generate_csrf_token();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_global_q'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = 'Invalid security token. Please refresh and try again.';
    } else {
        $qid = (int)($_POST['question_id'] ?? 0);
        $target_group = in_array($_POST['target_group'] ?? '', exam_valid_groups(), true) ? $_POST['target_group'] : 'All Groups';
        $subject_sel = trim($_POST['subject_select'] ?? '');
        $subject_custom = trim($_POST['subject_custom'] ?? '');
        $subject = ($subject_sel === '__custom__' && $subject_custom !== '') ? $subject_custom : ($subject_sel !== '' && $subject_sel !== '__custom__' ? $subject_sel : 'General');
        $qtext = trim($_POST['question_text'] ?? '');
        $oa = trim($_POST['option_a'] ?? '');
        $ob = trim($_POST['option_b'] ?? '');
        $oc = trim($_POST['option_c'] ?? '');
        $od = trim($_POST['option_d'] ?? '');
        $correct = in_array(strtoupper($_POST['correct_option'] ?? 'A'), ['A', 'B', 'C', 'D'], true) ? strtoupper($_POST['correct_option']) : 'A';
        $marks = max(0.25, (float)($_POST['marks'] ?? 1));

        if ($qtext === '' || $oa === '' || $ob === '' || $oc === '' || $od === '') {
            $err = 'Question text and all 4 options (A, B, C, D) are required.';
        } else {
            if ($qid > 0) {
                $st = $conn->prepare("UPDATE question_bank SET target_group=?, subject=?, question_text=?, option_a=?, option_b=?, option_c=?, option_d=?, correct_option=?, marks=? WHERE id=? AND tenant_id IS NULL");
                $st->bind_param('ssssssssdi', $target_group, $subject, $qtext, $oa, $ob, $oc, $od, $correct, $marks, $qid);
                $st->execute();
                $st->close();
                $msg = 'Global question updated!';
            } else {
                $sa_id = (int)($_SESSION['super_admin_id'] ?? 0);
                $role = 'superadmin';
                $st = $conn->prepare("INSERT INTO question_bank (tenant_id, target_group, subject, question_text, option_a, option_b, option_c, option_d, correct_option, marks, created_by_role, created_by) VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $st->bind_param('ssssssssdsi', $target_group, $subject, $qtext, $oa, $ob, $oc, $od, $correct, $marks, $role, $sa_id);
                $st->execute();
                $st->close();
                $msg = "Global question added for all branches ({$target_group} • {$subject})!";
            }
        }
    }
}

if (isset($_GET['delete'], $_GET['token']) && validate_csrf_token($_GET['token'])) {
    $del_id = (int)$_GET['delete'];
    $ds = $conn->prepare("DELETE FROM question_bank WHERE id = ? AND tenant_id IS NULL");
    $ds->bind_param('i', $del_id);
    $ds->execute();
    $ds->close();
    $msg = 'Global question deleted.';
}

$edit_q = null;
if (isset($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $eq = $conn->prepare("SELECT * FROM question_bank WHERE id = ? AND tenant_id IS NULL LIMIT 1");
    $eq->bind_param('i', $eid);
    $eq->execute();
    $edit_q = $eq->get_result()->fetch_assoc();
    $eq->close();
}

$f_group = trim($_GET['group'] ?? '');
$f_subject = trim($_GET['subject'] ?? '');
$search = trim($_GET['q'] ?? '');

$where = ["tenant_id IS NULL"];
$params = [];
$types = '';
if ($f_group !== '' && in_array($f_group, exam_valid_groups(), true)) {
    $where[] = "target_group = ?";
    $params[] = $f_group;
    $types .= 's';
}
if ($f_subject !== '') {
    $where[] = "LOWER(subject) = LOWER(?)";
    $params[] = $f_subject;
    $types .= 's';
}
if ($search !== '') {
    $like = '%' . $search . '%';
    $where[] = "(question_text LIKE ? OR subject LIKE ?)";
    $params[] = $like;
    $params[] = $like;
    $types .= 'ss';
}

$sql = "SELECT * FROM question_bank WHERE " . implode(' AND ', $where) . " ORDER BY id DESC LIMIT 200";
$st = $conn->prepare($sql);
if (!empty($params)) {
    $st->bind_param($types, ...$params);
}
$st->execute();
$questions = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();

$sub_res = $conn->query("SELECT DISTINCT subject FROM question_bank WHERE tenant_id IS NULL ORDER BY subject ASC");
$existing_subjects = [];
while ($sr = $sub_res->fetch_assoc()) {
    $existing_subjects[] = $sr['subject'];
}
$all_subjects = array_values(array_unique(array_merge(exam_default_subjects(), $existing_subjects)));
$total_global = (int)($conn->query("SELECT COUNT(*) AS c FROM question_bank WHERE tenant_id IS NULL")->fetch_assoc()['c'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Global Question Bank | ABSS Super Admin</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <style>
        .sa-grid { display: grid; grid-template-columns: 380px 1fr; gap: 22px; align-items: start; }
        @media (max-width: 1080px) { .sa-grid { grid-template-columns: 1fr; } }
        .sa-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 20px; box-shadow: 0 6px 20px rgba(15,23,42,0.04); }
        .sa-label { display: block; font-size: 0.78rem; font-weight: 700; color: #334155; margin-bottom: 4px; }
        .sa-input { width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 0.85rem; margin-bottom: 10px; box-sizing: border-box; font-family: inherit; }
        .sa-btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 10px; border: none; font-weight: 700; font-size: 0.82rem; cursor: pointer; text-decoration: none; }
        .sa-btn-primary { background: linear-gradient(135deg, #6366f1, #8b5cf6); color: #fff; }
        .sa-btn-sm { padding: 5px 10px; font-size: 0.75rem; border-radius: 8px; }
        .sa-alert { padding: 12px 16px; border-radius: 12px; margin-bottom: 16px; font-size: 0.86rem; font-weight: 600; }
        .sa-alert-ok { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .sa-alert-err { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        .qb-item { border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px; margin-bottom: 10px; background: #f8fafc; }
        .qb-opt { font-size: 0.8rem; padding: 5px 9px; border-radius: 8px; background: #fff; border: 1px solid #e2e8f0; }
        .qb-opt.correct { background: #dcfce7; border-color: #86efac; color: #166534; font-weight: 700; }
    </style>
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<main class="sa-main">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:20px;">
        <div>
            <h1 style="margin:0; font-size:1.5rem; font-weight:800; color:#0f172a;"><i class="fas fa-database" style="color:#7c3aed;"></i> Generalized Question Bank (All Branches)</h1>
            <p style="margin:4px 0 0; color:#64748b; font-size:0.86rem;">Questions created here are automatically available to every Branch when building Online MCQ Exams.</p>
        </div>
        <span style="background:#eef2ff; color:#4338ca; padding:6px 14px; border-radius:999px; font-size:0.78rem; font-weight:700;"><?php echo $total_global; ?> Global Questions</span>
    </div>

    <?php if ($msg !== ''): ?><div class="sa-alert sa-alert-ok"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
    <?php if ($err !== ''): ?><div class="sa-alert sa-alert-err"><i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($err); ?></div><?php endif; ?>

    <div class="sa-grid">
        <div class="sa-card">
            <h3 style="margin:0 0 12px; font-size:1.05rem; font-weight:800; color:#0f172a;"><?php echo $edit_q ? 'Edit Global Question' : 'Add Global Question'; ?></h3>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                <input type="hidden" name="save_global_q" value="1">
                <input type="hidden" name="question_id" value="<?php echo (int)($edit_q['id'] ?? 0); ?>">

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                    <div>
                        <label class="sa-label">Group *</label>
                        <select name="target_group" class="sa-input">
                            <?php foreach (exam_valid_groups() as $g): ?>
                                <option value="<?php echo $g; ?>" <?php echo ($edit_q['target_group'] ?? 'All Groups') === $g ? 'selected' : ''; ?>><?php echo $g; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="sa-label">Subject *</label>
                        <select name="subject_select" id="saSubjectSelect" class="sa-input" onchange="document.getElementById('saCustomSub').style.display=this.value==='__custom__'?'block':'none';">
                            <?php
                            $cur_sub = $edit_q['subject'] ?? 'Mathematics';
                            $in_list = in_array($cur_sub, $all_subjects, true);
                            foreach ($all_subjects as $sub): ?>
                                <option value="<?php echo htmlspecialchars($sub); ?>" <?php echo $cur_sub === $sub ? 'selected' : ''; ?>><?php echo htmlspecialchars($sub); ?></option>
                            <?php endforeach; ?>
                            <option value="__custom__" <?php echo !$in_list ? 'selected' : ''; ?>>+ Other / Custom</option>
                        </select>
                    </div>
                </div>
                <div id="saCustomSub" style="display:<?php echo !$in_list ? 'block' : 'none'; ?>;">
                    <input type="text" name="subject_custom" class="sa-input" placeholder="Enter custom subject..." value="<?php echo !$in_list ? htmlspecialchars($cur_sub) : ''; ?>">
                </div>

                <label class="sa-label">Question Text *</label>
                <textarea name="question_text" rows="3" class="sa-input" required><?php echo htmlspecialchars($edit_q['question_text'] ?? ''); ?></textarea>

                <label class="sa-label">Option A *</label>
                <input type="text" name="option_a" class="sa-input" required value="<?php echo htmlspecialchars($edit_q['option_a'] ?? ''); ?>">
                <label class="sa-label">Option B *</label>
                <input type="text" name="option_b" class="sa-input" required value="<?php echo htmlspecialchars($edit_q['option_b'] ?? ''); ?>">
                <label class="sa-label">Option C *</label>
                <input type="text" name="option_c" class="sa-input" required value="<?php echo htmlspecialchars($edit_q['option_c'] ?? ''); ?>">
                <label class="sa-label">Option D *</label>
                <input type="text" name="option_d" class="sa-input" required value="<?php echo htmlspecialchars($edit_q['option_d'] ?? ''); ?>">

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                    <div>
                        <label class="sa-label">Correct Option *</label>
                        <select name="correct_option" class="sa-input">
                            <?php foreach (['A', 'B', 'C', 'D'] as $opt): ?>
                                <option value="<?php echo $opt; ?>" <?php echo ($edit_q['correct_option'] ?? 'A') === $opt ? 'selected' : ''; ?>>Option <?php echo $opt; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="sa-label">Marks *</label>
                        <input type="number" step="0.25" min="0.25" name="marks" class="sa-input" value="<?php echo htmlspecialchars($edit_q['marks'] ?? '1'); ?>" required>
                    </div>
                </div>

                <div style="display:flex; gap:8px;">
                    <button type="submit" class="sa-btn sa-btn-primary" style="flex:1; justify-content:center;"><i class="fas fa-plus-circle"></i> <?php echo $edit_q ? 'Update Global Question' : 'Add Global Question'; ?></button>
                    <?php if ($edit_q): ?>
                        <a href="question_bank" class="sa-btn" style="background:#f1f5f9; color:#334155;">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="sa-card">
            <form method="GET" style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:14px;">
                <select name="group" class="sa-input" style="width:auto; margin:0;">
                    <option value="">All Groups</option>
                    <?php foreach (exam_valid_groups() as $g): ?>
                        <option value="<?php echo $g; ?>" <?php echo $f_group === $g ? 'selected' : ''; ?>><?php echo $g; ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="subject" class="sa-input" style="width:auto; margin:0;">
                    <option value="">All Subjects</option>
                    <?php foreach ($all_subjects as $sub): ?>
                        <option value="<?php echo htmlspecialchars($sub); ?>" <?php echo $f_subject === $sub ? 'selected' : ''; ?>><?php echo htmlspecialchars($sub); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search..." class="sa-input" style="flex:1; min-width:140px; margin:0;">
                <button type="submit" class="sa-btn sa-btn-primary sa-btn-sm">Filter</button>
            </form>

            <?php if (empty($questions)): ?>
                <div style="text-align:center; padding:36px; color:#94a3b8; border:1.5px dashed #cbd5e1; border-radius:12px;">No global questions yet.</div>
            <?php else: foreach ($questions as $q): ?>
                <div class="qb-item">
                    <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:6px; margin-bottom:8px;">
                        <div style="display:flex; gap:6px; flex-wrap:wrap;">
                            <span style="background:#eef2ff;color:#4338ca;padding:3px 9px;border-radius:999px;font-size:0.72rem;font-weight:700;"><?php echo htmlspecialchars($q['target_group']); ?></span>
                            <span style="background:#ecfeff;color:#0e7490;padding:3px 9px;border-radius:999px;font-size:0.72rem;font-weight:700;"><?php echo htmlspecialchars($q['subject']); ?></span>
                            <span style="background:#fef3c7;color:#92400e;padding:3px 9px;border-radius:999px;font-size:0.72rem;font-weight:700;">All Branches</span>
                        </div>
                        <span style="background:#f1f5f9;color:#334155;padding:3px 9px;border-radius:999px;font-size:0.72rem;font-weight:700;"><?php echo rtrim(rtrim(number_format((float)$q['marks'], 2), '0'), '.'); ?>m</span>
                    </div>
                    <div style="font-weight:700; color:#0f172a; font-size:0.9rem; margin-bottom:8px;"><?php echo nl2br(htmlspecialchars($q['question_text'])); ?></div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px;">
                        <?php foreach (['A' => 'option_a', 'B' => 'option_b', 'C' => 'option_c', 'D' => 'option_d'] as $label => $col): ?>
                            <div class="qb-opt <?php echo $q['correct_option'] === $label ? 'correct' : ''; ?>">
                                <strong><?php echo $label; ?>.</strong> <?php echo htmlspecialchars($q[$col]); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div style="display:flex; gap:6px; justify-content:flex-end; margin-top:8px;">
                        <a href="?edit=<?php echo (int)$q['id']; ?>" class="sa-btn sa-btn-sm" style="background:#eef2ff;color:#4338ca;"><i class="fas fa-edit"></i> Edit</a>
                        <a href="?delete=<?php echo (int)$q['id']; ?>&token=<?php echo urlencode($csrf); ?>" onclick="return confirm('Delete this global question?');" class="sa-btn sa-btn-sm" style="background:#fef2f2;color:#dc2626;"><i class="fas fa-trash"></i> Delete</a>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</main>
</body>
</html>
