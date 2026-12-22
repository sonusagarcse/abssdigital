<!-- superadmin/includes/head_css.php — Royal Navy & Lavender-Violet SaaS Theme for Super Admin -->
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    :root {
        --sa-navy-top: #161d52;
        --sa-navy-mid: #1a2463;
        --sa-navy-bot: #252270;
        --sa-violet-1: #8b5cf6;
        --sa-violet-2: #6366f1;
        --sa-bg: #f4f7fe;
        --sa-surface: #ffffff;
        --sa-border: #e5eaf5;
        --sa-text: #161d52;
        --sa-muted: #64748b;
        --sa-sidebar-w: 256px;
        --sa-radius: 18px;
    }

    *, *::before, *::after { box-sizing: border-box; }

    body {
        margin: 0;
        font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
        background: var(--sa-bg);
        color: var(--sa-text);
        min-height: 100vh;
    }

    .sa-layout {
        display: flex;
        min-height: 100vh;
    }

    /* Royal Navy Sidebar */
    .sa-sidebar {
        width: var(--sa-sidebar-w);
        background: linear-gradient(180deg, var(--sa-navy-top) 0%, var(--sa-navy-mid) 56%, var(--sa-navy-bot) 100%);
        color: #fff;
        position: fixed;
        top: 0;
        left: 0;
        bottom: 0;
        z-index: 1050;
        display: flex;
        flex-direction: column;
        padding: 20px 14px 18px;
        overflow-y: auto;
        overflow-x: hidden;
        transition: transform 0.25s ease;
        box-shadow: 6px 0 32px rgba(15, 23, 62, 0.18);
    }

    .sa-sidebar::after {
        content: "";
        position: absolute;
        left: 0;
        right: 0;
        bottom: 0;
        height: 120px;
        pointer-events: none;
        background: radial-gradient(130% 80% at 15% 100%, rgba(139, 92, 246, 0.42) 0%, rgba(99, 102, 241, 0.18) 55%, transparent 100%);
    }

    .sa-brand {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 6px 10px 20px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        margin-bottom: 14px;
        position: relative;
        z-index: 2;
    }

    .sa-brand-badge {
        width: 44px;
        height: 44px;
        border-radius: 13px;
        background: linear-gradient(135deg, #8b5cf6 0%, #6366f1 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        color: #fff;
        flex-shrink: 0;
        box-shadow: 0 8px 20px rgba(109, 74, 255, 0.35);
    }

    .sa-brand-title {
        font-size: 1rem;
        font-weight: 800;
        letter-spacing: -0.01em;
        line-height: 1.15;
    }

    .sa-brand-sub {
        font-size: 0.7rem;
        font-weight: 600;
        color: #a5b4fc;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        margin-top: 2px;
    }

    .sa-nav-section {
        font-size: 0.68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: rgba(199, 210, 254, 0.55);
        padding: 12px 12px 6px;
        position: relative;
        z-index: 2;
    }

    .sa-nav {
        list-style: none;
        padding: 0;
        margin: 0;
        display: flex;
        flex-direction: column;
        gap: 4px;
        position: relative;
        z-index: 2;
    }

    .sa-nav a {
        display: flex;
        align-items: center;
        gap: 11px;
        padding: 11px 14px;
        border-radius: 12px;
        color: #cbd5f5;
        text-decoration: none;
        font-size: 0.87rem;
        font-weight: 600;
        transition: all 0.18s ease;
    }

    .sa-nav a i {
        width: 18px;
        text-align: center;
        font-size: 0.95rem;
    }

    .sa-nav a:hover {
        background: rgba(255, 255, 255, 0.09);
        color: #ffffff;
    }

    .sa-nav a.active {
        background: linear-gradient(90deg, var(--sa-violet-1) 0%, var(--sa-violet-2) 100%);
        color: #ffffff;
        box-shadow: 0 8px 20px rgba(109, 74, 255, 0.35);
    }

    .sa-nav-footer {
        margin-top: auto;
        padding-top: 14px;
        border-top: 1px solid rgba(255, 255, 255, 0.1);
        position: relative;
        z-index: 2;
    }

    /* Main Content Area */
    .sa-main {
        flex: 1;
        margin-left: var(--sa-sidebar-w);
        padding: 22px 28px 40px;
        min-width: 0;
    }

    /* Top Header Bar */
    .sa-topbar {
        background: #ffffff;
        border: 1px solid var(--sa-border);
        border-radius: 16px;
        padding: 12px 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        margin-bottom: 22px;
        box-shadow: 0 4px 18px rgba(22, 29, 82, 0.04);
    }

    .sa-topbar-left {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    .sa-menu-btn {
        display: none;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        color: var(--sa-text);
        width: 38px;
        height: 38px;
        border-radius: 10px;
        cursor: pointer;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
    }

    .sa-page-heading h1 {
        margin: 0;
        font-size: 1.18rem;
        font-weight: 800;
        color: var(--sa-text);
    }

    .sa-page-heading p {
        margin: 2px 0 0;
        font-size: 0.78rem;
        color: var(--sa-muted);
        font-weight: 500;
    }

    .sa-topbar-right {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .sa-user-pill {
        display: inline-flex;
        align-items: center;
        gap: 9px;
        background: #f8fafc;
        border: 1px solid var(--sa-border);
        padding: 6px 14px 6px 8px;
        border-radius: 999px;
        font-size: 0.82rem;
        font-weight: 700;
        color: var(--sa-text);
    }

    .sa-user-avatar {
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--sa-violet-1), var(--sa-violet-2));
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.75rem;
    }

    /* Welcome Hero Banner */
    .sa-hero-banner {
        background: linear-gradient(125deg, #ede9fe 0%, #e0e7ff 48%, #dbeafe 100%);
        border: 1px solid #ddd6fe;
        border-radius: 20px;
        padding: 22px 26px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        margin-bottom: 22px;
        position: relative;
        overflow: hidden;
    }

    .sa-hero-banner h2 {
        margin: 0 0 6px;
        font-size: 1.45rem;
        font-weight: 800;
        color: #161d52;
    }

    .sa-hero-banner p {
        margin: 0;
        font-size: 0.88rem;
        color: #475569;
        font-weight: 500;
    }

    /* Pastel Wave KPI Grid */
    .sa-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 22px;
    }

    .sa-kpi-card {
        border-radius: 18px;
        padding: 18px 20px;
        position: relative;
        overflow: hidden;
        border: 1px solid rgba(255, 255, 255, 0.8);
        box-shadow: 0 8px 24px rgba(22, 29, 82, 0.05);
        display: flex;
        align-items: center;
        gap: 14px;
    }

    .sa-kpi-card::after {
        content: "";
        position: absolute;
        left: 0; right: 0; bottom: -10px;
        height: 36px;
        border-radius: 50% 50% 0 0;
        opacity: 0.45;
        pointer-events: none;
    }

    .sa-kpi-lavender { background: linear-gradient(145deg, #f3e8ff 0%, #ede9fe 100%); }
    .sa-kpi-lavender::after { background: #c4b5fd; }
    .sa-kpi-sky { background: linear-gradient(145deg, #e0f2fe 0%, #dbeafe 100%); }
    .sa-kpi-sky::after { background: #93c5fd; }
    .sa-kpi-emerald { background: linear-gradient(145deg, #dcfce7 0%, #d1fae5 100%); }
    .sa-kpi-emerald::after { background: #6ee7b7; }
    .sa-kpi-amber { background: linear-gradient(145deg, #fef3c7 0%, #fde68a 100%); }
    .sa-kpi-amber::after { background: #fcd34d; }

    .sa-kpi-icon {
        width: 48px;
        height: 48px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 1.2rem;
        flex-shrink: 0;
        position: relative;
        z-index: 1;
    }

    .sa-kpi-lavender .sa-kpi-icon { background: linear-gradient(135deg, #8b5cf6, #6d28d9); }
    .sa-kpi-sky .sa-kpi-icon { background: linear-gradient(135deg, #3b82f6, #1d4ed8); }
    .sa-kpi-emerald .sa-kpi-icon { background: linear-gradient(135deg, #10b981, #047857); }
    .sa-kpi-amber .sa-kpi-icon { background: linear-gradient(135deg, #f59e0b, #d97706); }

    .sa-kpi-label {
        font-size: 0.78rem;
        font-weight: 700;
        color: #475569;
        margin-bottom: 3px;
    }

    .sa-kpi-val {
        font-size: 1.55rem;
        font-weight: 800;
        color: #161d52;
        line-height: 1.1;
    }

    /* Surface Cards & Controls */
    .sa-card {
        background: var(--sa-surface);
        border: 1px solid var(--sa-border);
        border-radius: var(--sa-radius);
        padding: 22px 24px;
        box-shadow: 0 6px 22px rgba(22, 29, 82, 0.04);
        margin-bottom: 20px;
    }

    .sa-card-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 16px;
        padding-bottom: 12px;
        border-bottom: 1px solid #f1f5f9;
        flex-wrap: wrap;
    }

    .sa-card-title {
        margin: 0;
        font-size: 1.02rem;
        font-weight: 800;
        color: var(--sa-text);
        display: flex;
        align-items: center;
        gap: 9px;
    }

    .sa-btn {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 10px 18px;
        border-radius: 11px;
        border: none;
        font-family: inherit;
        font-size: 0.85rem;
        font-weight: 700;
        cursor: pointer;
        text-decoration: none;
        transition: all 0.16s ease;
    }

    .sa-btn-primary {
        background: linear-gradient(135deg, var(--sa-violet-1) 0%, var(--sa-violet-2) 100%);
        color: #fff;
        box-shadow: 0 6px 16px rgba(109, 74, 255, 0.25);
    }

    .sa-btn-primary:hover {
        transform: translateY(-1px);
        box-shadow: 0 10px 22px rgba(109, 74, 255, 0.34);
    }

    .sa-btn-outline {
        background: #fff;
        color: var(--sa-text);
        border: 1.5px solid var(--sa-border);
    }

    .sa-btn-outline:hover {
        background: #f8fafc;
        border-color: #cbd5e1;
    }

    .sa-btn-sm {
        padding: 6px 12px;
        font-size: 0.78rem;
        border-radius: 9px;
    }

    .sa-input, .sa-select, .sa-textarea {
        width: 100%;
        padding: 10px 13px;
        border: 1.5px solid #e2e8f0;
        border-radius: 11px;
        font-family: inherit;
        font-size: 0.88rem;
        color: #0f172a;
        background: #f8fafc;
        outline: none;
        transition: border-color 0.18s, background 0.18s;
    }

    .sa-input:focus, .sa-select:focus, .sa-textarea:focus {
        border-color: #7c3aed;
        background: #fff;
        box-shadow: 0 0 0 3px rgba(124, 58, 237, 0.1);
    }

    .sa-label {
        display: block;
        font-size: 0.79rem;
        font-weight: 700;
        color: #334155;
        margin-bottom: 6px;
    }

    .sa-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
    }

    .sa-alert {
        padding: 12px 16px;
        border-radius: 12px;
        font-size: 0.86rem;
        font-weight: 600;
        margin-bottom: 18px;
        display: flex;
        align-items: center;
        gap: 9px;
    }

    .sa-alert-success { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
    .sa-alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
    .sa-alert-info { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; }

    .sa-table-wrap { overflow-x: auto; }
    .sa-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.85rem;
    }
    .sa-table th {
        text-align: left;
        padding: 11px 12px;
        font-size: 0.73rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--sa-muted);
        border-bottom: 1.5px solid var(--sa-border);
        font-weight: 700;
    }
    .sa-table td {
        padding: 12px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }

    .sa-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 0.74rem;
        font-weight: 700;
    }
    .sa-pill-green { background: #dcfce7; color: #166534; }
    .sa-pill-amber { background: #fef3c7; color: #92400e; }
    .sa-pill-red { background: #fee2e2; color: #991b1b; }
    .sa-pill-violet { background: #ede9fe; color: #5b21b6; }
    .sa-pill-slate { background: #f1f5f9; color: #475569; }

    .sa-backdrop {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.45);
        z-index: 1040;
    }

    @media (max-width: 1100px) {
        .sa-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .sa-grid-2 { grid-template-columns: 1fr; }
    }

    @media (max-width: 900px) {
        .sa-sidebar { transform: translateX(-100%); }
        .sa-sidebar.open { transform: translateX(0); }
        .sa-backdrop.open { display: block; }
        .sa-main { margin-left: 0; padding: 14px 14px 32px; }
        .sa-menu-btn { display: inline-flex; }
    }

    @media (max-width: 560px) {
        .sa-kpi-grid { grid-template-columns: 1fr; }
        .sa-hero-banner { flex-direction: column; align-items: flex-start; }
    }
</style>
