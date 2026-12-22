<?php
/**
 * includes/branch_fcm_helper.php
 * Branch-isolated Firebase Cloud Messaging (FCM v1) & In-App Alert Dispatcher.
 * Uses the single global Firebase credentials (config/firebase.php) while strictly
 * targeting ONLY registered Parents and/or Teachers of the active branch (tenant_id).
 */

require_once __DIR__ . '/../config/firebase.php';

if (!function_exists('get_branch_fcm_stats')) {
    function get_branch_fcm_stats($conn, int $tenant_id): array
    {
        $tid = max(1, $tenant_id);
        $parent_count = 0;
        $teacher_count = 0;
        $parent_tokens = 0;
        $teacher_tokens = 0;

        $pq = $conn->prepare("SELECT COUNT(*) AS c FROM parents WHERE COALESCE(tenant_id, 1) = ?");
        if ($pq) {
            $pq->bind_param("i", $tid);
            $pq->execute();
            $parent_count = (int)($pq->get_result()->fetch_assoc()['c'] ?? 0);
            $pq->close();
        }

        $tq = $conn->prepare("SELECT COUNT(*) AS c FROM teachers WHERE status = 'active' AND COALESCE(tenant_id, 1) = ?");
        if ($tq) {
            $tq->bind_param("i", $tid);
            $tq->execute();
            $teacher_count = (int)($tq->get_result()->fetch_assoc()['c'] ?? 0);
            $tq->close();
        }

        $has_teacher_col = false;
        $cchk = @$conn->query("SHOW COLUMNS FROM fcm_tokens LIKE 'teacher_id'");
        if ($cchk && $cchk->num_rows > 0) $has_teacher_col = true;

        $pt_sql = "
            SELECT COUNT(DISTINCT ft.token) AS c
            FROM fcm_tokens ft
            WHERE COALESCE(ft.tenant_id, 1) = ?
              AND (
                  (ft.parent_id IS NOT NULL AND ft.parent_id IN (SELECT id FROM parents WHERE COALESCE(tenant_id, 1) = ?))
                  OR (ft.student_id IS NOT NULL AND ft.student_id IN (SELECT id FROM students WHERE COALESCE(tenant_id, 1) = ?))
                  " . ($has_teacher_col ? "OR (ft.user_role = 'parent' AND (ft.teacher_id IS NULL OR ft.teacher_id = 0))" : "") . "
              )
        ";
        $ptq = $conn->prepare($pt_sql);
        if ($ptq) {
            $ptq->bind_param("iii", $tid, $tid, $tid);
            $ptq->execute();
            $parent_tokens = (int)($ptq->get_result()->fetch_assoc()['c'] ?? 0);
            $ptq->close();
        }

        if ($has_teacher_col) {
            $tt_sql = "
                SELECT COUNT(DISTINCT ft.token) AS c
                FROM fcm_tokens ft
                WHERE COALESCE(ft.tenant_id, 1) = ?
                  AND (
                      (ft.teacher_id IS NOT NULL AND ft.teacher_id IN (SELECT id FROM teachers WHERE status = 'active' AND COALESCE(tenant_id, 1) = ?))
                      OR ft.user_role = 'teacher'
                  )
            ";
            $ttq = $conn->prepare($tt_sql);
            if ($ttq) {
                $ttq->bind_param("ii", $tid, $tid);
                $ttq->execute();
                $teacher_tokens = (int)($ttq->get_result()->fetch_assoc()['c'] ?? 0);
                $ttq->close();
            }
        }

        $sa = function_exists('getFirebaseServiceAccountData') ? getFirebaseServiceAccountData() : null;
        $fb_ready = !empty($sa['private_key']) && !empty($sa['client_email']) && !empty($sa['project_id']);

        return [
            'parent_count' => $parent_count,
            'teacher_count' => $teacher_count,
            'parent_tokens' => $parent_tokens,
            'teacher_tokens' => $teacher_tokens,
            'firebase_ready' => $fb_ready,
        ];
    }
}

if (!function_exists('get_branch_fcm_tokens')) {
    /**
     * Collect strictly branch-scoped FCM tokens for 'parents', 'teachers', or 'both'.
     * Returns array of ['id' => int, 'token' => string].
     */
    function get_branch_fcm_tokens($conn, int $tenant_id, string $audience = 'both'): array
    {
        $tid = max(1, $tenant_id);
        $audience = in_array($audience, ['parents', 'teachers', 'both'], true) ? $audience : 'both';

        $has_teacher_col = false;
        $cchk = @$conn->query("SHOW COLUMNS FROM fcm_tokens LIKE 'teacher_id'");
        if ($cchk && $cchk->num_rows > 0) $has_teacher_col = true;

        $conditions = [];
        $types = 'i';
        $params = [$tid];

        if ($audience === 'parents' || $audience === 'both') {
            $parent_cond = "(ft.parent_id IS NOT NULL AND ft.parent_id IN (SELECT id FROM parents WHERE COALESCE(tenant_id, 1) = ?))
                            OR (ft.student_id IS NOT NULL AND ft.student_id IN (SELECT id FROM students WHERE COALESCE(tenant_id, 1) = ?))";
            $types .= 'ii';
            $params[] = $tid;
            $params[] = $tid;
            if ($has_teacher_col) {
                $parent_cond .= " OR (ft.user_role = 'parent' AND (ft.teacher_id IS NULL OR ft.teacher_id = 0))";
            }
            $conditions[] = "($parent_cond)";
        }

        if ($has_teacher_col && ($audience === 'teachers' || $audience === 'both')) {
            $conditions[] = "((ft.teacher_id IS NOT NULL AND ft.teacher_id IN (SELECT id FROM teachers WHERE status = 'active' AND COALESCE(tenant_id, 1) = ?)) OR ft.user_role = 'teacher')";
            $types .= 'i';
            $params[] = $tid;
        }

        if (empty($conditions)) {
            return [];
        }

        $sql = "SELECT ft.id, ft.token FROM fcm_tokens ft
                WHERE COALESCE(ft.tenant_id, 1) = ?
                  AND (" . implode(' OR ', $conditions) . ")";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        $unique = [];
        while ($row = $res->fetch_assoc()) {
            $tok = trim((string)$row['token']);
            if ($tok !== '' && !isset($unique[$tok])) {
                $unique[$tok] = (int)$row['id'];
            }
        }
        $stmt->close();

        $out = [];
        foreach ($unique as $tok => $id) {
            $out[] = ['id' => $id, 'token' => $tok];
        }
        return $out;
    }
}

if (!function_exists('send_branch_firebase_push')) {
    /**
     * Dispatch a branch-isolated Firebase Push Notification (+ optional In-App Bell Alerts)
     * strictly to registered Parents and/or Teachers of the given tenant_id.
     */
    function send_branch_firebase_push(
        $conn,
        int $tenant_id,
        string $title,
        string $message,
        string $audience = 'both',
        string $url = '',
        string $branch_label = '',
        bool $send_inapp = true
    ): array {
        $tid = max(1, $tenant_id);
        $audience = in_array($audience, ['parents', 'teachers', 'both'], true) ? $audience : 'both';
        $push_title = trim($title);
        if ($branch_label !== '' && stripos($push_title, $branch_label) === false) {
            $push_title = "[$branch_label] $push_title";
        }

        $tokens_rows = get_branch_fcm_tokens($conn, $tid, $audience);
        $token_strings = array_column($tokens_rows, 'token');
        $token_id_map = [];
        foreach ($tokens_rows as $tr) {
            $token_id_map[$tr['token']] = $tr['id'];
        }

        $fcm_sent = 0;
        $fcm_failed = 0;
        $fcm_error = '';
        $removed_stale = 0;

        if (!empty($token_strings)) {
            $sa = function_exists('getFirebaseServiceAccountData') ? getFirebaseServiceAccountData() : null;
            if (!empty($sa['private_key']) && !empty($sa['client_email']) && !empty($sa['project_id'])) {
                $fcm_res = sendFcmMultiTargets(
                    $token_strings,
                    $push_title,
                    $message,
                    null,
                    $url !== '' ? $url : null,
                    'BranchAlert',
                    false
                );
                $fcm_sent = (int)($fcm_res['success_count'] ?? 0);
                $fcm_failed = (int)($fcm_res['failed_count'] ?? 0);
                $fcm_error = (string)($fcm_res['error'] ?? '');

                // Auto-clean unregistered/invalid tokens strictly for this branch
                $stale_ids = [];
                if (!empty($fcm_res['results']) && is_array($fcm_res['results'])) {
                    foreach ($fcm_res['results'] as $tok => $r) {
                        if (empty($r['success'])) {
                            $err_txt = strtoupper((string)($r['error'] ?? ''));
                            $http_code = (int)($r['http_code'] ?? 0);
                            if ($http_code === 404 || strpos($err_txt, 'UNREGISTERED') !== false || strpos($err_txt, 'NOT_FOUND') !== false) {
                                if (isset($token_id_map[$tok])) {
                                    $stale_ids[] = (int)$token_id_map[$tok];
                                }
                            }
                        }
                    }
                }
                if (!empty($stale_ids)) {
                    $id_list = implode(',', $stale_ids);
                    $conn->query("DELETE FROM fcm_tokens WHERE id IN ($id_list) AND COALESCE(tenant_id, 1) = $tid");
                    $removed_stale = count($stale_ids);
                }
            } else {
                $fcm_error = 'Global Firebase credentials are not configured in Super Admin yet.';
            }
        }

        // Deliver In-App Bell Notifications strictly to this branch's Parents & Teachers
        $inapp_parents = 0;
        $inapp_teachers = 0;
        if ($send_inapp) {
            if ($audience === 'parents' || $audience === 'both') {
                $pq = $conn->prepare("SELECT id FROM parents WHERE COALESCE(tenant_id, 1) = ?");
                $p_ins = $conn->prepare("
                    INSERT INTO portal_notifications (tenant_id, parent_id, type, title, message, icon, target_url, badge_color)
                    VALUES (?, ?, 'announcement', ?, ?, 'fa-bullhorn', ?, '#2563eb')
                ");
                $p_url = $url !== '' ? $url : 'dashboard.php';
                if ($pq && $p_ins) {
                    $pq->bind_param("i", $tid);
                    $pq->execute();
                    $pres = $pq->get_result();
                    while ($prow = $pres->fetch_assoc()) {
                        $pid = (int)$prow['id'];
                        $p_ins->bind_param("iisss", $tid, $pid, $push_title, $message, $p_url);
                        if ($p_ins->execute()) $inapp_parents++;
                    }
                    $pq->close();
                    $p_ins->close();
                }
            }

            if ($audience === 'teachers' || $audience === 'both') {
                $tq = $conn->prepare("SELECT id FROM teachers WHERE status = 'active' AND COALESCE(tenant_id, 1) = ?");
                $t_ins = $conn->prepare("
                    INSERT INTO teacher_notifications (tenant_id, teacher_id, title, message, target_url, assigned_by)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $t_url = $url !== '' ? $url : 'dashboard.php';
                $assigned_by = $branch_label !== '' ? "$branch_label Admin" : 'Branch Admin';
                if ($tq && $t_ins) {
                    $tq->bind_param("i", $tid);
                    $tq->execute();
                    $tres = $tq->get_result();
                    while ($trow = $tres->fetch_assoc()) {
                        $tc_id = (int)$trow['id'];
                        $t_ins->bind_param("iissss", $tid, $tc_id, $push_title, $message, $t_url, $assigned_by);
                        if ($t_ins->execute()) $inapp_teachers++;
                    }
                    $tq->close();
                    $t_ins->close();
                }
            }
        }

        // Save campaign history for this branch
        $aud_label = $audience === 'parents' ? 'Branch Parents' : ($audience === 'teachers' ? 'Branch Teachers' : 'Branch Parents & Teachers');
        $h_ins = $conn->prepare("
            INSERT INTO notification_history (tenant_id, title, message, url, category, target_audience, sent_count, failed_count)
            VALUES (?, ?, ?, ?, 'BranchPush', ?, ?, ?)
        ");
        if ($h_ins) {
            $h_ins->bind_param("issssii", $tid, $push_title, $message, $url, $aud_label, $fcm_sent, $fcm_failed);
            $h_ins->execute();
            $h_ins->close();
        }

        return [
            'fcm_sent' => $fcm_sent,
            'fcm_failed' => $fcm_failed,
            'total_tokens' => count($token_strings),
            'removed_stale' => $removed_stale,
            'inapp_parents' => $inapp_parents,
            'inapp_teachers' => $inapp_teachers,
            'error' => $fcm_error,
        ];
    }
}
