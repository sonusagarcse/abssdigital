<?php
// includes/exam_helper.php - Self-healing schema & shared helpers for Online MCQ & Offline PDF Exams

function ensure_exam_tables(mysqli $conn): void
{
    static $initialized = false;
    if ($initialized) {
        return;
    }
    $initialized = true;

    $conn->query("CREATE TABLE IF NOT EXISTS online_exams (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 1,
        exam_code VARCHAR(24) NOT NULL,
        title VARCHAR(200) NOT NULL,
        subject VARCHAR(120) DEFAULT 'General',
        target_group VARCHAR(40) NOT NULL DEFAULT 'Group A',
        duration_minutes INT NOT NULL DEFAULT 30,
        total_marks DECIMAL(8,2) NOT NULL DEFAULT 0.00,
        negative_marks DECIMAL(6,2) NOT NULL DEFAULT 0.00,
        passing_marks DECIMAL(8,2) NOT NULL DEFAULT 0.00,
        instructions TEXT DEFAULT NULL,
        status ENUM('draft','published','closed') NOT NULL DEFAULT 'draft',
        show_result_immediately TINYINT(1) NOT NULL DEFAULT 1,
        created_by INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_exam_code (exam_code),
        INDEX idx_tenant_status (tenant_id, status),
        INDEX idx_target_group (target_group)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS online_exam_questions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        exam_id INT NOT NULL,
        question_text TEXT NOT NULL,
        option_a VARCHAR(500) NOT NULL,
        option_b VARCHAR(500) NOT NULL,
        option_c VARCHAR(500) NOT NULL,
        option_d VARCHAR(500) NOT NULL,
        correct_option ENUM('A','B','C','D') NOT NULL DEFAULT 'A',
        marks DECIMAL(6,2) NOT NULL DEFAULT 1.00,
        sort_order INT NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_exam_id (exam_id),
        CONSTRAINT fk_oeq_exam FOREIGN KEY (exam_id) REFERENCES online_exams(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS online_exam_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 1,
        exam_id INT NOT NULL,
        student_id INT NOT NULL,
        reg_no VARCHAR(80) NOT NULL,
        student_name VARCHAR(150) NOT NULL,
        student_group VARCHAR(40) DEFAULT NULL,
        started_at DATETIME NOT NULL,
        submitted_at DATETIME DEFAULT NULL,
        status ENUM('in_progress','submitted') NOT NULL DEFAULT 'in_progress',
        score DECIMAL(8,2) NOT NULL DEFAULT 0.00,
        total_marks DECIMAL(8,2) NOT NULL DEFAULT 0.00,
        correct_count INT NOT NULL DEFAULT 0,
        wrong_count INT NOT NULL DEFAULT 0,
        unanswered_count INT NOT NULL DEFAULT 0,
        answers_json LONGTEXT DEFAULT NULL,
        result_synced TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_exam_student (exam_id, student_id),
        INDEX idx_tenant_exam (tenant_id, exam_id),
        INDEX idx_reg_no (reg_no)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS offline_exam_papers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(220) NOT NULL,
        subject VARCHAR(120) DEFAULT 'Full Paper',
        target_group VARCHAR(40) NOT NULL DEFAULT 'All Groups',
        exam_date DATE DEFAULT NULL,
        duration_minutes INT NOT NULL DEFAULT 60,
        total_marks DECIMAL(8,2) NOT NULL DEFAULT 100.00,
        description TEXT DEFAULT NULL,
        file_path VARCHAR(500) NOT NULL,
        file_size VARCHAR(40) DEFAULT NULL,
        answer_key_path VARCHAR(500) DEFAULT NULL,
        status ENUM('active','inactive') NOT NULL DEFAULT 'active',
        uploaded_by INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_status_group (status, target_group)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS question_bank (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tenant_id INT DEFAULT NULL,
        target_group VARCHAR(40) NOT NULL DEFAULT 'All Groups',
        subject VARCHAR(120) NOT NULL DEFAULT 'General',
        question_text TEXT NOT NULL,
        option_a VARCHAR(500) NOT NULL,
        option_b VARCHAR(500) NOT NULL,
        option_c VARCHAR(500) NOT NULL,
        option_d VARCHAR(500) NOT NULL,
        correct_option ENUM('A','B','C','D') NOT NULL DEFAULT 'A',
        marks DECIMAL(6,2) NOT NULL DEFAULT 1.00,
        created_by_role ENUM('superadmin','branch') NOT NULL DEFAULT 'branch',
        created_by INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_qb_lookup (tenant_id, target_group, subject)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function exam_valid_groups(): array
{
    return ['All Groups', 'Group A', 'Group B', 'Group C', 'Group D'];
}

function exam_default_subjects(): array
{
    return [
        'Mathematics',
        'Science',
        'English',
        'Hindi',
        'Reasoning',
        'General Knowledge',
        'Social Science',
        'Computer',
        'General',
    ];
}

function pull_shuffled_questions_from_bank(
    mysqli $conn,
    int $examId,
    int $tenantId,
    string $targetGroup,
    string $subject,
    int $limitCount,
    bool $skipExisting = true
): int {
    if ($limitCount <= 0) {
        return 0;
    }

    $where = ["1=1"];
    $params = [];
    $types = '';

    if ($targetGroup !== 'All Groups') {
        $where[] = "(target_group = ? OR target_group = 'All Groups')";
        $params[] = $targetGroup;
        $types .= 's';
    }

    $cleanSub = trim($subject);
    if ($cleanSub !== '' && !in_array(strtolower($cleanSub), ['all subjects', 'all', 'mixed', 'full syllabus'], true)) {
        $where[] = "LOWER(subject) = LOWER(?)";
        $params[] = $cleanSub;
        $types .= 's';
    }

    if ($skipExisting) {
        $where[] = "question_text NOT IN (SELECT question_text FROM online_exam_questions WHERE exam_id = ?)";
        $params[] = $examId;
        $types .= 'i';
    }

    $sql = "SELECT question_text, option_a, option_b, option_c, option_d, correct_option, marks
            FROM question_bank
            WHERE " . implode(' AND ', $where) . "
            ORDER BY RAND()
            LIMIT ?";
    $params[] = $limitCount;
    $types .= 'i';

    $st = $conn->prepare($sql);
    if (!$st) {
        return 0;
    }
    $st->bind_param($types, ...$params);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();

    if (empty($rows)) {
        return 0;
    }

    $ord_r = $conn->query("SELECT COALESCE(MAX(sort_order), 0) AS m FROM online_exam_questions WHERE exam_id = " . (int)$examId)->fetch_assoc();
    $nextOrd = (int)($ord_r['m'] ?? 0) + 1;

    $ins = $conn->prepare("INSERT INTO online_exam_questions (exam_id, question_text, option_a, option_b, option_c, option_d, correct_option, marks, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $added = 0;
    foreach ($rows as $r) {
        $marks = (float)$r['marks'];
        $ins->bind_param('issssssdi', $examId, $r['question_text'], $r['option_a'], $r['option_b'], $r['option_c'], $r['option_d'], $r['correct_option'], $marks, $nextOrd);
        if ($ins->execute()) {
            $added++;
            $nextOrd++;
        }
    }
    $ins->close();

    recalc_online_exam_total_marks($conn, $examId);
    return $added;
}

function generate_unique_exam_code(mysqli $conn): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    for ($try = 0; $try < 12; $try++) {
        $code = 'EXM-';
        for ($i = 0; $i < 6; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $chk = $conn->prepare("SELECT id FROM online_exams WHERE exam_code = ? LIMIT 1");
        $chk->bind_param('s', $code);
        $chk->execute();
        $exists = $chk->get_result()->num_rows > 0;
        $chk->close();
        if (!$exists) {
            return $code;
        }
    }
    return 'EXM-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
}

function recalc_online_exam_total_marks(mysqli $conn, int $examId): float
{
    $stmt = $conn->prepare("SELECT COALESCE(SUM(marks), 0) AS total FROM online_exam_questions WHERE exam_id = ?");
    $stmt->bind_param('i', $examId);
    $stmt->execute();
    $total = (float)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();

    $up = $conn->prepare("UPDATE online_exams SET total_marks = ? WHERE id = ?");
    $up->bind_param('di', $total, $examId);
    $up->execute();
    $up->close();

    return $total;
}

function sync_attempt_to_results(mysqli $conn, int $attemptId): bool
{
    $q = $conn->prepare("
        SELECT a.id, a.tenant_id, a.student_id, a.exam_id, a.score, a.total_marks, a.submitted_at, a.result_synced,
               a.correct_count, a.wrong_count, a.unanswered_count, e.title AS exam_title
        FROM online_exam_attempts a
        JOIN online_exams e ON e.id = a.exam_id
        WHERE a.id = ? AND a.status = 'submitted'
        LIMIT 1
    ");
    $q->bind_param('i', $attemptId);
    $q->execute();
    $att = $q->get_result()->fetch_assoc();
    $q->close();

    if (!$att || (int)$att['result_synced'] === 1 || (float)$att['total_marks'] <= 0) {
        return false;
    }

    $examDate = !empty($att['submitted_at']) ? date('Y-m-d', strtotime($att['submitted_at'])) : date('Y-m-d');
    $rawTitle = (string)$att['exam_title'];
    $examName = '[Online] ' . (function_exists('mb_substr') ? mb_substr($rawTitle, 0, 140, 'UTF-8') : substr($rawTitle, 0, 140));
    $remarks = "Auto-graded MCQ | Correct: {$att['correct_count']}, Wrong: {$att['wrong_count']}, Skipped: {$att['unanswered_count']}";
    $rank = 0;
    $tid = (int)$att['tenant_id'];
    $sid = (int)$att['student_id'];
    $score = (float)$att['score'];
    $total = (float)$att['total_marks'];

    $ins = $conn->prepare("INSERT INTO results (tenant_id, student_id, exam_name, score, total_marks, rank, exam_date, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$ins) {
        return false;
    }
    $ins->bind_param('iisddiss', $tid, $sid, $examName, $score, $total, $rank, $examDate, $remarks);
    $ok = $ins->execute();
    $ins->close();

    if ($ok) {
        $upd = $conn->prepare("UPDATE online_exam_attempts SET result_synced = 1 WHERE id = ?");
        $upd->bind_param('i', $attemptId);
        $upd->execute();
        $upd->close();
    }

    return $ok;
}
