<?php
// admin/question_bank.php — Branch Panel Question Bank (Group -> Subject -> MCQ)
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/exam_helper.php';

ensure_exam_tables($conn);

$tid = function_exists('current_tenant_id') ? current_tenant_id() : 1;
$csrf = generate_csrf_token();
$msg = '';
$err = '';

// Save (Add / Update) Branch Question
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_bank_q'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = 'Invalid security token. Please refresh and try again.';
    } else {
        $qid = (int)($_POST['question_id'] ?? 0);
        $target_group = in_array($_POST['target_group'] ?? '', exam_valid_groups(), true) ? $_POST['target_group'] : 'Group A';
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
                $st = $conn->prepare("UPDATE question_bank SET target_group=?, subject=?, question_text=?, option_a=?, option_b=?, option_c=?, option_d=?, correct_option=?, marks=? WHERE id=? AND tenant_id=? AND created_by_role='branch'");
                $st->bind_param('ssssssssdii', $target_group, $subject, $qtext, $oa, $ob, $oc, $od, $correct, $marks, $qid, $tid);
                $st->execute();
                $st->close();
                $msg = 'Branch question updated in Question Bank!';
            } else {
                $uid = (int)($_SESSION['admin_id'] ?? 0);
                $role = 'branch';

                $sel_groups = array_values(array_unique(array_filter(
                    (array)($_POST['target_groups'] ?? []),
                    static fn($g) => in_array($g, exam_valid_groups(), true)
                )));
                if (empty($sel_groups)) {
                    $sel_groups = [$target_group];
                }

                $sel_subjects = array_values(array_unique(array_filter(array_map('trim', (array)($_POST['subjects'] ?? [])))));
                if ($subject_custom !== '') {
                    foreach (explode(',', $subject_custom) as $cs) {
                        $cs = trim($cs);
                        if ($cs !== '' && !in_array($cs, $sel_subjects, true)) {
                            $sel_subjects[] = $cs;
                        }
                    }
                }
                if (empty($sel_subjects)) {
                    $sel_subjects = [$subject];
                }

                $st = $conn->prepare("INSERT INTO question_bank (tenant_id, target_group, subject, question_text, option_a, option_b, option_c, option_d, correct_option, marks, created_by_role, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $inserted = 0;
                foreach ($sel_groups as $grp) {
                    foreach ($sel_subjects as $sub_val) {
                        $st->bind_param('issssssssdsi', $tid, $grp, $sub_val, $qtext, $oa, $ob, $oc, $od, $correct, $marks, $role, $uid);
                        if ($st->execute()) $inserted++;
                    }
                }
                $st->close();
                $msg = "Added {$inserted} question entr" . ($inserted === 1 ? 'y' : 'ies') . " to Global Question Bank!";
            }
        }
    }
}

// Delete Branch Question
if (isset($_GET['delete'], $_GET['token']) && validate_csrf_token($_GET['token'])) {
    $del_id = (int)$_GET['delete'];
    $ds = $conn->prepare("DELETE FROM question_bank WHERE id = ? AND tenant_id = ? AND created_by_role = 'branch'");
    $ds->bind_param('ii', $del_id, $tid);
    $ds->execute();
    $ds->close();
    $msg = 'Question removed from your branch bank.';
}

$edit_q = null;
if (isset($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $eq = $conn->prepare("SELECT * FROM question_bank WHERE id = ? AND tenant_id = ? AND created_by_role = 'branch' LIMIT 1");
    $eq->bind_param('ii', $eid, $tid);
    $eq->execute();
    $edit_q = $eq->get_result()->fetch_assoc();
    $eq->close();
}

// Filters
$f_group = trim($_GET['group'] ?? '');
$f_subject = trim($_GET['subject'] ?? '');
$f_source = trim($_GET['source'] ?? 'branch');
$search = trim($_GET['q'] ?? '');

$where = ["1=1"];
$params = [];
$types = '';

if ($f_group !== '' && in_array($f_group, exam_valid_groups(), true)) {
    $where[] = "qb.target_group = ?";
    $params[] = $f_group;
    $types .= 's';
}
if ($f_subject !== '') {
    $where[] = "LOWER(qb.subject) = LOWER(?)";
    $params[] = $f_subject;
    $types .= 's';
}
if ($f_source === 'branch') {
    $where[] = "qb.tenant_id = ? AND qb.created_by_role = 'branch'";
    $params[] = $tid;
    $types .= 'i';
} elseif ($f_source === 'other_branches') {
    $where[] = "qb.tenant_id IS NOT NULL AND qb.tenant_id != ?";
    $params[] = $tid;
    $types .= 'i';
} elseif ($f_source === 'global') {
    $where[] = "qb.tenant_id IS NULL";
}
if ($search !== '') {
    $like = '%' . $search . '%';
    $where[] = "(qb.question_text LIKE ? OR qb.subject LIKE ?)";
    $params[] = $like;
    $params[] = $like;
    $types .= 'ss';
}

$sql = "SELECT qb.*, st.school_name AS branch_school_name
        FROM question_bank qb
        LEFT JOIN saas_tenants st ON st.id = qb.tenant_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY qb.id DESC LIMIT 200";
$st = $conn->prepare($sql);
if (!empty($params)) {
    $st->bind_param($types, ...$params);
}
$st->execute();
$questions = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();

// Distinct subjects across entire Global Pool
$sub_res = $conn->query("SELECT DISTINCT subject FROM question_bank ORDER BY subject ASC");
$existing_subjects = [];
while ($sr = $sub_res->fetch_assoc()) {
    $existing_subjects[] = $sr['subject'];
}
$all_subjects = array_values(array_unique(array_merge(exam_default_subjects(), $existing_subjects)));

$cnt_branch = (int)($conn->query("SELECT COUNT(*) AS c FROM question_bank WHERE tenant_id = $tid")->fetch_assoc()['c'] ?? 0);
$cnt_global = (int)($conn->query("SELECT COUNT(*) AS c FROM question_bank")->fetch_assoc()['c'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Question Bank | ABSS Branch Panel</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <style>
        .qb-hero {
            background: linear-gradient(135deg, #0f172a 0%, #312e81 55%, #6366f1 100%);
            color: #ffffff;
            border-radius: 18px;
            padding: 22px 26px;
            margin-bottom: 20px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            box-shadow: 0 12px 28px rgba(49, 46, 129, 0.22);
        }
        .qb-hero h1 { color: #ffffff !important; margin: 0; font-size: 1.5rem; font-weight: 800; }
        .qb-hero p { color: rgba(255, 255, 255, 0.9) !important; margin: 5px 0 0; font-size: 0.86rem; }
        .qb-layout { display: grid; grid-template-columns: 380px 1fr; gap: 20px; align-items: start; }
        @media (max-width: 1100px) { .qb-layout { grid-template-columns: 1fr; } }
        .qb-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 20px; box-shadow: 0 6px 20px rgba(15,23,42,0.04); margin-bottom: 18px; }
        .qb-label { display: block; font-size: 0.78rem; font-weight: 700; color: #334155; margin-bottom: 4px; }
        .qb-input { width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 0.85rem; margin-bottom: 10px; box-sizing: border-box; font-family: inherit; }
        .qb-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 14px; border-radius: 10px; border: 1px solid transparent; font-size: 0.81rem; font-weight: 700; cursor: pointer; text-decoration: none; }
        .qb-btn-primary { background: linear-gradient(135deg, #4f46e5, #7c3aed); color: #fff; }
        .qb-btn-light { background: #f1f5f9; color: #334155; border-color: #e2e8f0; }
        .qb-btn-red { background: #fef2f2; color: #dc2626; border-color: #fecaca; }
        .qb-btn-sm { padding: 5px 10px; font-size: 0.75rem; border-radius: 8px; }
        .qb-badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 999px; font-size: 0.71rem; font-weight: 700; }
        .qb-item { border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px; margin-bottom: 10px; background: #f8fafc; }
        .qb-multi-box { display: flex; flex-wrap: wrap; gap: 6px; padding: 8px; border: 1px solid #cbd5e1; border-radius: 10px; background: #f8fafc; margin-bottom: 10px; max-height: 120px; overflow-y: auto; }
        .qb-chip { display: inline-flex; align-items: center; gap: 5px; font-size: 0.76rem; font-weight: 700; color: #334155; background: #fff; border: 1px solid #cbd5e1; padding: 4px 9px; border-radius: 8px; cursor: pointer; }
        .qb-chip input { margin: 0; cursor: pointer; }
        .qb-opt { font-size: 0.8rem; padding: 5px 9px; border-radius: 8px; background: #fff; border: 1px solid #e2e8f0; }
        .qb-opt.correct { background: #dcfce7; border-color: #86efac; color: #166534; font-weight: 700; }
        .qb-alert { padding: 12px 16px; border-radius: 12px; margin-bottom: 16px; font-size: 0.86rem; font-weight: 600; }
        .qb-ok { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .qb-err { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
    </style>
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="main-content">
    <div class="qb-hero">
        <div>
            <div style="font-size:0.74rem; font-weight:700; text-transform:uppercase; letter-spacing:0.08em; opacity:0.85; margin-bottom:4px;">
                <i class="fas fa-database"></i> Exam &amp; Results &bull; Group &amp; Subject Wise
            </div>
            <h1>Question Bank</h1>
            <p>Add MCQ questions by <strong>Group &rarr; Subject</strong>. While creating an Online Exam, shuffled questions are auto-pulled from both your branch &amp; Super Admin global bank.</p>
        </div>
        <div style="display:flex; gap:10px;">
            <div style="background:rgba(255,255,255,0.14); border:1px solid rgba(255,255,255,0.22); border-radius:12px; padding:10px 16px; text-align:center;">
                <div style="font-size:1.35rem; font-weight:800; line-height:1;"><?php echo $cnt_branch; ?></div>
                <div style="font-size:0.68rem; opacity:0.85; margin-top:3px;">My Branch</div>
            </div>
            <div style="background:rgba(255,255,255,0.14); border:1px solid rgba(255,255,255,0.22); border-radius:12px; padding:10px 16px; text-align:center;">
                <div style="font-size:1.35rem; font-weight:800; line-height:1;"><?php echo $cnt_global; ?></div>
                <div style="font-size:0.68rem; opacity:0.85; margin-top:3px;">Global Pool</div>
            </div>
        </div>
    </div>

    <?php if ($msg !== ''): ?><div class="qb-alert qb-ok"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
    <?php if ($err !== ''): ?><div class="qb-alert qb-err"><i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($err); ?></div><?php endif; ?>

    <div class="qb-layout">
        <div class="qb-card">
            <h3 style="margin:0 0 12px; font-size:1.05rem; font-weight:800; color:#0f172a;">
                <?php echo $edit_q ? 'Edit Branch Question' : 'Add Question to Bank'; ?>
            </h3>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                <input type="hidden" name="save_bank_q" value="1">
                <input type="hidden" name="question_id" value="<?php echo (int)($edit_q['id'] ?? 0); ?>">

                <?php if ($edit_q): ?>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                        <div>
                            <label class="qb-label">1. Group *</label>
                            <select name="target_group" class="qb-input">
                                <?php foreach (exam_valid_groups() as $g): ?>
                                    <option value="<?php echo $g; ?>" <?php echo ($edit_q['target_group'] ?? 'Group A') === $g ? 'selected' : ''; ?>><?php echo $g; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="qb-label">2. Subject *</label>
                            <select name="subject_select" id="qbSubjectSelect" class="qb-input" onchange="toggleCustomSubject()">
                                <?php
                                $cur_sub = $edit_q['subject'] ?? 'Mathematics';
                                $in_list = in_array($cur_sub, $all_subjects, true);
                                foreach ($all_subjects as $sub): ?>
                                    <option value="<?php echo htmlspecialchars($sub); ?>" <?php echo $cur_sub === $sub ? 'selected' : ''; ?>><?php echo htmlspecialchars($sub); ?></option>
                                <?php endforeach; ?>
                                <option value="__custom__" <?php echo !$in_list ? 'selected' : ''; ?>>+ Other / Custom Subject</option>
                            </select>
                        </div>
                    </div>
                    <div id="customSubWrap" style="display:<?php echo !$in_list ? 'block' : 'none'; ?>;">
                        <input type="text" name="subject_custom" class="qb-input" placeholder="Enter custom subject name..." value="<?php echo !$in_list ? htmlspecialchars($cur_sub) : ''; ?>">
                    </div>
                <?php else: ?>
                    <label class="qb-label">1. Select Group(s) * <span style="color:#64748b;font-weight:500;">(Multi-select)</span></label>
                    <div class="qb-multi-box">
                        <?php foreach (exam_valid_groups() as $g): ?>
                            <label class="qb-chip">
                                <input type="checkbox" name="target_groups[]" value="<?php echo $g; ?>" <?php echo $g === 'Group A' ? 'checked' : ''; ?>>
                                <?php echo $g; ?>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <label class="qb-label">2. Select Subject(s) * <span style="color:#64748b;font-weight:500;">(Multi-select)</span></label>
                    <div class="qb-multi-box">
                        <?php foreach ($all_subjects as $sub): ?>
                            <label class="qb-chip">
                                <input type="checkbox" name="subjects[]" value="<?php echo htmlspecialchars($sub); ?>" <?php echo $sub === 'Mathematics' ? 'checked' : ''; ?>>
                                <?php echo htmlspecialchars($sub); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <input type="text" name="subject_custom" class="qb-input" placeholder="+ Extra custom subject(s), comma-separated (optional)">
                <?php endif; ?>

                <label class="qb-label">Question Text *</label>
                <textarea name="question_text" rows="3" class="qb-input" required placeholder="Type MCQ question here..."><?php echo htmlspecialchars($edit_q['question_text'] ?? ''); ?></textarea>

                <label class="qb-label">Option A *</label>
                <input type="text" name="option_a" class="qb-input" required value="<?php echo htmlspecialchars($edit_q['option_a'] ?? ''); ?>">
                <label class="qb-label">Option B *</label>
                <input type="text" name="option_b" class="qb-input" required value="<?php echo htmlspecialchars($edit_q['option_b'] ?? ''); ?>">
                <label class="qb-label">Option C *</label>
                <input type="text" name="option_c" class="qb-input" required value="<?php echo htmlspecialchars($edit_q['option_c'] ?? ''); ?>">
                <label class="qb-label">Option D *</label>
                <input type="text" name="option_d" class="qb-input" required value="<?php echo htmlspecialchars($edit_q['option_d'] ?? ''); ?>">

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                    <div>
                        <label class="qb-label">Correct Option *</label>
                        <select name="correct_option" class="qb-input">
                            <?php foreach (['A', 'B', 'C', 'D'] as $opt): ?>
                                <option value="<?php echo $opt; ?>" <?php echo ($edit_q['correct_option'] ?? 'A') === $opt ? 'selected' : ''; ?>>Option <?php echo $opt; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="qb-label">Marks *</label>
                        <input type="number" step="0.25" min="0.25" name="marks" class="qb-input" value="<?php echo htmlspecialchars($edit_q['marks'] ?? '1'); ?>" required>
                    </div>
                </div>

                <div style="display:flex; gap:8px;">
                    <button type="submit" class="qb-btn qb-btn-primary" style="flex:1;"><i class="fas fa-plus-circle"></i> <?php echo $edit_q ? 'Update Question' : 'Save to Question Bank'; ?></button>
                    <?php if ($edit_q): ?>
                        <a href="question_bank" class="qb-btn qb-btn-light">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="qb-card">
            <form method="GET" style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:14px; align-items:center;">
                <select name="group" class="qb-input" style="width:auto; margin:0;">
                    <option value="">All Groups</option>
                    <?php foreach (exam_valid_groups() as $g): ?>
                        <option value="<?php echo $g; ?>" <?php echo $f_group === $g ? 'selected' : ''; ?>><?php echo $g; ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="subject" class="qb-input" style="width:auto; margin:0;">
                    <option value="">All Subjects</option>
                    <?php foreach ($all_subjects as $sub): ?>
                        <option value="<?php echo htmlspecialchars($sub); ?>" <?php echo $f_subject === $sub ? 'selected' : ''; ?>><?php echo htmlspecialchars($sub); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="source" class="qb-input" style="width:auto; margin:0;">
                    <option value="all" <?php echo $f_source === 'all' ? 'selected' : ''; ?>>All Global Pool</option>
                    <option value="branch" <?php echo $f_source === 'branch' ? 'selected' : ''; ?>>My Branch Only</option>
                    <option value="other_branches" <?php echo $f_source === 'other_branches' ? 'selected' : ''; ?>>Other Branches</option>
                    <option value="global" <?php echo $f_source === 'global' ? 'selected' : ''; ?>>Super Admin Global</option>
                </select>
                <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search question..." class="qb-input" style="flex:1; min-width:150px; margin:0;">
                <button type="submit" class="qb-btn qb-btn-primary qb-btn-sm">Filter</button>
            </form>

            <?php if (empty($questions)): ?>
                <div style="text-align:center; padding:36px; color:#94a3b8; border:1.5px dashed #cbd5e1; border-radius:12px;">
                    No questions found in bank for this filter. Add questions using the form on the left!
                </div>
            <?php else: foreach ($questions as $idx => $q):
                $is_global = $q['tenant_id'] === null;
                $is_own    = ((int)$q['tenant_id'] === $tid && ($q['created_by_role'] ?? '') === 'branch');
                if ($is_global) {
                    $src_badge = '<i class="fas fa-globe"></i> Global (Super Admin)';
                    $src_style = 'background:#fef3c7;color:#92400e;';
                } elseif ($is_own) {
                    $src_badge = '<i class="fas fa-school"></i> My Branch';
                    $src_style = 'background:#dcfce7;color:#166534;';
                } else {
                    $other_name = trim((string)($q['branch_school_name'] ?: ('Branch #' . (int)$q['tenant_id'])));
                    $src_badge = '<i class="fas fa-share-nodes"></i> ' . htmlspecialchars($other_name);
                    $src_style = 'background:#ede9fe;color:#5b21b6;';
                }
            ?>
                <div class="qb-item">
                    <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:6px; margin-bottom:8px;">
                        <div style="display:flex; flex-wrap:wrap; gap:6px; align-items:center;">
                            <span class="qb-badge" style="background:#eef2ff;color:#4338ca;"><?php echo htmlspecialchars($q['target_group']); ?></span>
                            <span class="qb-badge" style="background:#ecfeff;color:#0e7490;"><?php echo htmlspecialchars($q['subject']); ?></span>
                            <span class="qb-badge" style="<?php echo $src_style; ?>"><?php echo $src_badge; ?></span>
                        </div>
                        <span class="qb-badge" style="background:#f1f5f9;color:#334155;"><?php echo rtrim(rtrim(number_format((float)$q['marks'], 2), '0'), '.'); ?>m</span>
                    </div>
                    <div style="font-weight:700; color:#0f172a; font-size:0.9rem; margin-bottom:8px;"><?php echo nl2br(htmlspecialchars($q['question_text'])); ?></div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px;">
                        <?php foreach (['A' => 'option_a', 'B' => 'option_b', 'C' => 'option_c', 'D' => 'option_d'] as $label => $col): ?>
                            <div class="qb-opt <?php echo $q['correct_option'] === $label ? 'correct' : ''; ?>">
                                <strong><?php echo $label; ?>.</strong> <?php echo htmlspecialchars($q[$col]); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($is_own): ?>
                        <div style="display:flex; gap:6px; justify-content:flex-end; margin-top:8px;">
                            <a href="question_bank?edit=<?php echo (int)$q['id']; ?>" class="qb-btn qb-btn-light qb-btn-sm"><i class="fas fa-edit"></i> Edit</a>
                            <a href="question_bank?delete=<?php echo (int)$q['id']; ?>&token=<?php echo urlencode($csrf); ?>" onclick="return confirm('Delete this question from bank?');" class="qb-btn qb-btn-red qb-btn-sm"><i class="fas fa-trash"></i> Delete</a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>
<script>
function toggleCustomSubject() {
    var sel = document.getElementById('qbSubjectSelect');
    var wrap = document.getElementById('customSubWrap');
    if (sel && wrap) wrap.style.display = sel.value === '__custom__' ? 'block' : 'none';
}
</script>
</body>
</html>
