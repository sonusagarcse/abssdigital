<?php
// admin/hostel.php - Tenant-Scoped Hostel & Boarding Allocation Manager
require_once 'includes/auth.php';

$tid = current_tenant_id();
$tenant = get_active_tenant($conn);
$msg = '';
$err = '';

if (!tenant_has_feature('hostel')) {
    $err = "The Hostel module is not enabled on your current subscription plan.";
}

// Handle Assign / Update Room Allocation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_hostel_alloc']) && tenant_has_feature('hostel')) {
    $student_id = (int)($_POST['student_id'] ?? 0);
    $block = trim($_POST['hostel_block'] ?? 'Block A');
    $room_no = trim($_POST['room_no'] ?? '');
    $bed_no = trim($_POST['bed_no'] ?? '');
    $warden = trim($_POST['warden_name'] ?? '');
    $mess_plan = trim($_POST['mess_plan'] ?? 'Standard Veg & Milk');

    if ($student_id <= 0 || $room_no === '') {
        $err = "Please select a student and enter a Room Number.";
    } else {
        // Verify student belongs to this tenant
        $chk = $conn->prepare("SELECT id, name FROM students WHERE id = ? AND COALESCE(tenant_id, 1) = ? LIMIT 1");
        $chk->bind_param("ii", $student_id, $tid);
        $chk->execute();
        $st = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (!$st) {
            $err = "Student not found in your institution.";
        } else {
            // Check existing active allocation
            $ex = $conn->prepare("SELECT id FROM hostel_allocations WHERE student_id = ? AND tenant_id = ? AND status = 'active' LIMIT 1");
            $ex->bind_param("ii", $student_id, $tid);
            $ex->execute();
            $ex_row = $ex->get_result()->fetch_assoc();
            $ex->close();

            if ($ex_row) {
                $upd = $conn->prepare("UPDATE hostel_allocations SET hostel_block=?, room_no=?, bed_no=?, warden_name=?, mess_plan=? WHERE id=? AND tenant_id=?");
                $upd->bind_param("sssssii", $block, $room_no, $bed_no, $warden, $mess_plan, $ex_row['id'], $tid);
                $upd->execute();
                $upd->close();
                $msg = "Hostel allocation updated for " . htmlspecialchars($st['name']) . ".";
            } else {
                $today_d = date('Y-m-d');
                $ins = $conn->prepare("INSERT INTO hostel_allocations (tenant_id, student_id, hostel_block, room_no, bed_no, warden_name, mess_plan, status, assigned_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?)");
                $ins->bind_param("iissssss", $tid, $student_id, $block, $room_no, $bed_no, $warden, $mess_plan, $today_d);
                $ins->execute();
                $ins->close();
                $msg = "Room $room_no ($block) assigned to " . htmlspecialchars($st['name']) . ".";
            }

            // Sync residence_type on student record
            $u_st = $conn->prepare("UPDATE students SET residence_type = 'hosteller' WHERE id = ? AND COALESCE(tenant_id, 1) = ?");
            $u_st->bind_param("ii", $student_id, $tid);
            $u_st->execute();
            $u_st->close();
        }
    }
}

// Handle Vacate
if (isset($_GET['vacate']) && is_numeric($_GET['vacate']) && tenant_has_feature('hostel')) {
    $aid = (int)$_GET['vacate'];
    $v = $conn->prepare("UPDATE hostel_allocations SET status = 'vacated' WHERE id = ? AND tenant_id = ?");
    $v->bind_param("ii", $aid, $tid);
    $v->execute();
    $v->close();
    header("Location: hostel?vacated=1");
    exit();
}
if (isset($_GET['vacated'])) {
    $msg = "Hostel bed vacated cleanly.";
}

// Fetch Hostel Statistics & Records (Tenant-Scoped)
$hostellers_q = $conn->prepare("
    SELECT s.id, s.name, s.reg_no, s.class_admitted, s.scholar_mode, s.phone,
           ha.id AS alloc_id, ha.hostel_block, ha.room_no, ha.bed_no, ha.warden_name, ha.mess_plan, ha.assigned_at
    FROM students s
    LEFT JOIN hostel_allocations ha ON s.id = ha.student_id AND ha.tenant_id = ? AND ha.status = 'active'
    WHERE COALESCE(s.tenant_id, 1) = ? AND s.status = 'active'
      AND (LOWER(TRIM(COALESCE(s.scholar_mode, ''))) LIKE '%host%' OR ha.id IS NOT NULL)
    ORDER BY ha.room_no ASC, s.name ASC
");
$hostellers_q->bind_param("ii", $tid, $tid);
$hostellers_q->execute();
$hostellers = $hostellers_q->get_result()->fetch_all(MYSQLI_ASSOC);
$hostellers_q->close();

$all_students_q = $conn->prepare("SELECT id, name, reg_no, class_admitted, scholar_mode FROM students WHERE COALESCE(tenant_id, 1) = ? AND status = 'active' ORDER BY name ASC");
$all_students_q->bind_param("i", $tid);
$all_students_q->execute();
$all_students = $all_students_q->get_result()->fetch_all(MYSQLI_ASSOC);
$all_students_q->close();

$assigned_rooms_cnt = 0;
foreach ($hostellers as $h) {
    if (!empty($h['alloc_id'])) {
        $assigned_rooms_cnt++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hostel Management | <?php echo htmlspecialchars($tenant['school_name']); ?></title>
    <?php include 'includes/head_css.php'; ?>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px; margin-bottom:22px;">
            <div>
                <h1 style="margin:0 0 4px;"><i class="fas fa-bed" style="color:#16a34a;"></i> Hostel &amp; Boarding Management</h1>
                <p style="margin:0;">Manage residential hostellers, room/bed assignments, wardens &amp; mess plans for <?php echo htmlspecialchars($tenant['branch_name']); ?>.</p>
            </div>
            <a href="dashboard" class="btn-glass"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
        </div>

        <?php if ($msg): ?>
            <div style="background:#f0fdf4; border:1px solid #86efac; color:#166534; padding:12px 18px; border-radius:12px; margin-bottom:18px; font-weight:700;">
                <i class="fas fa-check-circle"></i> <?php echo $msg; ?>
            </div>
        <?php endif; ?>
        <?php if ($err): ?>
            <div style="background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; padding:12px 18px; border-radius:12px; margin-bottom:18px; font-weight:700;">
                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($err); ?>
            </div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card" style="background:linear-gradient(145deg,#f0fdf4,#dcfce7); border-color:#bbf7d0;">
                <div class="stat-icon icon-green"><i class="fas fa-bed"></i></div>
                <div class="stat-info">
                    <h3><?php echo count($hostellers); ?></h3>
                    <p>Active Hostellers</p>
                </div>
            </div>
            <div class="stat-card" style="background:linear-gradient(145deg,#faf5ff,#ede9fe); border-color:#e9d5ff;">
                <div class="stat-icon icon-purple"><i class="fas fa-door-open"></i></div>
                <div class="stat-info">
                    <h3><?php echo $assigned_rooms_cnt; ?></h3>
                    <p>Rooms &amp; Beds Assigned</p>
                </div>
            </div>
            <div class="stat-card" style="background:linear-gradient(145deg,#f0f9ff,#dbeafe); border-color:#bfdbfe;">
                <div class="stat-icon icon-blue"><i class="fas fa-users"></i></div>
                <div class="stat-info">
                    <h3><?php echo max(0, count($all_students) - count($hostellers)); ?></h3>
                    <p>Day / Tuition Scholars</p>
                </div>
            </div>
        </div>

        <div style="display:grid; grid-template-columns: 1fr 2fr; gap:22px; align-items:start;">
            <!-- Assign Room Card -->
            <div class="portal-card">
                <h2 style="font-size:1.15rem; margin-bottom:16px;"><i class="fas fa-plus-circle" style="color:#7c3aed;"></i> Assign / Update Hostel Bed</h2>
                <form method="POST">
                    <div class="portal-input-group">
                        <label>Select Student</label>
                        <select name="student_id" required>
                            <option value="">-- Choose Student --</option>
                            <?php foreach ($all_students as $st): ?>
                                <option value="<?php echo (int)$st['id']; ?>">
                                    <?php echo htmlspecialchars($st['name'] . ' (' . ($st['reg_no'] ?: 'ID#' . $st['id']) . ' - ' . ($st['class_admitted'] ?: 'N/A') . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                        <div class="portal-input-group">
                            <label>Hostel Block</label>
                            <input type="text" name="hostel_block" value="Block A" placeholder="e.g. Block A / Boys">
                        </div>
                        <div class="portal-input-group">
                            <label>Room No *</label>
                            <input type="text" name="room_no" required placeholder="e.g. 104">
                        </div>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                        <div class="portal-input-group">
                            <label>Bed No</label>
                            <input type="text" name="bed_no" placeholder="e.g. B2">
                        </div>
                        <div class="portal-input-group">
                            <label>Warden Name</label>
                            <input type="text" name="warden_name" placeholder="Warden / Caretaker">
                        </div>
                    </div>
                    <div class="portal-input-group">
                        <label>Mess Plan</label>
                        <select name="mess_plan">
                            <option value="Standard Veg & Milk">Standard Veg &amp; Milk</option>
                            <option value="Special Nutrition Diet">Special Nutrition Diet</option>
                            <option value="No Mess (Room Only)">No Mess (Room Only)</option>
                        </select>
                    </div>
                    <button type="submit" name="save_hostel_alloc" class="btn-portal" style="width:100%;">
                        <i class="fas fa-save"></i> Save Allocation
                    </button>
                </form>
            </div>

            <!-- Hostellers Directory Table -->
            <div class="portal-card">
                <h2 style="font-size:1.15rem; margin-bottom:10px;"><i class="fas fa-list" style="color:#16a34a;"></i> Hostellers &amp; Room Register</h2>
                <div class="portal-table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Class</th>
                                <th>Block / Room</th>
                                <th>Mess Plan</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($hostellers)): ?>
                                <tr><td colspan="5" style="text-align:center; padding:26px; color:#94a3b8;">No hostellers found yet. Assign a student using the form.</td></tr>
                            <?php else: foreach ($hostellers as $h): ?>
                                <tr>
                                    <td>
                                        <strong style="color:#131943;"><?php echo htmlspecialchars($h['name']); ?></strong><br>
                                        <small style="color:#64748b;"><?php echo htmlspecialchars($h['reg_no'] ?: 'Reg N/A'); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($h['class_admitted'] ?: '-'); ?></td>
                                    <td>
                                        <?php if (!empty($h['alloc_id'])): ?>
                                            <span style="background:#dcfce7; color:#15803d; padding:4px 10px; border-radius:999px; font-size:0.78rem; font-weight:800;">
                                                <?php echo htmlspecialchars($h['hostel_block'] . ' • Rm ' . $h['room_no'] . (!empty($h['bed_no']) ? ' (' . $h['bed_no'] . ')' : '')); ?>
                                            </span>
                                            <?php if (!empty($h['warden_name'])): ?>
                                                <div style="font-size:0.74rem; color:#64748b; margin-top:3px;">Warden: <?php echo htmlspecialchars($h['warden_name']); ?></div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span style="background:#fef3c7; color:#b45309; padding:4px 10px; border-radius:999px; font-size:0.76rem; font-weight:700;">Room Unassigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($h['mess_plan'] ?: 'Standard Hostel'); ?></td>
                                    <td>
                                        <?php if (!empty($h['alloc_id'])): ?>
                                            <a href="?vacate=<?php echo (int)$h['alloc_id']; ?>" onclick="return confirm('Vacate this hostel bed?')" style="color:#dc2626; font-weight:700; text-decoration:none; font-size:0.82rem;">
                                                <i class="fas fa-sign-out-alt"></i> Vacate
                                            </a>
                                        <?php else: ?>
                                            <span style="color:#94a3b8; font-size:0.8rem;">Use form &larr;</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
