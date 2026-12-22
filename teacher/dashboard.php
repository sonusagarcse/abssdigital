<?php
require_once 'includes/auth.php';
require_once __DIR__ . '/../includes/weekly_progress_helper.php';

// Mark custom admin reminder/task as completed (with optional teacher message)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_admin_task'])) {
    $notif_id = (int)($_POST['notif_id'] ?? 0);
    $teacher_reply = trim($_POST['teacher_reply'] ?? '');
    $tid = (int)$_SESSION['teacher_id'];
    if ($notif_id > 0) {
        $stmt_rn = $conn->prepare("UPDATE teacher_notifications SET is_read = 1, teacher_reply = ?, completed_at = NOW() WHERE id = ? AND teacher_id = ?");
        if ($stmt_rn) {
            $stmt_rn->bind_param("sii", $teacher_reply, $notif_id, $tid);
            $stmt_rn->execute();
            $stmt_rn->close();
        }
    }
    header("Location: dashboard.php?task_done=1");
    exit();
}

// Mark custom admin reminder as done (quick link)
if (isset($_GET['read_notif']) && is_numeric($_GET['read_notif'])) {
    $notif_id = (int)$_GET['read_notif'];
    $tid = (int)$_SESSION['teacher_id'];
    $stmt_rn = $conn->prepare("UPDATE teacher_notifications SET is_read = 1, completed_at = NOW() WHERE id = ? AND teacher_id = ?");
    if ($stmt_rn) {
        $stmt_rn->bind_param("ii", $notif_id, $tid);
        $stmt_rn->execute();
        $stmt_rn->close();
    }
    header("Location: dashboard.php?task_done=1");
    exit();
}

$teacher_id = (int)$_SESSION['teacher_id'];
$edu_msg = '';
$edu_err = '';

// Handle Educational Details PDF Upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_edu_pdf'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $edu_err = "Security token mismatch. Please refresh and try again.";
    } elseif (!isset($_FILES['educational_pdf']) || $_FILES['educational_pdf']['error'] !== UPLOAD_ERR_OK) {
        $edu_err = "Please select a valid PDF file to upload.";
    } else {
        $file = $_FILES['educational_pdf'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $max_bytes = 10 * 1024 * 1024; // 10MB

        // Verify %PDF header magic bytes + extension
        $fh = @fopen($file['tmp_name'], 'rb');
        $header = $fh ? fread($fh, 5) : '';
        if ($fh) fclose($fh);

        if ($ext !== 'pdf' || strpos($header, '%PDF-') !== 0) {
            $edu_err = "Only valid PDF (.pdf) documents are allowed.";
        } elseif ($file['size'] > $max_bytes) {
            $edu_err = "PDF file size must be under 10MB.";
        } else {
            $upload_dir = __DIR__ . '/../uploads/teachers/docs/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            $new_filename = 'edu_' . $teacher_id . '_' . time() . '.pdf';
            if (move_uploaded_file($file['tmp_name'], $upload_dir . $new_filename)) {
                $old_q = $conn->prepare("SELECT educational_details_pdf FROM teachers WHERE id = ? LIMIT 1");
                $old_q->bind_param("i", $teacher_id);
                $old_q->execute();
                $old_row = $old_q->get_result()->fetch_assoc();
                $old_q->close();
                if (!empty($old_row['educational_details_pdf']) && file_exists(__DIR__ . '/../' . $old_row['educational_details_pdf'])) {
                    @unlink(__DIR__ . '/../' . $old_row['educational_details_pdf']);
                }

                $db_path = 'uploads/teachers/docs/' . $new_filename;
                $upd = $conn->prepare("UPDATE teachers SET educational_details_pdf = ?, educational_pdf_uploaded_at = NOW() WHERE id = ?");
                $upd->bind_param("si", $db_path, $teacher_id);
                if ($upd->execute()) {
                    $edu_msg = "Educational Details PDF uploaded successfully!";
                    log_activity('teacher_edu_pdf_uploaded', "Teacher ID #$teacher_id uploaded educational details PDF.");
                } else {
                    $edu_err = "Database error while saving PDF record.";
                }
                $upd->close();
            } else {
                $edu_err = "Failed to save uploaded PDF file on server.";
            }
        }
    }
}

// Fetch teacher details
$t_stmt = $conn->prepare("SELECT * FROM teachers WHERE id = ? LIMIT 1");
$t_stmt->bind_param("i", $teacher_id);
$t_stmt->execute();
$teacher = $t_stmt->get_result()->fetch_assoc();

$edu_pdf_path = $teacher['educational_details_pdf'] ?? '';
$resume_pdf_path = $teacher['resume_pdf'] ?? '';
$passbook_pdf_path = $teacher['passbook_pdf'] ?? '';

$has_edu_pdf = !empty($edu_pdf_path) && file_exists(__DIR__ . '/../' . $edu_pdf_path);
$has_resume_pdf = !empty($resume_pdf_path) && file_exists(__DIR__ . '/../' . $resume_pdf_path);
$has_passbook_pdf = !empty($passbook_pdf_path) && file_exists(__DIR__ . '/../' . $passbook_pdf_path);
$all_docs_uploaded = $has_edu_pdf && $has_resume_pdf && $has_passbook_pdf;

$teacher_name = $teacher['name'] ?? $_SESSION['teacher_name'] ?? 'Faculty Member';
$department = $teacher['department'] ?? 'General Academics';
$designation = $teacher['designation'] ?? 'Senior Educator';
$salary = $teacher['salary'] ?? 0.00;

$tid_td = function_exists('current_tenant_id') ? current_tenant_id() : 1;
// Fetch statistics
$total_students_res = $conn->query("SELECT COUNT(id) as cnt FROM students WHERE COALESCE(tenant_id, 1) = $tid_td AND status = 'active'");
$total_students = $total_students_res ? $total_students_res->fetch_assoc()['cnt'] : 0;

$today_date = date('Y-m-d');
$att_res = $conn->query("SELECT COUNT(id) as cnt FROM attendance WHERE COALESCE(tenant_id, 1) = $tid_td AND date = '$today_date'");
$today_att_count = $att_res ? $att_res->fetch_assoc()['cnt'] : 0;

$claims_res = $conn->query("SELECT COUNT(id) as cnt FROM teacher_expenses WHERE teacher_id = $teacher_id AND status = 'pending'");
$pending_claims = $claims_res ? $claims_res->fetch_assoc()['cnt'] : 0;

// Task & Reminder metrics
ensure_weekly_progress_feedback_columns($conn);
$wp_eligible_count = count(get_students_for_weekly_progress($conn)['eligible']);

$recent_parent_feedbacks = [];
$fb_res = $conn->query("
    SELECT wp.id, wp.entry_date, wp.parent_feedback, wp.parent_feedback_at, wp.parent_note, wp.parent_task_completed_at,
           s.name AS student_name, s.reg_no, s.academic_group,
           COALESCE(p.parent_name, 'Parent') AS parent_name
    FROM weekly_progress wp
    JOIN students s ON wp.student_id = s.id
    LEFT JOIN parents p ON s.parent_id = p.id
    WHERE COALESCE(s.tenant_id, 1) = $tid_td
      AND ((wp.parent_feedback IS NOT NULL AND TRIM(wp.parent_feedback) != '')
       OR (wp.parent_note IS NOT NULL AND TRIM(wp.parent_note) != ''))
    ORDER BY COALESCE(wp.parent_feedback_at, wp.parent_task_completed_at, wp.entry_date) DESC, wp.id DESC
    LIMIT 8
");
if ($fb_res) {
    while ($fbr = $fb_res->fetch_assoc()) {
        $recent_parent_feedbacks[] = $fbr;
    }
}

$recent_results_count = 0;
$res_recent = $conn->query("SELECT COUNT(id) as cnt FROM results WHERE COALESCE(tenant_id, 1) = $tid_td AND exam_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
if ($res_recent) {
    $recent_results_count = (int)$res_recent->fetch_assoc()['cnt'];
}

$unread_reminders = [];
$stmt_notif = $conn->prepare("SELECT id, title, message, target_url, is_highlighted, assigned_by, created_at FROM teacher_notifications WHERE teacher_id = ? AND is_read = 0 ORDER BY is_highlighted DESC, created_at DESC LIMIT 12");
if ($stmt_notif) {
    $stmt_notif->bind_param("i", $teacher_id);
    $stmt_notif->execute();
    $res_notif = $stmt_notif->get_result();
    while ($rn = $res_notif->fetch_assoc()) {
        $unread_reminders[] = $rn;
    }
    $stmt_notif->close();
}

// Time of day greeting
$hour = date('H');
$greeting = "Good Day";
if ($hour < 12) {
    $greeting = "Good Morning";
} else if ($hour < 17) {
    $greeting = "Good Afternoon";
} else {
    $greeting = "Good Evening";
}

// Fetch notices
$notices = $conn->query("SELECT * FROM notices WHERE COALESCE(tenant_id, 1) = $tid_td ORDER BY created_at DESC LIMIT 5");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Dashboard | ABSS Teacher Portal</title>
    <?php include 'includes/head_css.php'; ?>
    <style>
        .welcome-banner {
            background: linear-gradient(135deg, #4c1d95 0%, #7c3aed 60%, #6366f1 100%);
            color: #ffffff;
            padding: 35px;
            border-radius: var(--radius-lg);
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
            box-shadow: 0 15px 35px rgba(124, 58, 237, 0.25);
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.15);
        }
        .welcome-banner::before {
            content: '';
            position: absolute;
            top: -60px;
            right: -60px;
            width: 220px;
            height: 220px;
            background: rgba(255, 255, 255, 0.12);
            filter: blur(50px);
            border-radius: 50%;
        }
        .welcome-banner h1 { font-size: 1.85rem; font-weight: 900; margin-bottom: 6px; color: #ffffff; }
        .welcome-banner p { opacity: 0.92; font-size: 0.95rem; color: #e0e7ff; margin: 0; font-weight: 500; }

        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 35px;
        }
        .action-card {
            background: rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(16px);
            border-radius: var(--radius-md);
            padding: 20px;
            border: 1px solid var(--glass-border);
            box-shadow: var(--glass-shadow);
            text-decoration: none;
            color: #1e1b4b;
            font-weight: 800;
            display: flex;
            align-items: center;
            gap: 14px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            font-size: 0.95rem;
        }
        .action-card:hover {
            background: linear-gradient(135deg, var(--teacher-purple), var(--teacher-dark));
            color: #ffffff;
            transform: translateY(-4px);
            box-shadow: 0 12px 25px rgba(124, 58, 237, 0.3);
        }
        .action-card i { font-size: 1.3rem; }

        .dashboard-layout {
            display: grid;
            grid-template-columns: 1.6fr 1fr;
            gap: 25px;
        }
        @media (max-width: 992px) { .dashboard-layout { grid-template-columns: 1fr; } }

        .notice-item {
            padding: 14px 16px;
            border-radius: 14px;
            background: #f8fafc;
            border: 1px solid #ede9fe;
            margin-bottom: 12px;
            transition: background 0.2s;
        }
        .notice-item:hover { background: #f1f5f9; }
        .notice-title { font-weight: 800; font-size: 0.92rem; color: #1e1b4b; }
        .notice-date { font-size: 0.75rem; color: #64748b; font-weight: 700; margin-top: 4px; display: flex; align-items: center; gap: 5px; }

        .profile-avatar-box {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--teacher-purple);
            box-shadow: 0 8px 20px rgba(124, 58, 237, 0.2);
            flex-shrink: 0;
        }
        .profile-avatar-placeholder {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--teacher-purple), var(--teacher-dark));
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            font-weight: 900;
            border: 3px solid #ffffff;
            box-shadow: 0 8px 20px rgba(124, 58, 237, 0.2);
            flex-shrink: 0;
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <!-- Welcome Header Banner -->
        <div class="welcome-banner">
            <div style="position: relative; z-index: 2;">
                <div style="display: inline-flex; align-items: center; gap: 6px; background: rgba(255, 255, 255, 0.2); backdrop-filter: blur(10px); padding: 4px 14px; border-radius: 50px; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; margin-bottom: 10px; color: #fbbf24;">
                    <i class="far fa-calendar-alt"></i> <?= date('l, d F Y') ?>
                </div>
                <h1><?= $greeting ?>, <?= htmlspecialchars($teacher_name) ?>! 👋</h1>
                <p><i class="fas fa-graduation-cap" style="color: #a78bfa;"></i> <?= htmlspecialchars($designation) ?> &bull; Department of <?= htmlspecialchars($department) ?></p>
            </div>
            <div style="position: relative; z-index: 2;">
                <a href="attendance.php" style="background: #ffffff; color: var(--teacher-dark); padding: 12px 24px; border-radius: 50px; font-weight: 900; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 8px 20px rgba(0,0,0,0.15); transition: 0.25s;">
                    <i class="fas fa-calendar-check" style="color: var(--teacher-purple);"></i> Take Today's Attendance
                </a>
            </div>
        </div>

        <!-- KPI Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon icon-purple"><i class="fas fa-user-graduate"></i></div>
                <div>
                    <div class="stat-lbl">Active Students</div>
                    <div class="stat-val"><?= number_format($total_students) ?></div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon icon-green"><i class="fas fa-clipboard-check"></i></div>
                <div>
                    <div class="stat-lbl">Today's Attendance</div>
                    <div class="stat-val"><?= number_format($today_att_count) ?></div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon icon-amber"><i class="fas fa-receipt"></i></div>
                <div>
                    <div class="stat-lbl">Pending Claims</div>
                    <div class="stat-val"><?= number_format($pending_claims) ?></div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon icon-blue"><i class="fas fa-wallet"></i></div>
                <div>
                    <div class="stat-lbl">Monthly Base Salary</div>
                    <div class="stat-val">₹<?= number_format($salary, 2) ?></div>
                </div>
            </div>
        </div>

        <!-- Quick Action Shortcuts -->
        <h2 style="font-size: 1.25rem; font-weight: 800; color: var(--teacher-dark); margin-bottom: 18px; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-bolt" style="color: #f59e0b;"></i> Quick Shortcuts
        </h2>
        <div class="quick-actions">
            <a href="attendance.php" class="action-card">
                <i class="fas fa-calendar-alt" style="color: #7c3aed;"></i> Mark Attendance
            </a>
            <a href="results.php" class="action-card">
                <i class="fas fa-award" style="color: #059669;"></i> Upload Test Results
            </a>
            <a href="expenses.php" class="action-card">
                <i class="fas fa-plus-circle" style="color: #d97706;"></i> File Expense Claim
            </a>
            <a href="invoices.php" class="action-card">
                <i class="fas fa-file-invoice-dollar" style="color: #2563eb;"></i> Salary Invoices
            </a>
        </div>

        <!-- Teacher Tasks & Reminders -->
        <div class="card" style="margin-bottom: 24px; border-left: 4px solid #f59e0b; padding: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 10px;">
                <h2 style="margin: 0; font-size: 1.15rem; color: #1e293b; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-tasks" style="color: #d97706;"></i> Pending Tasks &amp; Reminders
                </h2>
                <span style="font-size: 0.85rem; color: #64748b;">Stay on top of weekly updates, test results &amp; daily duties</span>
            </div>

            <?php if (isset($_GET['task_done'])): ?>
                <div style="margin-bottom: 14px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: 10px 14px; border-radius: 8px; font-size: 0.85rem; font-weight: 700;">
                    <i class="fas fa-check-circle" style="color: #059669;"></i> Task marked as completed! Your note has been saved for Admin review.
                </div>
            <?php endif; ?>

            <?php if (!empty($unread_reminders)): ?>
                <div style="margin-bottom: 16px; padding-bottom: 16px; border-bottom: 1px dashed #cbd5e1;">
                    <div style="font-size: 0.9rem; font-weight: 800; color: #92400e; margin-bottom: 10px; display: flex; align-items: center; gap: 7px;">
                        <i class="fas fa-bullhorn" style="color: #d97706;"></i> Priority Admin Assigned Tasks
                    </div>
                    <div style="display: flex; flex-direction: column; gap: 10px;">
                        <?php foreach ($unread_reminders as $rem):
                            $is_hl = !empty($rem['is_highlighted']) || !empty($rem['assigned_by']);
                            $card_bg = $is_hl ? 'linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%)' : '#eff6ff';
                            $card_border = $is_hl ? '2px solid #f59e0b' : '1px solid #bfdbfe';
                            $card_left = $is_hl ? '6px solid #d97706' : '4px solid #2563eb';
                            $card_shadow = $is_hl ? '0 6px 18px rgba(245, 158, 11, 0.22)' : 'none';
                        ?>
                            <div style="background: <?php echo $card_bg; ?>; border: <?php echo $card_border; ?>; border-left: <?php echo $card_left; ?>; box-shadow: <?php echo $card_shadow; ?>; border-radius: 12px; padding: 15px 16px;">
                                <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px;">
                                    <div style="flex: 1; min-width: 220px;">
                                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                                            <?php if ($is_hl): ?>
                                                <span style="background: #d97706; color: #fff; font-size: 0.68rem; font-weight: 800; padding: 3px 9px; border-radius: 999px; letter-spacing: 0.04em;">
                                                    <i class="fas fa-star"></i> HIGHLIGHTED ADMIN TASK
                                                </span>
                                            <?php endif; ?>
                                            <span style="font-weight: 800; color: <?php echo $is_hl ? '#78350f' : '#1e3a8a'; ?>; font-size: 0.98rem;">
                                                <?php echo htmlspecialchars($rem['title']); ?>
                                            </span>
                                        </div>
                                        <div style="font-size: 0.86rem; color: #334155; line-height: 1.45;">
                                            <?php echo htmlspecialchars($rem['message']); ?>
                                        </div>
                                        <div style="font-size: 0.75rem; color: #64748b; margin-top: 4px;">
                                            Assigned <?php echo !empty($rem['assigned_by']) ? 'by ' . htmlspecialchars($rem['assigned_by']) . ' • ' : ''; ?><?php echo date('d M Y, h:i A', strtotime($rem['created_at'])); ?>
                                        </div>
                                    </div>
                                    <?php if (!empty($rem['target_url'])): ?>
                                        <a href="<?php echo htmlspecialchars($rem['target_url']); ?>" style="background: #2563eb; color: #fff; padding: 6px 12px; border-radius: 7px; text-decoration: none; font-size: 0.8rem; font-weight: 700; white-space: nowrap;">
                                            <i class="fas fa-external-link-alt"></i> Open
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <form method="POST" style="margin-top: 10px; display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                                    <input type="hidden" name="notif_id" value="<?php echo (int)$rem['id']; ?>">
                                    <input type="text" name="teacher_reply" placeholder="Write completion message / remark before completing (optional)..." style="flex: 1; min-width: 210px; padding: 7px 12px; border: 1px solid <?php echo $is_hl ? '#f59e0b' : '#cbd5e1'; ?>; border-radius: 7px; font-size: 0.82rem; background: #fff;">
                                    <button type="submit" name="complete_admin_task" style="background: #16a34a; color: #fff; border: none; padding: 7px 14px; border-radius: 7px; font-size: 0.8rem; font-weight: 700; cursor: pointer; white-space: nowrap;">
                                        <i class="fas fa-check"></i> Mark Completed
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px;">
                <!-- Weekly Progress Reminder -->
                <div style="background: <?php echo $wp_eligible_count > 0 ? '#fffbeb' : '#f0fdf4'; ?>; border: 1px solid <?php echo $wp_eligible_count > 0 ? '#fde68a' : '#bbf7d0'; ?>; border-radius: 10px; padding: 14px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                    <div>
                        <div style="font-weight: 700; color: #1e293b; font-size: 0.95rem;">
                            <i class="fas fa-chart-line" style="color: <?php echo $wp_eligible_count > 0 ? '#d97706' : '#16a34a'; ?>;"></i> Weekly Student Progress
                        </div>
                        <div style="font-size: 0.82rem; color: #475569; margin-top: 4px;">
                            <?php if ($wp_eligible_count > 0): ?>
                                <strong><?php echo $wp_eligible_count; ?></strong> student(s) ready for 5-day progress entry
                            <?php else: ?>
                                All students updated within last 5 days
                            <?php endif; ?>
                        </div>
                    </div>
                    <a href="weekly_progress" class="btn-sm" style="background: <?php echo $wp_eligible_count > 0 ? '#d97706' : '#16a34a'; ?>; color: #fff; padding: 7px 12px; border-radius: 6px; text-decoration: none; font-size: 0.8rem; font-weight: 600; white-space: nowrap;">
                        <?php echo $wp_eligible_count > 0 ? 'Update Now' : 'View'; ?>
                    </a>
                </div>

                <!-- Test Result Reminder -->
                <div style="background: <?php echo $recent_results_count === 0 ? '#fffbeb' : '#f0fdf4'; ?>; border: 1px solid <?php echo $recent_results_count === 0 ? '#fde68a' : '#bbf7d0'; ?>; border-radius: 10px; padding: 14px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                    <div>
                        <div style="font-weight: 700; color: #1e293b; font-size: 0.95rem;">
                            <i class="fas fa-poll" style="color: <?php echo $recent_results_count === 0 ? '#d97706' : '#16a34a'; ?>;"></i> Test Results
                        </div>
                        <div style="font-size: 0.82rem; color: #475569; margin-top: 4px;">
                            <?php if ($recent_results_count === 0): ?>
                                No test results uploaded in last 7 days
                            <?php else: ?>
                                <strong><?php echo $recent_results_count; ?></strong> result(s) uploaded this week
                            <?php endif; ?>
                        </div>
                    </div>
                    <a href="results.php" class="btn-sm" style="background: <?php echo $recent_results_count === 0 ? '#d97706' : '#16a34a'; ?>; color: #fff; padding: 7px 12px; border-radius: 6px; text-decoration: none; font-size: 0.8rem; font-weight: 600; white-space: nowrap;">
                        <?php echo $recent_results_count === 0 ? 'Upload Result' : 'Manage'; ?>
                    </a>
                </div>

                <!-- Today's Attendance Reminder -->
                <div style="background: <?php echo $today_att_count == 0 ? '#fffbeb' : '#f0fdf4'; ?>; border: 1px solid <?php echo $today_att_count == 0 ? '#fde68a' : '#bbf7d0'; ?>; border-radius: 10px; padding: 14px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                    <div>
                        <div style="font-weight: 700; color: #1e293b; font-size: 0.95rem;">
                            <i class="fas fa-clipboard-check" style="color: <?php echo $today_att_count == 0 ? '#d97706' : '#16a34a'; ?>;"></i> Today's Attendance
                        </div>
                        <div style="font-size: 0.82rem; color: #475569; margin-top: 4px;">
                            <?php if ($today_att_count == 0): ?>
                                Attendance not marked yet for today
                            <?php else: ?>
                                <strong><?php echo (int)$today_att_count; ?></strong> record(s) marked today
                            <?php endif; ?>
                        </div>
                    </div>
                    <a href="attendance.php" class="btn-sm" style="background: <?php echo $today_att_count == 0 ? '#d97706' : '#16a34a'; ?>; color: #fff; padding: 7px 12px; border-radius: 6px; text-decoration: none; font-size: 0.8rem; font-weight: 600; white-space: nowrap;">
                        <?php echo $today_att_count == 0 ? 'Mark Now' : 'View'; ?>
                    </a>
                </div>

                <!-- Required Faculty Documents Reminder -->
                <?php if (!$all_docs_uploaded): ?>
                <div style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; padding: 14px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                    <div>
                        <div style="font-weight: 700; color: #991b1b; font-size: 0.95rem;">
                            <i class="fas fa-file-pdf" style="color: #dc2626;"></i> Required Documents (PDF)
                        </div>
                        <div style="font-size: 0.82rem; color: #7f1d1d; margin-top: 4px;">
                            Educational Docs / Resume / Passbook pending upload
                        </div>
                    </div>
                    <a href="documents" class="btn-sm" style="background: #dc2626; color: #fff; padding: 7px 12px; border-radius: 6px; text-decoration: none; font-size: 0.8rem; font-weight: 600; white-space: nowrap;">
                        Upload
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Main Dashboard Content Grid -->
        <div class="dashboard-layout">
            <!-- Faculty Information Card -->
            <div class="card-panel">
                <h2 style="font-size: 1.2rem; font-weight: 800; color: var(--teacher-dark); margin-bottom: 20px; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-id-card" style="color: var(--teacher-purple);"></i> Faculty Profile Summary
                </h2>
                
                <div style="display: flex; gap: 20px; align-items: center; margin-bottom: 22px; flex-wrap: wrap;">
                    <?php 
                    $t_photo = !empty($teacher['photo']) ? '../' . htmlspecialchars($teacher['photo']) : '';
                    $t_initials = strtoupper(substr($teacher_name, 0, 2));
                    if ($t_photo && file_exists(__DIR__ . '/../' . $teacher['photo'])): ?>
                        <img src="<?= $t_photo ?>" alt="Photo" class="profile-avatar-box">
                    <?php else: ?>
                        <div class="profile-avatar-placeholder"><?= $t_initials ?></div>
                    <?php endif; ?>

                    <div>
                        <h3 style="font-size: 1.25rem; color: #1e1b4b; font-weight: 900; margin: 0 0 4px 0;"><?= htmlspecialchars($teacher_name) ?></h3>
                        <div style="color: #64748b; font-size: 0.88rem; font-weight: 600; margin-bottom: 4px; display: flex; align-items: center; gap: 6px;">
                            <i class="fas fa-envelope" style="color: var(--teacher-purple);"></i> <?= htmlspecialchars($teacher['email'] ?? 'Not specified') ?>
                        </div>
                        <div style="color: #64748b; font-size: 0.88rem; font-weight: 600; display: flex; align-items: center; gap: 6px;">
                            <i class="fas fa-phone" style="color: var(--teacher-purple);"></i> <?= htmlspecialchars($teacher['phone'] ?? 'Not specified') ?>
                        </div>
                    </div>
                </div>

                <div style="background: #f8fafc; border-radius: 16px; padding: 18px; display: grid; grid-template-columns: 1fr 1fr; gap: 14px; font-size: 0.9rem; border: 1px solid #ede9fe;">
                    <div><span style="color: #64748b; font-weight: 700;">Department:</span> <strong style="color: #1e1b4b; display: block; margin-top: 2px;"><?= htmlspecialchars($department) ?></strong></div>
                    <div><span style="color: #64748b; font-weight: 700;">Designation:</span> <strong style="color: #1e1b4b; display: block; margin-top: 2px;"><?= htmlspecialchars($designation) ?></strong></div>
                    <div><span style="color: #64748b; font-weight: 700;">Joining Date:</span> <strong style="color: #1e1b4b; display: block; margin-top: 2px;"><?= $teacher['join_date'] ? date('M d, Y', strtotime($teacher['join_date'])) : 'N/A' ?></strong></div>
                    <div><span style="color: #64748b; font-weight: 700;">Faculty Status:</span> <span class="badge badge-success" style="display: block; width: fit-content; margin-top: 4px;">Active Faculty</span></div>
                </div>

                <!-- Educational Details PDF Upload Box -->
                <div style="margin-top: 18px; background: <?= $has_edu_pdf ? '#f0fdf4' : '#fffbeb' ?>; border: 1.5px solid <?= $has_edu_pdf ? '#bbf7d0' : '#fde68a' ?>; border-radius: 16px; padding: 18px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 10px;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-file-pdf" style="font-size: 1.35rem; color: <?= $has_edu_pdf ? '#16a34a' : '#d97706' ?>;"></i>
                            <div>
                                <strong style="color: #0f172a; font-size: 0.95rem; display: block;">Educational Details (PDF)</strong>
                                <small style="color: #64748b; font-weight: 600;">
                                    <?php if ($has_edu_pdf): ?>
                                        Uploaded<?= !empty($teacher['educational_pdf_uploaded_at']) ? ' on ' . date('d M Y', strtotime($teacher['educational_pdf_uploaded_at'])) : '' ?>
                                    <?php else: ?>
                                        Required: Combine marksheets &amp; certificates in 1 PDF
                                    <?php endif; ?>
                                </small>
                            </div>
                        </div>
                        <?php if ($has_edu_pdf): ?>
                            <a href="../<?= htmlspecialchars($edu_pdf_path) ?>" target="_blank" style="background: #16a34a; color: #ffffff; padding: 7px 14px; border-radius: 10px; text-decoration: none; font-size: 0.8rem; font-weight: 800; display: inline-flex; align-items: center; gap: 6px;">
                                <i class="fas fa-eye"></i> View PDF
                            </a>
                        <?php else: ?>
                            <span style="background: #fef3c7; color: #b45309; padding: 4px 10px; border-radius: 50px; font-size: 0.74rem; font-weight: 800;">Pending Upload</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($edu_msg): ?>
                        <div style="background:#dcfce7; color:#166534; padding:10px 12px; border-radius:10px; font-size:0.84rem; font-weight:700; margin-bottom:10px;"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($edu_msg) ?></div>
                    <?php endif; ?>
                    <?php if ($edu_err): ?>
                        <div style="background:#fef2f2; color:#991b1b; padding:10px 12px; border-radius:10px; font-size:0.84rem; font-weight:700; margin-bottom:10px;"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($edu_err) ?></div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-top: 8px;">
                        <input type="hidden" name="csrf_token" value="<?= generate_csrf_token(); ?>">
                        <input type="file" name="educational_pdf" accept=".pdf,application/pdf" required style="flex: 1; min-width: 190px; background: #ffffff; padding: 8px 10px; border-radius: 10px; border: 1px solid #cbd5e1; font-size: 0.82rem;">
                        <button type="submit" name="upload_edu_pdf" style="background: linear-gradient(135deg, var(--teacher-purple), var(--teacher-dark)); color: #ffffff; border: none; padding: 10px 18px; border-radius: 10px; font-weight: 800; font-size: 0.84rem; cursor: pointer; white-space: nowrap;">
                            <i class="fas fa-cloud-upload-alt"></i> <?= $has_edu_pdf ? 'Replace PDF' : 'Upload PDF' ?>
                        </button>
                    </form>

                    <!-- Quick Status for Resume & Passbook PDFs -->
                    <div style="margin-top: 14px; padding-top: 12px; border-top: 1px dashed #cbd5e1; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; font-size: 0.76rem; font-weight: 800;">
                            <span style="padding: 4px 10px; border-radius: 50px; <?= $has_resume_pdf ? 'background:#dcfce7; color:#15803d;' : 'background:#fef3c7; color:#b45309;' ?>">
                                <i class="fas <?= $has_resume_pdf ? 'fa-check-circle' : 'fa-clock' ?>"></i> Resume PDF
                            </span>
                            <span style="padding: 4px 10px; border-radius: 50px; <?= $has_passbook_pdf ? 'background:#dcfce7; color:#15803d;' : 'background:#fef3c7; color:#b45309;' ?>">
                                <i class="fas <?= $has_passbook_pdf ? 'fa-check-circle' : 'fa-clock' ?>"></i> Passbook PDF
                            </span>
                        </div>
                        <a href="documents" style="color: var(--teacher-purple); font-weight: 800; font-size: 0.82rem; text-decoration: none;">
                            Manage All Documents <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- School Announcements Widget -->
            <div class="card-panel">
                <h2 style="font-size: 1.2rem; font-weight: 800; color: var(--teacher-dark); margin-bottom: 20px; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-bullhorn" style="color: #059669;"></i> Notice Board
                </h2>
                <?php if ($notices && $notices->num_rows > 0): ?>
                    <?php while ($n = $notices->fetch_assoc()): ?>
                        <div class="notice-item">
                            <div class="notice-title"><?= htmlspecialchars($n['title']) ?></div>
                            <div class="notice-date"><i class="far fa-clock"></i> <?= date('M d, Y', strtotime($n['created_at'])) ?></div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div style="text-align: center; padding: 25px; color: #94a3b8; font-weight: 600;">No announcements posted yet.</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Parent Feedback on Weekly Reports -->
        <div class="card-panel" style="margin-top: 24px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 18px;">
                <h2 style="font-size: 1.2rem; font-weight: 800; color: var(--teacher-dark); margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-comments" style="color: #2563eb;"></i> Recent Parent Feedback on Weekly Reports
                </h2>
                <a href="weekly_progress" style="font-size: 0.84rem; font-weight: 700; color: var(--teacher-purple); text-decoration: none;">
                    Open Weekly Progress <i class="fas fa-arrow-right"></i>
                </a>
            </div>
            <?php if (empty($recent_parent_feedbacks)): ?>
                <div style="text-align: center; padding: 24px; color: #94a3b8; font-weight: 600;">
                    No parent feedback submitted yet on weekly reports.
                </div>
            <?php else: ?>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px;">
                    <?php foreach ($recent_parent_feedbacks as $fb):
                        $fbText = trim((string) ($fb['parent_feedback'] ?? '')) !== ''
                            ? $fb['parent_feedback']
                            : ($fb['parent_note'] ?? '');
                        $fbTime = $fb['parent_feedback_at'] ?: ($fb['parent_task_completed_at'] ?: $fb['entry_date']);
                    ?>
                        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-left: 4px solid #2563eb; border-radius: 14px; padding: 14px 16px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
                                <strong style="color: #0f172a; font-size: 0.94rem;">
                                    <?= htmlspecialchars($fb['student_name']) ?>
                                    <span style="font-size: 0.72rem; font-weight: 700; background: #ede9fe; color: #5b21b6; padding: 2px 8px; border-radius: 50px; margin-left: 4px;">
                                        <?= htmlspecialchars($fb['academic_group'] ?: 'Group A') ?>
                                    </span>
                                </strong>
                                <span style="font-size: 0.74rem; color: #64748b; font-weight: 600;">
                                    <?= date('d M Y', strtotime($fbTime)) ?>
                                </span>
                            </div>
                            <div style="font-size: 0.86rem; color: #334155; line-height: 1.5; margin-bottom: 6px;">
                                "<?= nl2br(htmlspecialchars($fbText)) ?>"
                            </div>
                            <div style="font-size: 0.76rem; color: #64748b; font-weight: 600;">
                                <i class="fas fa-user-friends" style="color: #2563eb;"></i>
                                <?= htmlspecialchars($fb['parent_name']) ?> &bull; Report: <?= date('d M Y', strtotime($fb['entry_date'])) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <?php if (!$all_docs_uploaded): ?>
    <!-- Mandatory Documents PDF Popup (Displays on every login/dashboard open until all 3 PDFs are uploaded) -->
    <div id="eduDocRequiredModal" style="position: fixed; inset: 0; background: rgba(15, 23, 42, 0.72); backdrop-filter: blur(6px); z-index: 99999; display: flex; align-items: center; justify-content: center; padding: 16px;">
        <div style="background: #ffffff; border-radius: 26px; padding: 30px; width: 100%; max-width: 480px; box-shadow: 0 25px 60px rgba(0,0,0,0.35); border: 1px solid #e2e8f0; position: relative;">
            <button type="button" onclick="document.getElementById('eduDocRequiredModal').style.display='none'" aria-label="Close" style="position: absolute; top: 16px; right: 16px; background: #f1f5f9; border: none; width: 34px; height: 34px; border-radius: 50%; cursor: pointer; color: #64748b; font-size: 1rem;">
                <i class="fas fa-times"></i>
            </button>

            <div style="width: 58px; height: 58px; border-radius: 18px; background: #fef3c7; color: #d97706; display: flex; align-items: center; justify-content: center; font-size: 1.6rem; margin-bottom: 16px;">
                <i class="fas fa-file-upload"></i>
            </div>

            <h2 style="margin: 0 0 8px 0; font-size: 1.35rem; font-weight: 900; color: #0f172a;">Upload Your Required Documents</h2>
            <p style="margin: 0 0 14px 0; color: #475569; font-size: 0.9rem; line-height: 1.55; font-weight: 500;">
                Please complete your mandatory faculty PDF uploads. This reminder will appear until all required documents are uploaded:
            </p>

            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; padding: 14px; margin-bottom: 18px; display: flex; flex-direction: column; gap: 8px; font-size: 0.85rem; font-weight: 700;">
                <div style="display:flex; justify-content:space-between; align-items:center;">
                    <span>1. Combined Edu (10th, 12th, Grad) + Aadhaar PDF</span>
                    <span style="color: <?= $has_edu_pdf ? '#16a34a' : '#d97706' ?>;"><?= $has_edu_pdf ? 'Done' : 'Pending' ?></span>
                </div>
                <div style="display:flex; justify-content:space-between; align-items:center;">
                    <span>2. Resume / CV PDF</span>
                    <span style="color: <?= $has_resume_pdf ? '#16a34a' : '#d97706' ?>;"><?= $has_resume_pdf ? 'Done' : 'Pending' ?></span>
                </div>
                <div style="display:flex; justify-content:space-between; align-items:center;">
                    <span>3. Separate Bank Passbook PDF</span>
                    <span style="color: <?= $has_passbook_pdf ? '#16a34a' : '#d97706' ?>;"><?= $has_passbook_pdf ? 'Done' : 'Pending' ?></span>
                </div>
            </div>

            <div style="display: flex; gap: 10px;">
                <a href="documents" style="flex: 1; background: linear-gradient(135deg, #7c3aed, #4c1d95); color: #ffffff; text-decoration: none; padding: 13px; border-radius: 12px; font-weight: 800; font-size: 0.94rem; text-align: center;">
                    <i class="fas fa-folder-open"></i> Go to Upload Documents
                </a>
                <button type="button" onclick="document.getElementById('eduDocRequiredModal').style.display='none'" style="background: #f1f5f9; color: #475569; border: none; padding: 13px 18px; border-radius: 12px; font-weight: 700; cursor: pointer;">
                    Later
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>
</body>
</html>
