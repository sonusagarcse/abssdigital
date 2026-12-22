<?php
if (defined('IS_COUNSELOR_VIEW')) {
    include __DIR__ . '/../../counselor/includes/head_css.php';
    return;
}
$active_tenant = function_exists('get_active_tenant') ? get_active_tenant() : [
    'school_name' => 'ABSS Foundation & Competitive Academy',
    'branch_name' => 'Imamganj',
    'logo_path' => 'assets/logo.png',
    'primary_color' => '#7c3aed',
    'sidebar_color' => '#161d52',
];
$tenant_primary = htmlspecialchars($active_tenant['primary_color'] ?? '#7c3aed');
$tenant_sidebar = htmlspecialchars($active_tenant['sidebar_color'] ?? '#161d52');
$base_app_url = defined('APP_URL') ? rtrim(APP_URL, '/') : '/abss';
$tenant_logo_src = $base_app_url . '/' . ltrim($active_tenant['logo_path'] ?: 'assets/logo.png', '/');
?>
<!-- admin/includes/head_css.php - Multi-Tenant Royal Navy & Lavender-Violet SaaS Design System -->
<link rel="icon" type="image/png" href="<?php echo htmlspecialchars($tenant_logo_src); ?>">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    :root {
        --portal-blue: #6366f1;
        --portal-blue-dark: #4f46e5;
        --portal-violet: <?php echo $tenant_primary; ?>;
        --portal-violet-end: #6366f1;
        --portal-navy: <?php echo $tenant_sidebar; ?>;
        --portal-navy-mid: #1d2666;
        --portal-navy-bottom: #252270;
        --portal-dark: #131943;
        --sidebar-width: 256px;
        --bg-canvas: #f4f6fb;
        --glass-bg: #ffffff;
        --glass-border: #e6ebf5;
        --glass-shadow: 0 10px 30px rgba(22, 29, 82, 0.05);
        --radius-lg: 20px;
        --radius-md: 14px;
        --radius-sm: 10px;
    }

    * { box-sizing: border-box; }

    body {
        background:
            radial-gradient(circle at 18% 8%, rgba(124, 58, 237, 0.07) 0%, transparent 42%),
            radial-gradient(circle at 90% 85%, rgba(59, 130, 246, 0.07) 0%, transparent 42%),
            var(--bg-canvas);
        color: #334155;
        font-family: 'Outfit', sans-serif;
        display: flex;
        min-height: 100vh;
        overflow-x: hidden;
        margin: 0;
    }

    /* Royal Navy Multi-Tenant Sidebar */
    .sidebar {
        width: var(--sidebar-width);
        background: linear-gradient(180deg, var(--portal-navy) 0%, var(--portal-navy-mid) 62%, var(--portal-navy-bottom) 100%);
        padding: 24px 16px 20px;
        display: flex;
        flex-direction: column;
        position: fixed;
        top: 0;
        left: 0;
        height: 100vh;
        box-shadow: 6px 0 28px rgba(15, 23, 66, 0.14);
        z-index: 100;
        overflow: hidden;
    }

    .sidebar-wave-bg {
        position: absolute;
        left: 0;
        right: 0;
        bottom: 0;
        height: 165px;
        pointer-events: none;
        z-index: 0;
        opacity: 0.9;
    }

    .sidebar > *:not(.sidebar-wave-bg) {
        position: relative;
        z-index: 1;
    }

    .sidebar-brand {
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
        gap: 8px;
        margin-bottom: 18px;
        padding: 4px 8px 12px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    }
    .sidebar-crest {
        width: 68px;
        height: 68px;
        border-radius: 18px;
        background: rgba(255, 255, 255, 0.1);
        border: 1.5px solid rgba(255, 255, 255, 0.22);
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 6px;
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.18);
    }
    .sidebar-brand img {
        max-height: 54px;
        max-width: 54px;
        object-fit: contain;
        border-radius: 10px;
    }
    .sidebar-brand span {
        font-weight: 800;
        color: #ffffff;
        font-size: 1.05rem;
        letter-spacing: -0.01em;
        line-height: 1.2;
    }
    .sidebar-brand small {
        display: inline-block;
        font-size: 0.66rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #c4b5fd;
        background: rgba(139, 92, 246, 0.22);
        border: 1px solid rgba(167, 139, 250, 0.35);
        padding: 2px 9px;
        border-radius: 999px;
        font-weight: 700;
    }

    .nav-menu {
        list-style: none;
        padding: 0;
        margin: 0 0 12px 0;
        overflow-y: auto;
        flex-grow: 1;
        scrollbar-width: thin;
        scrollbar-color: rgba(255, 255, 255, 0.18) transparent;
    }
    .nav-menu::-webkit-scrollbar { width: 4px; }
    .nav-menu::-webkit-scrollbar-thumb { background-color: rgba(255, 255, 255, 0.2); border-radius: 10px; }

    .nav-link {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 11px 14px;
        border-radius: 12px;
        color: rgba(255, 255, 255, 0.84);
        font-weight: 600;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        margin-bottom: 4px;
        text-decoration: none;
        font-size: 0.9rem;
    }
    .nav-link:hover {
        background: rgba(255, 255, 255, 0.1);
        color: #ffffff;
        transform: translateX(3px);
    }
    .nav-link.active {
        background: linear-gradient(90deg, #8b5cf6 0%, #6366f1 100%);
        color: #ffffff;
        font-weight: 700;
        box-shadow: 0 8px 22px rgba(124, 58, 237, 0.42);
    }
    .nav-link i { font-size: 1rem; width: 22px; text-align: center; }

    .logout-link {
        margin-top: auto;
        color: #fecaca !important;
        background: rgba(239, 68, 68, 0.16);
        border: 1px solid rgba(252, 165, 165, 0.28);
    }
    .logout-link:hover {
        background: rgba(239, 68, 68, 0.32);
        color: #ffffff !important;
        transform: translateY(-1px);
    }

    /* Main Workspace Canvas */
    .main-content {
        margin-left: var(--sidebar-width);
        flex: 1;
        padding: 26px 32px 36px;
        box-sizing: border-box;
        max-width: calc(100vw - var(--sidebar-width));
        min-width: 0;
    }

    h1, h2, h3, h4 { font-family: 'Outfit', sans-serif; font-weight: 800; color: var(--portal-dark); margin-top: 0; }
    p { color: #64748b; font-weight: 500; }

    /* Clean SaaS Card Container */
    .portal-card, .card, .glass-card {
        background: var(--glass-bg);
        padding: 26px;
        border-radius: var(--radius-lg);
        box-shadow: var(--glass-shadow);
        border: 1px solid var(--glass-border);
        margin-bottom: 24px;
        min-width: 0;
        word-wrap: break-word;
        overflow-wrap: break-word;
    }

    /* Legacy Stats Counter Cards (Compatibility across sub-pages) */
    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 18px; margin-bottom: 24px; }
    .stat-card {
        background: #ffffff;
        padding: 22px;
        border-radius: var(--radius-lg);
        border: 1px solid var(--glass-border);
        display: flex;
        align-items: center;
        gap: 16px;
        box-shadow: var(--glass-shadow);
        transition: transform 0.22s, box-shadow 0.22s;
    }
    .stat-card:hover { transform: translateY(-3px); box-shadow: 0 14px 32px rgba(99, 102, 241, 0.12); }
    .stat-icon { width: 52px; height: 52px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; flex-shrink: 0; }
    .icon-blue { background: #dbeafe; color: #2563eb; }
    .icon-orange { background: #ffedd5; color: #ea580c; }
    .icon-green { background: #dcfce7; color: #16a34a; }
    .icon-purple { background: #f3e8ff; color: #7c3aed; }
    .icon-red { background: #fee2e2; color: #dc2626; }
    .icon-teal { background: #ccfbf1; color: #0d9488; }
    .stat-info h3 { margin: 0; font-size: 1.55rem; font-weight: 800; color: var(--portal-dark); }
    .stat-info p, .stat-info span { margin: 2px 0 0; color: #64748b; font-size: 0.78rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; }

    /* Form Inputs */
    .portal-input-group { margin-bottom: 18px; }
    .portal-input-group label { display: block; color: var(--portal-dark); font-weight: 800; margin-bottom: 7px; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.05em; }
    .portal-input-group input,
    .portal-input-group select,
    .portal-input-group textarea,
    .form-control {
        width: 100%;
        padding: 12px 16px;
        border-radius: 12px;
        border: 1.5px solid #d5deed;
        font-family: inherit;
        font-size: 0.94rem;
        font-weight: 600;
        color: #1e293b;
        transition: all 0.2s ease;
        background: #f8fafc;
        outline: none;
        box-sizing: border-box;
    }
    .portal-input-group input:focus,
    .portal-input-group select:focus,
    .portal-input-group textarea:focus,
    .form-control:focus {
        border-color: var(--portal-violet);
        background: #ffffff;
        box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.12);
    }

    /* Primary Gradient Buttons */
    .btn-portal {
        background: linear-gradient(90deg, var(--portal-violet) 0%, var(--portal-violet-end) 100%);
        color: #ffffff;
        padding: 12px 24px;
        border-radius: 12px;
        border: none;
        font-weight: 700;
        font-size: 0.92rem;
        cursor: pointer;
        transition: all 0.2s ease;
        font-family: 'Outfit', sans-serif;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        box-shadow: 0 8px 20px rgba(124, 58, 237, 0.26);
        text-decoration: none;
    }
    .btn-portal:hover { transform: translateY(-2px); box-shadow: 0 12px 24px rgba(124, 58, 237, 0.36); }

    .btn-glass {
        background: #ffffff;
        color: var(--portal-dark);
        border: 1.5px solid #dbe4f3;
        padding: 10px 18px;
        border-radius: 12px;
        font-weight: 700;
        font-size: 0.88rem;
        cursor: pointer;
        font-family: 'Outfit', sans-serif;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        text-decoration: none;
        transition: all 0.2s ease;
    }
    .btn-glass:hover { border-color: var(--portal-violet); color: var(--portal-violet); }

    /* Tables & Responsive Wrapper */
    .portal-table-container, .table-responsive {
        width: 100%;
        max-width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        margin-top: 14px;
        min-width: 0;
    }
    table { width: 100%; border-collapse: collapse; text-align: left; }
    th { padding: 13px 16px; color: var(--portal-dark); font-weight: 800; font-size: 0.78rem; text-transform: uppercase; background: #f8fafd; border-bottom: 2px solid #e6ebf5; }
    td { padding: 14px 16px; border-bottom: 1px solid #f1f5f9; color: #475569; font-weight: 600; font-size: 0.9rem; }

    /* Mobile Header & Drawer */
    .mobile-header {
        display: none;
        background: linear-gradient(90deg, var(--portal-navy) 0%, var(--portal-navy-mid) 100%);
        color: #ffffff;
        padding: 12px 18px;
        position: sticky;
        top: 0;
        z-index: 1000;
        box-shadow: 0 4px 20px rgba(15, 23, 66, 0.16);
        align-items: center;
        justify-content: space-between;
        width: 100%;
        box-sizing: border-box;
    }
    .mobile-brand { display: flex; align-items: center; gap: 10px; min-width: 0; }
    .mobile-brand img { height: 34px; width: 34px; object-fit: contain; border-radius: 8px; background: rgba(255,255,255,0.12); padding: 3px; }
    .mobile-brand span { font-weight: 800; color: #ffffff; font-size: 1rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    .hamburger-btn {
        background: rgba(255, 255, 255, 0.14);
        border: 1px solid rgba(255, 255, 255, 0.2);
        color: #ffffff;
        width: 40px;
        height: 40px;
        border-radius: 12px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.15rem;
        flex-shrink: 0;
    }

    .sidebar-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 66, 0.48);
        backdrop-filter: blur(4px);
        z-index: 1900;
        opacity: 0;
        transition: opacity 0.25s ease;
    }
    .sidebar-overlay.active { display: block; opacity: 1; }

    .close-sidebar-btn {
        display: none;
        background: rgba(255, 255, 255, 0.16);
        border: none;
        color: #ffffff;
        width: 34px;
        height: 34px;
        border-radius: 50%;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        position: absolute;
        top: 16px;
        right: 14px;
        z-index: 5;
    }

    /* Mobile Bottom Dock */
    .mobile-bottom-nav {
        display: none;
        position: fixed;
        bottom: 0; left: 0; right: 0;
        background: rgba(255, 255, 255, 0.96);
        backdrop-filter: blur(20px);
        border-top: 1px solid #e6ebf5;
        box-shadow: 0 -8px 25px rgba(15, 23, 66, 0.08);
        z-index: 1500;
        padding: 6px 10px calc(8px + env(safe-area-inset-bottom, 0px));
    }
    .mobile-bottom-nav ul { display: flex; justify-content: space-around; align-items: center; list-style: none; margin: 0; padding: 0; }
    .mobile-bottom-nav li { flex: 1; text-align: center; }
    .mobile-bottom-nav a {
        display: flex; flex-direction: column; align-items: center; gap: 3px;
        color: #64748b; text-decoration: none; font-size: 0.7rem; font-weight: 700;
        padding: 5px 4px; border-radius: 12px; transition: all 0.2s ease;
    }
    .mobile-bottom-nav a:hover, .mobile-bottom-nav a.active { color: var(--portal-violet); background: rgba(124, 58, 237, 0.08); }
    .mobile-bottom-nav a i { font-size: 1.15rem; }
    .mobile-bottom-nav .nav-center-item a { background: transparent !important; padding: 0; overflow: visible; }
    .mobile-bottom-nav .center-btn-bubble {
        width: 48px; height: 48px; border-radius: 50%;
        background: linear-gradient(135deg, var(--portal-violet), var(--portal-violet-end));
        color: #ffffff; display: flex; align-items: center; justify-content: center;
        font-size: 1.2rem; box-shadow: 0 8px 20px rgba(124, 58, 237, 0.38);
        border: 3px solid #ffffff; margin: -18px auto 0;
    }
    .mobile-bottom-nav .center-btn-bubble i { color: #ffffff !important; font-size: 1.2rem; }
    .mobile-bottom-nav .center-label { font-size: 0.7rem; font-weight: 800; color: var(--portal-violet); margin-top: 2px; }

    @media (max-width: 1024px) {
        body { flex-direction: column; padding-bottom: 74px !important; }
        .mobile-header { display: flex; }
        .mobile-bottom-nav { display: block; }
        .sidebar {
            position: fixed;
            left: -280px; top: 0; bottom: 0;
            width: var(--sidebar-width);
            transition: transform 0.28s cubic-bezier(0.4, 0, 0.2, 1);
            z-index: 2000;
            padding: 24px 16px !important;
        }
        .sidebar.open { transform: translateX(280px); }
        .close-sidebar-btn { display: flex; }
        .main-content { margin-left: 0; padding: 18px 14px; width: 100%; max-width: 100vw; }
        .form-cols, .list-cols, .stats-grid, .analytics-split, .dashboard-row, .results-layout-grid {
            grid-template-columns: 1fr !important;
            gap: 18px !important;
        }
    }

    @media (max-width: 640px) {
        .main-content { padding: 14px 10px !important; }
        .portal-card, .card, .glass-card { padding: 18px 14px !important; border-radius: 16px !important; }
        .portal-input-group input, .portal-input-group select, .portal-input-group textarea, .form-control {
            font-size: 16px !important; padding: 11px 14px !important;
        }
        .stat-card { padding: 16px !important; gap: 12px !important; }
        .stat-info h3 { font-size: 1.3rem !important; }
    }
</style>
