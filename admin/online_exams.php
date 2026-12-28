<?php
// admin/online_exams.php — Branch Panel Group-wise Online MCQ Exam Builder & Attempts Manager
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/exam_helper.php';

ensure_exam_tables($conn);

$tid = function_exists('current_tenant_id') ? current_tenant_id() : 1;
$base_app_url = defined('APP_URL') ? rtrim(APP_URL, '/') : '/abss';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$portal_base_url = preg_match('#^https?://#i', $base_app_url)
    ? ($base_app_url . '/online_exam')
    : ($scheme . '://' . $host . $base_app_url . '/online_exam');

$msg = '';
$err = '';
if (!empty($_SESSION['exam_flash_msg'])) {
    $msg = (string)$_SESSION['exam_flash_msg'];
    unset($_SESSION['exam_flash_msg']);
}
if (!empty($_SESSION['exam_flash_err'])) {
    $err = (string)$_SESSION['exam_flash_err'];
    unset($_SESSION['exam_flash_err']);
}
$csrf = generate_csrf_token();

// 1. Create / Update Exam
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_exam'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = 'Invalid security token. Please refresh and try again.';
    } else {
        $exam_id = (int)($_POST['exam_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $subject = trim($_POST['subject'] ?? 'General');
        $target_group = in_array($_POST['target_group'] ?? '', exam_valid_groups(), true) ? $_POST['target_group'] : 'Group A';
        $duration = max(1, (int)($_POST['duration_minutes'] ?? 30));
        $negative = max(0, (float)($_POST['negative_marks'] ?? 0));
        $passing = max(0, (float)($_POST['passing_marks'] ?? 0));
        $instructions = trim($_POST['instructions'] ?? '');
        $status = in_array($_POST['status'] ?? 'draft', ['draft', 'published', 'closed'], true) ? $_POST['status'] : 'draft';
        $show_result = isset($_POST['show_result_immediately']) ? 1 : 0;

        if ($title === '') {
            $err = 'Exam Title is required.';
        } else {
            if ($exam_id > 0) {
                $st = $conn->prepare("UPDATE online_exams SET title=?, subject=?, target_group=?, duration_minutes=?, negative_marks=?, passing_marks=?, instructions=?, status=?, show_result_immediately=? WHERE id=? AND tenant_id=?");
                $st->bind_param('sssiddssiii', $title, $subject, $target_group, $duration, $negative, $passing, $instructions, $status, $show_result, $exam_id, $tid);
                $st->execute();
                $st->close();

                // Adjust question count if changed during Edit Exam
                if (isset($_POST['num_from_bank'])) {
                    $desired_q = max(0, (int)$_POST['num_from_bank']);
                    $cur_q_cnt = 0;
                    $cq_st = $conn->prepare("SELECT COUNT(*) AS c FROM online_exam_questions WHERE exam_id = ?");
                    if ($cq_st) {
                        $cq_st->bind_param('i', $exam_id);
                        $cq_st->execute();
                        $cur_q_cnt = (int)($cq_st->get_result()->fetch_assoc()['c'] ?? 0);
                        $cq_st->close();
                    }
                    if ($desired_q > $cur_q_cnt) {
                        pull_shuffled_questions_from_bank($conn, $exam_id, $tid, $target_group, $subject, $desired_q - $cur_q_cnt, true);
                    } elseif ($desired_q < $cur_q_cnt) {
                        $to_trim = $cur_q_cnt - $desired_q;
                        $trim_st = $conn->prepare("DELETE FROM online_exam_questions WHERE exam_id = ? ORDER BY sort_order DESC, id DESC LIMIT ?");
                        if ($trim_st) {
                            $trim_st->bind_param('ii', $exam_id, $to_trim);
                            $trim_st->execute();
                            $trim_st->close();
                        }
                        recalc_online_exam_total_marks($conn, $exam_id);
                    }
                }

                $_SESSION['exam_flash_msg'] = 'Online MCQ Exam updated successfully!';
                header("Location: online_exams");
                exit();
            } else {
                $code = generate_unique_exam_code($conn);
                $uid = (int)($_SESSION['admin_id'] ?? 0);
                $num_from_bank = max(0, (int)($_POST['num_from_bank'] ?? 0));
                $st = $conn->prepare("INSERT INTO online_exams (tenant_id, exam_code, title, subject, target_group, duration_minutes, negative_marks, passing_marks, instructions, status, show_result_immediately, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $st->bind_param('issssiddssii', $tid, $code, $title, $subject, $target_group, $duration, $negative, $passing, $instructions, $status, $show_result, $uid);
                $st->execute();
                $new_id = (int)$conn->insert_id;
                $st->close();
                $pulled = 0;
                if ($num_from_bank > 0) {
                    $pulled = pull_shuffled_questions_from_bank($conn, $new_id, $tid, $target_group, $subject, $num_from_bank, true);
                }
                header("Location: online_exams?manage=$new_id&created=1&pulled=$pulled");
                exit();
            }
        }
    }
}

// 1b. Pull more shuffled questions from Question Bank inside Manage view
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pull_more_from_bank'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = 'Invalid security token.';
    } else {
        $exam_id = (int)($_POST['exam_id'] ?? 0);
        $pull_count = max(1, (int)($_POST['pull_count'] ?? 5));
        $eq = $conn->prepare("SELECT id, target_group, subject FROM online_exams WHERE id = ? AND tenant_id = ? LIMIT 1");
        $eq->bind_param('ii', $exam_id, $tid);
        $eq->execute();
        $erow = $eq->get_result()->fetch_assoc();
        $eq->close();
        if ($erow) {
            $pull_sub = trim($_POST['pull_subject'] ?? $erow['subject']);
            $added = pull_shuffled_questions_from_bank($conn, $exam_id, $tid, $erow['target_group'], $pull_sub, $pull_count, true);
            $_SESSION['exam_flash_msg'] = $added > 0
                ? "Added {$added} shuffled question(s) from Question Bank!"
                : "No new matching questions available in Question Bank for {$erow['target_group']} • {$pull_sub}.";
        }
        header("Location: online_exams?manage=" . $exam_id);
        exit();
    }
}

if (isset($_GET['created'])) {
    $pulled_cnt = (int)($_GET['pulled'] ?? 0);
    $msg = $pulled_cnt > 0
        ? "Exam created with {$pulled_cnt} shuffled question(s) pulled from Question Bank! Review below or Publish."
        : 'Exam created! Add MCQ questions manually below or pull from Question Bank.';
}

// 2. Delete Exam
if (isset($_GET['delete_exam']) && isset($_GET['token']) && validate_csrf_token($_GET['token'])) {
    $del_id = (int)$_GET['delete_exam'];
    $st = $conn->prepare("DELETE FROM online_exams WHERE id = ? AND tenant_id = ?");
    $st->bind_param('ii', $del_id, $tid);
    $st->execute();
    $st->close();
    $msg = 'Exam and its questions deleted.';
}

// 3. Quick Status Change
if (isset($_GET['set_status'], $_GET['exam_id'], $_GET['token']) && validate_csrf_token($_GET['token'])) {
    $eid = (int)$_GET['exam_id'];
    $new_st = in_array($_GET['set_status'], ['draft', 'published', 'closed'], true) ? $_GET['set_status'] : 'draft';
    $st = $conn->prepare("UPDATE online_exams SET status = ? WHERE id = ? AND tenant_id = ?");
    $st->bind_param('sii', $new_st, $eid, $tid);
    $st->execute();
    $st->close();
    $msg = 'Exam status updated to ' . ucfirst($new_st) . '.';
}

// 4. Add / Update MCQ Question
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_question'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = 'Invalid security token.';
    } else {
        $exam_id = (int)($_POST['exam_id'] ?? 0);
        $q_id = (int)($_POST['question_id'] ?? 0);
        $chk = $conn->prepare("SELECT id FROM online_exams WHERE id = ? AND tenant_id = ? LIMIT 1");
        $chk->bind_param('ii', $exam_id, $tid);
        $chk->execute();
        $owns = $chk->get_result()->num_rows > 0;
        $chk->close();

        if (!$owns) {
            $err = 'Exam not found.';
        } else {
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
                if ($q_id > 0) {
                    $st = $conn->prepare("UPDATE online_exam_questions SET question_text=?, option_a=?, option_b=?, option_c=?, option_d=?, correct_option=?, marks=? WHERE id=? AND exam_id=?");
                    $st->bind_param('ssssssdii', $qtext, $oa, $ob, $oc, $od, $correct, $marks, $q_id, $exam_id);
                    $st->execute();
                    $st->close();
                    $msg = 'MCQ question updated!';
                } else {
                    $ord_r = $conn->query("SELECT COALESCE(MAX(sort_order), 0) + 1 AS next_ord FROM online_exam_questions WHERE exam_id = $exam_id")->fetch_assoc();
                    $next_ord = (int)($ord_r['next_ord'] ?? 1);
                    $st = $conn->prepare("INSERT INTO online_exam_questions (exam_id, question_text, option_a, option_b, option_c, option_d, correct_option, marks, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $st->bind_param('issssssdi', $exam_id, $qtext, $oa, $ob, $oc, $od, $correct, $marks, $next_ord);
                    $st->execute();
                    $st->close();
                    $msg = 'MCQ question added!';
                }
                recalc_online_exam_total_marks($conn, $exam_id);
            }
        }
    }
}

// 5. Delete Question
if (isset($_GET['delete_q'], $_GET['manage'], $_GET['token']) && validate_csrf_token($_GET['token'])) {
    $exam_id = (int)$_GET['manage'];
    $qid = (int)$_GET['delete_q'];
    $chk = $conn->prepare("SELECT id FROM online_exams WHERE id = ? AND tenant_id = ? LIMIT 1");
    $chk->bind_param('ii', $exam_id, $tid);
    $chk->execute();
    if ($chk->get_result()->num_rows > 0) {
        $ds = $conn->prepare("DELETE FROM online_exam_questions WHERE id = ? AND exam_id = ?");
        $ds->bind_param('ii', $qid, $exam_id);
        $ds->execute();
        $ds->close();
        recalc_online_exam_total_marks($conn, $exam_id);
        $msg = 'Question removed.';
    }
    $chk->close();
}

// 6. Reset Student Attempt
if (isset($_GET['reset_attempt'], $_GET['manage'], $_GET['token']) && validate_csrf_token($_GET['token'])) {
    $exam_id = (int)$_GET['manage'];
    $att_id = (int)$_GET['reset_attempt'];
    $ds = $conn->prepare("DELETE FROM online_exam_attempts WHERE id = ? AND exam_id = ? AND tenant_id = ?");
    $ds->bind_param('iii', $att_id, $exam_id, $tid);
    $ds->execute();
    $ds->close();
    $msg = 'Student attempt reset. The student can now re-attempt this test.';
}

// Determine view mode
$manage_id = (int)($_GET['manage'] ?? 0);
$view_attempts_id = (int)($_GET['attempts'] ?? 0);
$edit_exam_id = (int)($_GET['edit_exam'] ?? 0);

$managed_exam = null;
$managed_questions = [];
$edit_question = null;
if ($manage_id > 0) {
    $st = $conn->prepare("SELECT * FROM online_exams WHERE id = ? AND tenant_id = ? LIMIT 1");
    $st->bind_param('ii', $manage_id, $tid);
    $st->execute();
    $managed_exam = $st->get_result()->fetch_assoc();
    $st->close();
    if ($managed_exam) {
        $managed_questions = [];
        $mq_stmt = $conn->prepare("SELECT * FROM online_exam_questions WHERE exam_id = ? ORDER BY sort_order ASC, id ASC");
        if ($mq_stmt) {
            $mq_stmt->bind_param('i', $manage_id);
            $mq_stmt->execute();
            $mq_res = $mq_stmt->get_result();
            if ($mq_res) {
                while ($mq_row = $mq_res->fetch_assoc()) {
                    $managed_questions[] = $mq_row;
                }
            }
            $mq_stmt->close();
        }
        if (isset($_GET['edit_q'])) {
            $eq_id = (int)$_GET['edit_q'];
            foreach ($managed_questions as $mq) {
                if ((int)$mq['id'] === $eq_id) {
                    $edit_question = $mq;
                    break;
                }
            }
        }
    }
}

$attempts_exam = null;
$attempts_list = [];
if ($view_attempts_id > 0) {
    $st = $conn->prepare("SELECT * FROM online_exams WHERE id = ? AND tenant_id = ? LIMIT 1");
    $st->bind_param('ii', $view_attempts_id, $tid);
    $st->execute();
    $attempts_exam = $st->get_result()->fetch_assoc();
    $st->close();
    if ($attempts_exam) {
        $aq = $conn->prepare("SELECT * FROM online_exam_attempts WHERE exam_id = ? AND tenant_id = ? ORDER BY score DESC, submitted_at ASC");
        $aq->bind_param('ii', $view_attempts_id, $tid);
        $aq->execute();
        $attempts_list = $aq->get_result()->fetch_all(MYSQLI_ASSOC);
        $aq->close();
    }
}

$edit_exam = null;
if ($edit_exam_id > 0) {
    $st = $conn->prepare("SELECT * FROM online_exams WHERE id = ? AND tenant_id = ? LIMIT 1");
    $st->bind_param('ii', $edit_exam_id, $tid);
    $st->execute();
    $edit_exam = $st->get_result()->fetch_assoc();
    $st->close();
}

// Fetch bank subjects & raw counts map for live shuffled-pull helper
$bank_rows = [];
$br = $conn->query("SELECT target_group, subject, COUNT(*) AS cnt FROM question_bank GROUP BY target_group, subject");
if ($br) {
    while ($r = $br->fetch_assoc()) {
        $bank_rows[] = [
            'group' => $r['target_group'],
            'subject' => $r['subject'],
            'cnt' => (int)$r['cnt'],
        ];
    }
}
$bank_subject_names = array_values(array_unique(array_merge(
    exam_default_subjects(),
    array_map(fn($x) => $x['subject'], $bank_rows)
)));

// Fetch all exams for this branch
$exams_stmt = $conn->prepare("
    SELECT e.*,
        (SELECT COUNT(*) FROM online_exam_questions q WHERE q.exam_id = e.id) AS q_count,
        (SELECT COUNT(*) FROM online_exam_attempts a WHERE a.exam_id = e.id AND a.status = 'submitted') AS attempt_count
    FROM online_exams e
    WHERE e.tenant_id = ?
    ORDER BY e.id DESC
");
$exams_stmt->bind_param('i', $tid);
$exams_stmt->execute();
$exams = $exams_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$exams_stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Online MCQ Exams | ABSS Branch Panel</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <style>
        .ex-hero {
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
        .ex-hero h1 { color: #ffffff !important; margin: 0; font-size: 1.5rem; font-weight: 800; }
        .ex-hero p { color: rgba(255, 255, 255, 0.9) !important; margin: 5px 0 0; font-size: 0.86rem; }
        .ex-hero strong { color: #fde68a !important; }
        .ex-layout { display: grid; grid-template-columns: 380px 1fr; gap: 20px; align-items: start; }
        @media (max-width: 1100px) { .ex-layout { grid-template-columns: 1fr; } }
        .ex-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 20px; box-shadow: 0 6px 20px rgba(15,23,42,0.04); margin-bottom: 18px; }
        .ex-label { display: block; font-size: 0.78rem; font-weight: 700; color: #334155; margin-bottom: 4px; }
        .ex-input { width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 0.85rem; margin-bottom: 11px; box-sizing: border-box; font-family: inherit; }
        .ex-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 14px; border-radius: 10px; border: 1px solid transparent; font-size: 0.81rem; font-weight: 700; cursor: pointer; text-decoration: none; }
        .ex-btn-primary { background: linear-gradient(135deg, #4f46e5, #7c3aed); color: #fff; }
        .ex-btn-light { background: #f1f5f9; color: #334155; border-color: #e2e8f0; }
        .ex-btn-green { background: #059669; color: #fff; }
        .ex-btn-red { background: #fef2f2; color: #dc2626; border-color: #fecaca; }
        .ex-btn-sm { padding: 5px 10px; font-size: 0.75rem; border-radius: 8px; }
        .ex-badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 999px; font-size: 0.71rem; font-weight: 700; }
        .ex-table { width: 100%; border-collapse: collapse; font-size: 0.83rem; }
        .ex-table th { text-align: left; padding: 10px; background: #f8fafc; color: #475569; font-weight: 700; border-bottom: 1px solid #e2e8f0; }
        .ex-table td { padding: 11px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        .ex-alert { padding: 12px 16px; border-radius: 12px; margin-bottom: 16px; font-size: 0.86rem; font-weight: 600; }
        .ex-ok { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .ex-err { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        .q-item { border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px; margin-bottom: 10px; background: #f8fafc; }
        .q-opt { font-size: 0.81rem; padding: 5px 9px; border-radius: 8px; background: #fff; border: 1px solid #e2e8f0; }
        .q-opt.correct { background: #dcfce7; border-color: #86efac; color: #166534; font-weight: 700; }
    </style>
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="main-content">
    <div class="ex-hero">
        <div>
            <div style="font-size:0.74rem; font-weight:700; text-transform:uppercase; letter-spacing:0.08em; opacity:0.8; margin-bottom:4px;">
                <i class="fas fa-laptop-code"></i> Exam &amp; Results &bull; Group-wise MCQ Tests
            </div>
            <h1 style="margin:0; font-size:1.5rem; font-weight:800;">Online MCQ Exam Builder</h1>
            <p style="margin:5px 0 0; font-size:0.86rem; opacity:0.88;">Create group-wise MCQ tests. Students open the shared link, enter their <strong>Reg No</strong>, and submit online — scores auto-save to Results!</p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <?php if ($managed_exam || $attempts_exam): ?>
                <a href="online_exams" class="ex-btn ex-btn-light"><i class="fas fa-arrow-left"></i> All Exams</a>
            <?php endif; ?>
            <a href="<?php echo htmlspecialchars($portal_base_url); ?>" target="_blank" class="ex-btn" style="background:rgba(255,255,255,0.16); color:#fff; border:1px solid rgba(255,255,255,0.28);">
                <i class="fas fa-external-link-alt"></i> Open Student Test Portal
            </a>
        </div>
    </div>

    <?php if ($msg !== ''): ?><div class="ex-alert ex-ok"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
    <?php if ($err !== ''): ?><div class="ex-alert ex-err"><i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($err); ?></div><?php endif; ?>

    <?php if ($attempts_exam): ?>
        <div class="ex-card">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <div>
                    <h3 style="margin:0; font-size:1.15rem; font-weight:800; color:#0f172a;">Student Attempts: <?php echo htmlspecialchars($attempts_exam['title']); ?></h3>
                    <div style="font-size:0.8rem; color:#64748b;">Code: <code><?php echo htmlspecialchars($attempts_exam['exam_code']); ?></code> &bull; Group: <?php echo htmlspecialchars($attempts_exam['target_group']); ?> &bull; Total Marks: <?php echo (float)$attempts_exam['total_marks']; ?></div>
                </div>
                <a href="online_exams?manage=<?php echo (int)$attempts_exam['id']; ?>" class="ex-btn ex-btn-primary ex-btn-sm"><i class="fas fa-list-check"></i> Manage Questions</a>
            </div>
            <div style="overflow-x:auto;">
                <table class="ex-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Reg No</th>
                            <th>Student</th>
                            <th>Group</th>
                            <th>Score</th>
                            <th>C / W / S</th>
                            <th>Submitted</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($attempts_list)): ?>
                            <tr><td colspan="8" style="text-align:center; padding:30px; color:#94a3b8;">No student attempts yet. Share the test link with students.</td></tr>
                        <?php else: foreach ($attempts_list as $idx => $a): ?>
                            <tr>
                                <td><strong><?php echo $idx + 1; ?></strong></td>
                                <td><code><?php echo htmlspecialchars($a['reg_no']); ?></code></td>
                                <td><strong><?php echo htmlspecialchars($a['student_name']); ?></strong></td>
                                <td><span class="ex-badge" style="background:#eef2ff;color:#4338ca;"><?php echo htmlspecialchars($a['student_group'] ?: '-'); ?></span></td>
                                <td><strong style="color:#059669;"><?php echo rtrim(rtrim(number_format((float)$a['score'], 2), '0'), '.'); ?></strong> / <?php echo rtrim(rtrim(number_format((float)$a['total_marks'], 2), '0'), '.'); ?></td>
                                <td><span style="color:#16a34a;font-weight:700;"><?php echo (int)$a['correct_count']; ?></span> / <span style="color:#dc2626;font-weight:700;"><?php echo (int)$a['wrong_count']; ?></span> / <span style="color:#64748b;"><?php echo (int)$a['unanswered_count']; ?></span></td>
                                <td style="font-size:0.78rem; color:#64748b;"><?php echo !empty($a['submitted_at']) ? date('d M Y, h:i A', strtotime($a['submitted_at'])) : 'In Progress'; ?></td>
                                <td>
                                    <a href="online_exams?attempts=<?php echo (int)$attempts_exam['id']; ?>&manage=<?php echo (int)$attempts_exam['id']; ?>&reset_attempt=<?php echo (int)$a['id']; ?>&token=<?php echo urlencode($csrf); ?>"
                                       onclick="return confirm('Reset this student attempt so they can re-take the exam?');"
                                       class="ex-btn ex-btn-red ex-btn-sm"><i class="fas fa-rotate-left"></i> Reset</a>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($managed_exam):
        $share_url = $portal_base_url . '?code=' . urlencode($managed_exam['exam_code']);
    ?>
        <div class="ex-card" style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:12px; background:#f8fafc;">
            <div>
                <h3 style="margin:0; font-size:1.15rem; font-weight:800; color:#0f172a;"><?php echo htmlspecialchars($managed_exam['title']); ?></h3>
                <div style="font-size:0.81rem; color:#475569; margin-top:4px;">
                    Exam Code: <strong style="color:#4f46e5;"><?php echo htmlspecialchars($managed_exam['exam_code']); ?></strong> &bull;
                    Group: <strong><?php echo htmlspecialchars($managed_exam['target_group']); ?></strong> &bull;
                    Duration: <strong><?php echo (int)$managed_exam['duration_minutes']; ?> min</strong> &bull;
                    Total Marks: <strong><?php echo rtrim(rtrim(number_format((float)$managed_exam['total_marks'], 2), '0'), '.'); ?></strong> &bull;
                    Status: <span class="ex-badge" style="background:<?php echo $managed_exam['status']==='published'?'#dcfce7;color:#166534':($managed_exam['status']==='closed'?'#fee2e2;color:#991b1b':'#fef3c7;color:#92400e'); ?>;"><?php echo strtoupper($managed_exam['status']); ?></span>
                </div>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <button type="button" class="ex-btn ex-btn-light ex-btn-sm" onclick="copyShareLink('<?php echo htmlspecialchars($share_url, ENT_QUOTES); ?>', this)">
                    <i class="fas fa-copy"></i> Copy Student Link
                </button>
                <?php if ($managed_exam['status'] !== 'published'): ?>
                    <a href="online_exams?manage=<?php echo (int)$managed_exam['id']; ?>&exam_id=<?php echo (int)$managed_exam['id']; ?>&set_status=published&token=<?php echo urlencode($csrf); ?>" class="ex-btn ex-btn-green ex-btn-sm"><i class="fas fa-rocket"></i> Publish Exam</a>
                <?php else: ?>
                    <a href="online_exams?manage=<?php echo (int)$managed_exam['id']; ?>&exam_id=<?php echo (int)$managed_exam['id']; ?>&set_status=closed&token=<?php echo urlencode($csrf); ?>" class="ex-btn ex-btn-red ex-btn-sm"><i class="fas fa-lock"></i> Close Exam</a>
                <?php endif; ?>
                <a href="online_exams?attempts=<?php echo (int)$managed_exam['id']; ?>" class="ex-btn ex-btn-primary ex-btn-sm"><i class="fas fa-users"></i> View Attempts</a>
            </div>
        </div>

        <div class="ex-card" style="background:#eef2ff; border-color:#c7d2fe; padding:14px 18px;">
            <form method="POST" style="display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin:0;">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                <input type="hidden" name="pull_more_from_bank" value="1">
                <input type="hidden" name="exam_id" value="<?php echo (int)$managed_exam['id']; ?>">
                <strong style="font-size:0.86rem; color:#312e81;"><i class="fas fa-shuffle"></i> Pull Shuffled from Question Bank:</strong>
                <select name="pull_subject" class="ex-input" style="width:auto; margin:0; padding:6px 10px;">
                    <option value="All Subjects">All Subjects</option>
                    <?php foreach ($bank_subject_names as $bsn): ?>
                        <option value="<?php echo htmlspecialchars($bsn); ?>" <?php echo strcasecmp($managed_exam['subject'], $bsn) === 0 ? 'selected' : ''; ?>><?php echo htmlspecialchars($bsn); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="pull_count" min="1" max="100" value="5" class="ex-input" style="width:82px; margin:0; padding:6px 10px;" title="Number of questions to pull">
                <button type="submit" class="ex-btn ex-btn-primary ex-btn-sm"><i class="fas fa-plus"></i> Add Shuffled MCQs</button>
                <a href="question_bank" class="ex-btn ex-btn-light ex-btn-sm" style="margin-left:auto;"><i class="fas fa-database"></i> Open Question Bank</a>
            </form>
        </div>

        <div class="ex-card">
            <h4 style="margin:0 0 12px; font-weight:800; color:#0f172a;">Questions List from Question Bank (<?php echo count($managed_questions); ?>)</h4>
            <?php if (empty($managed_questions)): ?>
                <div style="text-align:center; padding:36px; color:#94a3b8; border:1.5px dashed #cbd5e1; border-radius:12px;">
                    No questions pulled yet. Use <strong>Pull Shuffled from Question Bank</strong> above or add more questions in <a href="question_bank" style="color:#4f46e5; font-weight:700;">Question Bank</a>.
                </div>
            <?php else: foreach ($managed_questions as $idx => $q): ?>
                <div class="q-item">
                    <div style="display:flex; justify-content:space-between; gap:10px; margin-bottom:8px;">
                        <div style="font-weight:700; color:#0f172a; font-size:0.9rem;">Q<?php echo $idx + 1; ?>. <?php echo nl2br(htmlspecialchars($q['question_text'])); ?></div>
                        <span class="ex-badge" style="background:#eef2ff; color:#4338ca; height:fit-content;"><?php echo rtrim(rtrim(number_format((float)$q['marks'], 2), '0'), '.'); ?>m</span>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px; margin-bottom:8px;">
                        <?php foreach (['A' => 'option_a', 'B' => 'option_b', 'C' => 'option_c', 'D' => 'option_d'] as $label => $col): ?>
                            <div class="q-opt <?php echo $q['correct_option'] === $label ? 'correct' : ''; ?>">
                                <strong><?php echo $label; ?>.</strong> <?php echo htmlspecialchars($q[$col]); ?>
                                <?php if ($q['correct_option'] === $label): ?> <i class="fas fa-check"></i><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div style="display:flex; gap:6px; justify-content:flex-end;">
                        <a href="online_exams?manage=<?php echo (int)$managed_exam['id']; ?>&delete_q=<?php echo (int)$q['id']; ?>&token=<?php echo urlencode($csrf); ?>" onclick="return confirm('Remove this question from this exam?');" class="ex-btn ex-btn-red ex-btn-sm"><i class="fas fa-trash"></i> Remove</a>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>

    <?php else: ?>
        <div class="ex-layout">
            <div class="ex-card">
                <h3 style="margin:0 0 14px; font-size:1.05rem; font-weight:800; color:#0f172a;">
                    <?php echo $edit_exam ? 'Edit Online MCQ Exam' : 'Create New Online MCQ Exam'; ?>
                </h3>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                    <input type="hidden" name="save_exam" value="1">
                    <input type="hidden" name="exam_id" value="<?php echo (int)($edit_exam['id'] ?? 0); ?>">

                    <label class="ex-label">Exam Title *</label>
                    <input type="text" name="title" class="ex-input" required placeholder="e.g. Sunday Science MCQ Test" value="<?php echo htmlspecialchars($edit_exam['title'] ?? ''); ?>">

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                        <div>
                            <label class="ex-label">1. Target Group *</label>
                            <select name="target_group" id="examGroupSel" class="ex-input" onchange="updateBankAvailableHint()">
                                <?php foreach (exam_valid_groups() as $g): ?>
                                    <option value="<?php echo $g; ?>" <?php echo ($edit_exam['target_group'] ?? 'Group A') === $g ? 'selected' : ''; ?>><?php echo $g; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="ex-label">2. Subject *</label>
                            <select name="subject" id="examSubjectSel" class="ex-input" onchange="updateBankAvailableHint()">
                                <option value="All Subjects" <?php echo ($edit_exam['subject'] ?? '') === 'All Subjects' ? 'selected' : ''; ?>>All Subjects (Mixed)</option>
                                <?php foreach ($bank_subject_names as $bsn): ?>
                                    <option value="<?php echo htmlspecialchars($bsn); ?>" <?php echo ($edit_exam['subject'] ?? 'Mathematics') === $bsn ? 'selected' : ''; ?>><?php echo htmlspecialchars($bsn); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <?php
                        $form_q_val = 10;
                        if ($edit_exam) {
                            $eq_cnt = 0;
                            $eq_st = $conn->prepare("SELECT COUNT(*) AS c FROM online_exam_questions WHERE exam_id = ?");
                            if ($eq_st) {
                                $eq_id_val = (int)$edit_exam['id'];
                                $eq_st->bind_param('i', $eq_id_val);
                                $eq_st->execute();
                                $eq_cnt = (int)($eq_st->get_result()->fetch_assoc()['c'] ?? 0);
                                $eq_st->close();
                            }
                            $form_q_val = $eq_cnt;
                        }
                    ?>
                    <div style="background:#eef2ff; border:1px solid #c7d2fe; border-radius:12px; padding:11px 13px; margin-bottom:12px;">
                        <label class="ex-label" style="color:#312e81; margin-bottom:6px;"><i class="fas fa-shuffle"></i> 3. No. of Questions <?php echo $edit_exam ? '(Current: ' . (int)$form_q_val . ')' : 'from Bank (Auto-Shuffled)'; ?></label>
                        <input type="number" name="num_from_bank" id="numFromBankInput" min="0" max="200" value="<?php echo (int)$form_q_val; ?>" class="ex-input" style="margin-bottom:5px;" placeholder="0 = add manually later">
                        <div id="bankAvailHint" style="font-size:0.75rem; font-weight:700; color:#4338ca;">Checking Question Bank...</div>
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px;">
                        <div>
                            <label class="ex-label">Duration (min)</label>
                            <input type="number" name="duration_minutes" min="1" class="ex-input" value="<?php echo (int)($edit_exam['duration_minutes'] ?? 30); ?>">
                        </div>
                        <div>
                            <label class="ex-label">Negative / Wrong</label>
                            <input type="number" name="negative_marks" min="0" step="0.25" class="ex-input" value="<?php echo htmlspecialchars($edit_exam['negative_marks'] ?? '0'); ?>">
                        </div>
                        <div>
                            <label class="ex-label">Pass Marks</label>
                            <input type="number" name="passing_marks" min="0" step="0.5" class="ex-input" value="<?php echo htmlspecialchars($edit_exam['passing_marks'] ?? '0'); ?>">
                        </div>
                    </div>

                    <label class="ex-label">Instructions (Optional)</label>
                    <textarea name="instructions" rows="2" class="ex-input" placeholder="e.g. Read each question carefully before selecting an option."><?php echo htmlspecialchars($edit_exam['instructions'] ?? ''); ?></textarea>

                    <label class="ex-label">Status</label>
                    <select name="status" class="ex-input">
                        <option value="draft" <?php echo ($edit_exam['status'] ?? 'draft') === 'draft' ? 'selected' : ''; ?>>Draft (Hidden)</option>
                        <option value="published" <?php echo ($edit_exam['status'] ?? '') === 'published' ? 'selected' : ''; ?>>Published (Students Can Take Test)</option>
                        <option value="closed" <?php echo ($edit_exam['status'] ?? '') === 'closed' ? 'selected' : ''; ?>>Closed</option>
                    </select>

                    <label style="display:flex; align-items:center; gap:8px; font-size:0.82rem; font-weight:600; margin-bottom:14px; cursor:pointer;">
                        <input type="checkbox" name="show_result_immediately" value="1" <?php echo (int)($edit_exam['show_result_immediately'] ?? 1) === 1 ? 'checked' : ''; ?>>
                        Show instant scorecard after submission
                    </label>

                    <div style="display:flex; gap:8px;">
                        <button type="submit" class="ex-btn ex-btn-primary" style="flex:1;"><i class="fas fa-save"></i> <?php echo $edit_exam ? 'Update Exam' : 'Create Exam & Add MCQs'; ?></button>
                        <?php if ($edit_exam): ?>
                            <a href="online_exams" class="ex-btn ex-btn-light">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="ex-card">
                <h3 style="margin:0 0 14px; font-size:1.05rem; font-weight:800; color:#0f172a;">Created Online Exams (<?php echo count($exams); ?>)</h3>
                <div style="overflow-x:auto;">
                    <table class="ex-table">
                        <thead>
                            <tr>
                                <th>Exam &amp; Code</th>
                                <th>Group</th>
                                <th>Questions / Marks</th>
                                <th>Attempts</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($exams)): ?>
                                <tr><td colspan="6" style="text-align:center; padding:32px; color:#94a3b8;">No online MCQ exams created yet.</td></tr>
                            <?php else: foreach ($exams as $ex):
                                $link = $portal_base_url . '?code=' . urlencode($ex['exam_code']);
                            ?>
                                <tr>
                                    <td>
                                        <div style="font-weight:700; color:#0f172a;"><?php echo htmlspecialchars($ex['title']); ?></div>
                                        <div style="font-size:0.75rem; color:#64748b;">
                                            Code: <strong><?php echo htmlspecialchars($ex['exam_code']); ?></strong> &bull; <?php echo (int)$ex['duration_minutes']; ?> min
                                        </div>
                                    </td>
                                    <td><span class="ex-badge" style="background:#eef2ff;color:#4338ca;"><?php echo htmlspecialchars($ex['target_group']); ?></span></td>
                                    <td><?php echo (int)$ex['q_count']; ?> Qs / <strong><?php echo rtrim(rtrim(number_format((float)$ex['total_marks'], 2), '0'), '.'); ?></strong> m</td>
                                    <td><a href="online_exams?attempts=<?php echo (int)$ex['id']; ?>" style="font-weight:700; color:#4f46e5; text-decoration:none;"><?php echo (int)$ex['attempt_count']; ?> view</a></td>
                                    <td>
                                        <span class="ex-badge" style="background:<?php echo $ex['status']==='published'?'#dcfce7;color:#166534':($ex['status']==='closed'?'#fee2e2;color:#991b1b':'#fef3c7;color:#92400e'); ?>;">
                                            <?php echo ucfirst($ex['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div style="display:flex; gap:5px; flex-wrap:wrap;">
                                            <a href="online_exams?manage=<?php echo (int)$ex['id']; ?>" class="ex-btn ex-btn-primary ex-btn-sm" title="Manage MCQs"><i class="fas fa-list-check"></i> MCQs</a>
                                            <button type="button" class="ex-btn ex-btn-light ex-btn-sm" onclick="copyShareLink('<?php echo htmlspecialchars($link, ENT_QUOTES); ?>', this)" title="Copy Student Link"><i class="fas fa-link"></i></button>
                                            <a href="online_exams?edit_exam=<?php echo (int)$ex['id']; ?>" class="ex-btn ex-btn-light ex-btn-sm" title="Edit"><i class="fas fa-edit"></i></a>
                                            <a href="online_exams?delete_exam=<?php echo (int)$ex['id']; ?>&token=<?php echo urlencode($csrf); ?>" onclick="return confirm('Delete this exam and all its questions?');" class="ex-btn ex-btn-red ex-btn-sm" title="Delete"><i class="fas fa-trash"></i></a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
<script>
const BANK_COUNTS = <?php echo json_encode($bank_rows); ?>;
function updateBankAvailableHint() {
    const gEl = document.getElementById('examGroupSel');
    const sEl = document.getElementById('examSubjectSel');
    const hint = document.getElementById('bankAvailHint');
    if (!gEl || !sEl || !hint) return;
    const grp = gEl.value;
    const sub = sEl.value.toLowerCase();
    let total = 0;
    BANK_COUNTS.forEach(r => {
        const gOk = (grp === 'All Groups') || (r.group === grp) || (r.group === 'All Groups');
        const sOk = (sub === 'all subjects') || (r.subject.toLowerCase() === sub);
        if (gOk && sOk) total += Number(r.cnt || 0);
    });
    hint.textContent = total > 0
        ? `${total} shuffled question(s) available (Branch + Global Bank).`
        : '0 questions found in Question Bank for this Group & Subject (you can add them later).';
}
updateBankAvailableHint();

function copyShareLink(url, btn) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(function() {
            const orig = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check"></i> Copied';
            setTimeout(() => btn.innerHTML = orig, 1600);
        });
    } else {
        prompt('Copy student test link:', url);
    }
}
</script>
</body>
</html>
