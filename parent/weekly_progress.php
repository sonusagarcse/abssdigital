<?php
// parent/weekly_progress.php - Parent View of Weekly Subject Progress & Parent Tasks to Complete
require_once 'includes/auth.php';
require_once __DIR__ . '/../includes/weekly_progress_helper.php';
ensure_weekly_progress_feedback_columns($conn);

$pid = (int)$_SESSION['parent_id'];
$msg = '';
$err = '';

// Handle Parent Opinion / Feedback on any Weekly Report
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_parent_feedback'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch. Please refresh and try again.";
    } else {
        $wp_id = (int)($_POST['wp_id'] ?? 0);
        $feedback = trim($_POST['parent_feedback'] ?? '');

        if ($feedback === '') {
            $err = "Please write your opinion/feedback before submitting.";
        } else {
            $chk = $conn->prepare("
                SELECT wp.id
                FROM weekly_progress wp
                JOIN students s ON wp.student_id = s.id
                WHERE wp.id = ? AND s.parent_id = ?
                LIMIT 1
            ");
            $chk->bind_param("ii", $wp_id, $pid);
            $chk->execute();
            $found = $chk->get_result()->fetch_assoc();
            $chk->close();

            if ($found) {
                $upd = $conn->prepare("UPDATE weekly_progress SET parent_feedback = ?, parent_feedback_at = NOW() WHERE id = ?");
                $upd->bind_param("si", $feedback, $wp_id);
                if ($upd->execute()) {
                    $msg = "Thank you! Your opinion on the weekly report has been shared with the teacher.";
                    log_activity('parent_weekly_feedback', "Parent #$pid submitted feedback on weekly report #$wp_id");
                } else {
                    $err = "Could not save your feedback. Please try again.";
                }
                $upd->close();
            } else {
                $err = "Weekly report not found or unauthorized.";
            }
        }
    }
}

// Handle Mark Parent Task as Completed
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_parent_task'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch. Please refresh and try again.";
    } else {
        $wp_id = (int)($_POST['wp_id'] ?? 0);
        $parent_note = trim($_POST['parent_note'] ?? '');

        // Verify this weekly_progress entry belongs to one of this parent's children
        $chk = $conn->prepare("
            SELECT wp.id
            FROM weekly_progress wp
            JOIN students s ON wp.student_id = s.id
            WHERE wp.id = ? AND s.parent_id = ?
            LIMIT 1
        ");
        $chk->bind_param("ii", $wp_id, $pid);
        $chk->execute();
        $found = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($found) {
            $upd = $conn->prepare("UPDATE weekly_progress SET parent_task_completed = 1, parent_task_completed_at = NOW(), parent_note = ? WHERE id = ?");
            $upd->bind_param("si", $parent_note, $wp_id);
            if ($upd->execute()) {
                $msg = "Thank you! Parent task marked as completed.";
                log_activity('parent_task_completed', "Parent #$pid completed weekly task #$wp_id");
            }
            $upd->close();
        } else {
            $err = "Task not found or unauthorized.";
        }
    }
}

// Fetch all children of this parent
$c_stmt = $conn->prepare("SELECT id, name, reg_no, academic_group FROM students WHERE parent_id = ? AND status = 'active' ORDER BY name ASC");
$c_stmt->bind_param("i", $pid);
$c_stmt->execute();
$children = $c_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$c_stmt->close();

$child_ids = array_column($children, 'id');
$entries = [];
$pending_tasks = [];

if (!empty($child_ids)) {
    $ids_str = implode(',', array_map('intval', $child_ids));
    $res = $conn->query("
        SELECT wp.*, s.name AS student_name, s.reg_no
        FROM weekly_progress wp
        JOIN students s ON wp.student_id = s.id
        WHERE wp.student_id IN ($ids_str)
        ORDER BY wp.entry_date DESC, wp.id DESC
    ");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $entries[] = $row;
            if (!empty($row['parent_task']) && (int)$row['parent_task_completed'] === 0) {
                $pending_tasks[] = $row;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Weekly Progress &amp; Parent Tasks | ABSS Parent Portal</title>
    <?php include 'includes/head_css.php'; ?>
    <style>
        .wp-task-card {
            background: linear-gradient(135deg, #fff7ed 0%, #ffffff 100%);
            border: 1.5px solid #fdba74;
            border-radius: 20px;
            padding: 20px 22px;
            margin-bottom: 16px;
        }
        .wp-report-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 22px;
            padding: 24px;
            margin-bottom: 20px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.03);
        }
        .sub-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            gap: 12px;
            margin-top: 14px;
        }
        .sub-item {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 14px;
        }
        .sub-item strong {
            display: block;
            color: #1e3a8a;
            font-size: 0.86rem;
            margin-bottom: 4px;
        }
        .sub-item p {
            margin: 0;
            font-size: 0.86rem;
            color: #334155;
            line-height: 1.5;
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <header style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; flex-wrap:wrap; gap:14px;">
            <div>
                <h1 style="margin:0 0 4px 0;"><i class="fas fa-chart-line" style="color:var(--portal-purple);"></i> Weekly Progress &amp; Tasks</h1>
                <p style="margin:0; color:#64748b;">Track your child's weekly subject-wise academic progress and complete assigned home tasks.</p>
            </div>
            <a href="dashboard" class="btn-portal" style="text-decoration:none; background:#f1f5f9; color:#0f172a;">
                <i class="fas fa-arrow-left"></i> Overview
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

        <!-- PENDING PARENT TASKS SECTION -->
        <div style="margin-bottom: 28px;">
            <h2 style="font-size:1.15rem; font-weight:900; color:#0f172a; margin:0 0 14px 0;">
                <i class="fas fa-tasks" style="color:#ea580c;"></i> Pending Parent Tasks (<?php echo count($pending_tasks); ?>)
            </h2>
            <?php if (empty($pending_tasks)): ?>
                <div style="background:#f0fdf4; border:1px solid #bbf7d0; color:#166534; padding:16px 20px; border-radius:16px; font-weight:700; font-size:0.9rem;">
                    <i class="fas fa-check-circle"></i> All assigned parent tasks are completed! Great job supporting your child's learning.
                </div>
            <?php else: ?>
                <?php foreach ($pending_tasks as $pt): ?>
                    <div class="wp-task-card">
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
                            <span style="background:#ffedd5; color:#c2410c; padding:3px 10px; border-radius:50px; font-size:0.74rem; font-weight:800;">
                                <?php echo htmlspecialchars($pt['student_name']); ?> • <?php echo date('d M Y', strtotime($pt['entry_date'])); ?>
                            </span>
                            <span style="font-size:0.76rem; color:#ea580c; font-weight:800;">Action Required</span>
                        </div>
                        <div style="font-size:1rem; font-weight:800; color:#0f172a; margin-bottom:12px;">
                            <?php echo htmlspecialchars($pt['parent_task']); ?>
                        </div>
                        <form method="POST" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                            <input type="hidden" name="wp_id" value="<?php echo (int)$pt['id']; ?>">
                            <input type="text" name="parent_note" placeholder="Optional note (e.g. Completed practice with child)" style="flex:1; min-width:200px; padding:9px 12px; border:1px solid #cbd5e1; border-radius:10px; font-size:0.84rem;">
                            <button type="submit" name="complete_parent_task" style="background:linear-gradient(135deg,#16a34a,#15803d); color:#fff; border:none; padding:10px 18px; border-radius:10px; font-weight:800; font-size:0.84rem; cursor:pointer;">
                                <i class="fas fa-check"></i> Mark Completed
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- WEEKLY PROGRESS REPORTS -->
        <h2 style="font-size:1.15rem; font-weight:900; color:#0f172a; margin:0 0 14px 0;">
            <i class="fas fa-book-reader" style="color:#2563eb;"></i> Weekly Subject Progress Reports
        </h2>

        <?php if (empty($entries)): ?>
            <div class="wp-report-card" style="text-align:center; padding:45px; color:#64748b;">
                <i class="fas fa-chart-line" style="font-size:2.6rem; color:#cbd5e1; margin-bottom:10px;"></i>
                <h3 style="margin:0 0 6px 0; color:#334155;">No Weekly Progress Uploaded Yet</h3>
                <p style="margin:0;">Weekly subject-wise reports from your child's teachers will appear here.</p>
            </div>
        <?php else: ?>
            <?php foreach ($entries as $en): 
                $subs = json_decode($en['subject_progress_json'], true) ?: [];
            ?>
            <div class="wp-report-card">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; padding-bottom:12px; border-bottom:1px solid #f1f5f9;">
                    <div>
                        <strong style="font-size:1.08rem; color:#0f172a;"><?php echo htmlspecialchars($en['student_name']); ?></strong>
                        <span style="background:#eff6ff; color:#2563eb; padding:3px 10px; border-radius:50px; font-size:0.74rem; font-weight:800; margin-left:6px;"><?php echo htmlspecialchars($en['academic_group']); ?></span>
                    </div>
                    <div style="font-size:0.8rem; color:#64748b; font-weight:700;">
                        <i class="far fa-calendar-alt"></i> <?php echo date('d M Y', strtotime($en['entry_date'])); ?> • By <?php echo htmlspecialchars($en['submitted_by_name']); ?>
                    </div>
                </div>

                <div class="sub-grid">
                    <?php foreach ($subs as $sb): ?>
                        <div class="sub-item">
                            <strong><i class="fas fa-book-open" style="color:var(--portal-purple);"></i> <?php echo htmlspecialchars($sb['subject']); ?></strong>
                            <p><?php echo nl2br(htmlspecialchars($sb['progress'])); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if (!empty($en['parent_task'])): ?>
                    <div style="margin-top:14px; padding:12px 16px; border-radius:12px; background:<?php echo (int)$en['parent_task_completed'] === 1 ? '#f0fdf4' : '#fffbeb'; ?>; border:1px solid <?php echo (int)$en['parent_task_completed'] === 1 ? '#bbf7d0' : '#fde68a'; ?>; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                        <div style="font-size:0.86rem; color:#0f172a;">
                            <strong>Parent Task:</strong> <?php echo htmlspecialchars($en['parent_task']); ?>
                            <?php if (!empty($en['parent_note'])): ?>
                                <div style="font-size:0.78rem; color:#166534; margin-top:2px;"><em>Your note: <?php echo htmlspecialchars($en['parent_note']); ?></em></div>
                            <?php endif; ?>
                        </div>
                        <?php if ((int)$en['parent_task_completed'] === 1): ?>
                            <span style="background:#16a34a; color:#fff; padding:4px 12px; border-radius:50px; font-size:0.74rem; font-weight:800;"><i class="fas fa-check"></i> Completed</span>
                        <?php else: ?>
                            <span style="background:#d97706; color:#fff; padding:4px 12px; border-radius:50px; font-size:0.74rem; font-weight:800;">Pending</span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- Parent Opinion / Feedback on this Weekly Report -->
                <div style="margin-top:14px; padding:14px 16px; border-radius:14px; background:#f8fafc; border:1px solid #e2e8f0;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px; margin-bottom:8px;">
                        <span style="font-size:0.84rem; font-weight:800; color:#334155;">
                            <i class="fas fa-comment-dots" style="color:#2563eb;"></i> Your Opinion / Feedback on This Report
                        </span>
                        <?php if (!empty($en['parent_feedback_at'])): ?>
                            <span style="font-size:0.74rem; color:#64748b; font-weight:600;">
                                Submitted <?php echo date('d M Y, h:i A', strtotime($en['parent_feedback_at'])); ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($en['parent_feedback'])): ?>
                        <div style="background:#eff6ff; border-left:3px solid #2563eb; padding:9px 12px; border-radius:8px; font-size:0.86rem; color:#1e3a8a; margin-bottom:10px;">
                            <?php echo nl2br(htmlspecialchars($en['parent_feedback'])); ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        <input type="hidden" name="wp_id" value="<?php echo (int)$en['id']; ?>">
                        <input type="text" name="parent_feedback" value="<?php echo htmlspecialchars($en['parent_feedback'] ?? ''); ?>" placeholder="Share your opinion, observation, or question for the teacher..." required style="flex:1; min-width:220px; padding:9px 12px; border:1px solid #cbd5e1; border-radius:10px; font-size:0.84rem; font-family:inherit;">
                        <button type="submit" name="submit_parent_feedback" style="background:linear-gradient(135deg,#2563eb,#1d4ed8); color:#fff; border:none; padding:9px 16px; border-radius:10px; font-weight:800; font-size:0.82rem; cursor:pointer; white-space:nowrap;">
                            <i class="fas fa-paper-plane"></i> <?php echo !empty($en['parent_feedback']) ? 'Update Opinion' : 'Send Opinion'; ?>
                        </button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</body>
</html>
