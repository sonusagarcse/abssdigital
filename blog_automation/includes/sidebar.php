<?php
// blog_automation/includes/sidebar.php - Clean Blog-Only Panel Navigation Drawer
$current_page = str_replace('.php', '', basename($_SERVER['PHP_SELF']));
$base_app_url = defined('APP_URL') ? rtrim(APP_URL, '/') : '/abss';
$panel_url = $base_app_url . '/blog_automation/';
$assets_url = $base_app_url . '/assets/';
$user_display = $_SESSION['blog_auto_name'] ?? 'Blog Manager';
?>

<style>
    .ba-nav-title {
        font-size: 0.65rem;
        font-weight: 800;
        color: #94a3b8;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        padding: 10px 14px 4px;
        margin-top: 6px;
        display: block;
    }
    .ba-nav-link {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 16px;
        border-radius: var(--radius-md, 12px);
        color: #475569;
        font-weight: 700;
        text-decoration: none;
        font-size: 0.92rem;
        margin-bottom: 4px;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .ba-nav-link:hover {
        background: rgba(239, 246, 255, 0.85);
        color: var(--portal-blue, #2563eb);
        transform: translateX(3px);
    }
    .ba-nav-link.active {
        background: rgba(37, 99, 235, 0.1);
        color: var(--portal-blue, #2563eb);
        font-weight: 800;
    }
</style>

<!-- Mobile Header & Hamburger -->
<div class="mobile-header">
    <button type="button" class="mobile-menu-btn" onclick="toggleMobileSidebar()" aria-label="Open Navigation">
        <i class="fas fa-bars"></i>
    </button>
    <div style="display: flex; align-items: center; gap: 10px;">
        <img src="<?php echo $assets_url; ?>logo.png" alt="ABSS" style="height: 30px; border-radius: 6px;">
        <strong style="font-size: 0.95rem; color: var(--portal-dark, #0f172a); font-weight: 800;">ABSS Blog</strong>
    </div>
    <a href="<?php echo $panel_url; ?>logout" style="color: #dc2626; text-decoration: none; font-size: 1.05rem; padding: 4px;" title="Logout">
        <i class="fas fa-sign-out-alt"></i>
    </a>
</div>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleMobileSidebar()"></div>

<aside class="sidebar" id="adminSidebar">
    <button type="button" class="close-sidebar-btn" onclick="toggleMobileSidebar()" aria-label="Close Menu">
        <i class="fas fa-times"></i>
    </button>

    <div class="sidebar-brand" style="margin-bottom: 18px;">
        <img src="<?php echo $assets_url; ?>logo.png" alt="ABSS Logo" style="height: 42px; width: 42px; object-fit: contain;">
        <div>
            <span>ABSS Blog</span>
            <small>Blog Access Panel</small>
        </div>
    </div>

    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; padding: 10px 14px; margin-bottom: 16px; display: flex; align-items: center; gap: 10px;">
        <div style="width: 34px; height: 34px; border-radius: 10px; background: #2563eb; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 900; font-size: 0.9rem;">
            <i class="fas fa-pen-nib"></i>
        </div>
        <div style="min-width: 0;">
            <div style="font-size: 0.82rem; font-weight: 800; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?php echo htmlspecialchars($user_display); ?></div>
            <div style="font-size: 0.7rem; color: #16a34a; font-weight: 700;"><i class="fas fa-circle" style="font-size: 0.45rem; vertical-align: middle;"></i> Blog Access</div>
        </div>
    </div>

    <nav style="flex: 1; overflow-y: auto;">
        <span class="ba-nav-title">Blog Management</span>
        <a href="<?php echo $panel_url; ?>" class="ba-nav-link <?php echo ($current_page === 'index' && !isset($_GET['action'])) ? 'active' : ''; ?>">
            <i class="fas fa-blog" style="color: #2563eb; width: 20px; text-align: center;"></i>
            <span>All Blog Posts</span>
        </a>
        <a href="<?php echo $panel_url; ?>new_blog" class="ba-nav-link <?php echo ($current_page === 'new_blog' || isset($_GET['write']) || isset($_GET['compose']) || (isset($_GET['action']) && $_GET['action'] === 'new')) ? 'active' : ''; ?>">
            <i class="fas fa-plus-circle" style="color: #0284c7; width: 20px; text-align: center;"></i>
            <span>Write New Post</span>
        </a>
        <a href="<?php echo $panel_url; ?>categories" class="ba-nav-link <?php echo $current_page === 'categories' ? 'active' : ''; ?>">
            <i class="fas fa-folder-open" style="color: #d97706; width: 20px; text-align: center;"></i>
            <span>Categories</span>
        </a>

        <span class="ba-nav-title">Account &amp; Site</span>
        <a href="<?php echo $panel_url; ?>settings" class="ba-nav-link <?php echo $current_page === 'settings' ? 'active' : ''; ?>">
            <i class="fas fa-user-lock" style="color: #0d9488; width: 20px; text-align: center;"></i>
            <span>Login Credentials</span>
        </a>
        <a href="<?php echo $base_app_url; ?>/blog" target="_blank" class="ba-nav-link">
            <i class="fas fa-external-link-alt" style="color: #16a34a; width: 20px; text-align: center;"></i>
            <span>View Live Blog</span>
        </a>
    </nav>

    <a href="<?php echo $panel_url; ?>logout" class="nav-link logout-link" style="margin-top: auto;">
        <i class="fas fa-sign-out-alt"></i> Logout
    </a>
</aside>

<script>
    function toggleMobileSidebar() {
        var sb = document.getElementById('adminSidebar');
        var ov = document.getElementById('sidebarOverlay');
        if (sb) sb.classList.toggle('active');
        if (ov) ov.classList.toggle('active');
    }
</script>
