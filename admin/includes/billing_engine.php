<?php
// admin/includes/billing_engine.php - Bulletproof Automated Monthly Fee Generation Engine
// CRITICAL: Designed to be 100% idempotent — never adds duplicate amounts on page reloads.

date_default_timezone_set('Asia/Kolkata');

if (!isset($skip_email)) {
    $skip_email = true;
}

// Current Evaluation Cycle (Single Active Month)
$engine_eval_date = (!empty($simulated_test_date)) ? $simulated_test_date : date('Y-m-d');
$current_eval_first = date('Y-m-01', strtotime($engine_eval_date));
$current_eval_last  = date('Y-m-t', strtotime($engine_eval_date));
$current_eval_name  = date('F Y', strtotime($engine_eval_date));  // e.g., "September 2026"
$current_eval_month = date('F', strtotime($engine_eval_date));    // e.g., "September"

$billing_generated_count = 0;
$billing_processed_students = [];

if (!function_exists('monthAlreadyBilled')) {
    function monthAlreadyBilled($conn, $sid, $month_name_full, $month_name_only) {
        $stmt = $conn->prepare(
            "SELECT id FROM fees_generated WHERE student_id = ? AND (month_for LIKE ? OR month_for LIKE ?) LIMIT 1"
        );
        $like_full  = "%" . $month_name_full . "%";
        $like_short = "%" . $month_name_only . "%";
        $stmt->bind_param("iss", $sid, $like_full, $like_short);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }
}

// Build student query (tenant-scoped)
$btid = function_exists('current_tenant_id') ? current_tenant_id() : 1;
if (isset($force_student_id) && $force_student_id > 0) {
    $query = "
        SELECT id, name, scholar_mode, base_fee, monthly_discount, parent_id, admission_date, last_billed_date, COALESCE(tenant_id, 1) AS tenant_id
        FROM students
        WHERE id = " . (int)$force_student_id . " AND COALESCE(tenant_id, 1) = $btid AND status = 'active'
    ";
} else {
    $query = "
        SELECT id, name, scholar_mode, base_fee, monthly_discount, parent_id, admission_date, last_billed_date, COALESCE(tenant_id, 1) AS tenant_id
        FROM students
        WHERE COALESCE(tenant_id, 1) = $btid AND status = 'active'
        ORDER BY id ASC
    ";
}

$active_students = $conn->query($query);

if ($active_students && $active_students->num_rows > 0) {
    if (!$skip_email) {
        require_once __DIR__ . '/../../includes/mail_helper.php';
    }

    $settings = function_exists('getAllSettings') ? getAllSettings() : [];
    $tuition_modes = !empty($settings['tuition_modes']) ? json_decode($settings['tuition_modes'], true) : [];

    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $fe_host = $_SERVER['HTTP_HOST'] ?? 'abss.lkvmbihar.in';
    $fe_base_url = (strpos($fe_host, 'localhost') !== false) ? "http://localhost/abss" : "$protocol://$fe_host";

    while ($student = $active_students->fetch_assoc()) {
        $sid     = (int)$student['id'];
        $s_tid   = (int)($student['tenant_id'] ?? $btid);
        $sname   = $student['name'];
        $base_fee = (float)$student['base_fee'];
        $discount = (float)$student['monthly_discount'];
        $scholar_mode = trim($student['scholar_mode'] ?? '');

        // ── 1. Check if student already has a bill for current evaluation month ──
        $already_billed = monthAlreadyBilled($conn, $sid, $current_eval_name, $current_eval_month);
        
        // ── 2. Collect any unbilled daily expenses ──
        $exp_query = $conn->query("SELECT id, item_name, amount FROM student_expenses WHERE student_id = $sid AND status = 'unbilled'");
        $exp_ids = [];
        $exp_amount = 0;
        $exp_remarks = [];
        if ($exp_query && $exp_query->num_rows > 0) {
            while ($exp = $exp_query->fetch_assoc()) {
                $exp_amount += (float)$exp['amount'];
                $exp_ids[] = $exp['id'];
                $exp_remarks[] = $exp['item_name'] . " (Expense): ₹" . number_format($exp['amount'], 2);
            }
        }

        // If student is ALREADY billed for this month:
        if ($already_billed) {
            // Attach unbilled daily expenses only if any exist
            if ($exp_amount > 0) {
                $exp_remark_str = implode(" | ", $exp_remarks);
                $existing_unpaid_res = $conn->query("SELECT id, amount, remark FROM fees_generated WHERE student_id = $sid AND status = 'unpaid' ORDER BY id DESC LIMIT 1");
                if ($existing_unpaid_res && $existing_unpaid_res->num_rows > 0) {
                    $eu = $existing_unpaid_res->fetch_assoc();
                    $new_total = round((float)$eu['amount'] + $exp_amount, 2);
                    $new_remark = trim($eu['remark'] ?? '') . " | " . $exp_remark_str;
                    $u = $conn->prepare("UPDATE fees_generated SET amount = ?, remark = ? WHERE id = ?");
                    $u->bind_param("dsi", $new_total, $new_remark, $eu['id']);
                    $u->execute();
                } else {
                    $billing_date = date('Y-m-d', strtotime($engine_eval_date));
                    $final_remark = "Daily Expense. " . $exp_remark_str;
                    $s = $conn->prepare("INSERT INTO fees_generated (tenant_id, student_id, amount, month_for, billing_date, remark, status) VALUES (?, ?, ?, ?, ?, ?, 'unpaid')");
                    $s->bind_param("iidsss", $s_tid, $sid, $exp_amount, $current_eval_name, $billing_date, $final_remark);
                    $s->execute();
                    $new_exp_bill_id = $conn->insert_id;
                    $new_inv_no = generate_invoice_number($billing_date, $conn);
                    $conn->query("UPDATE fees_generated SET invoice_no = '$new_inv_no' WHERE id = $new_exp_bill_id");
                }
                $ids_str = implode(",", $exp_ids);
                $conn->query("UPDATE student_expenses SET status = 'billed', billed_at = NOW() WHERE id IN ($ids_str)");
            }

            // Sync last_billed_date
            $conn->query("UPDATE students SET last_billed_date = '$current_eval_last' WHERE id = $sid AND (last_billed_date IS NULL OR last_billed_date < '$current_eval_last')");
            continue; // 100% IDEMPOTENT: Exits immediately with 0 regular tuition additions!
        }

        // ── 3. Check mid-month admission rule for current month ──
        if (!empty($student['admission_date'])) {
            $adm_dt = new DateTime($student['admission_date']);
            $adm_month_first = $adm_dt->format('Y-m-01');
            $adm_day = (int)$adm_dt->format('j');
            // If admitted mid-month in this same current month, first auto regular bill starts 1st of next month
            if ($adm_month_first === $current_eval_first && $adm_day > 1 && !isset($force_student_id)) {
                continue;
            }
        }

        // ── 4. Calculate Fee for Current Month ──
        if ($base_fee <= 0) {
            if (isset($tuition_modes[$scholar_mode]) && (float)$tuition_modes[$scholar_mode] > 0) {
                $base_fee = (float)$tuition_modes[$scholar_mode];
            } elseif (strpos(strtolower($scholar_mode), 'tuition') !== false) {
                $base_fee = (float)($settings['fee_tuition'] ?? 1500);
            } elseif (strpos(strtolower($scholar_mode), 'host') !== false) {
                $base_fee = (float)($settings['fee_hostler'] ?? 5000);
            } else {
                $base_fee = (float)($settings['fee_day_scholar'] ?? 3000);
            }
        }
        $net_base_fee = max(0, $base_fee - $discount);

        $month_for = $current_eval_name;
        $bill_month_date = $current_eval_first;
        $end_of_target = $current_eval_last;

        $total_amount = 0;
        $remark_parts = [];

        // Base fee
        $calc_net = round($net_base_fee, 2);
        $fee_title = !empty($scholar_mode) ? "$scholar_mode Fee" : "Tuition Fee";
        $remark_parts[] = "$fee_title: ₹" . number_format($calc_net, 2) . " ($month_for)";
        $total_amount += $calc_net;

        // Recurring monthly addons
        $addons_query = $conn->query("SELECT addon_name, amount FROM student_addons WHERE student_id = $sid");
        if ($addons_query && $addons_query->num_rows > 0) {
            while ($addon = $addons_query->fetch_assoc()) {
                $calc_addon = round((float)$addon['amount'], 2);
                $total_amount += $calc_addon;
                $remark_parts[] = $addon['addon_name'] . ": ₹" . number_format($calc_addon, 2) . " ($month_for)";
            }
        }

        // Unbilled daily expenses
        if (!empty($exp_ids)) {
            $total_amount += $exp_amount;
            $remark_parts = array_merge($remark_parts, $exp_remarks);
        }

        if ($total_amount <= 0 && empty($remark_parts)) {
            $conn->query("UPDATE students SET last_billed_date = '$end_of_target' WHERE id = $sid");
            continue;
        }

        $new_month_remark = implode(" | ", $remark_parts);

        // ── 5. Always Create a Fresh Invoice for Each New Month / Charge ──
        $conn->begin_transaction();
        try {
            $month_esc = $conn->real_escape_string($month_for);
            $same_month_q = $conn->query("SELECT id, amount, remark FROM fees_generated WHERE student_id = $sid AND month_for LIKE '%$month_esc%' ORDER BY id DESC LIMIT 1");
            $same_month_bill = ($same_month_q && $same_month_q->num_rows > 0) ? $same_month_q->fetch_assoc() : null;

            if ($same_month_bill && !empty($exp_ids)) {
                // Current month's bill already exists; create a separate fresh invoice for unbilled daily expenses
                $exp_remark_str = "Daily Expense. " . implode(" | ", $exp_remarks);
                $stmt = $conn->prepare("INSERT INTO fees_generated (tenant_id, student_id, amount, month_for, billing_date, remark, status) VALUES (?, ?, ?, ?, ?, ?, 'unpaid')");
                $stmt->bind_param("iidsss", $s_tid, $sid, $exp_amount, $month_for, $bill_month_date, $exp_remark_str);
                $stmt->execute();
                $invoice_id = $conn->insert_id;
                $new_inv_no = generate_invoice_number($bill_month_date, $conn);
                $conn->query("UPDATE fees_generated SET invoice_no = '$new_inv_no' WHERE id = $invoice_id");
            } elseif (!$same_month_bill) {
                $final_remark = "Auto-generated Bill. " . $new_month_remark;
                $stmt = $conn->prepare("INSERT INTO fees_generated (tenant_id, student_id, amount, month_for, billing_date, remark, status) VALUES (?, ?, ?, ?, ?, ?, 'unpaid')");
                $stmt->bind_param("iidsss", $s_tid, $sid, $total_amount, $month_for, $bill_month_date, $final_remark);
                $stmt->execute();
                $invoice_id = $conn->insert_id;
                $new_inv_no = generate_invoice_number($bill_month_date, $conn);
                $conn->query("UPDATE fees_generated SET invoice_no = '$new_inv_no' WHERE id = $invoice_id");
            } else {
                $invoice_id = (int)$same_month_bill['id'];
            }

            if (!empty($exp_ids)) {
                $ids_str = implode(",", $exp_ids);
                $conn->query("UPDATE student_expenses SET status = 'billed', billed_at = NOW() WHERE id IN ($ids_str)");
            }

            $conn->query("UPDATE students SET last_billed_date = '$end_of_target' WHERE id = $sid");
            $conn->commit();

            $billing_generated_count++;
            $billing_processed_students[] = $sname;

            if (function_exists('log_activity')) {
                log_activity('auto_bill_generated', "Automated bill of ₹" . number_format($total_amount, 2) . " processed for student " . $sname . " ($month_for)");
            }

        } catch (Exception $e) {
            $conn->rollback();
            error_log("Billing Engine Error for Student ID $sid: " . $e->getMessage());
        }
    }
}
?>
