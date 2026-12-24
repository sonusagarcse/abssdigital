<?php
/**
 * includes/tenant_helper.php
 * Multi-Tenant SaaS Resolution, Provisioning, Feature Flags & Academic Session Helpers
 */

if (!function_exists('get_saas_table_exists')) {
    function get_saas_table_exists($conn, string $table): bool
    {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }
        $safe = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $res = @$conn->query("SHOW TABLES LIKE '$safe'");
        $cache[$table] = ($res && $res->num_rows > 0);
        return $cache[$table];
    }
}

if (!function_exists('resolve_active_tenant_id')) {
    function resolve_active_tenant_id($conn = null, bool $force_refresh = false): int
    {
        static $resolved_id = null;
        if ($resolved_id !== null && !$force_refresh) {
            return $resolved_id;
        }

        if (!$conn && function_exists('getDB')) {
            $conn = getDB();
        }
        if (!$conn || !get_saas_table_exists($conn, 'saas_tenants')) {
            $resolved_id = 1;
            return 1;
        }

        // 1. Explicit tenant_slug in URL route (/s/{slug}/...)
        if (!empty($_GET['tenant_slug'])) {
            $slug = strtolower(preg_replace('/[^a-z0-9\-_]/', '', (string)$_GET['tenant_slug']));
            if ($slug !== '') {
                $stmt = $conn->prepare("SELECT id FROM saas_tenants WHERE slug = ? LIMIT 1");
                if ($stmt) {
                    $stmt->bind_param("s", $slug);
                    $stmt->execute();
                    $row = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if ($row) {
                        $resolved_id = (int)$row['id'];
                        return $resolved_id;
                    }
                }
            }
        }

        // 2. Authenticated Session Tenant (highest priority for portal logged-in users)
        if (!empty($_SESSION['tenant_id']) && (int)$_SESSION['tenant_id'] > 0) {
            $resolved_id = (int)$_SESSION['tenant_id'];
            return $resolved_id;
        }

        // 3. Custom Domain or Subdomain matching
        $host = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0] ?? '');
        if ($host !== '' && $host !== 'localhost' && !filter_var($host, FILTER_VALIDATE_IP)) {
            $stmt = $conn->prepare("SELECT id FROM saas_tenants WHERE LOWER(custom_domain) = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("s", $host);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    $resolved_id = (int)$row['id'];
                    return $resolved_id;
                }
            }
            $parts = explode('.', $host);
            if (count($parts) >= 3 && !in_array($parts[0], ['www', 'abss', 'mail', 'ftp'], true)) {
                $sub = $parts[0];
                $stmt = $conn->prepare("SELECT id FROM saas_tenants WHERE slug = ? LIMIT 1");
                if ($stmt) {
                    $stmt->bind_param("s", $sub);
                    $stmt->execute();
                    $row = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if ($row) {
                        $resolved_id = (int)$row['id'];
                        return $resolved_id;
                    }
                }
            }
        }

        // 4. Default Primary Branch (Tenant #1: Imamganj)
        $resolved_id = 1;
        return 1;
    }
}

if (!function_exists('current_tenant_id')) {
    function current_tenant_id(): int
    {
        return resolve_active_tenant_id();
    }
}

if (!function_exists('get_active_tenant')) {
    function get_active_tenant($conn = null, bool $force_refresh = false): array
    {
        static $cached_tenant = null;
        if ($cached_tenant !== null && !$force_refresh) {
            return $cached_tenant;
        }

        if (!$conn && function_exists('getDB')) {
            $conn = getDB();
        }
        $tid = resolve_active_tenant_id($conn, $force_refresh);

        $fallback = [
            'id' => 1,
            'school_code' => 'ABSS-IMG',
            'school_name' => 'ABSS Foundation & Competitive Academy',
            'branch_name' => 'Imamganj',
            'tagline' => 'Strong Foundation | Competitive Preparation | Holistic Development',
            'slug' => 'imamganj',
            'custom_domain' => '',
            'principal_name' => 'Suman Sir',
            'email' => '',
            'phone' => '',
            'address' => 'Imamganj, Gaya, Bihar',
            'logo_path' => 'assets/logo.png',
            'campus_banner_path' => '',
            'primary_color' => '#7c3aed',
            'sidebar_color' => '#161d52',
            'plan_id' => 1,
            'plan_name' => 'Residential Pro',
            'subscription_status' => 'active',
            'features' => [
                'hostel' => true,
                'competitive_prep' => true,
                'online_payments' => true,
                'whatsapp' => true,
                'blog_cms' => true,
                'pyq_store' => true,
                'mobile_app' => true,
            ],
        ];

        if (!$conn || !get_saas_table_exists($conn, 'saas_tenants')) {
            $cached_tenant = $fallback;
            return $cached_tenant;
        }

        $stmt = $conn->prepare("
            SELECT t.*, p.plan_name, p.features_json
            FROM saas_tenants t
            LEFT JOIN saas_plans p ON t.plan_id = p.id
            WHERE t.id = ?
            LIMIT 1
        ");
        if ($stmt) {
            $stmt->bind_param("i", $tid);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                $features = json_decode($row['features_json'] ?? '', true);
                if (!is_array($features)) {
                    $features = $fallback['features'];
                }
                $row['features'] = array_merge($fallback['features'], $features);
                $cached_tenant = array_merge($fallback, $row);
                return $cached_tenant;
            }
        }

        $cached_tenant = $fallback;
        return $cached_tenant;
    }
}

if (!function_exists('tenant_has_feature')) {
    function tenant_has_feature(string $feature): bool
    {
        return true; // Plan-free multi-branch SaaS: all modules enabled for every branch
    }
}

if (!function_exists('find_tenant_by_identifier')) {
    function find_tenant_by_identifier($conn, string $identifier): ?array
    {
        $clean = trim($identifier);
        if ($clean === '' || !get_saas_table_exists($conn, 'saas_tenants')) {
            return null;
        }
        $stmt = $conn->prepare("
            SELECT * FROM saas_tenants
            WHERE LOWER(school_code) = LOWER(?) OR LOWER(slug) = LOWER(?) OR id = ?
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $id_num = ctype_digit($clean) ? (int)$clean : 0;
        $stmt->bind_param("ssi", $clean, $clean, $id_num);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('get_all_active_tenants')) {
    function get_all_active_tenants($conn): array
    {
        $list = [];
        if (!$conn || !get_saas_table_exists($conn, 'saas_tenants')) {
            return $list;
        }
        $res = $conn->query("SELECT id, school_code, school_name, branch_name, slug, subscription_status FROM saas_tenants WHERE subscription_status IN ('active','trial') ORDER BY id ASC");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $list[] = $r;
            }
        }
        return $list;
    }
}

if (!function_exists('get_tenant_academic_sessions')) {
    function get_tenant_academic_sessions($conn, ?int $tenant_id = null): array
    {
        $tid = $tenant_id ?? current_tenant_id();
        $sessions = [];
        if ($conn && get_saas_table_exists($conn, 'academic_sessions')) {
            $stmt = $conn->prepare("SELECT * FROM academic_sessions WHERE tenant_id = ? ORDER BY is_current DESC, id DESC");
            if ($stmt) {
                $stmt->bind_param("i", $tid);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = $res->fetch_assoc()) {
                    $sessions[] = $r;
                }
                $stmt->close();
            }
        }
        if (empty($sessions)) {
            $sessions[] = ['id' => 1, 'tenant_id' => $tid, 'session_label' => '2026 - 27', 'is_current' => 1];
            $sessions[] = ['id' => 2, 'tenant_id' => $tid, 'session_label' => '2027 - 28', 'is_current' => 0];
        }
        return $sessions;
    }
}

if (!function_exists('get_active_academic_session')) {
    function get_active_academic_session($conn, ?int $tenant_id = null): array
    {
        $sessions = get_tenant_academic_sessions($conn, $tenant_id);
        $wanted_id = (int)($_SESSION['active_session_id'] ?? 0);
        if ($wanted_id > 0) {
            foreach ($sessions as $s) {
                if ((int)$s['id'] === $wanted_id) {
                    return $s;
                }
            }
        }
        foreach ($sessions as $s) {
            if (!empty($s['is_current'])) {
                return $s;
            }
        }
        return $sessions[0];
    }
}

if (!function_exists('tenant_upload_paths')) {
    function tenant_upload_paths(string $sub = '', ?int $tenant_id = null): array
    {
        $tid = $tenant_id ?? current_tenant_id();
        $clean_sub = trim(str_replace(['..', '\\'], ['', '/'], $sub), '/');
        if ($tid === 1) {
            $rel = 'uploads/' . ($clean_sub !== '' ? $clean_sub . '/' : '');
        } else {
            $rel = 'uploads/tenants/' . $tid . '/' . ($clean_sub !== '' ? $clean_sub . '/' : '');
        }
        $abs = dirname(__DIR__) . '/' . $rel;
        if (!is_dir($abs)) {
            @mkdir($abs, 0755, true);
        }
        return ['abs' => $abs, 'rel' => $rel];
    }
}

if (!function_exists('generate_next_abss_branch_code')) {
    /**
     * Generate sequential branch code in format ABSS-{STATE}001 (e.g. ABSS-BR001).
     */
    function generate_next_abss_branch_code($conn, string $state_code = 'BR'): string
    {
        $st = strtoupper(preg_replace('/[^A-Z]/i', '', $state_code));
        if (strlen($st) !== 2) {
            $st = 'BR';
        }
        $prefix = 'ABSS-' . $st;
        $like = $prefix . '%';
        $max_num = 0;

        $q = $conn->prepare("SELECT school_code FROM saas_tenants WHERE school_code LIKE ?");
        if ($q) {
            $q->bind_param("s", $like);
            $q->execute();
            $res = $q->get_result();
            while ($row = $res->fetch_assoc()) {
                if (preg_match('/^ABSS-' . preg_quote($st, '/') . '(\d+)$/i', (string)$row['school_code'], $m)) {
                    $n = (int)$m[1];
                    if ($n > $max_num) $max_num = $n;
                }
            }
            $q->close();
        }

        if (get_saas_table_exists($conn, 'saas_archived_contacts')) {
            $qa = $conn->prepare("SELECT school_code FROM saas_archived_contacts WHERE school_code LIKE ?");
            if ($qa) {
                $qa->bind_param("s", $like);
                $qa->execute();
                $ares = $qa->get_result();
                while ($row = $ares->fetch_assoc()) {
                    if (preg_match('/^ABSS-' . preg_quote($st, '/') . '(\d+)$/i', (string)$row['school_code'], $m)) {
                        $n = (int)$m[1];
                        if ($n > $max_num) $max_num = $n;
                    }
                }
                $qa->close();
            }
        }

        $next = $max_num + 1;
        while (true) {
            $candidate = $prefix . str_pad((string)$next, 3, '0', STR_PAD_LEFT);
            $chk = $conn->prepare("SELECT id FROM saas_tenants WHERE school_code = ? LIMIT 1");
            if (!$chk) return $candidate;
            $chk->bind_param("s", $candidate);
            $chk->execute();
            $exists = $chk->get_result()->num_rows > 0;
            $chk->close();
            if (!$exists) return $candidate;
            $next++;
        }
    }
}

if (!function_exists('provision_new_saas_tenant')) {
    /**
     * Create a new School/Branch Tenant with starter sessions, document types,
     * competitive prep badges, and Principal Admin login account.
     */
    function provision_new_saas_tenant($conn, array $input): array
    {
        $school_name = trim((string)($input['school_name'] ?? ''));
        $branch_name = trim((string)($input['branch_name'] ?? 'Main Branch'));
        $tagline = trim((string)($input['tagline'] ?? 'Strong Foundation | Competitive Preparation | Holistic Development'));
        $principal_name = trim((string)($input['principal_name'] ?? 'Principal'));
        $email = trim((string)($input['email'] ?? ''));
        $phone = trim((string)($input['phone'] ?? ''));
        $address = trim((string)($input['address'] ?? ''));
        $state_code = strtoupper(preg_replace('/[^A-Z]/i', '', (string)($input['state_code'] ?? 'BR')));
        if (strlen($state_code) !== 2) {
            $state_code = 'BR';
        }
        $plan_id = max(1, (int)($input['plan_id'] ?? 1));
        $admin_username = trim((string)($input['admin_username'] ?? ''));
        $admin_password = (string)($input['admin_password'] ?? '');
        $raw_sub_status = (string)($input['subscription_status'] ?? 'active');
        $status = in_array($raw_sub_status, ['pending', 'trial', 'active', 'hold', 'suspended', 'expired'], true)
            ? $raw_sub_status
            : 'active';

        if ($school_name === '' || $admin_username === '' || $admin_password === '') {
            return ['success' => false, 'message' => 'School Name, Admin Username, and Password are required.'];
        }

        // Generate unique slug
        $raw_slug = trim((string)($input['slug'] ?? ''));
        $slug_base = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $raw_slug !== '' ? $raw_slug : ($branch_name !== 'Main Branch' ? $school_name . '-' . $branch_name : $school_name)));
        $slug_base = trim($slug_base, '-') ?: ('school-' . time());
        $slug = $slug_base;
        $i = 2;
        while (true) {
            $chk = $conn->prepare("SELECT id FROM saas_tenants WHERE slug = ? LIMIT 1");
            $chk->bind_param("s", $slug);
            $chk->execute();
            if ($chk->get_result()->num_rows === 0) {
                $chk->close();
                break;
            }
            $chk->close();
            $slug = $slug_base . '-' . $i;
            $i++;
        }

        // Generate school_code: pending registrations get a temporary REQ-XXXXX code until Admin approves;
        // approved/active schools immediately get ABSS-{STATE}001 (e.g. ABSS-BR001).
        $raw_code = strtoupper(preg_replace('/[^A-Z0-9\-]/i', '', (string)($input['school_code'] ?? '')));
        if ($status === 'pending' && $raw_code === '') {
            do {
                $school_code = 'REQ-' . random_int(10000, 99999);
                $chk = $conn->prepare("SELECT id FROM saas_tenants WHERE school_code = ? LIMIT 1");
                $chk->bind_param("s", $school_code);
                $chk->execute();
                $dup = $chk->get_result()->num_rows > 0;
                $chk->close();
            } while ($dup);
        } elseif ($raw_code === '') {
            $school_code = generate_next_abss_branch_code($conn, $state_code);
        } else {
            $school_code = $raw_code;
            $c_idx = 1;
            while (true) {
                $chk = $conn->prepare("SELECT id FROM saas_tenants WHERE school_code = ? LIMIT 1");
                $chk->bind_param("s", $school_code);
                $chk->execute();
                if ($chk->get_result()->num_rows === 0) {
                    $chk->close();
                    break;
                }
                $chk->close();
                $school_code = $raw_code . $c_idx;
                $c_idx++;
            }
        }

        // Ensure unique admin username
        $u_chk = $conn->prepare("SELECT id FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1");
        $u_chk->bind_param("s", $admin_username);
        $u_chk->execute();
        if ($u_chk->get_result()->num_rows > 0) {
            $u_chk->close();
            return ['success' => false, 'message' => "Admin username '$admin_username' is already in use. Please choose a unique username."];
        }
        $u_chk->close();

        $lifecycle_cfg = get_saas_lifecycle_config($conn);
        $trial_days = $lifecycle_cfg['trial_days'];
        $trial_ends = ($status === 'trial') ? date('Y-m-d', strtotime("+$trial_days days")) : null;
        $approved_at = ($status === 'trial' || $status === 'active') ? date('Y-m-d H:i:s') : null;
        $stmt = $conn->prepare("
            INSERT INTO saas_tenants
            (school_code, school_name, branch_name, tagline, slug, principal_name, email, phone, address, state_code, logo_path, plan_id, subscription_status, trial_ends_at, approved_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'assets/logo.png', ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            "ssssssssssisss",
            $school_code, $school_name, $branch_name, $tagline, $slug,
            $principal_name, $email, $phone, $address, $state_code, $plan_id, $status, $trial_ends, $approved_at
        );
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            return ['success' => false, 'message' => 'Failed to create school workspace: ' . $err];
        }
        $new_tenant_id = (int)$conn->insert_id;
        $stmt->close();

        // Create Primary School Admin Account
        $pw_hash = password_hash($admin_password, PASSWORD_DEFAULT);
        $u_stmt = $conn->prepare("INSERT INTO users (tenant_id, username, password, full_name, role, email) VALUES (?, ?, ?, ?, 'principal', ?)");
        if ($u_stmt) {
            $u_stmt->bind_param("issss", $new_tenant_id, $admin_username, $pw_hash, $principal_name, $email);
            $u_stmt->execute();
            $u_stmt->close();
        }

        // Seed Default Academic Sessions
        $cur_y = (int)date('Y');
        $cur_label = $cur_y . ' - ' . substr((string)($cur_y + 1), -2);
        $next_label = ($cur_y + 1) . ' - ' . substr((string)($cur_y + 2), -2);
        $s_stmt = $conn->prepare("INSERT INTO academic_sessions (tenant_id, session_label, start_date, end_date, is_current) VALUES (?, ?, ?, ?, ?)");
        if ($s_stmt) {
            $s1_start = "$cur_y-04-01";
            $s1_end = ($cur_y + 1) . "-03-31";
            $is_cur_1 = 1;
            $s_stmt->bind_param("isssi", $new_tenant_id, $cur_label, $s1_start, $s1_end, $is_cur_1);
            $s_stmt->execute();

            $s2_start = ($cur_y + 1) . "-04-01";
            $s2_end = ($cur_y + 2) . "-03-31";
            $is_cur_0 = 0;
            $s_stmt->bind_param("isssi", $new_tenant_id, $next_label, $s2_start, $s2_end, $is_cur_0);
            $s_stmt->execute();
            $s_stmt->close();
        }

        // Seed Starter Document Types for Student Verification
        $doc_types = ['Aadhaar Card', 'Birth Certificate', 'Transfer Certificate', 'Previous Marksheet', 'Passport Photo'];
        $d_stmt = $conn->prepare("INSERT INTO document_types (tenant_id, name, is_required) VALUES (?, ?, 0)");
        if ($d_stmt) {
            foreach ($doc_types as $dt) {
                $d_stmt->bind_param("is", $new_tenant_id, $dt);
                $d_stmt->execute();
            }
            $d_stmt->close();
        }

        // Seed Starter Competitive Preparation Tags
        $prep_tags = [
            ['JNV', 'Navodaya Vidyalaya Entrance', 'fas fa-award', 'JNVST', 1],
            ['Netarhat', 'Netarhat Vidyalaya Entrance', 'fas fa-graduation-cap', 'Premier', 2],
            ['BHU (CHS)', 'Central Hindu School Entrance', 'fas fa-university', 'Central', 3],
        ];
        $p_stmt = $conn->prepare("INSERT INTO schools (tenant_id, school_name, description, icon, badge_text, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
        if ($p_stmt) {
            foreach ($prep_tags as $pt) {
                $p_stmt->bind_param("issssi", $new_tenant_id, $pt[0], $pt[1], $pt[2], $pt[3], $pt[4]);
                $p_stmt->execute();
            }
            $p_stmt->close();
        }

        // Seed Starter Tenant Settings
        $seed_settings = [
            'school_name' => $school_name,
            'school_branch' => $branch_name,
            'school_tagline' => $tagline,
            'school_email' => $email,
            'school_phone' => $phone,
            'school_address' => $address,
            'late_fine_enabled' => '0',
            'late_fine_per_day' => '5',
            'late_fine_start_day' => '5',
        ];
        $ts_stmt = $conn->prepare("INSERT INTO tenant_settings (tenant_id, setting_key, setting_value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        if ($ts_stmt) {
            foreach ($seed_settings as $sk => $sv) {
                $ts_stmt->bind_param("iss", $new_tenant_id, $sk, $sv);
                $ts_stmt->execute();
            }
            $ts_stmt->close();
        }

        return [
            'success' => true,
            'tenant_id' => $new_tenant_id,
            'school_code' => $school_code,
            'slug' => $slug,
            'message' => "School '$school_name ($branch_name)' provisioned successfully!",
        ];
    }
}

if (!function_exists('getPlatformSettings')) {
    /**
     * Load global platform settings (SMTP, Firebase, Payment Gateways) directly from settings/site_settings.
     */
    function getPlatformSettings($conn = null): array
    {
        if (!$conn && function_exists('getDB')) {
            $conn = getDB();
        }
        $settings = [];
        $res2 = @$conn->query("SELECT setting_key, setting_value FROM site_settings");
        if ($res2) {
            while ($r = $res2->fetch_assoc()) {
                $settings[$r['setting_key']] = $r['setting_value'];
            }
        }
        $res1 = @$conn->query("SELECT setting_key, setting_value FROM settings");
        if ($res1) {
            while ($r = $res1->fetch_assoc()) {
                $settings[$r['setting_key']] = $r['setting_value'];
            }
        }
        return $settings;
    }
}

if (!function_exists('savePlatformSetting')) {
    /**
     * Save a Super Admin global setting (SMTP, Firebase, Razorpay, Cashfree) so all branches inherit it.
     */
    function savePlatformSetting(string $key, $val, $conn = null): void
    {
        if (!$conn && function_exists('getDB')) {
            $conn = getDB();
        }
        $str_val = is_string($val) ? trim($val) : (is_array($val) ? json_encode($val) : (string)$val);

        $s1 = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        if ($s1) {
            $s1->bind_param("ss", $key, $str_val);
            $s1->execute();
            $s1->close();
        }
        $s2 = $conn->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        if ($s2) {
            $s2->bind_param("ss", $key, $str_val);
            $s2->execute();
            $s2->close();
        }
        $preserve_branch_gw = in_array($key, [
            'active_payment_gateway', 'razorpay_key_id', 'razorpay_key_secret', 'razorpay_webhook_secret',
            'cashfree_env', 'cashfree_app_id', 'cashfree_secret_key'
        ], true);
        if (!$preserve_branch_gw && get_saas_table_exists($conn, 'tenant_settings')) {
            $del = $conn->prepare("DELETE FROM tenant_settings WHERE setting_key = ?");
            if ($del) {
                $del->bind_param("s", $key);
                $del->execute();
                $del->close();
            }
        }
        if (function_exists('getAllSettings')) {
            getAllSettings(true);
        }
    }
}

if (!function_exists('get_saas_lifecycle_config')) {
    /**
     * Load Super Admin configurable SaaS Trial, Activation Fee, and Auto-Delete settings.
     */
    function get_saas_lifecycle_config($conn = null): array
    {
        $ps = getPlatformSettings($conn);
        return [
            'trial_days' => max(1, (int)($ps['saas_trial_days'] ?? 5)),
            'activation_amount' => max(1.0, (float)($ps['saas_activation_amount'] ?? 4999)),
            'delete_after_days' => max(1, (int)($ps['saas_delete_after_days'] ?? 15)),
        ];
    }
}

if (!function_exists('delete_saas_tenant_completely')) {
    /**
     * Archive a tenant's contact details into saas_archived_contacts and permanently delete
     * all tenant-scoped data and the saas_tenants record. Never deletes tenant #1.
     */
    function delete_saas_tenant_completely($conn, int $tenant_id, string $notes = 'Unpaid trial hold expired'): bool
    {
        if ($tenant_id <= 1 || !get_saas_table_exists($conn, 'saas_tenants')) {
            return false;
        }
        $tq = $conn->prepare("SELECT * FROM saas_tenants WHERE id = ? LIMIT 1");
        if (!$tq) return false;
        $tq->bind_param("i", $tenant_id);
        $tq->execute();
        $tenant = $tq->get_result()->fetch_assoc();
        $tq->close();
        if (!$tenant) {
            return false;
        }

        if (get_saas_table_exists($conn, 'saas_archived_contacts')) {
            $ins = $conn->prepare("
                INSERT INTO saas_archived_contacts
                (school_code, school_name, branch_name, principal_name, email, phone, address, registered_at, trial_ended_at, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($ins) {
                $ins->bind_param(
                    "ssssssssss",
                    $tenant['school_code'],
                    $tenant['school_name'],
                    $tenant['branch_name'],
                    $tenant['principal_name'],
                    $tenant['email'],
                    $tenant['phone'],
                    $tenant['address'],
                    $tenant['created_at'],
                    $tenant['trial_ends_at'],
                    $notes
                );
                $ins->execute();
                $ins->close();
            }
        }

        $conn->query("SET FOREIGN_KEY_CHECKS = 0");
        $cols_res = $conn->query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'tenant_id'");
        if ($cols_res) {
            while ($c_row = $cols_res->fetch_row()) {
                $tbl = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$c_row[0]);
                if ($tbl !== '' && $tbl !== 'saas_tenants' && $tbl !== 'saas_archived_contacts') {
                    $del = $conn->prepare("DELETE FROM `$tbl` WHERE tenant_id = ?");
                    if ($del) {
                        $del->bind_param("i", $tenant_id);
                        $del->execute();
                        $del->close();
                    }
                }
            }
        }
        $del_t = $conn->prepare("DELETE FROM saas_tenants WHERE id = ?");
        if ($del_t) {
            $del_t->bind_param("i", $tenant_id);
            $del_t->execute();
            $del_t->close();
        }
        $conn->query("SET FOREIGN_KEY_CHECKS = 1");

        return true;
    }
}

if (!function_exists('sync_saas_tenant_lifecycle')) {
    /**
     * Automatically move expired Demo Trials to 'hold', and permanently delete
     * unpaid 'hold' accounts past the Super Admin configured deletion window
     * while preserving their contact details in saas_archived_contacts.
     */
    function sync_saas_tenant_lifecycle($conn, ?int $tenant_id = null): void
    {
        if (!$conn || !get_saas_table_exists($conn, 'saas_tenants')) {
            return;
        }
        $cfg = get_saas_lifecycle_config($conn);
        $del_days = (int)$cfg['delete_after_days'];
        $today = date('Y-m-d');

        // 1. Move expired trials to 'hold'
        if ($tenant_id !== null && $tenant_id > 1) {
            $u = $conn->prepare("
                UPDATE saas_tenants
                SET subscription_status = 'hold',
                    hold_started_at = COALESCE(hold_started_at, DATE_ADD(trial_ends_at, INTERVAL 1 DAY))
                WHERE id = ? AND id > 1 AND subscription_status = 'trial'
                  AND trial_ends_at IS NOT NULL AND trial_ends_at < ?
            ");
            if ($u) {
                $u->bind_param("is", $tenant_id, $today);
                $u->execute();
                $u->close();
            }
        } else {
            $u = $conn->prepare("
                UPDATE saas_tenants
                SET subscription_status = 'hold',
                    hold_started_at = COALESCE(hold_started_at, DATE_ADD(trial_ends_at, INTERVAL 1 DAY))
                WHERE id > 1 AND subscription_status = 'trial'
                  AND trial_ends_at IS NOT NULL AND trial_ends_at < ?
            ");
            if ($u) {
                $u->bind_param("s", $today);
                $u->execute();
                $u->close();
            }
        }

        // 2. Auto-delete 'hold' accounts past delete_after_days (saving contact info only)
        $sql_del = "SELECT id FROM saas_tenants
                    WHERE id > 1 AND subscription_status = 'hold'
                      AND DATE_ADD(COALESCE(hold_started_at, trial_ends_at, DATE(created_at)), INTERVAL ? DAY) <= ?";
        if ($tenant_id !== null && $tenant_id > 1) {
            $sql_del .= " AND id = ?";
            $q = $conn->prepare($sql_del);
            if ($q) {
                $q->bind_param("isi", $del_days, $today, $tenant_id);
                $q->execute();
                $rows = $q->get_result()->fetch_all(MYSQLI_ASSOC);
                $q->close();
                foreach ($rows as $r) {
                    delete_saas_tenant_completely($conn, (int)$r['id'], "Auto-deleted after {$del_days} days on hold without payment");
                }
            }
        } else {
            $q = $conn->prepare($sql_del);
            if ($q) {
                $q->bind_param("is", $del_days, $today);
                $q->execute();
                $rows = $q->get_result()->fetch_all(MYSQLI_ASSOC);
                $q->close();
                foreach ($rows as $r) {
                    delete_saas_tenant_completely($conn, (int)$r['id'], "Auto-deleted after {$del_days} days on hold without payment");
                }
            }
        }
    }
}

