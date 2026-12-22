<?php
// teacher/weekly_progress.php - Teacher Weekly Student Progress Upload & Admin Reminders
require_once 'includes/auth.php';
require_once __DIR__ . '/../includes/weekly_progress_helper.php';

$teacher_id = (int)$_SESSION['teacher_id'];
$teacher_name = $_SESSION['teacher_name'] ?? 'Faculty Member';
$msg = '';
$err = '';

// Mark teacher notification as read
if (isset($_GET['read_notif'])) {
    $nid = (int)$_GET['read_notif'];
    $rn = $conn->prepare("UPDATE teacher_notifications SET is_read = 1 WHERE id = ? AND teacher_id = ?");
    $rn->bind_param("ii", $nid, $teacher_id);
    $rn->execute();
    $rn->close();
    header("Location: weekly_progress");
    exit();
}

// Handle Submit Weekly Progress
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_weekly_progress'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch. Please refresh and try again.";
    } else {
        $student_id = (int)($_POST['student_id'] ?? 0);
        $subject_progress = $_POST['subject_progress'] ?? [];
        $parent_task = trim($_POST['parent_task'] ?? '');

        $res = save_weekly_progress_entry($conn, $student_id, 'teacher', $teacher_id, $teacher_name, $subject_progress, $parent_task);
        if ($res['success']) {
            $msg = "Weekly progress uploaded for <strong>" . htmlspecialchars($res['student_name']) . "</strong>! Student removed from dropdown for 5 days.";
        } else {
            $err = $res['error'];
        }
    }
}

$syllabus_map = get_syllabus_subjects_map($conn);
$student_lists = get_students_for_weekly_progress($conn);
$eligible_students = $student_lists['eligible'];
$cooldown_students = $student_lists['cooldown'];

// Fetch latest previous weekly report per eligible student for 1-line subject reference
$prev_reports_map = [];
$eligible_ids = array_values(array_filter(array_map(static fn ($s) => (int) ($s['id'] ?? 0), $eligible_students)));
if (!empty($eligible_ids)) {
    $ids_csv = implode(',', $eligible_ids);
    $prev_sql = "
        SELECT wp.student_id, wp.entry_date, wp.subject_progress_json
        FROM weekly_progress wp
        INNER JOIN (
            SELECT student_id, MAX(id) AS max_id
            FROM weekly_progress
            WHERE student_id IN ($ids_csv)
            GROUP BY student_id
        ) latest ON wp.id = latest.max_id
    ";
    $prev_res = $conn->query($prev_sql);
    if ($prev_res) {
        while ($pr = $prev_res->fetch_assoc()) {
            $subjects_map = [];
            $decoded = json_decode($pr['subject_progress_json'] ?? '[]', true);
            if (is_array($decoded)) {
                foreach ($decoded as $item) {
                    if (!empty($item['subject'])) {
                        $subjects_map[strtolower(trim((string) $item['subject']))] = trim((string) ($item['progress'] ?? ''));
                    }
                }
            }
            $prev_reports_map[(int) $pr['student_id']] = [
                'entry_date' => !empty($pr['entry_date']) ? date('d M Y', strtotime($pr['entry_date'])) : '',
                'subjects' => $subjects_map,
            ];
        }
    }
}

// Unread reminders for this teacher
$rem_stmt = $conn->prepare("SELECT * FROM teacher_notifications WHERE teacher_id = ? AND is_read = 0 ORDER BY created_at DESC");
$rem_stmt->bind_param("i", $teacher_id);
$rem_stmt->execute();
$reminders = $rem_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$rem_stmt->close();

$recent_res = $conn->query("
    SELECT wp.*, s.name AS student_name, s.reg_no
    FROM weekly_progress wp
    JOIN students s ON wp.student_id = s.id
    ORDER BY wp.entry_date DESC, wp.id DESC
    LIMIT 20
");
$recent_entries = $recent_res ? $recent_res->fetch_all(MYSQLI_ASSOC) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Weekly Student Progress | ABSS Teacher Portal</title>
    <?php include 'includes/head_css.php'; ?>
    <style>
        .sub-progress-box { background: #f8fafc; border: 1px solid #ede9fe; border-radius: 14px; padding: 14px; margin-bottom: 12px; }
        .sub-progress-box label { display: block; font-size: 0.84rem; font-weight: 800; color: #1e1b4b; margin-bottom: 6px; }
        .sub-progress-box textarea { width: 100%; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-family: inherit; font-size: 0.88rem; box-sizing: border-box; resize: vertical; }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <header style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; flex-wrap:wrap; gap:14px;">
            <div>
                <h1 style="margin:0 0 4px 0;"><i class="fas fa-chart-line" style="color:var(--teacher-purple);"></i> Weekly Student Progress</h1>
                <p style="margin:0; color:#64748b;">Select student to auto-load subjects from their group syllabus &amp; assign parent tasks (reappears after 5 days).</p>
            </div>
        </header>

        <!-- Admin Reminder Alerts -->
        <?php foreach ($reminders as $rm): ?>
            <div style="background:#fff7ed; border:1.5px solid #fdba74; color:#9a3412; padding:14px 20px; border-radius:16px; margin-bottom:16px; display:flex; justify-content:space-between; align-items:center; gap:14px; flex-wrap:wrap;">
                <div>
                    <strong style="display:block; font-size:0.95rem;"><i class="fas fa-bell"></i> <?= htmlspecialchars($rm['title']) ?></strong>
                    <span style="font-size:0.88rem;"><?= htmlspecialchars($rm['message']) ?></span>
                </div>
                <a href="?read_notif=<?= (int)$rm['id'] ?>" style="background:#ea580c; color:#fff; padding:6px 14px; border-radius:8px; text-decoration:none; font-size:0.78rem; font-weight:800;">Mark Read</a>
            </div>
        <?php endforeach; ?>

        <?php if ($msg): ?>
            <div style="background:#f0fdf4; border:1px solid #86efac; color:#166534; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700;">
                <i class="fas fa-check-circle"></i> <?= $msg ?>
            </div>
        <?php endif; ?>
        <?php if ($err): ?>
            <div style="background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700;">
                <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($err) ?>
            </div>
        <?php endif; ?>

        <div style="display:grid; grid-template-columns:1.5fr 1fr; gap:24px; align-items:start; margin-bottom:26px;" class="wp-teacher-grid">
            <div class="card-panel">
                <h2 style="margin:0 0 16px 0; font-size:1.15rem; color:var(--teacher-dark);">Submit Weekly Progress</h2>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= generate_csrf_token(); ?>">
                    <div style="margin-bottom:16px;">
                        <label style="display:block; font-size:0.84rem; font-weight:800; color:#334155; margin-bottom:6px;">
                            Select Student (<?= count($eligible_students) ?> Eligible)
                        </label>
                        <select name="student_id" id="studentSelect" required onchange="loadStudentSubjects()" style="width:100%; padding:12px; border:1.5px solid #cbd5e1; border-radius:12px; font-family:inherit; font-weight:700;">
                            <option value="">-- Choose Student --</option>
                            <?php foreach ($eligible_students as $st): ?>
                                <option value="<?= (int)$st['id'] ?>" data-group="<?= htmlspecialchars($st['academic_group'] ?: 'Group A') ?>">
                                    <?= htmlspecialchars($st['name']) ?> (<?= htmlspecialchars($st['reg_no'] ?: 'N/A') ?>) — <?= htmlspecialchars($st['academic_group'] ?: 'Group A') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div id="groupInfoBanner" style="display:none; background:#ede9fe; color:#5b21b6; padding:10px 14px; border-radius:12px; font-size:0.84rem; font-weight:800; margin-bottom:16px;">
                        <i class="fas fa-layer-group"></i> <span id="groupInfoText"></span>
                    </div>

                    <div id="subjectsContainer" style="margin-bottom:16px;">
                        <div style="background:#f8fafc; border:1.5px dashed #cbd5e1; border-radius:14px; padding:24px; text-align:center; color:#64748b; font-weight:600;">
                            Select a student to load subjects from their group syllabus.
                        </div>
                    </div>

                    <div style="margin-bottom:18px;">
                        <label style="display:block; font-size:0.84rem; font-weight:800; color:#334155; margin-bottom:6px;">
                            <i class="fas fa-tasks" style="color:#ea580c;"></i> Parent Task to Complete
                        </label>
                        <textarea name="parent_task" rows="2" placeholder="Assign a home/study task for parent to complete..." style="width:100%; padding:10px 12px; border:1.5px solid #cbd5e1; border-radius:12px; font-family:inherit; box-sizing:border-box;"></textarea>
                    </div>

                    <button type="submit" name="submit_weekly_progress" style="width:100%; background:linear-gradient(135deg,var(--teacher-purple),var(--teacher-dark)); color:#fff; border:none; padding:13px; border-radius:12px; font-weight:800; font-size:0.95rem; cursor:pointer;" <?= empty($eligible_students) ? 'disabled' : '' ?>>
                        <i class="fas fa-paper-plane"></i> Submit Progress &amp; Notify Parent
                    </button>
                </form>
            </div>

            <div class="card-panel">
                <h3 style="margin:0 0 12px 0; font-size:1.05rem; color:var(--teacher-dark);"><i class="fas fa-hourglass-half" style="color:#7c3aed;"></i> 5-Day Cooldown (<?= count($cooldown_students) ?>)</h3>
                <?php if (empty($cooldown_students)): ?>
                    <p style="margin:0; font-size:0.84rem; color:#64748b;">All active students are currently available in the dropdown.</p>
                <?php else: ?>
                    <div style="max-height:360px; overflow-y:auto; display:flex; flex-direction:column; gap:8px;">
                        <?php foreach ($cooldown_students as $cd): ?>
                            <div style="display:flex; justify-content:space-between; align-items:center; background:#f8fafc; padding:9px 12px; border-radius:10px; font-size:0.82rem;">
                                <strong style="color:#0f172a;"><?= htmlspecialchars($cd['name']) ?></strong>
                                <span style="background:#ede9fe; color:#5b21b6; padding:2px 8px; border-radius:50px; font-weight:800; font-size:0.72rem;">In <?= (int)$cd['days_remaining'] ?>d</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card-panel">
            <h2 style="margin:0 0 16px 0; font-size:1.15rem; color:var(--teacher-dark);">Recent Submissions</h2>
            <div style="overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse; min-width:680px;">
                    <thead>
                        <tr style="border-bottom:2px solid #f1f5f9; text-align:left; font-size:0.74rem; text-transform:uppercase; color:#64748b;">
                            <th style="padding:10px;">Student</th>
                            <th style="padding:10px;">Subject Progress</th>
                            <th style="padding:10px;">Parent Task</th>
                            <th style="padding:10px;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_entries as $re): 
                            $subs = json_decode($re['subject_progress_json'], true) ?: [];
                        ?>
                        <tr style="border-bottom:1px solid #f1f5f9; vertical-align:top;">
                            <td style="padding:12px 10px;">
                                <strong style="color:#0f172a; display:block;"><?= htmlspecialchars($re['student_name']) ?></strong>
                                <small style="color:#7c3aed; font-weight:700;"><?= htmlspecialchars($re['academic_group']) ?></small>
                            </td>
                            <td style="padding:12px 10px; font-size:0.82rem;">
                                <?php foreach ($subs as $sb): ?>
                                    <div style="margin-bottom:4px;"><strong><?= htmlspecialchars($sb['subject']) ?>:</strong> <?= htmlspecialchars($sb['progress']) ?></div>
                                <?php endforeach; ?>
                            </td>
                            <td style="padding:12px 10px; font-size:0.82rem;"><?= !empty($re['parent_task']) ? htmlspecialchars($re['parent_task']) : '-' ?></td>
                            <td style="padding:12px 10px;">
                                <?php if (empty($re['parent_task'])): ?>
                                    -
                                <?php elseif ((int)$re['parent_task_completed'] === 1): ?>
                                    <span style="background:#dcfce7; color:#15803d; padding:4px 10px; border-radius:50px; font-size:0.74rem; font-weight:800;">Completed</span>
                                <?php else: ?>
                                    <span style="background:#fef3c7; color:#b45309; padding:4px 10px; border-radius:50px; font-size:0.74rem; font-weight:800;">Pending</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <style>@media (max-width: 992px) { .wp-teacher-grid { grid-template-columns: 1fr !important; } }</style>
    <script>
        const SYLLABUS_MAP = <?= json_encode($syllabus_map) ?>;
        const PREV_REPORTS_MAP = <?= json_encode($prev_reports_map) ?>;
        function loadStudentSubjects() {
            var sel = document.getElementById('studentSelect');
            var opt = sel.options[sel.selectedIndex];
            var container = document.getElementById('subjectsContainer');
            var banner = document.getElementById('groupInfoBanner');
            var bannerTxt = document.getElementById('groupInfoText');

            if (!opt || !opt.value) {
                banner.style.display = 'none';
                container.innerHTML = '<div style="background:#f8fafc; border:1.5px dashed #cbd5e1; border-radius:14px; padding:24px; text-align:center; color:#64748b; font-weight:600;">Select a student to load subjects from their group syllabus.</div>';
                return;
            }
            var groupKey = opt.getAttribute('data-group') || 'Group A';
            var groupData = SYLLABUS_MAP[groupKey] || Object.values(SYLLABUS_MAP)[0] || { title: groupKey, subjects: ['Mathematics', 'Mental Ability', 'Language'] };
            var subjects = (groupData.subjects && groupData.subjects.length) ? groupData.subjects : ['Mathematics', 'Mental Ability', 'Language'];
            var prevReport = PREV_REPORTS_MAP[String(opt.value)] || null;

            banner.style.display = 'block';
            bannerTxt.textContent = 'Syllabus Group: ' + groupKey + ' (' + subjects.length + ' Subjects Loaded)';

            var html = '';
            subjects.forEach(function(sub) {
                var subKey = String(sub).toLowerCase().trim();
                var prevText = (prevReport && prevReport.subjects && prevReport.subjects[subKey]) ? prevReport.subjects[subKey] : '';
                var prevHtml = '';
                if (prevText) {
                    var dateBadge = prevReport.entry_date ? ' (' + escapeHtml(prevReport.entry_date) + ')' : '';
                    prevHtml = '<div title="' + escapeHtml(prevText) + '" style="display:flex; align-items:center; gap:6px; font-size:0.78rem; color:#475569; background:#f8fafc; border-left:3px solid #7c3aed; padding:5px 9px; border-radius:6px; margin-bottom:7px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">'
                        + '<strong style="color:#5b21b6; flex-shrink:0;">Prev' + dateBadge + ':</strong>'
                        + '<span style="overflow:hidden; text-overflow:ellipsis;">' + escapeHtml(prevText) + '</span>'
                        + '</div>';
                }
                html += '<div class="sub-progress-box">'
                    + '<label><i class="fas fa-book" style="color:var(--teacher-purple);"></i> ' + escapeHtml(sub) + '</label>'
                    + prevHtml
                    + '<textarea name="subject_progress[' + escapeHtml(sub) + ']" rows="2" placeholder="Write weekly progress for ' + escapeHtml(sub) + '..." required></textarea>'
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
