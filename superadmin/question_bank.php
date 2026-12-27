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
                $st = $conn->prepare("UPDATE question_bank SET target_group=?, subject=?, question_text=?, option_a=?, option_b=?, option_c=?, option_d=?, correct_option=?, marks=? WHERE id=?");
                $st->bind_param('ssssssssdi', $target_group, $subject, $qtext, $oa, $ob, $oc, $od, $correct, $marks, $qid);
                $st->execute();
                $st->close();
                $msg = 'Question updated in Central Pool!';
            } else {
                $sa_id = (int)($_SESSION['super_admin_id'] ?? 0);

                // Multi-Group
                $sel_groups = array_values(array_unique(array_filter(
                    (array)($_POST['target_groups'] ?? []),
                    static fn($g) => in_array($g, exam_valid_groups(), true)
                )));
                if (empty($sel_groups)) {
                    $sel_groups = [$target_group];
                }

                // Multi-Subject (+ optional custom)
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

                $st = $conn->prepare("INSERT INTO question_bank (tenant_id, target_group, subject, question_text, option_a, option_b, option_c, option_d, correct_option, marks, created_by_role, created_by) VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'superadmin', ?)");
                $inserted = 0;

                foreach ($sel_groups as $grp) {
                    foreach ($sel_subjects as $sub_val) {
                        $st->bind_param('ssssssssdi', $grp, $sub_val, $qtext, $oa, $ob, $oc, $od, $correct, $marks, $sa_id);
                        if ($st->execute()) $inserted++;
                    }
                }
                $st->close();
                $msg = "Added {$inserted} global question entr" . ($inserted === 1 ? 'y' : 'ies') . " to the Central Pool!";
            }
        }
    }
}

if (isset($_GET['delete'], $_GET['token']) && validate_csrf_token($_GET['token'])) {
    $del_id = (int)$_GET['delete'];
    $ds = $conn->prepare("DELETE FROM question_bank WHERE id = ?");
    $ds->bind_param('i', $del_id);
    $ds->execute();
    $ds->close();
    $msg = 'Question deleted from Central Pool.';
}

$edit_q = null;
if (isset($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $eq = $conn->prepare("SELECT * FROM question_bank WHERE id = ? LIMIT 1");
    $eq->bind_param('i', $eid);
    $eq->execute();
    $edit_q = $eq->get_result()->fetch_assoc();
    $eq->close();
}

$f_group = trim($_GET['group'] ?? '');
$f_subject = trim($_GET['subject'] ?? '');
$f_source = trim($_GET['source'] ?? 'all');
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
if ($f_source === 'superadmin') {
    $where[] = "qb.tenant_id IS NULL";
} elseif ($f_source === 'branch') {
    $where[] = "qb.tenant_id IS NOT NULL";
} elseif (strpos($f_source, 'tenant_') === 0) {
    $f_tid = (int)substr($f_source, 7);
    if ($f_tid > 0) {
        $where[] = "qb.tenant_id = ?";
        $params[] = $f_tid;
        $types .= 'i';
    }
}
if ($search !== '') {
    $like = '%' . $search . '%';
    $where[] = "(qb.question_text LIKE ? OR qb.subject LIKE ?)";
    $params[] = $like;
    $params[] = $like;
    $types .= 'ss';
}

$sql = "SELECT qb.*, st.school_code AS branch_code, st.school_name AS branch_school_name, st.branch_name AS branch_sub_name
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

$branch_list = [];
$bl_res = @$conn->query("SELECT id, school_code, school_name, branch_name FROM saas_tenants ORDER BY school_name ASC, branch_name ASC");
if ($bl_res) {
    $branch_list = $bl_res->fetch_all(MYSQLI_ASSOC);
}

$sub_res = $conn->query("SELECT DISTINCT subject FROM question_bank ORDER BY subject ASC");
$existing_subjects = [];
while ($sr = $sub_res->fetch_assoc()) {
    $existing_subjects[] = $sr['subject'];
}
$all_subjects = array_values(array_unique(array_merge(exam_default_subjects(), $existing_subjects)));
$total_global = (int)($conn->query("SELECT COUNT(*) AS c FROM question_bank")->fetch_assoc()['c'] ?? 0);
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
        .qb-multi-box { display: flex; flex-wrap: wrap; gap: 6px; padding: 8px; border: 1px solid #cbd5e1; border-radius: 10px; background: #f8fafc; margin-bottom: 10px; max-height: 125px; overflow-y: auto; }
        .qb-chip { display: inline-flex; align-items: center; gap: 5px; font-size: 0.76rem; font-weight: 700; color: #334155; background: #fff; border: 1px solid #cbd5e1; padding: 4px 9px; border-radius: 8px; cursor: pointer; }
        .qb-chip input { margin: 0; cursor: pointer; }
    </style>
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<main class="sa-main">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:20px;">
        <div>
            <h1 style="margin:0; font-size:1.5rem; font-weight:800; color:#0f172a;"><i class="fas fa-database" style="color:#7c3aed;"></i> Central Global Question Bank</h1>
            <p style="margin:4px 0 0; color:#64748b; font-size:0.86rem;">Central question pool combining Super Admin &amp; all Branch contributions — shared across every branch.</p>
        </div>
        <span style="background:#eef2ff; color:#4338ca; padding:6px 14px; border-radius:999px; font-size:0.78rem; font-weight:700;"><?php echo $total_global; ?> Total Pool Questions</span>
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

                <?php if ($edit_q): ?>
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
                <?php else: ?>
                    <label class="sa-label">1. Select Group(s) * <span style="color:#64748b;font-weight:500;">(Multi-select)</span></label>
                    <div class="qb-multi-box">
                        <?php foreach (exam_valid_groups() as $idx => $g): ?>
                            <label class="qb-chip">
                                <input type="checkbox" name="target_groups[]" value="<?php echo $g; ?>" <?php echo $g === 'All Groups' ? 'checked' : ''; ?>>
                                <?php echo $g; ?>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <label class="sa-label">2. Select Subject(s) * <span style="color:#64748b;font-weight:500;">(Multi-select)</span></label>
                    <div class="qb-multi-box">
                        <?php foreach ($all_subjects as $sub): ?>
                            <label class="qb-chip">
                                <input type="checkbox" name="subjects[]" value="<?php echo htmlspecialchars($sub); ?>" <?php echo $sub === 'Mathematics' ? 'checked' : ''; ?>>
                                <?php echo htmlspecialchars($sub); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <input type="text" name="subject_custom" class="sa-input" placeholder="+ Extra custom subject(s), comma-separated (optional)">
                <?php endif; ?>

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
                <select name="source" class="sa-input" style="width:auto; margin:0; max-width:220px;">
                    <option value="all" <?php echo $f_source === 'all' ? 'selected' : ''; ?>>All Branches &amp; Global</option>
                    <option value="superadmin" <?php echo $f_source === 'superadmin' ? 'selected' : ''; ?>>Super Admin (Global)</option>
                    <option value="branch" <?php echo $f_source === 'branch' ? 'selected' : ''; ?>>All Branch Questions</option>
                    <?php foreach ($branch_list as $bl):
                        $opt_val = 'tenant_' . (int)$bl['id'];
                        $opt_lbl = (!empty($bl['school_code']) ? $bl['school_code'] . ' • ' : '') . $bl['school_name'] . (!empty($bl['branch_name']) ? ' (' . $bl['branch_name'] . ')' : '');
                    ?>
                        <option value="<?php echo $opt_val; ?>" <?php echo $f_source === $opt_val ? 'selected' : ''; ?>><?php echo htmlspecialchars($opt_lbl); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search..." class="sa-input" style="flex:1; min-width:140px; margin:0;">
                <button type="submit" class="sa-btn sa-btn-primary sa-btn-sm">Filter</button>
            </form>

            <?php if (empty($questions)): ?>
                <div style="text-align:center; padding:36px; color:#94a3b8; border:1.5px dashed #cbd5e1; border-radius:12px;">No global questions yet.</div>
            <?php else: foreach ($questions as $q):
                $is_sa = $q['tenant_id'] === null;
                if ($is_sa) {
                    $src_label = 'Super Admin (Global)';
                } else {
                    $code_pfx = !empty($q['branch_code']) ? $q['branch_code'] . ' • ' : '';
                    $sch_part = trim((string)($q['branch_school_name'] ?: ('Branch #' . (int)$q['tenant_id'])));
                    $br_part  = !empty($q['branch_sub_name']) ? ' (' . $q['branch_sub_name'] . ')' : '';
                    $src_label = $code_pfx . $sch_part . $br_part;
                }
            ?>
                <div class="qb-item">
                    <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:6px; margin-bottom:8px;">
                        <div style="display:flex; gap:6px; flex-wrap:wrap;">
                            <span style="background:#eef2ff;color:#4338ca;padding:3px 9px;border-radius:999px;font-size:0.72rem;font-weight:700;"><?php echo htmlspecialchars($q['target_group']); ?></span>
                            <span style="background:#ecfeff;color:#0e7490;padding:3px 9px;border-radius:999px;font-size:0.72rem;font-weight:700;"><?php echo htmlspecialchars($q['subject']); ?></span>
                            <span style="background:<?php echo $is_sa ? '#fef3c7;color:#92400e' : '#dcfce7;color:#166534'; ?>;padding:3px 9px;border-radius:999px;font-size:0.72rem;font-weight:700;"><?php echo htmlspecialchars($src_label); ?></span>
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
