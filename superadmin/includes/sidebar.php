<?php
// superadmin/includes/sidebar.php — Organized Royal Navy & Violet Navigation Sidebar with Sub-Lists
$sa_current = basename($_SERVER['PHP_SELF'], '.php');
$sa_admin_name = $_SESSION['super_admin_name'] ?? 'Platform Owner';

$grp_branches = in_array($sa_current, ['branch_settings', 'archived_contacts', 'banners'], true);
$grp_infra    = in_array($sa_current, ['payment_gateway', 'platform_settings', 'ip_firewall'], true);
$grp_content  = in_array($sa_current, ['blogs', 'new_blog', 'blog_categories', 'achievers', 'gallery'], true);
$grp_study    = in_array($sa_current, ['study_pdfs', 'pyqs', 'study_toolkits', 'study_videos'], true);
$grp_mkt      = in_array($sa_current, ['marketing_images', 'marketing_videos', 'marketing_audios'], true);
$grp_exams    = in_array($sa_current, ['question_bank', 'offline_exams'], true);
$grp_website  = in_array($sa_current, ['website_settings', 'schools', 'syllabus', 'inquiries', 'visitors'], true);
?>
<style>
    .sa-group { list-style: none; margin: 2px 0; }
    .sa-group-toggle {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 10px 14px;
        border-radius: 12px;
        background: transparent;
        border: none;
        color: rgba(226, 232, 240, 0.88);
        font-family: inherit;
        font-size: 0.86rem;
        font-weight: 700;
        cursor: pointer;
        text-align: left;
        transition: background 0.18s, color 0.18s;
    }
    .sa-group-toggle:hover { background: rgba(255, 255, 255, 0.09); color: #fff; }
    .sa-group.active-grp > .sa-group-toggle {
        background: linear-gradient(90deg, rgba(139, 92, 246, 0.34), rgba(99, 102, 241, 0.22));
        color: #fff;
        box-shadow: inset 0 0 0 1px rgba(196, 181, 253, 0.25);
    }
    .sa-gt-left { display: flex; align-items: center; gap: 11px; }
    .sa-gt-left i { width: 18px; text-align: center; font-size: 0.92rem; opacity: 0.9; }
    .sa-gt-right { display: flex; align-items: center; gap: 6px; }
    .sa-cnt-pill {
        font-size: 0.64rem;
        font-weight: 800;
        background: rgba(255, 255, 255, 0.12);
        color: #e0e7ff;
        padding: 2px 7px;
        border-radius: 999px;
    }
    .sa-arrow { font-size: 0.66rem; opacity: 0.75; transition: transform 0.2s ease; }
    .sa-group.open > .sa-group-toggle .sa-arrow { transform: rotate(180deg); }
    .sa-sublist {
        list-style: none;
        margin: 4px 0 6px 18px;
        padding: 2px 0 2px 12px;
        border-left: 1.5px solid rgba(196, 181, 253, 0.22);
        display: none;
    }
    .sa-group.open > .sa-sublist { display: block; }
    .sa-sublist li a {
        display: flex;
        align-items: center;
        gap: 9px;
        padding: 7px 11px;
        border-radius: 9px;
        color: rgba(203, 213, 225, 0.85);
        text-decoration: none;
        font-size: 0.81rem;
        font-weight: 600;
        margin: 2px 0;
        transition: background 0.15s, color 0.15s;
    }
    .sa-sublist li a i { width: 15px; text-align: center; font-size: 0.78rem; opacity: 0.85; }
    .sa-sublist li a:hover { background: rgba(255, 255, 255, 0.08); color: #fff; }
    .sa-sublist li a.active {
        background: linear-gradient(90deg, #8b5cf6 0%, #6366f1 100%);
        color: #fff;
        font-weight: 700;
        box-shadow: 0 5px 14px rgba(124, 58, 237, 0.34);
    }
</style>

<div class="sa-backdrop" id="saBackdrop" onclick="toggleSaSidebar()"></div>
<aside class="sa-sidebar" id="saSidebar">
    <div class="sa-brand">
        <div class="sa-brand-badge">
            <i class="fas fa-crown"></i>
        </div>
        <div>
            <div class="sa-brand-title">ABSS SaaS</div>
            <div class="sa-brand-sub">Super Admin</div>
        </div>
    </div>

    <ul class="sa-nav" style="margin-top:8px;">
        <!-- Direct Analytics Dashboard Link -->
        <li>
            <a href="dashboard" class="<?php echo $sa_current === 'dashboard' ? 'active' : ''; ?>">
                <i class="fas fa-chart-pie"></i>
                <span>Analytics Dashboard</span>
            </a>
        </li>

        <!-- 1. Branches & Policy -->
        <li class="sa-group <?php echo $grp_branches ? 'open active-grp' : ''; ?>" id="saGrpBranches">
            <button type="button" class="sa-group-toggle" onclick="toggleSaGroup('saGrpBranches')">
                <span class="sa-gt-left"><i class="fas fa-school"></i><span>Branches &amp; Policy</span></span>
                <span class="sa-gt-right"><span class="sa-cnt-pill">3</span><i class="fas fa-chevron-down sa-arrow"></i></span>
            </button>
            <ul class="sa-sublist">
                <li><a href="branch_settings" class="<?php echo $sa_current === 'branch_settings' ? 'active' : ''; ?>"><i class="fas fa-sliders-h"></i><span>Branch Settings &amp; List</span></a></li>
                <li><a href="archived_contacts" class="<?php echo $sa_current === 'archived_contacts' ? 'active' : ''; ?>"><i class="fas fa-address-book"></i><span>Archived Contacts</span></a></li>
                <li><a href="banners" class="<?php echo $sa_current === 'banners' ? 'active' : ''; ?>"><i class="fas fa-panorama"></i><span>Dashboard Banners</span></a></li>
            </ul>
        </li>

        <!-- 2. Global Infrastructure -->
        <li class="sa-group <?php echo $grp_infra ? 'open active-grp' : ''; ?>" id="saGrpInfra">
            <button type="button" class="sa-group-toggle" onclick="toggleSaGroup('saGrpInfra')">
                <span class="sa-gt-left"><i class="fas fa-server"></i><span>Infrastructure</span></span>
                <span class="sa-gt-right"><span class="sa-cnt-pill">3</span><i class="fas fa-chevron-down sa-arrow"></i></span>
            </button>
            <ul class="sa-sublist">
                <li><a href="payment_gateway" class="<?php echo $sa_current === 'payment_gateway' ? 'active' : ''; ?>"><i class="fas fa-credit-card"></i><span>Payment Gateways</span></a></li>
                <li><a href="platform_settings" class="<?php echo $sa_current === 'platform_settings' ? 'active' : ''; ?>"><i class="fas fa-envelope-circle-check"></i><span>SMTP &amp; Firebase</span></a></li>
                <li><a href="ip_firewall" class="<?php echo $sa_current === 'ip_firewall' ? 'active' : ''; ?>"><i class="fas fa-shield-halved"></i><span>IP Firewall Control</span></a></li>
            </ul>
        </li>

        <!-- 3. Blog & Content -->
        <li class="sa-group <?php echo $grp_content ? 'open active-grp' : ''; ?>" id="saGrpContent">
            <button type="button" class="sa-group-toggle" onclick="toggleSaGroup('saGrpContent')">
                <span class="sa-gt-left"><i class="fas fa-newspaper"></i><span>Blog &amp; Content</span></span>
                <span class="sa-gt-right"><span class="sa-cnt-pill">4</span><i class="fas fa-chevron-down sa-arrow"></i></span>
            </button>
            <ul class="sa-sublist">
                <li><a href="blogs" class="<?php echo in_array($sa_current, ['blogs', 'new_blog'], true) ? 'active' : ''; ?>"><i class="fas fa-blog"></i><span>Blogs &amp; SEO</span></a></li>
                <li><a href="blog_categories" class="<?php echo $sa_current === 'blog_categories' ? 'active' : ''; ?>"><i class="fas fa-tags"></i><span>Blog Categories</span></a></li>
                <li><a href="achievers" class="<?php echo $sa_current === 'achievers' ? 'active' : ''; ?>"><i class="fas fa-medal"></i><span>Achievers</span></a></li>
                <li><a href="gallery" class="<?php echo $sa_current === 'gallery' ? 'active' : ''; ?>"><i class="fas fa-images"></i><span>Gallery &amp; Videos</span></a></li>
            </ul>
        </li>

        <!-- 3b. Study Material -->
        <li class="sa-group <?php echo $grp_study ? 'open active-grp' : ''; ?>" id="saGrpStudy">
            <button type="button" class="sa-group-toggle" onclick="toggleSaGroup('saGrpStudy')">
                <span class="sa-gt-left"><i class="fas fa-book-reader"></i><span>Study Material</span></span>
                <span class="sa-gt-right"><span class="sa-cnt-pill">4</span><i class="fas fa-chevron-down sa-arrow"></i></span>
            </button>
            <ul class="sa-sublist">
                <li><a href="study_pdfs" class="<?php echo $sa_current === 'study_pdfs' ? 'active' : ''; ?>"><i class="fas fa-file-pdf"></i><span>PDF Notes</span></a></li>
                <li><a href="pyqs" class="<?php echo $sa_current === 'pyqs' ? 'active' : ''; ?>"><i class="fas fa-file-lines"></i><span>PYQ Bank</span></a></li>
                <li><a href="study_toolkits" class="<?php echo $sa_current === 'study_toolkits' ? 'active' : ''; ?>"><i class="fas fa-toolbox"></i><span>ToolKit</span></a></li>
                <li><a href="study_videos" class="<?php echo $sa_current === 'study_videos' ? 'active' : ''; ?>"><i class="fas fa-video"></i><span>Videos</span></a></li>
            </ul>
        </li>

        <!-- 3c. Marketing Kit -->
        <li class="sa-group <?php echo $grp_mkt ? 'open active-grp' : ''; ?>" id="saGrpMarketing">
            <button type="button" class="sa-group-toggle" onclick="toggleSaGroup('saGrpMarketing')">
                <span class="sa-gt-left"><i class="fas fa-bullhorn"></i><span>Marketing Kit</span></span>
                <span class="sa-gt-right"><span class="sa-cnt-pill">3</span><i class="fas fa-chevron-down sa-arrow"></i></span>
            </button>
            <ul class="sa-sublist">
                <li><a href="marketing_images" class="<?php echo $sa_current === 'marketing_images' ? 'active' : ''; ?>"><i class="fas fa-image"></i><span>Images</span></a></li>
                <li><a href="marketing_videos" class="<?php echo $sa_current === 'marketing_videos' ? 'active' : ''; ?>"><i class="fas fa-video"></i><span>Videos</span></a></li>
                <li><a href="marketing_audios" class="<?php echo $sa_current === 'marketing_audios' ? 'active' : ''; ?>"><i class="fas fa-headphones"></i><span>Audio</span></a></li>
            </ul>
        </li>

        <!-- 4. Exam & Question Bank -->
        <li class="sa-group <?php echo $grp_exams ? 'open active-grp' : ''; ?>" id="saGrpExams">
            <button type="button" class="sa-group-toggle" onclick="toggleSaGroup('saGrpExams')">
                <span class="sa-gt-left"><i class="fas fa-award"></i><span>Exam &amp; Question Bank</span></span>
                <span class="sa-gt-right"><span class="sa-cnt-pill">2</span><i class="fas fa-chevron-down sa-arrow"></i></span>
            </button>
            <ul class="sa-sublist">
                <li><a href="question_bank" class="<?php echo $sa_current === 'question_bank' ? 'active' : ''; ?>"><i class="fas fa-database"></i><span>Question Bank (Global)</span></a></li>
                <li><a href="offline_exams" class="<?php echo $sa_current === 'offline_exams' ? 'active' : ''; ?>"><i class="fas fa-file-pdf"></i><span>Offline Exam PDFs</span></a></li>
            </ul>
        </li>

        <!-- 5. Website & Academics -->
        <li class="sa-group <?php echo $grp_website ? 'open active-grp' : ''; ?>" id="saGrpWebsite">
            <button type="button" class="sa-group-toggle" onclick="toggleSaGroup('saGrpWebsite')">
                <span class="sa-gt-left"><i class="fas fa-globe"></i><span>Website &amp; Academics</span></span>
                <span class="sa-gt-right"><span class="sa-cnt-pill">5</span><i class="fas fa-chevron-down sa-arrow"></i></span>
            </button>
            <ul class="sa-sublist">
                <li><a href="website_settings" class="<?php echo $sa_current === 'website_settings' ? 'active' : ''; ?>"><i class="fas fa-gear"></i><span>Website &amp; Rates</span></a></li>
                <li><a href="schools" class="<?php echo $sa_current === 'schools' ? 'active' : ''; ?>"><i class="fas fa-trophy"></i><span>Target Schools</span></a></li>
                <li><a href="syllabus" class="<?php echo $sa_current === 'syllabus' ? 'active' : ''; ?>"><i class="fas fa-book-open"></i><span>Syllabus Manager</span></a></li>
                <li><a href="inquiries" class="<?php echo $sa_current === 'inquiries' ? 'active' : ''; ?>"><i class="fas fa-envelope-open-text"></i><span>Website Inquiries</span></a></li>
                <li><a href="visitors" class="<?php echo $sa_current === 'visitors' ? 'active' : ''; ?>"><i class="fas fa-chart-line"></i><span>Visitor Analytics</span></a></li>
            </ul>
        </li>
    </ul>

    <div class="sa-nav-footer">
        <ul class="sa-nav">
            <li>
                <a href="logout" style="color:#fda4af;">
                    <i class="fas fa-right-from-bracket"></i>
                    <span>Sign Out</span>
                </a>
            </li>
        </ul>
    </div>
</aside>

<script>
function toggleSaSidebar() {
    var sb = document.getElementById('saSidebar');
    var bd = document.getElementById('saBackdrop');
    if (sb) sb.classList.toggle('open');
    if (bd) bd.classList.toggle('open');
}
function toggleSaGroup(id) {
    var el = document.getElementById(id);
    if (!el) return;
    var willOpen = !el.classList.contains('open');
    document.querySelectorAll('.sa-group.open').forEach(function(other) {
        if (other !== el) other.classList.remove('open');
    });
    el.classList.toggle('open', willOpen);
}
</script>
