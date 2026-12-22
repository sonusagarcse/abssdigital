<?php
// admin/weekly_progress.php - Admin Weekly Student Progress Upload & Teacher Push Reminder
require_once 'includes/auth.php';
require_once __DIR__ . '/../includes/weekly_progress_helper.php';

$msg = '';
$err = '';

// 1. Handle Submit Weekly Progress
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_weekly_progress'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch. Please refresh and try again.";
    } else {
        $student_id = (int)($_POST['student_id'] ?? 0);
        $subject_progress = $_POST['subject_progress'] ?? [];
        $parent_task = trim($_POST['parent_task'] ?? '');
        $admin_id = (int)($_SESSION['admin_id'] ?? 1);
        $admin_name = $_SESSION['admin_username'] ?? 'Admin';

        $res = save_weekly_progress_entry($conn, $student_id, 'admin', $admin_id, $admin_name, $subject_progress, $parent_task);
        if ($res['success']) {
            $msg = "Weekly progress & parent task saved for <strong>" . htmlspecialchars($res['student_name']) . "</strong>! They will reappear in the dropdown after 5 days.";
        } else {
            $err = $res['error'];
        }
    }
}

// 2. Handle Send Reminder Notification to Particular Teacher
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_teacher_reminder'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch. Please refresh and try again.";
    } else {
        $tid = (int)($_POST['teacher_id'] ?? 0);
        $custom_msg = trim($_POST['reminder_message'] ?? '');
        $rem = send_teacher_progress_reminder($conn, $tid, $custom_msg);
        if ($rem['success']) {
            $msg = "Reminder notification sent to <strong>" . htmlspecialchars($rem['teacher_name']) . "</strong>!";
        } else {
            $err = $rem['error'];
        }
    }
}

$syllabus_map = get_syllabus_subjects_map($conn);
$student_lists = get_students_for_weekly_progress($conn);
$eligible_students = $student_lists['eligible'];
$cooldown_students = $student_lists['cooldown'];

$tid_wp = function_exists('current_tenant_id') ? current_tenant_id() : 1;
$teachers_res = $conn->query("SELECT id, name, department, designation FROM teachers WHERE status = 'active' AND COALESCE(tenant_id, 1) = $tid_wp ORDER BY name ASC");
$teachers_list = $teachers_res ? $teachers_res->fetch_all(MYSQLI_ASSOC) : [];

$recent_res = $conn->query("
    SELECT wp.*, s.name AS student_name, s.reg_no, s.class_admitted
    FROM weekly_progress wp
    JOIN students s ON wp.student_id = s.id
    WHERE COALESCE(s.tenant_id, 1) = $tid_wp
    ORDER BY wp.entry_date DESC, wp.id DESC
    LIMIT 30
");
$recent_entries = $recent_res ? $recent_res->fetch_all(MYSQLI_ASSOC) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Weekly Student Progress | ABSS Admin</title>
    <?php include 'includes/head_css.php'; ?>
    <style>
        .wp-grid { display: grid; grid-template-columns: 1.45fr 1fr; gap: 24px; align-items: start; margin-bottom: 26px; }
        .wp-card { background: #ffffff; border-radius: 22px; padding: 24px; border: 1px solid #e2e8f0; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.03); }
        .sub-progress-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; padding: 14px; margin-bottom: 12px; }
        .sub-progress-box label { display: block; font-size: 0.84rem; font-weight: 800; color: #0f172a; margin-bottom: 6px; }
        .sub-progress-box textarea { width: 100%; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-family: inherit; font-size: 0.88rem; box-sizing: border-box; resize: vertical; }
        .badge-task-done { background: #dcfce7; color: #15803d; padding: 4px 10px; border-radius: 50px; font-size: 0.74rem; font-weight: 800; }
        .badge-task-pending { background: #fef3c7; color: #b45309; padding: 4px 10px; border-radius: 50px; font-size: 0.74rem; font-weight: 800; }
        @media (max-width: 992px) { .wp-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <header style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; flex-wrap:wrap; gap:14px;">
            <div>
                <h1 style="margin:0 0 4px 0;"><i class="fas fa-chart-line" style="color:#7c3aed;"></i> Weekly Student Progress &amp; Parent Tasks</h1>
                <p style="margin:0; color:#64748b;">Select a student, auto-load their group syllabus subjects, submit weekly progress &amp; assign parent tasks (5-day cooldown per student).</p>
            </div>
            <a href="syllabus" class="btn-glass" style="text-decoration:none;"><i class="fas fa-book-open"></i> Manage Group Syllabus</a>
        </header>

        <?php if ($msg): ?>
            <div style="background:#f0fdf4; border:1px solid #86efac; color:#166534; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700;">
                <i class="fas fa-check-circle"></i> <?php echo $msg; ?>
            </div>
        <?php endif; ?>
        <?php if ($err): ?>
            <div style="background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700;">
                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($err); ?>
            </div>
        <?php endif; ?>

        <div class="wp-grid">
            <!-- LEFT: UPLOAD WEEKLY PROGRESS -->
            <div class="wp-card">
                <h2 style="margin:0 0 16px 0; font-size:1.15rem;"><i class="fas fa-user-edit" style="color:#2563eb;"></i> Upload Weekly Progress</h2>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">

                    <div class="portal-input-group" style="margin-bottom:16px;">
                        <label>Select Eligible Student <small style="color:#64748b; font-weight:600;">(<?php echo count($eligible_students); ?> ready • <?php echo count($cooldown_students); ?> in 5-day cooldown)</small></label>
                        <select name="student_id" id="studentSelect" required onchange="loadStudentSubjects()">
                            <option value="">-- Choose Student --</option>
                            <?php foreach ($eligible_students as $st): ?>
                                <option value="<?php echo (int)$st['id']; ?>" data-group="<?php echo htmlspecialchars($st['academic_group'] ?: 'Group A'); ?>">
                                    <?php echo htmlspecialchars($st['name']); ?> (<?php echo htmlspecialchars($st['reg_no'] ?: 'N/A'); ?>) — <?php echo htmlspecialchars($st['academic_group'] ?: 'Group A'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div id="groupInfoBanner" style="display:none; background:#eff6ff; border:1px solid #bfdbfe; color:#1e3a8a; padding:10px 14px; border-radius:12px; font-size:0.84rem; font-weight:800; margin-bottom:16px;">
                        <i class="fas fa-layer-group"></i> <span id="groupInfoText"></span>
                    </div>

                    <div id="subjectsContainer" style="margin-bottom:16px;">
                        <div style="background:#f8fafc; border:1.5px dashed #cbd5e1; border-radius:14px; padding:24px; text-align:center; color:#64748b; font-weight:600;">
                            Select a student above to automatically load subjects from their Syllabus Group.
                        </div>
                    </div>

                    <div class="portal-input-group" style="margin-bottom:18px;">
                        <label><i class="fas fa-tasks" style="color:#ea580c;"></i> Parent Task to Complete at Home <small style="color:#64748b;">(shown in Parent Login)</small></label>
                        <textarea name="parent_task" rows="2" placeholder="e.g. Ensure daily 30-min Maths table revision and check OMR practice sheet..."></textarea>
                    </div>

                    <button type="submit" name="submit_weekly_progress" class="btn-portal w-100" style="width:100%; justify-content:center;" <?php echo empty($eligible_students) ? 'disabled' : ''; ?>>
                        <i class="fas fa-paper-plane"></i> Submit Weekly Progress &amp; Notify Parent
                    </button>
                </form>
            </div>

            <!-- RIGHT: SEND REMINDER TO PARTICULAR TEACHER + COOLDOWN LIST -->
            <div style="display:flex; flex-direction:column; gap:20px;">
                <div class="wp-card" style="border-left:4px solid #ea580c;">
                    <h2 style="margin:0 0 8px 0; font-size:1.12rem;"><i class="fas fa-bell" style="color:#ea580c;"></i> Remind Particular Teacher</h2>
                    <p style="margin:0 0 16px 0; font-size:0.84rem; color:#64748b;">Send an instant push/portal reminder to a specific teacher to upload weekly student progress.</p>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        <div class="portal-input-group" style="margin-bottom:12px;">
                            <label>Select Teacher *</label>
                            <select name="teacher_id" required>
                                <option value="">-- Select Teacher --</option>
                                <?php foreach ($teachers_list as $t): ?>
                                    <option value="<?php echo (int)$t['id']; ?>">
                                        <?php echo htmlspecialchars($t['name']); ?> (<?php echo htmlspecialchars($t['department'] ?: 'Faculty'); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="portal-input-group" style="margin-bottom:14px;">
                            <label>Reminder Message <small style="color:#64748b;">(optional)</small></label>
                            <textarea name="reminder_message" rows="2" placeholder="Please submit this week's student progress & parent tasks before 5 PM today."></textarea>
                        </div>
                        <button type="submit" name="send_teacher_reminder" class="btn-portal w-100" style="width:100%; justify-content:center; background:linear-gradient(135deg,#ea580c,#c2410c);">
                            <i class="fas fa-paper-plane"></i> Send Reminder Push Notification
                        </button>
                    </form>
                </div>

                <div class="wp-card">
                    <h3 style="margin:0 0 12px 0; font-size:1.02rem;"><i class="fas fa-hourglass-half" style="color:#2563eb;"></i> Students in 5-Day Cooldown (<?php echo count($cooldown_students); ?>)</h3>
                    <?php if (empty($cooldown_students)): ?>
                        <p style="margin:0; font-size:0.84rem; color:#64748b;">All active students are currently eligible for weekly progress entry.</p>
                    <?php else: ?>
                        <div style="max-height:220px; overflow-y:auto; display:flex; flex-direction:column; gap:8px;">
                            <?php foreach ($cooldown_students as $cd): ?>
                                <div style="display:flex; justify-content:space-between; align-items:center; background:#f8fafc; padding:8px 12px; border-radius:10px; font-size:0.82rem;">
                                    <strong style="color:#0f172a;"><?php echo htmlspecialchars($cd['name']); ?></strong>
                                    <span style="background:#e0f2fe; color:#0369a1; padding:2px 8px; border-radius:50px; font-weight:800; font-size:0.72rem;">Returns in <?php echo (int)$cd['days_remaining']; ?>d</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- RECENT PROGRESS & PARENT TASK COMPLETION TABLE -->
        <div class="wp-card">
            <h2 style="margin:0 0 18px 0; font-size:1.15rem;">Recent Weekly Progress &amp; Parent Task Status</h2>
            <div style="overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse; min-width:780px;">
                    <thead>
                        <tr style="border-bottom:2px solid #f1f5f9; text-align:left; font-size:0.74rem; text-transform:uppercase; color:#64748b;">
                            <th style="padding:10px;">Student &amp; Group</th>
                            <th style="padding:10px;">Subject Progress</th>
                            <th style="padding:10px;">Assigned Parent Task</th>
                            <th style="padding:10px;">Parent Status</th>
                            <th style="padding:10px;">Submitted By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recent_entries)): ?>
                            <tr><td colspan="5" style="text-align:center; padding:35px; color:#64748b;">No weekly progress entries submitted yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recent_entries as $re): 
                                $subs = json_decode($re['subject_progress_json'], true) ?: [];
                            ?>
                            <tr style="border-bottom:1px solid #f1f5f9; vertical-align:top;">
                                <td style="padding:12px 10px;">
                                    <strong style="color:#0f172a; display:block;"><?php echo htmlspecialchars($re['student_name']); ?></strong>
                                    <small style="color:#2563eb; font-weight:700;"><?php echo htmlspecialchars($re['academic_group']); ?></small>
                                    <div style="font-size:0.72rem; color:#64748b;"><?php echo date('d M Y', strtotime($re['entry_date'])); ?></div>
                                </td>
                                <td style="padding:12px 10px; font-size:0.82rem;">
                                    <?php foreach ($subs as $sb): ?>
                                        <div style="margin-bottom:4px;"><strong><?php echo htmlspecialchars($sb['subject']); ?>:</strong> <?php echo htmlspecialchars($sb['progress']); ?></div>
                                    <?php endforeach; ?>
                                </td>
                                <td style="padding:12px 10px; font-size:0.82rem; color:#334155;">
                                    <?php echo !empty($re['parent_task']) ? htmlspecialchars($re['parent_task']) : '<span style="color:#94a3b8;">No task assigned</span>'; ?>
                                    <?php if (!empty($re['parent_note'])): ?>
                                        <div style="margin-top:4px; font-size:0.76rem; color:#16a34a;"><em>Parent Note: <?php echo htmlspecialchars($re['parent_note']); ?></em></div>
                                    <?php endif; ?>
                                </td>
                                <td style="padding:12px 10px; white-space:nowrap;">
                                    <?php if (empty($re['parent_task'])): ?>
                                        <span style="color:#94a3b8; font-size:0.78rem;">-</span>
                                    <?php elseif ((int)$re['parent_task_completed'] === 1): ?>
                                        <span class="badge-task-done"><i class="fas fa-check-circle"></i> Completed</span>
                                    <?php else: ?>
                                        <span class="badge-task-pending"><i class="fas fa-clock"></i> Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding:12px 10px; font-size:0.8rem; color:#475569;">
                                    <?php echo htmlspecialchars($re['submitted_by_name']); ?> (<?php echo ucfirst($re['submitted_by_role']); ?>)
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <script>
        const SYLLABUS_MAP = <?php echo json_encode($syllabus_map); ?>;
        function loadStudentSubjects() {
            var sel = document.getElementById('studentSelect');
            var opt = sel.options[sel.selectedIndex];
            var container = document.getElementById('subjectsContainer');
            var banner = document.getElementById('groupInfoBanner');
            var bannerTxt = document.getElementById('groupInfoText');

            if (!opt || !opt.value) {
                banner.style.display = 'none';
                container.innerHTML = '<div style="background:#f8fafc; border:1.5px dashed #cbd5e1; border-radius:14px; padding:24px; text-align:center; color:#64748b; font-weight:600;">Select a student above to automatically load subjects from their Syllabus Group.</div>';
                return;
            }

            var groupKey = opt.getAttribute('data-group') || 'Group A';
            var groupData = SYLLABUS_MAP[groupKey] || Object.values(SYLLABUS_MAP)[0] || { title: groupKey, subjects: ['Mathematics', 'Mental Ability', 'Language'] };
            var subjects = (groupData.subjects && groupData.subjects.length) ? groupData.subjects : ['Mathematics', 'Mental Ability', 'Language'];

            banner.style.display = 'block';
            bannerTxt.textContent = 'Syllabus Group: ' + groupKey + ' (' + subjects.length + ' Subjects Loaded)';

            var html = '';
            subjects.forEach(function(sub) {
                html += '<div class="sub-progress-box">'
                    + '<label><i class="fas fa-book" style="color:#2563eb;"></i> ' + escapeHtml(sub) + '</label>'
                    + '<textarea name="subject_progress[' + escapeHtml(sub) + ']" rows="2" placeholder="Write weekly progress, strengths &amp; areas to improve for ' + escapeHtml(sub) + '..." required></textarea>'
                    + '</div>';
            });
            container.innerHTML = html;
        }
        function escapeHtml(str) {
            return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }
    </script>
</body>
</html>
