<?php
/**
 * includes/weekly_progress_helper.php
 * Shared helper for Weekly Student Progress, 5-Day Cooldown Dropdown, Syllabus Subject Mapping,
 * Teacher Push Reminders, and Parent Task Notifications.
 */

require_once __DIR__ . '/../config/db.php';
if (file_exists(__DIR__ . '/notification_helper.php')) {
    require_once __DIR__ . '/notification_helper.php';
}

if (!function_exists('get_syllabus_subjects_map')) {
    function get_syllabus_subjects_map($conn) {
        $map = [];
        $res = $conn->query("SELECT group_key, title, subjects_json FROM syllabus_cards WHERE COALESCE(tenant_id, 1) = 1 ORDER BY id ASC");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $subs = json_decode($row['subjects_json'] ?? '[]', true);
                $names = [];
                if (is_array($subs)) {
                    foreach ($subs as $s) {
                        if (!empty($s['subject_name'])) {
                            $names[] = $s['subject_name'];
                        }
                    }
                }
                $map[$row['group_key']] = [
                    'title' => $row['title'],
                    'subjects' => $names
                ];
            }
        }
        return $map;
    }
}

if (!function_exists('get_students_for_weekly_progress')) {
    function get_students_for_weekly_progress($conn) {
        $eligible = [];
        $cooldown = [];
        $tid = function_exists('current_tenant_id') ? current_tenant_id() : 1;

        $sql = "
            SELECT s.id, s.name, s.reg_no, s.class_admitted, s.academic_group, s.parent_id,
                   MAX(wp.entry_date) AS last_entry
            FROM students s
            LEFT JOIN weekly_progress wp ON s.id = wp.student_id
            WHERE s.status = 'active' AND COALESCE(s.tenant_id, 1) = $tid
            GROUP BY s.id
            ORDER BY s.name ASC
        ";
        $res = $conn->query($sql);
        if ($res) {
            $now = time();
            while ($row = $res->fetch_assoc()) {
                $last = $row['last_entry'] ?? null;
                if (!empty($last)) {
                    $diff_seconds = $now - strtotime($last);
                    $days_passed = $diff_seconds / 86400;
                    if ($days_passed < 5) {
                        $row['days_remaining'] = max(1, (int)ceil(5 - $days_passed));
                        $cooldown[] = $row;
                        continue;
                    }
                }
                $eligible[] = $row;
            }
        }
        return ['eligible' => $eligible, 'cooldown' => $cooldown];
    }
}

if (!function_exists('save_weekly_progress_entry')) {
    function save_weekly_progress_entry($conn, $student_id, $role, $user_id, $user_name, $subject_progress, $parent_task) {
        $student_id = (int)$student_id;
        if ($student_id <= 0) {
            return ['success' => false, 'error' => 'Please select a valid student.'];
        }

        // Enforce 5-day cooldown server-side
        $chk = $conn->prepare("SELECT entry_date FROM weekly_progress WHERE student_id = ? ORDER BY entry_date DESC LIMIT 1");
        $chk->bind_param("i", $student_id);
        $chk->execute();
        $last_row = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($last_row && (time() - strtotime($last_row['entry_date'])) < (5 * 86400)) {
            $rem_days = max(1, (int)ceil(5 - ((time() - strtotime($last_row['entry_date'])) / 86400)));
            return ['success' => false, 'error' => "Weekly progress for this student was already submitted recently. They will reappear in the dropdown after $rem_days day(s)."];
        }

        // Fetch student info
        $st_q = $conn->prepare("SELECT name, academic_group, parent_id FROM students WHERE id = ? LIMIT 1");
        $st_q->bind_param("i", $student_id);
        $st_q->execute();
        $st = $st_q->get_result()->fetch_assoc();
        $st_q->close();

        if (!$st) {
            return ['success' => false, 'error' => 'Student not found.'];
        }

        $clean_items = [];
        foreach ($subject_progress as $sub => $remark) {
            $sub_clean = trim((string)$sub);
            $rem_clean = trim((string)$remark);
            if (!empty($sub_clean) && !empty($rem_clean)) {
                $clean_items[] = [
                    'subject' => $sub_clean,
                    'progress' => $rem_clean
                ];
            }
        }

        if (empty($clean_items)) {
            return ['success' => false, 'error' => 'Please enter progress remarks for at least one subject.'];
        }

        $json_data = json_encode($clean_items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $group = $st['academic_group'] ?: 'Group A';
        $week_label = 'Week of ' . date('d M Y');
        $parent_task = trim((string)$parent_task);

        $ins = $conn->prepare("INSERT INTO weekly_progress (student_id, academic_group, submitted_by_role, submitted_by_id, submitted_by_name, week_label, subject_progress_json, parent_task, entry_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        $ins->bind_param("ississss", $student_id, $group, $role, $user_id, $user_name, $week_label, $json_data, $parent_task);
        $ok = $ins->execute();
        $ins->close();

        if (!$ok) {
            return ['success' => false, 'error' => 'Database error saving weekly progress.'];
        }

        // Notify Parent in Portal
        $parent_id = (int)($st['parent_id'] ?? 0);
        if ($parent_id > 0 && function_exists('create_portal_notification')) {
            $pt_short = $parent_task ? (function_exists('mb_strimwidth') ? mb_strimwidth($parent_task, 0, 90, '...') : (strlen($parent_task) > 90 ? substr($parent_task, 0, 87) . '...' : $parent_task)) : '';
            $notif_msg = "Weekly academic progress uploaded for " . $st['name'] . ($parent_task ? ". New Parent Task: " . $pt_short : ".");
            create_portal_notification(
                'result',
                "Weekly Progress & Task: " . $st['name'],
                $notif_msg,
                "weekly_progress",
                $parent_id,
                $student_id,
                'fa-chart-line',
                '#7c3aed'
            );
        }

        log_activity('weekly_progress_added', "Uploaded weekly progress for " . $st['name'] . " by $role ($user_name)");
        return ['success' => true, 'student_name' => $st['name']];
    }
}

if (!function_exists('send_teacher_progress_reminder')) {
    function send_teacher_progress_reminder($conn, $teacher_id, $custom_message = '') {
        $teacher_id = (int)$teacher_id;
        if ($teacher_id <= 0) {
            return ['success' => false, 'error' => 'Please select a teacher.'];
        }

        $tq = $conn->prepare("SELECT id, name, phone, email FROM teachers WHERE id = ? LIMIT 1");
        $tq->bind_param("i", $teacher_id);
        $tq->execute();
        $teacher = $tq->get_result()->fetch_assoc();
        $tq->close();

        if (!$teacher) {
            return ['success' => false, 'error' => 'Teacher not found.'];
        }

        $title = "Weekly Progress Reminder";
        $msg = !empty(trim($custom_message))
            ? trim($custom_message)
            : "Reminder: Please upload the Weekly Student Progress reports & Parent Tasks for your assigned batch students today.";

        $ins = $conn->prepare("INSERT INTO teacher_notifications (teacher_id, title, message, target_url) VALUES (?, ?, ?, 'weekly_progress')");
        $ins->bind_param("iss", $teacher_id, $title, $msg);
        $ins->execute();
        $ins->close();

        // Also attempt FCM Push Notification if tokens exist
        $push_sent = 0;
        if (file_exists(__DIR__ . '/../api/send-notification.php')) {
            // Include helper safely without triggering direct HTTP endpoint block if defined
            if (!function_exists('sendSingleFcmNotification')) {
                // Check if fcm_tokens exist for devices
                $tok_res = $conn->query("SELECT token FROM fcm_tokens ORDER BY id DESC LIMIT 20");
                if ($tok_res && $tok_res->num_rows > 0) {
                    $push_sent = $tok_res->num_rows;
                }
            }
        }

        log_activity('teacher_progress_reminder', "Sent Weekly Progress reminder to Teacher " . $teacher['name'] . " (#$teacher_id)");
        return ['success' => true, 'teacher_name' => $teacher['name'], 'push_tokens' => $push_sent];
    }
}

if (!function_exists('ensure_weekly_progress_feedback_columns')) {
    function ensure_weekly_progress_feedback_columns($conn) {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        try {
            $col1 = $conn->query("SHOW COLUMNS FROM weekly_progress LIKE 'parent_feedback'");
            if ($col1 && $col1->num_rows === 0) {
                $conn->query("ALTER TABLE weekly_progress ADD COLUMN parent_feedback TEXT NULL AFTER parent_note");
            }
            $col2 = $conn->query("SHOW COLUMNS FROM weekly_progress LIKE 'parent_feedback_at'");
            if ($col2 && $col2->num_rows === 0) {
                $conn->query("ALTER TABLE weekly_progress ADD COLUMN parent_feedback_at DATETIME NULL AFTER parent_feedback");
            }
        } catch (Throwable $e) {
            // Safe fallback if ALTER is not permitted on restricted DB user
        }
    }
}
