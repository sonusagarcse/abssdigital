<?php
require_once 'includes/auth.php';

// Ensure upload directory exists
$upload_dir = __DIR__ . '/../uploads/teachers/';
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

// Handle Admin Assign Task to Teacher(s)
if (($_SERVER["REQUEST_METHOD"] ?? '') == "POST" && isset($_POST['assign_teacher_task'])) {
    $target_tid = (int)($_POST['task_teacher_id'] ?? 0);
    $task_title = trim($_POST['task_title'] ?? '');
    $task_message = trim($_POST['task_message'] ?? '');
    $task_url = trim($_POST['task_target_url'] ?? '');
    $is_highlighted = isset($_POST['task_highlighted']) ? 1 : 0;
    $assigned_by = $_SESSION['admin_name'] ?? 'Admin';

    $tid_task = function_exists('current_tenant_id') ? current_tenant_id() : 1;
    if ($task_title !== '' && $task_message !== '') {
        $teacher_ids = [];
        if ($target_tid > 0) {
            $teacher_ids[] = $target_tid;
        } else {
            $res_all_t = $conn->query("SELECT id FROM teachers WHERE COALESCE(tenant_id, 1) = $tid_task AND status = 'active'");
            if ($res_all_t) {
                while ($tr = $res_all_t->fetch_assoc()) {
                    $teacher_ids[] = (int)$tr['id'];
                }
            }
        }

        $stmt_task = $conn->prepare("INSERT INTO teacher_notifications (tenant_id, teacher_id, title, message, target_url, is_read, is_highlighted, assigned_by) VALUES (?, ?, ?, ?, ?, 0, ?, ?)");
        if ($stmt_task) {
            foreach ($teacher_ids as $tid_item) {
                $stmt_task->bind_param("iisssis", $tid_task, $tid_item, $task_title, $task_message, $task_url, $is_highlighted, $assigned_by);
                $stmt_task->execute();
            }
            $stmt_task->close();
        }
        $target_label = $target_tid > 0 ? "Teacher #$target_tid" : "All Active Teachers (" . count($teacher_ids) . ")";
        log_activity('teacher_task_assigned', "Assigned task '$task_title' to $target_label");
    }
    header("Location: teachers.php?task_sent=1");
    exit();
}

// Handle Admin Teacher Documents Upload & Review
if (($_SERVER["REQUEST_METHOD"] ?? '') == "POST" && isset($_POST['save_teacher_docs'])) {
    $tid = (int)($_POST['doc_teacher_id'] ?? 0);
    $review_status = in_array($_POST['docs_review_status'] ?? '', ['pending', 'verified', 'rejected']) ? $_POST['docs_review_status'] : 'pending';
    $review_remark = trim($_POST['docs_review_remark'] ?? '');

    if ($tid > 0) {
        $docs_dir = __DIR__ . '/../uploads/teachers/docs/';
        if (!is_dir($docs_dir)) mkdir($docs_dir, 0755, true);

        $t_q = $conn->prepare("SELECT educational_details_pdf, resume_pdf, passbook_pdf FROM teachers WHERE id = ? LIMIT 1");
        $t_q->bind_param("i", $tid);
        $t_q->execute();
        $cur = $t_q->get_result()->fetch_assoc();
        $t_q->close();

        if ($cur) {
            $edu_path = $cur['educational_details_pdf'];
            $resume_path = $cur['resume_pdf'];
            $passbook_path = $cur['passbook_pdf'];
            $edu_ts_sql = "";

            $upload_fields = [
                'admin_edu_pdf' => ['var' => &$edu_path, 'prefix' => 'edu', 'is_edu' => true],
                'admin_resume_pdf' => ['var' => &$resume_path, 'prefix' => 'resume', 'is_edu' => false],
                'admin_passbook_pdf' => ['var' => &$passbook_path, 'prefix' => 'passbook', 'is_edu' => false]
            ];

            foreach ($upload_fields as $field => &$cfg) {
                if (isset($_FILES[$field]) && $_FILES[$field]['error'] === UPLOAD_ERR_OK && !empty($_FILES[$field]['name'])) {
                    $f = $_FILES[$field];
                    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                    $fh = @fopen($f['tmp_name'], 'rb');
                    $hdr = $fh ? fread($fh, 5) : '';
                    if ($fh) fclose($fh);
                    if ($ext === 'pdf' && strpos($hdr, '%PDF-') === 0 && $f['size'] <= 10 * 1024 * 1024) {
                        $fname = $cfg['prefix'] . '_' . $tid . '_' . time() . '.pdf';
                        if (move_uploaded_file($f['tmp_name'], $docs_dir . $fname)) {
                            if (!empty($cfg['var']) && file_exists(__DIR__ . '/../' . $cfg['var'])) {
                                @unlink(__DIR__ . '/../' . $cfg['var']);
                            }
                            $cfg['var'] = 'uploads/teachers/docs/' . $fname;
                            if ($cfg['is_edu']) $edu_ts_sql = ", educational_pdf_uploaded_at = NOW()";
                        }
                    }
                }
            }
            unset($cfg);

            $upd = $conn->prepare("UPDATE teachers SET educational_details_pdf=?, resume_pdf=?, passbook_pdf=?, docs_review_status=?, docs_review_remark=? $edu_ts_sql WHERE id=?");
            $upd->bind_param("sssssi", $edu_path, $resume_path, $passbook_path, $review_status, $review_remark, $tid);
            $upd->execute();
            $upd->close();
            log_activity('teacher_docs_reviewed', "Admin updated/reviewed documents for Teacher #$tid ($review_status)");
        }
    }
    header("Location: teachers.php");
    exit();
}

// Handle Add/Edit Teacher
if (($_SERVER["REQUEST_METHOD"] ?? '') == "POST" && isset($_POST['save_teacher'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $department = trim($_POST['department'] ?? '');
    if (empty($department) && !empty($_POST['department_select']) && $_POST['department_select'] !== 'Other') {
        $department = trim($_POST['department_select']);
    }
    $designation = trim($_POST['designation']);
    $join_date = trim($_POST['join_date']);
    $salary = (float)$_POST['salary'];
    $status = trim($_POST['status']);
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    
    // Handle photo upload
    $photo_path = $_POST['existing_photo'] ?? '';
    if (!empty($_FILES['photo']['name'])) {
        $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        if (in_array($ext, $allowed) && $_FILES['photo']['size'] < 3 * 1024 * 1024) {
            $tmp_name = 'teacher_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
            if (move_uploaded_file($_FILES['photo']['tmp_name'], $upload_dir . $tmp_name)) {
                $photo_path = 'uploads/teachers/' . $tmp_name;
            }
        }
    }

    // Ensure password column exists
    $checkPassCol = $conn->query("SHOW COLUMNS FROM teachers LIKE 'password'");
    if ($checkPassCol && $checkPassCol->num_rows == 0) {
        $conn->query("ALTER TABLE teachers ADD COLUMN password VARCHAR(255) NULL AFTER phone");
    }

    $tid_t = function_exists('current_tenant_id') ? current_tenant_id() : 1;
    if ($id > 0) {
        $stmt = $conn->prepare("UPDATE teachers SET name=?, email=?, phone=?, department=?, designation=?, join_date=?, salary=?, status=?, photo=? WHERE id=? AND COALESCE(tenant_id, 1) = ?");
        $stmt->bind_param("ssssssdssii", $name, $email, $phone, $department, $designation, $join_date, $salary, $status, $photo_path, $id, $tid_t);
        $stmt->execute();
    } else {
        // Automatic Credentials: Default password is the mobile number (phone)
        $default_password = !empty($phone) ? $phone : (!empty($email) ? $email : '123456');
        $pass_hash = password_hash($default_password, PASSWORD_DEFAULT);

        $stmt = $conn->prepare("INSERT INTO teachers (tenant_id, name, email, phone, password, department, designation, join_date, salary, status, photo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssssssdss", $tid_t, $name, $email, $phone, $pass_hash, $department, $designation, $join_date, $salary, $status, $photo_path);
        $stmt->execute();
    }
    
    header("Location: teachers.php");
    exit();
}

$tid_t = function_exists('current_tenant_id') ? current_tenant_id() : 1;
// Handle Status Toggle Action (Deactivate / Reactivate)
if (isset($_GET['toggle_status'])) {
    $toggle_id = (int)$_GET['toggle_status'];
    $target_status = $_GET['status'] ?? 'inactive';
    if ($toggle_id > 0 && in_array($target_status, ['active', 'inactive'])) {
        $stmt = $conn->prepare("UPDATE teachers SET status = ? WHERE id = ? AND COALESCE(tenant_id, 1) = ?");
        $stmt->bind_param("sii", $target_status, $toggle_id, $tid_t);
        $stmt->execute();
        header("Location: teachers.php?status=" . $target_status);
        exit();
    }
}

// Handle Delete
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM teachers WHERE id = $id AND COALESCE(tenant_id, 1) = $tid_t");
    header("Location: teachers.php");
    exit();
}

// Counts for filter pills
$active_res = $conn->query("SELECT COUNT(*) as c FROM teachers WHERE COALESCE(tenant_id, 1) = $tid_t AND status = 'active'");
$active_count = $active_res ? (int)$active_res->fetch_assoc()['c'] : 0;

$inactive_res = $conn->query("SELECT COUNT(*) as c FROM teachers WHERE COALESCE(tenant_id, 1) = $tid_t AND status = 'inactive'");
$inactive_count = $inactive_res ? (int)$inactive_res->fetch_assoc()['c'] : 0;

$total_count = $active_count + $inactive_count;

// Default to 'active' list if not specified
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : 'active';
$dept_filter = isset($_GET['dept']) ? trim($_GET['dept']) : '';

$where_clauses = ["COALESCE(tenant_id, 1) = $tid_t"];
if ($status_filter === 'active') {
    $where_clauses[] = "status = 'active'";
} elseif ($status_filter === 'inactive') {
    $where_clauses[] = "status = 'inactive'";
}
if (!empty($dept_filter)) {
    $safe_dept = $conn->real_escape_string($dept_filter);
    $where_clauses[] = "department = '$safe_dept'";
}

$where_sql = !empty($where_clauses) ? "WHERE " . implode(" AND ", $where_clauses) : "";
$teachers = $conn->query("SELECT * FROM teachers $where_sql ORDER BY created_at DESC");

// Fetch distinct departments for the filter dropdown
$distinct_depts_res = $conn->query("SELECT DISTINCT department FROM teachers WHERE COALESCE(tenant_id, 1) = $tid_t AND department IS NOT NULL AND department != '' ORDER BY department ASC");
$all_existing_depts = [];
if ($distinct_depts_res) {
    while($dr = $distinct_depts_res->fetch_assoc()) {
        $all_existing_depts[] = $dr['department'];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher & Staff Management | ABSS Portal</title>
    <?php include 'includes/head_css.php'; ?>
    <style>
        .action-bar { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 24px; 
            gap: 16px;
            flex-wrap: wrap;
        }

        .filter-tab-bar {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 22px;
            flex-wrap: wrap;
        }
        .filter-tab {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 18px;
            border-radius: 50px;
            font-size: 0.86rem;
            font-weight: 700;
            color: #64748b;
            background: #ffffff;
            border: 1.5px solid #e2e8f0;
            text-decoration: none;
            transition: all 0.2s ease;
        }
        .filter-tab:hover {
            border-color: #cbd5e1;
            color: var(--portal-dark);
        }
        .filter-tab.active {
            background: #0f172a;
            color: #ffffff;
            border-color: #0f172a;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.15);
        }
        .filter-tab .tab-badge {
            background: rgba(255, 255, 255, 0.2);
            color: inherit;
            padding: 2px 7px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 800;
        }
        .filter-tab:not(.active) .tab-badge {
            background: #f1f5f9;
            color: #475569;
        }

        .teacher-action-buttons {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }
        .btn-action-icon {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: none;
            cursor: pointer;
            text-decoration: none;
            transition: 0.2s;
            font-size: 0.88rem;
        }
        .btn-act-act { background: #dcfce7; color: #166534; }
        .btn-act-act:hover { background: #166534; color: #fff; }
        .btn-act-deact { background: #fee2e2; color: #dc2626; }
        .btn-act-deact:hover { background: #dc2626; color: #fff; }
        .btn-act-edit { background: #eff6ff; color: #2563eb; }
        .btn-act-edit:hover { background: #2563eb; color: #fff; }
        .btn-act-del { background: #fef2f2; color: #dc2626; }
        .btn-act-del:hover { background: #dc2626; color: #fff; }

        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,21,113,0.3); backdrop-filter: blur(8px); z-index: 4000; align-items: flex-start; justify-content: center; overflow-y: auto; padding: 20px 0; }
        .modal-content { background: #fff; padding: 50px; border-radius: 40px; width: 100%; max-width: 800px; box-shadow: 0 40px 100px rgba(0,21,113,0.2); border: 1px solid rgba(13,71,161,0.1); margin: auto; }
        table { width: 100%; border-collapse: separate; border-spacing: 0 10px; }
        th { text-align: left; padding: 15px 25px; color: var(--portal-blue); font-weight: 800; font-size: 0.85rem; text-transform: uppercase; }
        td { padding: 15px 25px; background: #fff; border-top: 1px solid #f0f4f8; border-bottom: 1px solid #f0f4f8; color: #5c6bc0; font-weight: 600; }
        td:first-child { border-left: 1px solid #f0f4f8; border-radius: 20px 0 0 20px; }
        td:last-child { border-right: 1px solid #f0f4f8; border-radius: 0 20px 20px 0; }
        .btn-glass { background: #f8faff; color: var(--portal-blue); border: 2px solid #eef2ff; padding: 15px 25px; border-radius: 16px; font-weight: 700; cursor: pointer; }
        
        .status-badge { display: inline-block; padding: 4px 12px; border-radius: 12px; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; }
        .status-active { background: #f0fdf4; color: #166534; }
        .status-inactive { background: #fef2f2; color: #b91c1c; }

        @media (max-width: 768px) {
            .action-bar {
                flex-direction: column;
                align-items: stretch;
                gap: 15px;
            }
            .action-bar-right .btn-portal {
                width: 100%;
                justify-content: center;
            }
            .filter-tab-bar {
                gap: 8px;
            }
            .filter-tab {
                flex: 1;
                justify-content: center;
                padding: 8px 12px;
                font-size: 0.8rem;
            }
            .portal-table-container {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
            table {
                min-width: 720px;
            }
            .modal-content {
                padding: 26px 18px !important;
                border-radius: 20px !important;
            }
            .portal-form-row {
                grid-template-columns: 1fr !important;
            }
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="action-bar">
            <div>
                <h1 style="font-size: 1.85rem; font-weight: 800; color: var(--portal-dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-chalkboard-teacher" style="color: var(--portal-blue);"></i> Teacher & Staff Registry
                </h1>
                <p style="margin: 4px 0 0; color: #64748b; font-size: 0.95rem;">Manage school teachers, faculty members, and administrative staff profiles.</p>
            </div>
            <div class="action-bar-right" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <button type="button" class="btn-portal" style="background: linear-gradient(135deg, #d97706 0%, #f59e0b 100%);" onclick="openAssignTaskModal(0, 'All Active Teachers')">
                    <i class="fas fa-tasks"></i> Assign Task
                </button>
                <a href="teacher_attendance.php" class="btn-portal" style="background: linear-gradient(135deg, #059669 0%, #10b981 100%); text-decoration:none; display:inline-flex; align-items:center; gap:8px;">
                    <i class="fas fa-calendar-check"></i> Staff Attendance
                </a>
                <button class="btn-portal" onclick="showModal()">
                    <i class="fas fa-user-plus"></i> Add Teacher & Staff
                </button>
            </div>
        </div>

        <?php if (isset($_GET['task_sent'])): ?>
            <div style="background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; padding:12px 18px; border-radius:14px; margin-bottom:18px; font-weight:700; display:flex; align-items:center; gap:10px;">
                <i class="fas fa-check-circle" style="color:#059669;"></i> Task assigned successfully! It will appear highlighted on the teacher's dashboard.
            </div>
        <?php endif; ?>

        <!-- Filter Bar: Status Tabs & Department Filter -->
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:20px;">
            <div class="filter-tab-bar" style="margin-bottom:0;">
                <a href="teachers.php?status=active<?php echo !empty($dept_filter) ? '&dept='.urlencode($dept_filter) : ''; ?>" class="filter-tab <?php echo $status_filter === 'active' ? 'active' : ''; ?>">
                    <i class="fas fa-user-check"></i> Active Staff <span class="tab-badge"><?php echo $active_count; ?></span>
                </a>
                <a href="teachers.php?status=inactive<?php echo !empty($dept_filter) ? '&dept='.urlencode($dept_filter) : ''; ?>" class="filter-tab <?php echo $status_filter === 'inactive' ? 'active' : ''; ?>">
                    <i class="fas fa-user-slash"></i> Inactive Staff <span class="tab-badge"><?php echo $inactive_count; ?></span>
                </a>
                <a href="teachers.php?status=all<?php echo !empty($dept_filter) ? '&dept='.urlencode($dept_filter) : ''; ?>" class="filter-tab <?php echo $status_filter === 'all' ? 'active' : ''; ?>">
                    <i class="fas fa-users"></i> All Staff <span class="tab-badge"><?php echo $total_count; ?></span>
                </a>
            </div>

            <div style="display:flex; align-items:center; gap:8px;">
                <label style="font-size:0.85rem; font-weight:700; color:#64748b; white-space:nowrap;"><i class="fas fa-filter"></i> Department:</label>
                <select onchange="location.href='teachers.php?status=<?php echo urlencode($status_filter); ?>' + (this.value ? '&dept=' + encodeURIComponent(this.value) : '')" style="padding:8px 14px; border-radius:10px; border:1.5px solid #cbd5e1; font-size:0.85rem; font-weight:700; color:#1e293b; background:#fff; outline:none; cursor:pointer;">
                    <option value="">All Departments</option>
                    <?php foreach($all_existing_depts as $d): ?>
                        <option value="<?php echo htmlspecialchars($d); ?>" <?php echo $dept_filter === $d ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($d); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="portal-table-container">
            <table>
                <thead>
                    <tr>
                        <th>Staff Profile</th>
                        <th>Contact</th>
                        <th>Role & Department</th>
                        <th>Join Date</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($teachers && $teachers->num_rows > 0): while($row = $teachers->fetch_assoc()): ?>
                    <tr>
                        <td style="color:var(--portal-blue); font-weight:800;">
                            <div style="display:flex; align-items:center; gap:12px;">
                                <?php if(!empty($row['photo'])): ?>
                                    <img src="../<?php echo htmlspecialchars($row['photo']); ?>" alt="Photo" style="width:42px; height:42px; border-radius:50%; object-fit:cover; border:2px solid #c7d2fe; flex-shrink:0;">
                                <?php else: ?>
                                    <div style="width:42px; height:42px; border-radius:50%; background:#eef2ff; color:var(--portal-blue); display:flex; align-items:center; justify-content:center; font-size:0.9rem; font-weight:800; flex-shrink:0;"><?php $ini = explode(' ', $row['name']); echo htmlspecialchars(substr($ini[0],0,1).(isset($ini[1])?substr($ini[1],0,1):'')); ?></div>
                                <?php endif; ?>
                                <div>
                                    <?php echo htmlspecialchars($row['name']); ?>
                                    <div style="margin-top:4px; display:flex; gap:5px; flex-wrap:wrap; align-items:center;">
                                        <?php if (!empty($row['educational_details_pdf']) && file_exists(__DIR__ . '/../' . $row['educational_details_pdf'])): ?>
                                            <a href="../<?php echo htmlspecialchars($row['educational_details_pdf']); ?>" target="_blank" style="background:#dcfce7; color:#15803d; padding:2px 7px; border-radius:6px; font-size:0.68rem; font-weight:800; text-decoration:none;"><i class="fas fa-file-pdf"></i> Edu</a>
                                        <?php else: ?>
                                            <span style="background:#fef3c7; color:#b45309; padding:2px 7px; border-radius:6px; font-size:0.68rem; font-weight:700;">Edu: Pending</span>
                                        <?php endif; ?>
                                        <?php if (!empty($row['resume_pdf']) && file_exists(__DIR__ . '/../' . $row['resume_pdf'])): ?>
                                            <a href="../<?php echo htmlspecialchars($row['resume_pdf']); ?>" target="_blank" style="background:#dbeafe; color:#1d4ed8; padding:2px 7px; border-radius:6px; font-size:0.68rem; font-weight:800; text-decoration:none;"><i class="fas fa-file-pdf"></i> Resume</a>
                                        <?php endif; ?>
                                        <?php if (!empty($row['passbook_pdf']) && file_exists(__DIR__ . '/../' . $row['passbook_pdf'])): ?>
                                            <a href="../<?php echo htmlspecialchars($row['passbook_pdf']); ?>" target="_blank" style="background:#f3e8ff; color:#7c3aed; padding:2px 7px; border-radius:6px; font-size:0.68rem; font-weight:800; text-decoration:none;"><i class="fas fa-file-pdf"></i> Passbook</a>
                                        <?php endif; ?>
                                        <?php
                                        $rev_st = $row['docs_review_status'] ?? 'pending';
                                        if ($rev_st === 'verified'): ?>
                                            <span style="background:#16a34a; color:#fff; padding:2px 7px; border-radius:6px; font-size:0.66rem; font-weight:800;"><i class="fas fa-check"></i> Verified</span>
                                        <?php elseif ($rev_st === 'rejected'): ?>
                                            <span style="background:#dc2626; color:#fff; padding:2px 7px; border-radius:6px; font-size:0.66rem; font-weight:800;"><i class="fas fa-times"></i> Rejected</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php echo htmlspecialchars($row['phone']); ?><br>
                            <small style="color:#9aa5ce;"><?php echo htmlspecialchars($row['email']); ?></small>
                        </td>
                        <td>
                            <?php echo htmlspecialchars($row['designation']); ?><br>
                            <small style="color:#5c6bc0; font-weight:700;"><i class="fas fa-building"></i> <?php echo htmlspecialchars($row['department']); ?></small>
                        </td>
                        <td><?php echo !empty($row['join_date']) ? date('d M Y', strtotime($row['join_date'])) : '-'; ?></td>
                        <td>
                            <span class="status-badge status-<?php echo $row['status']; ?>"><?php echo $row['status']; ?></span>
                        </td>
                        <td>
                            <div class="teacher-action-buttons">
                                <?php if (($row['status'] ?? 'active') === 'active'): ?>
                                    <a href="?toggle_status=<?php echo $row['id']; ?>&status=inactive" class="btn-action-icon btn-act-deact" title="Deactivate Staff Member" onclick="return confirm('Deactivate <?php echo addslashes($row['name']); ?>? They will be marked inactive.')">
                                        <i class="fas fa-user-slash"></i>
                                    </a>
                                <?php else: ?>
                                    <a href="?toggle_status=<?php echo $row['id']; ?>&status=active" class="btn-action-icon btn-act-act" title="Reactivate Staff Member" onclick="return confirm('Reactivate <?php echo addslashes($row['name']); ?>?')">
                                        <i class="fas fa-user-check"></i>
                                    </a>
                                <?php endif; ?>
                                <a href="teacher_attendance.php?teacher_id=<?php echo $row['id']; ?>" class="btn-action-icon btn-act-edit" style="background:#ecfdf5; color:#059669;" title="View & Mark Attendance">
                                    <i class="fas fa-calendar-check"></i>
                                </a>
                                <button class="btn-action-icon btn-act-edit" style="background:#fef3c7; color:#b45309;" onclick='openTeacherDocsModal(<?php echo json_encode($row); ?>)' title="Upload &amp; Review Teacher PDFs">
                                    <i class="fas fa-folder-open"></i>
                                </button>
                                <button class="btn-action-icon btn-act-edit" style="background:#fff7ed; color:#ea580c;" onclick='openAssignTaskModal(<?php echo (int)$row["id"]; ?>, <?php echo json_encode($row["name"]); ?>)' title="Assign Task to Teacher">
                                    <i class="fas fa-tasks"></i>
                                </button>
                                <button class="btn-action-icon btn-act-edit" onclick='editTeacher(<?php echo json_encode($row); ?>)' title="Edit Profile">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <a href="?delete=<?php echo $row['id']; ?>" class="btn-action-icon btn-act-del" onclick="return confirm('Are you sure you want to delete <?php echo addslashes($row['name']); ?>?')" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; else: ?>
                        <tr><td colspan="6" style="text-align:center; padding:30px; color:#94a3b8; font-weight:700;">No staff records found in this category.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php
        $assigned_tasks_res = $conn->query("
            SELECT tn.*, t.name AS teacher_name
            FROM teacher_notifications tn
            LEFT JOIN teachers t ON tn.teacher_id = t.id
            WHERE tn.assigned_by IS NOT NULL AND COALESCE(tn.tenant_id, 1) = $tid_t
            ORDER BY tn.created_at DESC
            LIMIT 12
        ");
        if ($assigned_tasks_res && $assigned_tasks_res->num_rows > 0):
        ?>
        <div style="margin-top:28px; background:#fff; border-radius:22px; padding:22px; border:1px solid #e2e8f0; box-shadow:0 4px 16px rgba(15,23,42,0.04);">
            <h3 style="margin:0 0 14px; font-size:1.1rem; font-weight:800; color:#1e293b; display:flex; align-items:center; gap:8px;">
                <i class="fas fa-clipboard-list" style="color:#d97706;"></i> Recent Assigned Tasks &amp; Teacher Completion Notes
            </h3>
            <div class="portal-table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Teacher</th>
                            <th>Task Title &amp; Details</th>
                            <th>Status</th>
                            <th>Teacher Completion Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($atk = $assigned_tasks_res->fetch_assoc()): ?>
                        <tr>
                            <td style="font-weight:700; color:#1e293b;"><?php echo htmlspecialchars($atk['teacher_name'] ?? 'Teacher #' . $atk['teacher_id']); ?></td>
                            <td>
                                <div style="font-weight:700; color:#0f172a;"><?php echo htmlspecialchars($atk['title']); ?></div>
                                <div style="font-size:0.82rem; color:#64748b;"><?php echo htmlspecialchars($atk['message']); ?></div>
                                <small style="color:#94a3b8;"><?php echo date('d M Y, h:i A', strtotime($atk['created_at'])); ?></small>
                            </td>
                            <td>
                                <?php if ((int)$atk['is_read'] === 1): ?>
                                    <span class="status-badge status-active"><i class="fas fa-check"></i> Completed</span>
                                    <?php if (!empty($atk['completed_at'])): ?>
                                        <div style="font-size:0.72rem; color:#64748b; margin-top:4px;"><?php echo date('d M, h:i A', strtotime($atk['completed_at'])); ?></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="status-badge" style="background:#fef3c7; color:#b45309;"><i class="fas fa-clock"></i> Pending</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:0.85rem; color:#334155;">
                                <?php echo !empty($atk['teacher_reply']) ? htmlspecialchars($atk['teacher_reply']) : '<span style="color:#94a3b8;">—</span>'; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Add/Edit Modal -->
        <div class="modal" id="teacherModal">
            <div class="modal-content">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:30px;">
                    <h2 style="color: var(--portal-blue); font-weight: 800; font-size: 1.8rem; margin:0;" id="teacherModalTitle">Teacher & Staff Profile</h2>
                    <button type="button" onclick="hideModal()" style="background:none;border:none;font-size:1.5rem;cursor:pointer;color:#9aa5ce;">✕</button>
                </div>

                <form action="" method="POST" enctype="multipart/form-data" id="teacherForm" onsubmit="syncDepartmentValue()">
                    <input type="hidden" name="id" id="teacher_id">
                    <input type="hidden" name="existing_photo" id="existing_photo">

                    <div style="display:flex; gap:30px; align-items:flex-start; margin-bottom:25px;">
                        <div style="flex-shrink:0; text-align:center;">
                            <div id="photoPreviewCircle" style="width:100px; height:100px; border-radius:50%; background:#eef2ff; border:3px dashed #c7d2fe; display:flex; align-items:center; justify-content:center; overflow:hidden; margin:0 auto 8px; cursor:pointer; position:relative;">
                                <img id="photoPreviewImg" src="" alt="" style="width:100%; height:100%; object-fit:cover; display:none; border-radius:50%;">
                                <i id="photoPreviewIcon" class="fas fa-camera" style="font-size:1.8rem; color:#a5b4fc;"></i>
                                <input type="file" name="photo" id="photo_input" accept="image/*" style="position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%;" onchange="previewPhoto(this)">
                            </div>
                            <div style="font-size:0.75rem; color:#9aa5ce; font-weight:600;">Profile Photo</div>
                        </div>
                        <div style="flex:1;">
                            <div class="portal-input-group">
                                <label>Full Name <span style="color:red">*</span></label>
                                <input type="text" name="name" id="name" required>
                            </div>
                            <div class="portal-form-row">
                                <div class="portal-input-group">
                                    <label>Email Address <span style="color:red">*</span></label>
                                    <input type="email" name="email" id="email" required>
                                </div>
                                <div class="portal-input-group">
                                    <label>Phone Number</label>
                                    <input type="text" name="phone" id="phone">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="portal-form-row" style="grid-template-columns: 1fr 1fr;">
                        <div class="portal-input-group">
                            <label>Department <span style="color:red">*</span></label>
                            <select name="department_select" id="department_select" required onchange="handleDepartmentChange(this.value)">
                                <option value="">-- Select Department --</option>
                                
                                <optgroup label="Staff & Operations Departments">
                                    <option value="Food Department">Food Department (Mess / Kitchen)</option>
                                    <option value="Hostel & Residential">Hostel & Residential</option>
                                    <option value="Administration & Office">Administration & Office</option>
                                    <option value="Accounts & Finance">Accounts & Finance</option>
                                    <option value="Transport & Bus Service">Transport & Bus Service</option>
                                    <option value="Maintenance & Housekeeping">Maintenance & Housekeeping</option>
                                    <option value="Security & Guard">Security & Guard</option>
                                    <option value="Medical & Health">Medical & Health</option>
                                </optgroup>

                                <optgroup label="Academic & Teaching Departments">
                                    <option value="Basic">Basic (Junior / Primary)</option>
                                    <option value="Navodya Special">Navodya Special</option>
                                    <option value="Competitive">Competitive Preparation</option>
                                    <option value="Science & Mathematics">Science & Mathematics</option>
                                    <option value="Social Studies">Social Studies</option>
                                    <option value="Languages">Languages (Hindi / English / Sanskrit)</option>
                                    <option value="Computer & IT">Computer & IT</option>
                                    <option value="Physical Education & Sports">Physical Education & Sports</option>
                                    <option value="Art & Cultural">Art & Cultural</option>
                                </optgroup>

                                <optgroup label="Custom Department">
                                    <option value="Other">Other / Custom Department...</option>
                                </optgroup>
                            </select>
                            <input type="hidden" name="department" id="department">
                            <div id="custom_dept_wrapper" style="display:none; margin-top:8px;">
                                <input type="text" id="custom_department_input" placeholder="Type custom department name..." oninput="syncDepartmentValue()">
                            </div>
                        </div>
                        <div class="portal-input-group">
                            <label>Designation</label>
                            <input type="text" name="designation" id="designation" list="designation_options" placeholder="e.g. Senior Teacher, Head Cook">
                            <datalist id="designation_options">
                                <option value="Senior Teacher">
                                <option value="Assistant Teacher">
                                <option value="Navodaya Faculty">
                                <option value="Head Cook / Chef">
                                <option value="Kitchen Helper / Mess Staff">
                                <option value="Hostel Warden">
                                <option value="Bus Driver">
                                <option value="Bus Conductor">
                                <option value="Accountant / Office Clerk">
                                <option value="Security Guard">
                                <option value="Maintenance Staff">
                                <option value="Peon / Attendant">
                            </datalist>
                        </div>
                    </div>

                    <div class="portal-form-row" style="grid-template-columns: 1fr 1fr 1fr;">
                        <div class="portal-input-group">
                            <label>Join Date</label>
                            <input type="date" name="join_date" id="join_date">
                        </div>
                        <div class="portal-input-group">
                            <label>Base Salary (₹)</label>
                            <input type="number" name="salary" id="salary" step="0.01" value="0.00">
                        </div>
                        <div class="portal-input-group">
                            <label>Status</label>
                            <select name="status" id="status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="portal-btn-row" style="margin-top:35px;">
                        <button type="submit" name="save_teacher" class="btn-portal w-100" style="padding:18px;"><i class="fas fa-save"></i> Save Teacher & Staff</button>
                        <button type="button" class="btn-glass w-100" onclick="hideModal()">Discard</button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <script>
        function handleDepartmentChange(val) {
            const customWrapper = document.getElementById('custom_dept_wrapper');
            const customInput = document.getElementById('custom_department_input');
            const hiddenDept = document.getElementById('department');
            
            if (val === 'Other') {
                customWrapper.style.display = 'block';
                customInput.focus();
                hiddenDept.value = customInput.value.trim();
            } else {
                customWrapper.style.display = 'none';
                hiddenDept.value = val;
            }
        }

        function syncDepartmentValue() {
            const sel = document.getElementById('department_select');
            if (sel.value === 'Other') {
                document.getElementById('department').value = document.getElementById('custom_department_input').value.trim();
            } else {
                document.getElementById('department').value = sel.value;
            }
        }

        function showModal() {
            document.getElementById('teacherModal').style.display = 'flex';
            document.getElementById('teacher_id').value = '';
            document.getElementById('existing_photo').value = '';
            document.getElementById('photoPreviewImg').style.display = 'none';
            document.getElementById('photoPreviewImg').src = '';
            document.getElementById('photoPreviewIcon').style.display = 'flex';
            document.querySelector('#teacherModal form').reset();
            document.getElementById('department_select').value = '';
            document.getElementById('department').value = '';
            document.getElementById('custom_dept_wrapper').style.display = 'none';
            document.getElementById('custom_department_input').value = '';
            document.getElementById('status').value = 'active';
            document.getElementById('teacherModalTitle').textContent = 'Add Teacher & Staff Profile';
        }

        function hideModal() {
            document.getElementById('teacherModal').style.display = 'none';
        }

        function previewPhoto(input) {
            if (input.files && input.files[0]) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    var img = document.getElementById('photoPreviewImg');
                    var icon = document.getElementById('photoPreviewIcon');
                    img.src = e.target.result;
                    img.style.display = 'block';
                    icon.style.display = 'none';
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

        function editTeacher(data) {
            document.getElementById('teacherModal').style.display = 'flex';
            document.getElementById('teacherModalTitle').textContent = 'Edit Profile - ' + data.name;
            document.getElementById('teacher_id').value = data.id;
            document.getElementById('name').value = data.name;
            document.getElementById('email').value = data.email;
            document.getElementById('phone').value = data.phone;
            document.getElementById('designation').value = data.designation;
            document.getElementById('join_date').value = data.join_date;
            document.getElementById('salary').value = data.salary;
            document.getElementById('status').value = data.status;
            
            // Handle Department Option
            const deptSel = document.getElementById('department_select');
            const customWrapper = document.getElementById('custom_dept_wrapper');
            const customInput = document.getElementById('custom_department_input');
            const hiddenDept = document.getElementById('department');

            const currentDept = data.department || '';
            hiddenDept.value = currentDept;

            let matched = false;
            for (let i = 0; i < deptSel.options.length; i++) {
                if (deptSel.options[i].value && deptSel.options[i].value.toLowerCase() === currentDept.toLowerCase()) {
                    deptSel.selectedIndex = i;
                    matched = true;
                    break;
                }
            }

            if (!matched && currentDept !== '') {
                deptSel.value = 'Other';
                customWrapper.style.display = 'block';
                customInput.value = currentDept;
            } else {
                if (!matched) deptSel.value = '';
                customWrapper.style.display = 'none';
                customInput.value = '';
            }
            
            document.getElementById('existing_photo').value = data.photo || '';
            if (data.photo) {
                var img = document.getElementById('photoPreviewImg');
                var icon = document.getElementById('photoPreviewIcon');
                img.src = '../' + data.photo;
                img.style.display = 'block';
                icon.style.display = 'none';
            } else {
                document.getElementById('photoPreviewImg').style.display = 'none';
                document.getElementById('photoPreviewIcon').style.display = 'flex';
            }
        }

        function openTeacherDocsModal(data) {
            document.getElementById('doc_teacher_id').value = data.id;
            document.getElementById('docModalTeacherName').textContent = data.name || 'Teacher';
            document.getElementById('docs_review_status').value = data.docs_review_status || 'pending';
            document.getElementById('docs_review_remark').value = data.docs_review_remark || '';

            const setLink = (elId, path) => {
                const el = document.getElementById(elId);
                if (path) {
                    el.innerHTML = `<a href="../${path}" target="_blank" style="color:#16a34a;font-weight:800;text-decoration:none;"><i class="fas fa-eye"></i> View Uploaded PDF</a>`;
                } else {
                    el.innerHTML = `<span style="color:#d97706;font-weight:700;">Not uploaded yet</span>`;
                }
            };
            setLink('curEduLink', data.educational_details_pdf);
            setLink('curResumeLink', data.resume_pdf);
            setLink('curPassbookLink', data.passbook_pdf);

            document.getElementById('teacherDocsModal').style.display = 'flex';
        }
        function hideTeacherDocsModal() {
            document.getElementById('teacherDocsModal').style.display = 'none';
        }

        function openAssignTaskModal(teacherId, teacherName) {
            document.getElementById('task_teacher_id').value = teacherId;
            document.getElementById('taskModalTargetName').textContent = teacherName || 'All Active Teachers';
            document.getElementById('assignTaskModal').style.display = 'flex';
        }
        function hideAssignTaskModal() {
            document.getElementById('assignTaskModal').style.display = 'none';
        }
    </script>

    <!-- Assign Task to Teacher Modal -->
    <div class="modal" id="assignTaskModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.7); backdrop-filter:blur(6px); z-index:99999; align-items:center; justify-content:center; padding:16px;">
        <div class="modal-content" style="background:#fff; border-radius:24px; padding:28px; width:100%; max-width:520px; max-height:90vh; overflow-y:auto; box-shadow:0 25px 60px rgba(0,0,0,0.3);">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px;">
                <h2 style="margin:0; font-size:1.25rem; color:#0f172a;"><i class="fas fa-tasks" style="color:#d97706;"></i> Assign Task: <span id="taskModalTargetName"></span></h2>
                <button type="button" onclick="hideAssignTaskModal()" style="background:#f1f5f9; border:none; width:32px; height:32px; border-radius:50%; cursor:pointer; color:#64748b;"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST">
                <input type="hidden" name="task_teacher_id" id="task_teacher_id" value="0">

                <div class="portal-input-group" style="margin-bottom:14px;">
                    <label>Task Title <span style="color:#dc2626;">*</span></label>
                    <input type="text" name="task_title" required placeholder="e.g. Upload Class 5 Weekly Progress / Submit Monthly Test Marks">
                </div>

                <div class="portal-input-group" style="margin-bottom:14px;">
                    <label>Task Instructions / Message <span style="color:#dc2626;">*</span></label>
                    <textarea name="task_message" rows="3" required placeholder="Write clear instructions for the teacher..." style="width:100%; padding:12px 14px; border:1.5px solid #e2e8f0; border-radius:12px; font-family:inherit; font-size:0.9rem;"></textarea>
                </div>

                <div class="portal-input-group" style="margin-bottom:14px;">
                    <label>Quick Action Link (Optional)</label>
                    <select name="task_target_url">
                        <option value="">No specific link (General Task)</option>
                        <option value="weekly_progress">Weekly Student Progress</option>
                        <option value="results.php">Test Results</option>
                        <option value="attendance.php">Mark Attendance</option>
                        <option value="documents">Faculty Documents (PDF)</option>
                    </select>
                </div>

                <label style="display:flex; align-items:center; gap:8px; font-size:0.88rem; font-weight:700; color:#b45309; margin-bottom:18px; cursor:pointer;">
                    <input type="checkbox" name="task_highlighted" value="1" checked> Highlight this task card on Teacher Dashboard
                </label>

                <div style="display:flex; gap:10px;">
                    <button type="submit" name="assign_teacher_task" class="btn-portal" style="flex:1; justify-content:center; background:linear-gradient(135deg, #d97706 0%, #f59e0b 100%);">
                        <i class="fas fa-paper-plane"></i> Assign Task
                    </button>
                    <button type="button" onclick="hideAssignTaskModal()" class="btn-glass">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Admin Teacher Documents Upload & Review Modal -->
    <div class="modal" id="teacherDocsModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.7); backdrop-filter:blur(6px); z-index:99999; align-items:center; justify-content:center; padding:16px;">
        <div class="modal-content" style="background:#fff; border-radius:24px; padding:28px; width:100%; max-width:560px; max-height:90vh; overflow-y:auto; box-shadow:0 25px 60px rgba(0,0,0,0.3);">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px;">
                <h2 style="margin:0; font-size:1.25rem; color:#0f172a;"><i class="fas fa-folder-open" style="color:#2563eb;"></i> Documents &amp; Review: <span id="docModalTeacherName"></span></h2>
                <button type="button" onclick="hideTeacherDocsModal()" style="background:#f1f5f9; border:none; width:32px; height:32px; border-radius:50%; cursor:pointer; color:#64748b;"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="doc_teacher_id" id="doc_teacher_id">

                <div class="portal-input-group" style="background:#f8fafc; padding:12px 14px; border-radius:14px; border:1px solid #e2e8f0; margin-bottom:12px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                        <label style="margin:0;">1. Combined Edu + Aadhaar PDF</label>
                        <span id="curEduLink" style="font-size:0.8rem;"></span>
                    </div>
                    <input type="file" name="admin_edu_pdf" accept=".pdf,application/pdf" style="font-size:0.82rem;">
                </div>

                <div class="portal-input-group" style="background:#f8fafc; padding:12px 14px; border-radius:14px; border:1px solid #e2e8f0; margin-bottom:12px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                        <label style="margin:0;">2. Resume / CV PDF</label>
                        <span id="curResumeLink" style="font-size:0.8rem;"></span>
                    </div>
                    <input type="file" name="admin_resume_pdf" accept=".pdf,application/pdf" style="font-size:0.82rem;">
                </div>

                <div class="portal-input-group" style="background:#f8fafc; padding:12px 14px; border-radius:14px; border:1px solid #e2e8f0; margin-bottom:16px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                        <label style="margin:0;">3. Bank Passbook PDF</label>
                        <span id="curPassbookLink" style="font-size:0.8rem;"></span>
                    </div>
                    <input type="file" name="admin_passbook_pdf" accept=".pdf,application/pdf" style="font-size:0.82rem;">
                </div>

                <div style="border-top:1px solid #e2e8f0; padding-top:14px; margin-bottom:16px;">
                    <div class="portal-input-group" style="margin-bottom:12px;">
                        <label>Admin Document Review Status</label>
                        <select name="docs_review_status" id="docs_review_status">
                            <option value="pending">Pending Review</option>
                            <option value="verified">Verified / Approved</option>
                            <option value="rejected">Rejected (Re-upload Required)</option>
                        </select>
                    </div>
                    <div class="portal-input-group" style="margin-bottom:0;">
                        <label>Review Remark / Feedback <small style="color:#64748b;">(visible to teacher)</small></label>
                        <input type="text" name="docs_review_remark" id="docs_review_remark" placeholder="e.g. All documents verified or Aadhaar scan unclear">
                    </div>
                </div>

                <div style="display:flex; gap:10px;">
                    <button type="submit" name="save_teacher_docs" class="btn-portal" style="flex:1; justify-content:center;">
                        <i class="fas fa-check-circle"></i> Save Documents &amp; Review
                    </button>
                    <button type="button" onclick="hideTeacherDocsModal()" class="btn-glass">Close</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
