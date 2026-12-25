<?php
// online_exam.php — Kid-Friendly Student Online MCQ Exam Portal (Roll No / Reg No Only)
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/exam_helper.php';

$conn = getDB();
ensure_exam_tables($conn);

$base_app_url = defined('APP_URL') ? rtrim(APP_URL, '/') : '/abss';
$prefill_code = strtoupper(trim($_GET['code'] ?? ''));
$err = '';
$result_card = null;
$active_exam = null;
$active_attempt = null;
$active_questions = [];
$available_exams_picker = null;

// Handle Exit / Switch Student
if (isset($_GET['exit'])) {
    unset($_SESSION['student_exam_session'], $_SESSION['student_picker_ctx']);
    $redir = $prefill_code !== '' ? "online_exam?code=" . urlencode($prefill_code) : "online_exam";
    header("Location: $redir");
    exit();
}

function find_student_by_roll_input(mysqli $conn, string $rollInput, ?int $filterTenantId = null): array
{
    $clean = trim($rollInput);
    if ($clean === '') {
        return ['student' => null, 'error' => 'Please enter your Roll No / Registration Number.'];
    }

    // 1. Exact match on reg_no
    if ($filterTenantId !== null) {
        $sq = $conn->prepare("SELECT id, tenant_id, reg_no, name, academic_group, status FROM students WHERE reg_no = ? AND COALESCE(tenant_id, 1) = ? LIMIT 1");
        $sq->bind_param('si', $clean, $filterTenantId);
    } else {
        $sq = $conn->prepare("SELECT id, tenant_id, reg_no, name, academic_group, status FROM students WHERE reg_no = ? LIMIT 2");
        $sq->bind_param('s', $clean);
    }
    $sq->execute();
    $rows = $sq->get_result()->fetch_all(MYSQLI_ASSOC);
    $sq->close();

    if (count($rows) === 1) {
        return ['student' => $rows[0], 'error' => ''];
    }

    // 2. Kid-friendly short number fallback (e.g. "5" or "0005" matches ending of reg_no like ABSS-2026-0005)
    if (preg_match('/^\d{1,6}$/', $clean)) {
        $padded = str_pad($clean, 4, '0', STR_PAD_LEFT);
        $like1 = '%' . $padded;
        $like2 = '%-' . $clean;
        if ($filterTenantId !== null) {
            $sq2 = $conn->prepare("SELECT id, tenant_id, reg_no, name, academic_group, status FROM students WHERE COALESCE(tenant_id, 1) = ? AND (reg_no LIKE ? OR reg_no LIKE ?) LIMIT 2");
            $sq2->bind_param('iss', $filterTenantId, $like1, $like2);
        } else {
            $sq2 = $conn->prepare("SELECT id, tenant_id, reg_no, name, academic_group, status FROM students WHERE (reg_no LIKE ? OR reg_no LIKE ?) LIMIT 2");
            $sq2->bind_param('ss', $like1, $like2);
        }
        $sq2->execute();
        $rows2 = $sq2->get_result()->fetch_all(MYSQLI_ASSOC);
        $sq2->close();

        if (count($rows2) === 1) {
            return ['student' => $rows2[0], 'error' => ''];
        }
        if (count($rows2) > 1) {
            return ['student' => null, 'error' => 'Multiple students matched that short number. Please enter your full Reg No (e.g. ABSS-2026-0005).'];
        }
    }

    return ['student' => null, 'error' => 'Student not found for Roll / Reg No "' . $clean . '". Please check and try again.'];
}

function launch_student_exam(mysqli $conn, array $student, array $exam, ?array &$result_card, string &$err): void
{
    $student_grp = trim((string)($student['academic_group'] ?? 'Group A'));
    if ($exam['target_group'] !== 'All Groups' && strcasecmp($student_grp, $exam['target_group']) !== 0) {
        $err = "This test is for {$exam['target_group']}. Your group is {$student_grp}.";
        return;
    }

    $exam_tid = (int)($exam['tenant_id'] ?? 1);
    $eid = (int)$exam['id'];
    $sid = (int)$student['id'];

    $aq = $conn->prepare("SELECT * FROM online_exam_attempts WHERE exam_id = ? AND student_id = ? LIMIT 1");
    $aq->bind_param('ii', $eid, $sid);
    $aq->execute();
    $attempt = $aq->get_result()->fetch_assoc();
    $aq->close();

    if ($attempt && $attempt['status'] === 'submitted') {
        $result_card = ['exam' => $exam, 'attempt' => $attempt, 'already_submitted' => true];
        return;
    }

    if (!$attempt) {
        $now = date('Y-m-d H:i:s');
        $tm = (float)$exam['total_marks'];
        $ins = $conn->prepare("INSERT INTO online_exam_attempts (tenant_id, exam_id, student_id, reg_no, student_name, student_group, started_at, status, total_marks) VALUES (?, ?, ?, ?, ?, ?, ?, 'in_progress', ?)");
        $ins->bind_param('iiissssd', $exam_tid, $eid, $sid, $student['reg_no'], $student['name'], $student_grp, $now, $tm);
        $ins->execute();
        $att_id = (int)$conn->insert_id;
        $ins->close();
    } else {
        $att_id = (int)$attempt['id'];
    }

    unset($_SESSION['student_picker_ctx']);
    $_SESSION['student_exam_session'] = [
        'attempt_id' => $att_id,
        'exam_id' => $eid,
        'student_id' => $sid,
    ];
    header("Location: online_exam?code=" . urlencode($exam['exam_code']));
    exit();
}

// 1. Handle selecting an exam from picker (when student has multiple live tests)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pick_exam_id'])) {
    $ctx = $_SESSION['student_picker_ctx'] ?? null;
    $pick_id = (int)$_POST['pick_exam_id'];
    if ($ctx && !empty($ctx['student_id']) && $pick_id > 0) {
        $sq = $conn->prepare("SELECT id, tenant_id, reg_no, name, academic_group, status FROM students WHERE id = ? LIMIT 1");
        $sq->bind_param('i', $ctx['student_id']);
        $sq->execute();
        $st_row = $sq->get_result()->fetch_assoc();
        $sq->close();

        $eq = $conn->prepare("SELECT * FROM online_exams WHERE id = ? AND status = 'published' LIMIT 1");
        $eq->bind_param('i', $pick_id);
        $eq->execute();
        $ex_row = $eq->get_result()->fetch_assoc();
        $eq->close();

        if ($st_row && $ex_row && (int)$st_row['tenant_id'] === (int)$ex_row['tenant_id']) {
            launch_student_exam($conn, $st_row, $ex_row, $result_card, $err);
        } else {
            $err = 'Selected exam is no longer available.';
        }
    }
}

// 2. Handle Student Login via Roll No / Reg No ONLY (optional hidden exam_code if shared via direct link)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_exam'])) {
    $roll_input = trim($_POST['reg_no'] ?? '');
    $hidden_code = strtoupper(trim($_POST['exam_code'] ?? ''));

    if ($hidden_code !== '') {
        // Direct exam link flow
        $eq = $conn->prepare("SELECT * FROM online_exams WHERE exam_code = ? LIMIT 1");
        $eq->bind_param('s', $hidden_code);
        $eq->execute();
        $exam = $eq->get_result()->fetch_assoc();
        $eq->close();

        if (!$exam) {
            $err = 'This exam link is invalid. Please ask your teacher for the correct link.';
        } elseif ($exam['status'] !== 'published') {
            $err = 'This test is currently ' . $exam['status'] . '.';
        } else {
            $lookup = find_student_by_roll_input($conn, $roll_input, (int)$exam['tenant_id']);
            if (!$lookup['student']) {
                $err = $lookup['error'];
            } else {
                launch_student_exam($conn, $lookup['student'], $exam, $result_card, $err);
            }
        }
    } else {
        // Pure Roll No flow — auto-detect published tests for student's branch & group
        $lookup = find_student_by_roll_input($conn, $roll_input, null);
        if (!$lookup['student']) {
            $err = $lookup['error'];
        } else {
            $student = $lookup['student'];
            if (!empty($student['status']) && $student['status'] !== 'active') {
                $err = 'Your student account is inactive. Please contact your branch.';
            } else {
                $stid = (int)($student['tenant_id'] ?? 1);
                $sgrp = trim((string)($student['academic_group'] ?? 'Group A'));
                $eq = $conn->prepare("
                    SELECT e.*,
                        (SELECT COUNT(*) FROM online_exam_questions q WHERE q.exam_id = e.id) AS q_count,
                        (SELECT a.status FROM online_exam_attempts a WHERE a.exam_id = e.id AND a.student_id = ? LIMIT 1) AS my_status
                    FROM online_exams e
                    WHERE e.tenant_id = ?
                      AND e.status = 'published'
                      AND (e.target_group = 'All Groups' OR LOWER(e.target_group) = LOWER(?))
                    ORDER BY e.id DESC
                ");
                $sid = (int)$student['id'];
                $eq->bind_param('iis', $sid, $stid, $sgrp);
                $eq->execute();
                $live_exams = $eq->get_result()->fetch_all(MYSQLI_ASSOC);
                $eq->close();

                if (empty($live_exams)) {
                    $err = "No live test is available right now for {$student['name']} ({$sgrp}).";
                } elseif (count($live_exams) === 1) {
                    launch_student_exam($conn, $student, $live_exams[0], $result_card, $err);
                } else {
                    $_SESSION['student_picker_ctx'] = ['student_id' => $sid];
                    $available_exams_picker = [
                        'student' => $student,
                        'exams' => $live_exams,
                    ];
                }
            }
        }
    }
}

// 3. Load active attempt session if present
if (!empty($_SESSION['student_exam_session']['attempt_id'])) {
    $att_id = (int)$_SESSION['student_exam_session']['attempt_id'];
    $aq = $conn->prepare("SELECT * FROM online_exam_attempts WHERE id = ? LIMIT 1");
    $aq->bind_param('i', $att_id);
    $aq->execute();
    $att_row = $aq->get_result()->fetch_assoc();
    $aq->close();

    if ($att_row) {
        $eid = (int)$att_row['exam_id'];
        $eq = $conn->prepare("SELECT * FROM online_exams WHERE id = ? LIMIT 1");
        $eq->bind_param('i', $eid);
        $eq->execute();
        $ex_row = $eq->get_result()->fetch_assoc();
        $eq->close();

        if ($ex_row) {
            if ($att_row['status'] === 'submitted') {
                $result_card = ['exam' => $ex_row, 'attempt' => $att_row, 'already_submitted' => false];
                unset($_SESSION['student_exam_session']);
            } else {
                if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_exam'])) {
                    $questions = $conn->query("SELECT * FROM online_exam_questions WHERE exam_id = $eid ORDER BY sort_order ASC, id ASC")->fetch_all(MYSQLI_ASSOC);
                    $submitted_answers = is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [];
                    $clean_answers = [];
                    $score = 0.0;
                    $total_marks = 0.0;
                    $correct_cnt = 0;
                    $wrong_cnt = 0;
                    $unanswered_cnt = 0;
                    $neg = max(0, (float)$ex_row['negative_marks']);

                    foreach ($questions as $q) {
                        $qid = (int)$q['id'];
                        $q_marks = (float)$q['marks'];
                        $total_marks += $q_marks;
                        $ans = strtoupper(trim((string)($submitted_answers[$qid] ?? '')));
                        if (!in_array($ans, ['A', 'B', 'C', 'D'], true)) {
                            $unanswered_cnt++;
                            continue;
                        }
                        $clean_answers[$qid] = $ans;
                        if ($ans === strtoupper($q['correct_option'])) {
                            $correct_cnt++;
                            $score += $q_marks;
                        } else {
                            $wrong_cnt++;
                            $score -= $neg;
                        }
                    }

                    $score = max(0, round($score, 2));
                    $total_marks = round($total_marks, 2);
                    $now = date('Y-m-d H:i:s');
                    $ans_json = json_encode($clean_answers);

                    $upd = $conn->prepare("UPDATE online_exam_attempts SET submitted_at=?, status='submitted', score=?, total_marks=?, correct_count=?, wrong_count=?, unanswered_count=?, answers_json=? WHERE id=?");
                    $upd->bind_param('sddiiisi', $now, $score, $total_marks, $correct_cnt, $wrong_cnt, $unanswered_cnt, $ans_json, $att_id);
                    $upd->execute();
                    $upd->close();

                    sync_attempt_to_results($conn, $att_id);

                    $att_row['submitted_at'] = $now;
                    $att_row['status'] = 'submitted';
                    $att_row['score'] = $score;
                    $att_row['total_marks'] = $total_marks;
                    $att_row['correct_count'] = $correct_cnt;
                    $att_row['wrong_count'] = $wrong_cnt;
                    $att_row['unanswered_count'] = $unanswered_cnt;

                    $result_card = ['exam' => $ex_row, 'attempt' => $att_row, 'already_submitted' => false];
                    unset($_SESSION['student_exam_session']);
                } else {
                    $active_exam = $ex_row;
                    $active_attempt = $att_row;
                    $active_questions = $conn->query("SELECT id, question_text, option_a, option_b, option_c, option_d, marks FROM online_exam_questions WHERE exam_id = $eid ORDER BY sort_order ASC, id ASC")->fetch_all(MYSQLI_ASSOC);
                    $elapsed = max(0, time() - strtotime($att_row['started_at']));
                    $remaining_seconds = max(0, ((int)$ex_row['duration_minutes'] * 60) - $elapsed);
                }
            }
        }
    } else {
        unset($_SESSION['student_exam_session']);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Online MCQ Test | ABSS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Inter', sans-serif;
            background: linear-gradient(155deg, #f8fafc 0%, #eef2ff 50%, #f5f3ff 100%);
            color: #0f172a;
        }
        .portal-wrap { max-width: 820px; margin: 0 auto; padding: 28px 16px 60px; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 22px; padding: 30px; box-shadow: 0 14px 40px rgba(49, 46, 129, 0.08); }
        .brand-bar { text-align: center; margin-bottom: 22px; }
        .brand-pill { display: inline-flex; align-items: center; gap: 8px; background: #1e1b4b; color: #fff; padding: 9px 20px; border-radius: 999px; font-weight: 800; font-size: 0.88rem; }
        .inp { width: 100%; padding: 14px 16px; border: 2px solid #cbd5e1; border-radius: 14px; font-size: 1.15rem; font-weight: 700; text-align: center; letter-spacing: 0.03em; margin-bottom: 16px; font-family: inherit; }
        .inp:focus { outline: none; border-color: #4f46e5; box-shadow: 0 0 0 4px rgba(79,70,229,0.14); }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 13px 22px; border-radius: 14px; border: none; font-weight: 800; font-size: 1rem; cursor: pointer; text-decoration: none; }
        .btn-primary { background: linear-gradient(135deg, #4f46e5, #7c3aed); color: #fff; width: 100%; }
        .btn-green { background: #059669; color: #fff; }
        .alert-err { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; padding: 12px 15px; border-radius: 12px; margin-bottom: 16px; font-size: 0.88rem; font-weight: 600; text-align: center; }
        .exam-sticky-top {
            position: sticky; top: 12px; z-index: 20;
            background: #1e1b4b; color: #fff; border-radius: 16px;
            padding: 14px 20px; display: flex; flex-wrap: wrap; justify-content: space-between;
            align-items: center; gap: 10px; margin-bottom: 20px;
            box-shadow: 0 12px 28px rgba(30,27,75,0.28);
        }
        .timer-pill { background: #ef4444; color: #fff; padding: 6px 14px; border-radius: 999px; font-weight: 800; font-variant-numeric: tabular-nums; font-size: 0.95rem; }
        .q-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 20px; margin-bottom: 14px; }
        .opt-label { display: flex; align-items: center; gap: 10px; padding: 12px 14px; border: 2px solid #e2e8f0; border-radius: 12px; margin-top: 8px; cursor: pointer; font-size: 0.95rem; transition: all 0.14s ease; }
        .opt-label:hover { border-color: #818cf8; background: #eef2ff; }
        .opt-label input:checked + span { color: #312e81; font-weight: 700; }
        .opt-label:has(input:checked) { border-color: #4f46e5; background: #eef2ff; }
        .score-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin: 20px 0; }
        .score-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; padding: 14px; text-align: center; }
        .pick-card { border: 2px solid #e2e8f0; border-radius: 16px; padding: 16px 18px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; background: #f8fafc; }
    </style>
</head>
<body>
<div class="portal-wrap">
    <div class="brand-bar">
        <span class="brand-pill"><i class="fas fa-graduation-cap"></i> ABSS Online Test Portal</span>
    </div>

    <?php if ($result_card):
        $r_ex = $result_card['exam'];
        $r_at = $result_card['attempt'];
        $show_score = (int)($r_ex['show_result_immediately'] ?? 1) === 1;
        $pct = (float)$r_at['total_marks'] > 0 ? round(((float)$r_at['score'] / (float)$r_at['total_marks']) * 100, 1) : 0;
    ?>
        <div class="card" style="text-align:center;">
            <div style="width:68px; height:68px; border-radius:999px; background:#dcfce7; color:#16a34a; display:inline-flex; align-items:center; justify-content:center; font-size:2rem; margin-bottom:12px;">
                <i class="fas fa-check-circle"></i>
            </div>
            <h2 style="margin:0 0 6px; font-weight:800;">
                <?php echo $result_card['already_submitted'] ? 'Test Already Submitted' : 'Test Submitted Successfully!'; ?>
            </h2>
            <p style="margin:0 0 18px; color:#64748b; font-size:0.9rem;">
                <strong><?php echo htmlspecialchars($r_at['student_name']); ?></strong> (<code><?php echo htmlspecialchars($r_at['reg_no']); ?></code>) &bull; <?php echo htmlspecialchars($r_ex['title']); ?>
            </p>
            <?php if ($show_score): ?>
                <div style="font-size:2.4rem; font-weight:800; color:#4f46e5;">
                    <?php echo rtrim(rtrim(number_format((float)$r_at['score'], 2), '0'), '.'); ?>
                    <span style="font-size:1.2rem; color:#64748b;">/ <?php echo rtrim(rtrim(number_format((float)$r_at['total_marks'], 2), '0'), '.'); ?> (<?php echo $pct; ?>%)</span>
                </div>
                <div class="score-grid">
                    <div class="score-box"><div style="font-size:1.4rem;font-weight:800;color:#16a34a;"><?php echo (int)$r_at['correct_count']; ?></div><div style="font-size:0.75rem;color:#64748b;">Correct</div></div>
                    <div class="score-box"><div style="font-size:1.4rem;font-weight:800;color:#dc2626;"><?php echo (int)$r_at['wrong_count']; ?></div><div style="font-size:0.75rem;color:#64748b;">Wrong</div></div>
                    <div class="score-box"><div style="font-size:1.4rem;font-weight:800;color:#475569;"><?php echo (int)$r_at['unanswered_count']; ?></div><div style="font-size:0.75rem;color:#64748b;">Skipped</div></div>
                </div>
            <?php else: ?>
                <div style="background:#f1f5f9; padding:16px; border-radius:12px; color:#334155; margin:16px 0;">
                    Your answers have been saved! Results will be shared by your teacher.
                </div>
            <?php endif; ?>
            <a href="online_exam<?php echo $prefill_code !== '' ? '?code=' . urlencode($prefill_code) : ''; ?>" class="btn btn-primary" style="max-width:260px;">Back to Roll No Login</a>
        </div>

    <?php elseif ($available_exams_picker):
        $pk_st = $available_exams_picker['student'];
    ?>
        <div class="card">
            <h2 style="margin:0 0 6px; font-weight:800; text-align:center;">Hello, <?php echo htmlspecialchars($pk_st['name']); ?>!</h2>
            <p style="margin:0 0 20px; color:#64748b; font-size:0.9rem; text-align:center;">
                Roll / Reg No: <strong><?php echo htmlspecialchars($pk_st['reg_no']); ?></strong> &bull; <?php echo htmlspecialchars($pk_st['academic_group']); ?> — Choose your test below:
            </p>
            <?php foreach ($available_exams_picker['exams'] as $ex): ?>
                <div class="pick-card">
                    <div>
                        <div style="font-weight:800; font-size:1rem; color:#0f172a;"><?php echo htmlspecialchars($ex['title']); ?></div>
                        <div style="font-size:0.8rem; color:#64748b; margin-top:3px;">
                            <?php echo htmlspecialchars($ex['subject']); ?> &bull; <?php echo (int)$ex['q_count']; ?> Qs &bull; <?php echo (int)$ex['duration_minutes']; ?> min &bull; <?php echo rtrim(rtrim(number_format((float)$ex['total_marks'], 2), '0'), '.'); ?> marks
                        </div>
                    </div>
                    <form method="POST" style="margin:0;">
                        <input type="hidden" name="pick_exam_id" value="<?php echo (int)$ex['id']; ?>">
                        <button type="submit" class="btn <?php echo $ex['my_status']==='submitted' ? 'btn-primary' : 'btn-green'; ?>" style="padding:10px 18px; font-size:0.88rem; width:auto;">
                            <?php echo $ex['my_status']==='submitted' ? '<i class="fas fa-eye"></i> View Score' : '<i class="fas fa-play"></i> Start Test'; ?>
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
            <div style="text-align:center; margin-top:14px;">
                <a href="online_exam?exit=1" style="color:#64748b; font-size:0.85rem; text-decoration:none;"><i class="fas fa-arrow-left"></i> Change Roll No</a>
            </div>
        </div>

    <?php elseif ($active_exam && $active_attempt): ?>
        <div class="exam-sticky-top">
            <div>
                <div style="font-weight:800; font-size:1rem;"><?php echo htmlspecialchars($active_exam['title']); ?></div>
                <div style="font-size:0.78rem; opacity:0.88;">
                    <?php echo htmlspecialchars($active_attempt['student_name']); ?> &bull; Roll: <strong><?php echo htmlspecialchars($active_attempt['reg_no']); ?></strong> &bull; <?php echo htmlspecialchars($active_attempt['student_group']); ?>
                </div>
            </div>
            <div style="display:flex; align-items:center; gap:10px;">
                <span class="timer-pill" id="examTimer">--:--</span>
                <a href="online_exam?exit=1&code=<?php echo urlencode($active_exam['exam_code']); ?>" style="color:#cbd5e1; font-size:0.8rem; text-decoration:none;">Exit</a>
            </div>
        </div>

        <?php if (!empty($active_exam['instructions'])): ?>
            <div style="background:#eef2ff; border:1px solid #c7d2fe; color:#312e81; padding:12px 16px; border-radius:12px; margin-bottom:16px; font-size:0.86rem;">
                <strong>Instructions:</strong> <?php echo nl2br(htmlspecialchars($active_exam['instructions'])); ?>
            </div>
        <?php endif; ?>

        <?php if (empty($active_questions)): ?>
            <div class="card" style="text-align:center; color:#64748b;">No questions have been added to this test yet. Please tell your teacher.</div>
        <?php else: ?>
            <form method="POST" id="onlineExamForm" onsubmit="return confirm('Submit your test now?');">
                <input type="hidden" name="submit_exam" value="1">
                <?php foreach ($active_questions as $idx => $q): ?>
                    <div class="q-card">
                        <div style="display:flex; justify-content:space-between; gap:10px; margin-bottom:6px;">
                            <div style="font-weight:700; font-size:1rem;">Q<?php echo $idx + 1; ?>. <?php echo nl2br(htmlspecialchars($q['question_text'])); ?></div>
                            <span style="background:#f1f5f9; color:#334155; padding:3px 9px; border-radius:999px; font-size:0.74rem; font-weight:700; height:fit-content;"><?php echo rtrim(rtrim(number_format((float)$q['marks'], 2), '0'), '.'); ?>m</span>
                        </div>
                        <?php foreach (['A' => 'option_a', 'B' => 'option_b', 'C' => 'option_c', 'D' => 'option_d'] as $opt => $col): ?>
                            <label class="opt-label">
                                <input type="radio" name="answers[<?php echo (int)$q['id']; ?>]" value="<?php echo $opt; ?>">
                                <span><strong><?php echo $opt; ?>.</strong> <?php echo htmlspecialchars($q[$col]); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
                <button type="submit" class="btn btn-green" style="width:100%; padding:15px; font-size:1.05rem;">
                    <i class="fas fa-paper-plane"></i> Submit Test
                </button>
            </form>
            <script>
                (function() {
                    let rem = <?php echo (int)$remaining_seconds; ?>;
                    const el = document.getElementById('examTimer');
                    const form = document.getElementById('onlineExamForm');
                    function tick() {
                        const m = Math.floor(rem / 60);
                        const s = rem % 60;
                        el.textContent = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
                        if (rem <= 0) {
                            form.onsubmit = null;
                            form.submit();
                            return;
                        }
                        rem--;
                        setTimeout(tick, 1000);
                    }
                    tick();
                })();
            </script>
        <?php endif; ?>

    <?php else: ?>
        <div class="card" style="max-width:440px; margin:30px auto;">
            <div style="text-align:center; margin-bottom:20px;">
                <div style="width:60px; height:60px; border-radius:18px; background:#eef2ff; color:#4f46e5; display:inline-flex; align-items:center; justify-content:center; font-size:1.7rem; margin-bottom:10px;">
                    <i class="fas fa-id-badge"></i>
                </div>
                <h2 style="margin:0 0 6px; font-weight:800;">Enter Your Roll No</h2>
                <p style="margin:0; color:#64748b; font-size:0.9rem;">Type your Roll / Registration Number and click <strong>Start Test</strong>.</p>
            </div>

            <?php if ($err !== ''): ?>
                <div class="alert-err"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($err); ?></div>
            <?php endif; ?>

            <form method="POST">
                <input type="hidden" name="start_exam" value="1">
                <?php if ($prefill_code !== ''): ?>
                    <input type="hidden" name="exam_code" value="<?php echo htmlspecialchars($prefill_code); ?>">
                <?php endif; ?>
                <input type="text" name="reg_no" class="inp" required placeholder="e.g. 12  or  ABSS-2026-0012" autofocus autocomplete="off">
                <button type="submit" class="btn btn-primary"><i class="fas fa-play"></i> Start Test</button>
            </form>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
