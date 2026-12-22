<?php
// superadmin/includes/sidebar.php — Royal Navy & Violet Navigation Sidebar
$sa_current = basename($_SERVER['PHP_SELF'], '.php');
$sa_admin_name = $_SESSION['super_admin_name'] ?? 'Platform Owner';
?>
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

    <div class="sa-nav-section">Platform Control</div>
    <ul class="sa-nav">
        <li>
            <a href="dashboard" class="<?php echo $sa_current === 'dashboard' ? 'active' : ''; ?>">
                <i class="fas fa-layer-group"></i>
                <span>Overview &amp; Branches</span>
            </a>
        </li>
        <li>
            <a href="archived_contacts" class="<?php echo $sa_current === 'archived_contacts' ? 'active' : ''; ?>">
                <i class="fas fa-address-book"></i>
                <span>Archived Contacts</span>
            </a>
        </li>
        <li>
            <a href="banners" class="<?php echo $sa_current === 'banners' ? 'active' : ''; ?>">
                <i class="fas fa-panorama"></i>
                <span>Dashboard Banners</span>
            </a>
        </li>
    </ul>

    <div class="sa-nav-section">Global Infrastructure</div>
    <ul class="sa-nav">
        <li>
            <a href="payment_gateway" class="<?php echo $sa_current === 'payment_gateway' ? 'active' : ''; ?>">
                <i class="fas fa-credit-card"></i>
                <span>Payment Gateways</span>
            </a>
        </li>
        <li>
            <a href="platform_settings" class="<?php echo $sa_current === 'platform_settings' ? 'active' : ''; ?>">
                <i class="fas fa-server"></i>
                <span>SMTP & Firebase</span>
            </a>
        </li>
        <li>
            <a href="ip_firewall" class="<?php echo $sa_current === 'ip_firewall' ? 'active' : ''; ?>">
                <i class="fas fa-shield-halved"></i>
                <span>IP Firewall Control</span>
            </a>
        </li>
    </ul>

    <div class="sa-nav-section">Website &amp; Blog Portal</div>
    <ul class="sa-nav">
        <li>
            <a href="website_settings" class="<?php echo $sa_current === 'website_settings' ? 'active' : ''; ?>">
                <i class="fas fa-globe"></i>
                <span>Website &amp; Rates</span>
            </a>
        </li>
        <li>
            <a href="blogs" class="<?php echo in_array($sa_current, ['blogs', 'new_blog'], true) ? 'active' : ''; ?>">
                <i class="fas fa-blog"></i>
                <span>Blogs &amp; SEO</span>
            </a>
        </li>
        <li>
            <a href="blog_categories" class="<?php echo $sa_current === 'blog_categories' ? 'active' : ''; ?>">
                <i class="fas fa-tags"></i>
                <span>Blog Categories</span>
            </a>
        </li>
        <li>
            <a href="achievers" class="<?php echo $sa_current === 'achievers' ? 'active' : ''; ?>">
                <i class="fas fa-medal"></i>
                <span>Achievers</span>
            </a>
        </li>
        <li>
            <a href="gallery" class="<?php echo $sa_current === 'gallery' ? 'active' : ''; ?>">
                <i class="fas fa-images"></i>
                <span>Gallery &amp; Videos</span>
            </a>
        </li>
        <li>
            <a href="pyqs" class="<?php echo $sa_current === 'pyqs' ? 'active' : ''; ?>">
                <i class="fas fa-file-pdf"></i>
                <span>PYQ Bank</span>
            </a>
        </li>
        <li>
            <a href="schools" class="<?php echo $sa_current === 'schools' ? 'active' : ''; ?>">
                <i class="fas fa-trophy"></i>
                <span>Target Schools</span>
            </a>
        </li>
        <li>
            <a href="syllabus" class="<?php echo $sa_current === 'syllabus' ? 'active' : ''; ?>">
                <i class="fas fa-book-open"></i>
                <span>Syllabus Manager</span>
            </a>
        </li>
        <li>
            <a href="inquiries" class="<?php echo $sa_current === 'inquiries' ? 'active' : ''; ?>">
                <i class="fas fa-envelope-open-text"></i>
                <span>Website Inquiries</span>
            </a>
        </li>
        <li>
            <a href="visitors" class="<?php echo $sa_current === 'visitors' ? 'active' : ''; ?>">
                <i class="fas fa-chart-line"></i>
                <span>Visitor Analytics</span>
            </a>
        </li>
    </ul>

    <div class="sa-nav-section">Quick Branch</div>
    <ul class="sa-nav">
        <li>
            <a href="dashboard?open_tenant=1">
                <i class="fas fa-school"></i>
                <span>Imamganj Branch</span>
            </a>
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
</script>
