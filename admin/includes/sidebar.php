<?php
// admin/includes/sidebar.php - Multi-Tenant Royal Navy Navigation Sidebar
if (defined('IS_COUNSELOR_VIEW')) {
    include __DIR__ . '/../../counselor/includes/sidebar.php';
    return;
}
if (defined('IS_SUPERADMIN_VIEW')) {
    include __DIR__ . '/../../superadmin/includes/head_css.php';
    include __DIR__ . '/../../superadmin/includes/sidebar.php';
    echo '<style>
        .main-content { margin-left: var(--sa-sidebar-w, 256px) !important; width: calc(100% - var(--sa-sidebar-w, 256px)) !important; max-width: none !important; padding: 26px 28px !important; }
        @media (max-width: 1024px) { .main-content { margin-left: 0 !important; width: 100% !important; padding: 66px 16px 24px !important; } }
        .sa-mobile-bridge-bar { display:none; position:fixed; top:0; left:0; right:0; height:54px; background:#161d52; color:#fff; z-index:1040; align-items:center; justify-content:space-between; padding:0 16px; box-shadow:0 2px 10px rgba(0,0,0,0.15); }
        @media (max-width: 1024px) { .sa-mobile-bridge-bar { display:flex; } }
    </style>
    <div class="sa-mobile-bridge-bar">
        <span style="font-weight:800; font-size:0.95rem;"><i class="fas fa-crown" style="color:#a78bfa; margin-right:6px;"></i>ABSS Super Admin</span>
        <button type="button" onclick="toggleSaSidebar()" style="background:rgba(255,255,255,0.12); color:#fff; border:none; width:36px; height:36px; border-radius:9px; font-size:1rem; cursor:pointer;"><i class="fas fa-bars"></i></button>
    </div>';
    return;
}

$current_page = str_replace('.php', '', basename($_SERVER['PHP_SELF']));
$base_app_url = defined('APP_URL') ? rtrim(APP_URL, '/') : '/abss';
$admin_url = $base_app_url . '/branch/';
$is_notif_page = (strpos($_SERVER['PHP_SELF'], 'notifications') !== false || $current_page == 'notifications');

$active_tenant = function_exists('get_active_tenant') ? get_active_tenant(isset($conn) ? $conn : null, true) : [
    'school_code' => 'ABSS-IMG',
    'school_name' => 'ABSS Foundation & Competitive Academy',
    'branch_name' => 'Imamganj',
    'logo_path' => 'assets/logo.png',
];
$tenant_logo_raw = trim((string)($active_tenant['logo_path'] ?? ''));
$tenant_logo_url = $base_app_url . '/' . ltrim($tenant_logo_raw !== '' ? $tenant_logo_raw : 'assets/logo.png', '/');
$tenant_school_label = trim((string)($active_tenant['school_name'] ?? 'ABSS'));
$tenant_branch_label = trim((string)($active_tenant['branch_name'] ?? 'Main Branch'));
$tenant_short_name = htmlspecialchars($tenant_branch_label !== '' ? $tenant_branch_label : $tenant_school_label);
$tenant_code_badge = htmlspecialchars($active_tenant['school_code'] ?? 'ABSS-IMG');
$show_hostel = function_exists('tenant_has_feature') ? tenant_has_feature('hostel') : true;

// Active Branch Navigation Group Flags
$is_students_active = in_array($current_page, ['students', 'admissions', 'parents', 'document_approvals']);
$is_academics_active = in_array($current_page, ['attendance', 'assign_groups', 'weekly_progress', 'syllabus']);
$is_study_active = in_array($current_page, ['study_pdfs', 'study_pyqs', 'study_toolkits', 'study_videos']);
$is_mkt_active = in_array($current_page, ['marketing_images', 'marketing_videos', 'marketing_audios']);
$is_exam_active = in_array($current_page, ['question_bank', 'online_exams', 'offline_exams', 'results']);
$is_fees_active = in_array($current_page, ['fees', 'fee_passbook', 'student_dues', 'unpaid_deposits', 'fine_system', 'view_bill', 'receipt', 'expenses', 'student_addons']);
$is_hostel_active = ($current_page === 'hostel');
$is_staff_active = in_array($current_page, ['teachers', 'teacher_attendance', 'teacher_expenses', 'teacher_invoices', 'print_teacher_invoice', 'counselors']);
$is_reports_active = in_array($current_page, ['whatsapp', 'notices', 'tickets']) || $is_notif_page;
?>

<style>
    .nav-section-title {
        font-size: 0.63rem;
        font-weight: 800;
        color: rgba(196, 181, 253, 0.72);
        text-transform: uppercase;
        letter-spacing: 0.09em;
        padding: 10px 12px 4px;
        margin-top: 4px;
        display: block;
    }
    .has-submenu { margin-bottom: 4px; }
    .submenu-toggle {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 10px 14px;
        border-radius: 12px;
        color: rgba(255, 255, 255, 0.85);
        font-weight: 600;
        text-decoration: none;
        font-size: 0.89rem;
        cursor: pointer;
        user-select: none;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .submenu-toggle:hover {
        background: rgba(255, 255, 255, 0.1);
        color: #ffffff;
        transform: translateX(2px);
    }
    .has-submenu.active-parent > .submenu-toggle {
        background: linear-gradient(90deg, #8b5cf6 0%, #6366f1 100%);
        color: #ffffff;
        font-weight: 700;
        box-shadow: 0 8px 20px rgba(124, 58, 237, 0.36);
    }
    .toggle-content { display: flex; align-items: center; gap: 12px; }
    .toggle-content i { width: 20px; text-align: center; font-size: 0.96rem; }
    .toggle-meta { display: flex; align-items: center; gap: 7px; }
    .count-pill {
        font-size: 0.65rem;
        font-weight: 800;
        background: rgba(255, 255, 255, 0.14);
        color: #e0e7ff;
        padding: 2px 7px;
        border-radius: 10px;
    }
    .has-submenu.active-parent .count-pill {
        background: rgba(255, 255, 255, 0.25);
        color: #ffffff;
    }
    .submenu-arrow {
        font-size: 0.7rem;
        color: rgba(255, 255, 255, 0.6);
        transition: transform 0.22s ease;
    }
    .has-submenu.open .submenu-arrow { transform: rotate(180deg); color: #ffffff; }
    .submenu-list {
        list-style: none;
        padding: 4px 0 6px 10px;
        margin: 4px 0 6px 16px;
        border-left: 1.5px solid rgba(196, 181, 253, 0.28);
        display: none;
    }
    .has-submenu.open .submenu-list { display: block; }
    .sub-link {
        display: flex;
        align-items: center;
        gap: 9px;
        padding: 7px 11px;
        border-radius: 9px;
        color: rgba(226, 232, 240, 0.85);
        text-decoration: none;
        font-size: 0.82rem;
        font-weight: 600;
        transition: all 0.18s ease;
        margin-bottom: 2px;
    }
    .sub-link:hover {
        background: rgba(255, 255, 255, 0.11);
        color: #ffffff;
        transform: translateX(2px);
    }
    .sub-link.active {
        background: rgba(139, 92, 246, 0.34);
        color: #ffffff;
        font-weight: 700;
        border: 1px solid rgba(196, 181, 253, 0.3);
    }
    .sub-link i { font-size: 0.8rem; width: 16px; text-align: center; opacity: 0.9; }
    @media print {
        .mobile-header, .mobile-bottom-nav, #adminBottomNav, .sidebar, .sidebar-overlay, .close-sidebar-btn, .hamburger-btn {
            display: none !important; visibility: hidden !important;
        }
    }
</style>

<!-- Mobile Sticky Header -->
<div class="mobile-header">
    <div class="mobile-brand" onclick="window.location.href='<?php echo $admin_url; ?>dashboard'" style="cursor:pointer;">
        <img src="<?php echo htmlspecialchars($tenant_logo_url); ?>" alt="Logo">
        <span><?php echo $tenant_short_name; ?> Portal</span>
    </div>
    <button class="hamburger-btn" onclick="toggleSidebar()" aria-label="Open Navigation">
        <i class="fas fa-bars"></i>
    </button>
</div>

<!-- Mobile Bottom Dock -->
<nav class="mobile-bottom-nav" id="adminBottomNav">
    <ul>
        <li>
            <a href="<?php echo $admin_url; ?>students" class="<?php echo $current_page == 'students' ? 'active' : ''; ?>">
                <i class="fas fa-user-graduate"></i><span>Students</span>
            </a>
        </li>
        <li>
            <a href="<?php echo $admin_url; ?>notifications" class="<?php echo $is_notif_page ? 'active' : ''; ?>">
                <i class="fas fa-bell"></i><span>Alerts</span>
            </a>
        </li>
        <li class="nav-center-item">
            <a href="<?php echo $admin_url; ?>fees" class="<?php echo $current_page == 'fees' ? 'active' : ''; ?>" title="Fee Ledger">
                <div class="center-btn-bubble"><i class="fas fa-wallet"></i></div>
                <span class="center-label">Fees</span>
            </a>
        </li>
        <li>
            <a href="<?php echo $admin_url; ?>attendance" class="<?php echo $current_page == 'attendance' ? 'active' : ''; ?>">
                <i class="fas fa-calendar-check"></i><span>Attendance</span>
            </a>
        </li>
        <li>
            <a href="javascript:void(0);" onclick="toggleSidebar()" id="adminBottomNavMenuBtn">
                <i class="fas fa-bars"></i><span>Menu</span>
            </a>
        </li>
    </ul>
</nav>

<div class="sidebar-overlay" onclick="toggleSidebar()"></div>

<div class="sidebar">
    <!-- Decorative Bottom Wave Vector -->
    <svg class="sidebar-wave-bg" viewBox="0 0 260 165" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0,78 C55,42 125,112 185,68 C220,42 245,58 260,72 L260,165 L0,165 Z" fill="rgba(124, 58, 237, 0.25)"/>
        <path d="M0,108 C70,74 140,136 215,96 C238,84 250,88 260,94 L260,165 L0,165 Z" fill="rgba(99, 102, 241, 0.22)"/>
    </svg>

    <button class="close-sidebar-btn" onclick="toggleSidebar()" aria-label="Close Navigation">
        <i class="fas fa-times"></i>
    </button>

    <div class="sidebar-brand" style="display:flex; flex-direction:column; align-items:center; text-align:center; padding:18px 14px 16px; gap:6px;">
        <div class="sidebar-crest" style="width:72px; height:72px; border-radius:18px; background:#ffffff; padding:6px; display:flex; align-items:center; justify-content:center; box-shadow:0 8px 22px rgba(0,0,0,0.28); overflow:hidden;">
            <img src="<?php echo htmlspecialchars($tenant_logo_url); ?>" alt="<?php echo $tenant_short_name; ?> Logo" onerror="this.onerror=null;this.src='<?php echo $base_app_url; ?>/assets/logo.png';" style="width:100%; height:100%; object-fit:contain; border-radius:12px;">
        </div>
        <span style="display:block; color:#ffffff; font-size:1.05rem; font-weight:800; line-height:1.2; letter-spacing:0.05em; margin-top:4px; word-break:break-word;"><?php echo $tenant_code_badge; ?></span>
        <?php if ($tenant_school_label !== ''): ?>
            <div style="color:rgba(224,231,255,0.82); font-size:0.7rem; font-weight:600; line-height:1.25; max-width:210px;"><?php echo htmlspecialchars($tenant_school_label); ?></div>
        <?php endif; ?>
    </div>

    <ul class="nav-menu">
        <!-- 1. DASHBOARD -->
        <li class="nav-item">
            <a href="<?php echo $admin_url; ?>dashboard" class="nav-link <?php echo $current_page == 'dashboard' ? 'active' : ''; ?>">
                <i class="fas fa-home"></i> Dashboard
            </a>
        </li>

        <!-- 2. STUDENTS -->
        <li class="nav-item has-submenu <?php echo $is_students_active ? 'open active-parent' : ''; ?>" id="menuStudents">
            <div class="submenu-toggle" onclick="toggleCategory('menuStudents', event)">
                <div class="toggle-content"><i class="fas fa-users"></i><span>Students</span></div>
                <div class="toggle-meta"><span class="count-pill">4</span><i class="fas fa-chevron-down submenu-arrow"></i></div>
            </div>
            <ul class="submenu-list">
                <li><a href="<?php echo $admin_url; ?>students" class="sub-link <?php echo $current_page == 'students' ? 'active' : ''; ?>"><i class="fas fa-user-graduate"></i> Student Directory</a></li>
                <li><a href="<?php echo $admin_url; ?>admissions" class="sub-link <?php echo $current_page == 'admissions' ? 'active' : ''; ?>"><i class="fas fa-user-plus"></i> Admissions</a></li>
                <li><a href="<?php echo $admin_url; ?>parents" class="sub-link <?php echo $current_page == 'parents' ? 'active' : ''; ?>"><i class="fas fa-user-friends"></i> Parents</a></li>
                <li><a href="<?php echo $admin_url; ?>document_approvals" class="sub-link <?php echo in_array($current_page, ['documents','document_approvals']) ? 'active' : ''; ?>"><i class="fas fa-file-check"></i> Document Verification</a></li>
            </ul>
        </li>

        <!-- 3. ACADEMICS -->
        <li class="nav-item has-submenu <?php echo $is_academics_active ? 'open active-parent' : ''; ?>" id="menuAcademics">
            <div class="submenu-toggle" onclick="toggleCategory('menuAcademics', event)">
                <div class="toggle-content"><i class="fas fa-book-open"></i><span>Academics</span></div>
                <div class="toggle-meta"><span class="count-pill">4</span><i class="fas fa-chevron-down submenu-arrow"></i></div>
            </div>
            <ul class="submenu-list">
                <li><a href="<?php echo $admin_url; ?>attendance" class="sub-link <?php echo $current_page == 'attendance' ? 'active' : ''; ?>"><i class="fas fa-calendar-check"></i> Attendance</a></li>
                <li><a href="<?php echo $admin_url; ?>assign_groups" class="sub-link <?php echo $current_page == 'assign_groups' ? 'active' : ''; ?>"><i class="fas fa-layer-group"></i> Classes &amp; Batches</a></li>
                <li><a href="<?php echo $admin_url; ?>weekly_progress" class="sub-link <?php echo $current_page == 'weekly_progress' ? 'active' : ''; ?>"><i class="fas fa-chart-line"></i> Weekly Progress</a></li>
                <li><a href="<?php echo $admin_url; ?>syllabus" class="sub-link <?php echo $current_page == 'syllabus' ? 'active' : ''; ?>"><i class="fas fa-book"></i> Syllabus</a></li>
            </ul>
        </li>

        <!-- 3b. STUDY MATERIAL -->
        <li class="nav-item has-submenu <?php echo $is_study_active ? 'open active-parent' : ''; ?>" id="menuStudyMaterial">
            <div class="submenu-toggle" onclick="toggleCategory('menuStudyMaterial', event)">
                <div class="toggle-content"><i class="fas fa-book-reader"></i><span>Study Material</span></div>
                <div class="toggle-meta"><span class="count-pill">4</span><i class="fas fa-chevron-down submenu-arrow"></i></div>
            </div>
            <ul class="submenu-list">
                <li><a href="<?php echo $admin_url; ?>study_pdfs" class="sub-link <?php echo $current_page == 'study_pdfs' ? 'active' : ''; ?>"><i class="fas fa-file-pdf"></i> PDF</a></li>
                <li><a href="<?php echo $admin_url; ?>study_pyqs" class="sub-link <?php echo $current_page == 'study_pyqs' ? 'active' : ''; ?>"><i class="fas fa-file-lines"></i> PYQ</a></li>
                <li><a href="<?php echo $admin_url; ?>study_toolkits" class="sub-link <?php echo $current_page == 'study_toolkits' ? 'active' : ''; ?>"><i class="fas fa-toolbox"></i> ToolKit</a></li>
                <li><a href="<?php echo $admin_url; ?>study_videos" class="sub-link <?php echo $current_page == 'study_videos' ? 'active' : ''; ?>"><i class="fas fa-video"></i> Videos</a></li>
            </ul>
        </li>


        <!-- 4. EXAM & RESULTS -->
        <li class="nav-item has-submenu <?php echo $is_exam_active ? 'open active-parent' : ''; ?>" id="menuExamResults">
            <div class="submenu-toggle" onclick="toggleCategory('menuExamResults', event)">
                <div class="toggle-content"><i class="fas fa-award"></i><span>Exam &amp; Results</span></div>
                <div class="toggle-meta"><span class="count-pill">4</span><i class="fas fa-chevron-down submenu-arrow"></i></div>
            </div>
            <ul class="submenu-list">
                <li><a href="<?php echo $admin_url; ?>question_bank" class="sub-link <?php echo $current_page == 'question_bank' ? 'active' : ''; ?>"><i class="fas fa-database"></i> Question Bank</a></li>
                <li><a href="<?php echo $admin_url; ?>online_exams" class="sub-link <?php echo $current_page == 'online_exams' ? 'active' : ''; ?>"><i class="fas fa-laptop-code"></i> Online Exam</a></li>
                <li><a href="<?php echo $admin_url; ?>offline_exams" class="sub-link <?php echo $current_page == 'offline_exams' ? 'active' : ''; ?>"><i class="fas fa-file-pdf"></i> Offline Exam</a></li>
                <li><a href="<?php echo $admin_url; ?>results" class="sub-link <?php echo $current_page == 'results' ? 'active' : ''; ?>"><i class="fas fa-chart-bar"></i> Results</a></li>
            </ul>
        </li>

        <!-- 5. FEES -->
        <li class="nav-item has-submenu <?php echo $is_fees_active ? 'open active-parent' : ''; ?>" id="menuFees">
            <div class="submenu-toggle" onclick="toggleCategory('menuFees', event)">
                <div class="toggle-content"><i class="fas fa-file-invoice-dollar"></i><span>Fees</span></div>
                <div class="toggle-meta"><span class="count-pill">6</span><i class="fas fa-chevron-down submenu-arrow"></i></div>
            </div>
            <ul class="submenu-list">
                <li><a href="<?php echo $admin_url; ?>fees" class="sub-link <?php echo $current_page == 'fees' ? 'active' : ''; ?>"><i class="fas fa-wallet"></i> Fee Ledger &amp; Collect</a></li>
                <li><a href="<?php echo $admin_url; ?>fee_passbook" class="sub-link <?php echo $current_page == 'fee_passbook' ? 'active' : ''; ?>"><i class="fas fa-book-open"></i> Fee Passbook</a></li>
                <li><a href="<?php echo $admin_url; ?>student_dues" class="sub-link <?php echo $current_page == 'student_dues' ? 'active' : ''; ?>"><i class="fas fa-hand-holding-usd"></i> Student Dues</a></li>
                <li><a href="<?php echo $admin_url; ?>unpaid_deposits" class="sub-link <?php echo $current_page == 'unpaid_deposits' ? 'active' : ''; ?>"><i class="fas fa-shield-alt"></i> Security &amp; Deposits</a></li>
                <li><a href="<?php echo $admin_url; ?>fine_system" class="sub-link <?php echo $current_page == 'fine_system' ? 'active' : ''; ?>"><i class="fas fa-sliders-h"></i> Fine Rules</a></li>
            </ul>
        </li>

        <!-- 6. HOSTEL -->
        <?php if ($show_hostel): ?>
        <li class="nav-item">
            <a href="<?php echo $admin_url; ?>hostel" class="nav-link <?php echo $is_hostel_active ? 'active' : ''; ?>">
                <i class="fas fa-bed"></i> Hostel
            </a>
        </li>
        <?php endif; ?>

        <!-- 7. TEACHERS & STAFF -->
        <li class="nav-item has-submenu <?php echo $is_staff_active ? 'open active-parent' : ''; ?>" id="menuStaff">
            <div class="submenu-toggle" onclick="toggleCategory('menuStaff', event)">
                <div class="toggle-content"><i class="fas fa-chalkboard-teacher"></i><span>Faculty &amp; Staff</span></div>
                <div class="toggle-meta"><span class="count-pill">5</span><i class="fas fa-chevron-down submenu-arrow"></i></div>
            </div>
            <ul class="submenu-list">
                <li><a href="<?php echo $admin_url; ?>teachers" class="sub-link <?php echo $current_page == 'teachers' ? 'active' : ''; ?>"><i class="fas fa-user-tie"></i> Teachers &amp; Tasks</a></li>
                <li><a href="<?php echo $admin_url; ?>teacher_attendance" class="sub-link <?php echo $current_page == 'teacher_attendance' ? 'active' : ''; ?>"><i class="fas fa-user-check"></i> Staff Attendance</a></li>
                <li><a href="<?php echo $admin_url; ?>teacher_expenses" class="sub-link <?php echo $current_page == 'teacher_expenses' ? 'active' : ''; ?>"><i class="fas fa-receipt"></i> Expense Claims</a></li>
                <li><a href="<?php echo $admin_url; ?>teacher_invoices" class="sub-link <?php echo $current_page == 'teacher_invoices' ? 'active' : ''; ?>"><i class="fas fa-money-check-alt"></i> Salary Invoices</a></li>
                <li><a href="<?php echo $admin_url; ?>counselors" class="sub-link <?php echo $current_page == 'counselors' ? 'active' : ''; ?>"><i class="fas fa-user-shield"></i> Counselors</a></li>
            </ul>
        </li>

        <!-- 8. COMMUNICATION -->
        <li class="nav-item has-submenu <?php echo $is_reports_active ? 'open active-parent' : ''; ?>" id="menuReports">
            <div class="submenu-toggle" onclick="toggleCategory('menuReports', event)">
                <div class="toggle-content"><i class="fas fa-comments"></i><span>Communication</span></div>
                <div class="toggle-meta"><span class="count-pill">4</span><i class="fas fa-chevron-down submenu-arrow"></i></div>
            </div>
            <ul class="submenu-list">
                <li><a href="<?php echo $admin_url; ?>notices" class="sub-link <?php echo $current_page == 'notices' ? 'active' : ''; ?>"><i class="fas fa-bullhorn"></i> Notices</a></li>
                <li><a href="<?php echo $admin_url; ?>whatsapp" class="sub-link <?php echo $current_page == 'whatsapp' ? 'active' : ''; ?>"><i class="fab fa-whatsapp"></i> WhatsApp Hub</a></li>
                <li><a href="<?php echo $admin_url; ?>notifications" class="sub-link <?php echo $is_notif_page ? 'active' : ''; ?>"><i class="fas fa-bell"></i> Push Alerts</a></li>
                <li><a href="<?php echo $admin_url; ?>tickets" class="sub-link <?php echo $current_page == 'tickets' ? 'active' : ''; ?>"><i class="fas fa-ticket-alt"></i> Helpdesk</a></li>
            </ul>
        </li>

        <!-- 3c. MARKETING KIT -->
        <li class="nav-item has-submenu <?php echo $is_mkt_active ? 'open active-parent' : ''; ?>" id="menuMarketingKit">
            <div class="submenu-toggle" onclick="toggleCategory('menuMarketingKit', event)">
                <div class="toggle-content"><i class="fas fa-bullhorn"></i><span>Marketing Kit</span></div>
                <div class="toggle-meta"><span class="count-pill">3</span><i class="fas fa-chevron-down submenu-arrow"></i></div>
            </div>
            <ul class="submenu-list">
                <li><a href="<?php echo $admin_url; ?>marketing_images" class="sub-link <?php echo $current_page == 'marketing_images' ? 'active' : ''; ?>"><i class="fas fa-image"></i> Images</a></li>
                <li><a href="<?php echo $admin_url; ?>marketing_videos" class="sub-link <?php echo $current_page == 'marketing_videos' ? 'active' : ''; ?>"><i class="fas fa-video"></i> Videos</a></li>
                <li><a href="<?php echo $admin_url; ?>marketing_audios" class="sub-link <?php echo $current_page == 'marketing_audios' ? 'active' : ''; ?>"><i class="fas fa-headphones"></i> Audio</a></li>
            </ul>
        </li>

        <!-- 9. SETTINGS -->
        <li class="nav-item">
            <a href="<?php echo $admin_url; ?>settings" class="nav-link <?php echo $current_page == 'settings' ? 'active' : ''; ?>">
                <i class="fas fa-cog"></i> Settings
            </a>
        </li>

        <?php if (!empty($_SESSION['super_admin_id'])): ?>
        <li class="nav-item" style="margin-top:6px;">
            <a href="<?php echo $base_app_url; ?>/superadmin/dashboard" class="nav-link" style="background: rgba(16, 185, 129, 0.18); border: 1px solid rgba(52, 211, 153, 0.35); color: #a7f3d0;">
                <i class="fas fa-crown"></i> Super Admin Console
            </a>
        </li>
        <?php endif; ?>
    </ul>

    <a href="<?php echo $admin_url; ?>logout" class="nav-link logout-link">
        <i class="fas fa-sign-out-alt"></i> Logout
    </a>
</div>

<script>
    function toggleSidebar() {
        const sidebar = document.querySelector('.sidebar');
        const overlay = document.querySelector('.sidebar-overlay');
        if (sidebar && overlay) {
            sidebar.classList.toggle('open');
            overlay.classList.toggle('active');
        }
    }
    function toggleCategory(categoryId, event) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }
        const item = document.getElementById(categoryId);
        if (!item) return;
        const willOpen = !item.classList.contains('open');
        document.querySelectorAll('.nav-item.has-submenu.open').forEach(function(other) {
            if (other !== item) other.classList.remove('open');
        });
        item.classList.toggle('open', willOpen);
    }
    function toggleTeacherMenu(e) {
        toggleCategory('menuStaff', e);
    }

    // Global Multi-Submit Protection for ALL POST forms across the Branch Panel
    (function() {
        function getSubmitterButton(form, evt) {
            if (evt && evt.submitter) return evt.submitter;
            const active = document.activeElement;
            if (active && form.contains(active) && (active.type === 'submit' || active.tagName === 'BUTTON')) {
                return active;
            }
            return form.querySelector('button[type="submit"], input[type="submit"]');
        }

        document.addEventListener('submit', function(e) {
            const form = e.target;
            if (!form || form.tagName !== 'FORM') return;
            const method = (form.getAttribute('method') || 'GET').toUpperCase();
            if (method !== 'POST') return;
            if (form.dataset.noLock === '1' || form.id === 'studentForm') return;

            if (form.dataset.abssSubmitting === '1') {
                e.preventDefault();
                return false;
            }
            if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                return;
            }

            form.dataset.abssSubmitting = '1';
            const btn = getSubmitterButton(form, e);
            if (btn) {
                // Preserve button name/value in POST before disabling it
                if (btn.name && !form.querySelector('input[type="hidden"][data-abss-submit-clone="' + btn.name + '"]')) {
                    const clone = document.createElement('input');
                    clone.type = 'hidden';
                    clone.name = btn.name;
                    clone.value = btn.value || '1';
                    clone.setAttribute('data-abss-submit-clone', btn.name);
                    form.appendChild(clone);
                }
                if (btn.tagName === 'BUTTON') {
                    btn.dataset.origHtml = btn.innerHTML;
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
                } else {
                    btn.dataset.origVal = btn.value;
                    btn.value = 'Processing...';
                }
                btn.disabled = true;
                btn.style.opacity = '0.78';
                btn.style.cursor = 'not-allowed';
            }

            // Lock other submit buttons inside the same form
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function(other) {
                if (other !== btn) {
                    other.disabled = true;
                    other.style.opacity = '0.6';
                }
            });
        }, false);

        // Reset buttons if user navigates back via bfcache
        window.addEventListener('pageshow', function(e) {
            if (!e.persisted) return;
            document.querySelectorAll('form[data-abss-submitting="1"]').forEach(function(form) {
                form.dataset.abssSubmitting = '0';
                form.querySelectorAll('input[data-abss-submit-clone]').forEach(function(c) { c.remove(); });
                form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function(btn) {
                    btn.disabled = false;
                    btn.style.opacity = '';
                    btn.style.cursor = '';
                    if (btn.dataset.origHtml !== undefined) btn.innerHTML = btn.dataset.origHtml;
                    if (btn.dataset.origVal !== undefined) btn.value = btn.dataset.origVal;
                });
            });
        });
    })();
</script>
