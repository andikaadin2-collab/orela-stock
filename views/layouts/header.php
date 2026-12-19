<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$halaman_aktif = $halaman_aktif ?? '';
$judul_halaman = $judul_halaman ?? 'ORELA-STOCK';
$nama_user     = $_SESSION['nama_lengkap'] ?? 'Pengguna';
$role_user     = $_SESSION['role'] ?? 'STAFF';

// Label role yang ramah dibaca sesuai struktur aplikasi
$map_role = [
    'ADMIN_GUDANG' => 'Admin Gudang (Supervisor)',
    'STAF_GUDANG'  => 'Staf Gudang',
    'PURCHASING'   => 'Purchasing',
    'MANAGER'      => 'Manajemen'
];
$label_role = $map_role[$role_user] ?? $role_user;

// Inisial nama user untuk avatar
$inisial_user = strtoupper(mb_substr(trim($nama_user), 0, 1));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($judul_halaman); ?> — PT Orela Shipyard</title>

    <!-- Google Fonts: Plus Jakarta Sans & JetBrains Mono -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        /* ==========================================================================
           ORELA STOCK — MODERN GEN-Z MARITIME & SUPPLY CHAIN DESIGN SYSTEM
           ========================================================================== */
        :root {
            --bg-app: #F3F6FA;
            --bg-card: #FFFFFF;
            --bg-subtle: #F8FAFC;

            --navy-950: #070B14;
            --navy-900: #0F172A;
            --navy-800: #1E293B;
            --navy-700: #334155;

            --cyan-400: #22D3EE;
            --cyan-500: #06B6D4;
            --cyan-600: #0891B2;
            --blue-600: #2563EB;
            --blue-700: #1D4ED8;

            --text-main: #0F172A;
            --text-secondary: #475569;
            --text-muted: #64748B;
            --border-subtle: rgba(15, 23, 42, 0.08);
            --border-strong: rgba(15, 23, 42, 0.14);

            --aman-bg: #DCFCE7;
            --aman-text: #15803D;
            --reorder-bg: #FEF3C7;
            --reorder-text: #B45309;
            --kritis-bg: #FEE2E2;
            --kritis-text: #B91C1C;
            --menunggu-bg: #E0F2FE;
            --menunggu-text: #0369A1;
            --danger: #DC2626;

            --radius-xl: 22px;
            --radius-lg: 16px;
            --radius-md: 12px;
            --radius-sm: 9px;
            --shadow-card: 0 4px 20px -2px rgba(15, 23, 42, 0.04), 0 1px 3px rgba(15, 23, 42, 0.03);
            --shadow-hover: 0 14px 30px -6px rgba(15, 23, 42, 0.09);
            --shadow-glow: 0 8px 24px -4px rgba(6, 182, 212, 0.28);
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--bg-app);
            color: var(--text-main);
            font-size: 14.5px;
            line-height: 1.6;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            transition: background-color 0.2s ease, color 0.2s ease;
        }

        h1, h2, h3, h4 {
            color: var(--navy-900);
            font-weight: 800;
            letter-spacing: -0.025em;
            line-height: 1.25;
            margin-top: 0;
        }

        p {
            margin-top: 0;
        }

        a {
            color: var(--blue-600);
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .num, code, .mono {
            font-family: 'JetBrains Mono', monospace;
            font-variant-numeric: tabular-nums;
        }

        code {
            background: #F1F5F9;
            color: var(--navy-900);
            padding: 3px 8px;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 600;
            border: 1px solid var(--border-subtle);
        }

        /* ================= MODERN FLOATING TOP NAVBAR ================= */
        .app-navbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: rgba(9, 13, 22, 0.95);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            padding: 10px 28px;
            box-shadow: 0 8px 24px -6px rgba(7, 11, 20, 0.25);
        }

        .navbar-inner {
            max-width: 1380px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
        }

        .nav-brand {
            display: flex;
            align-items: center;
            gap: 11px;
            text-decoration: none;
        }

        .brand-badge {
            width: 38px;
            height: 38px;
            border-radius: 11px;
            background: linear-gradient(135deg, var(--cyan-500), var(--blue-600));
            color: #FFFFFF;
            font-weight: 800;
            font-size: 0.98rem;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: var(--shadow-glow);
            letter-spacing: -0.02em;
        }

        .brand-text {
            display: flex;
            flex-direction: column;
            line-height: 1.15;
        }

        .brand-title {
            color: #FFFFFF;
            font-weight: 800;
            font-size: 0.96rem;
            letter-spacing: 0.02em;
        }

        .brand-sub {
            color: #94A3B8;
            font-size: 0.72rem;
            font-weight: 500;
        }

        .nav-menu {
            display: flex;
            align-items: center;
            gap: 6px;
            background: rgba(255, 255, 255, 0.05);
            padding: 5px;
            border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, 0.08);
        }

        .nav-link {
            color: #94A3B8;
            font-size: 0.84rem;
            font-weight: 600;
            padding: 7px 15px;
            border-radius: 999px;
            text-decoration: none;
            transition: all 0.2s ease;
            white-space: nowrap;
        }

        .nav-link:hover {
            color: #FFFFFF;
            background: rgba(255, 255, 255, 0.08);
        }

        .nav-link.active {
            background: linear-gradient(135deg, var(--cyan-600), var(--blue-600));
            color: #FFFFFF;
            box-shadow: 0 4px 12px rgba(6, 182, 212, 0.3);
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-theme {
            background: rgba(255, 255, 255, 0.07);
            color: #E2E8F0;
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 999px;
            padding: 7px 13px;
            font-family: inherit;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s ease;
        }

        .btn-theme:hover {
            background: rgba(255, 255, 255, 0.16);
            color: #FFFFFF;
        }

        .user-pill {
            display: flex;
            align-items: center;
            gap: 9px;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.09);
            padding: 4px 12px 4px 5px;
            border-radius: 999px;
        }

        .user-avatar {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: linear-gradient(135deg, #06B6D4, #3B82F6);
            color: #FFFFFF;
            font-weight: 800;
            font-size: 0.78rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .user-meta {
            display: flex;
            flex-direction: column;
            line-height: 1.15;
        }

        .user-name {
            color: #F8FAFC;
            font-size: 0.78rem;
            font-weight: 700;
        }

        .user-role {
            color: var(--cyan-400);
            font-size: 0.67rem;
            font-weight: 600;
        }

        .btn-logout {
            color: #FCA5A5;
            background: rgba(239, 68, 68, 0.14);
            border: 1px solid rgba(239, 68, 68, 0.28);
            padding: 7px 13px;
            border-radius: 999px;
            font-size: 0.79rem;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .btn-logout:hover {
            background: #DC2626;
            color: #FFFFFF;
            border-color: #DC2626;
        }

        /* ================= MAIN CONTAINER & FOOTER ================= */
        .main-container {
            max-width: 1380px;
            margin: 0 auto;
            padding: 26px 28px 48px;
            min-height: calc(100vh - 130px);
        }

        .app-footer {
            padding: 18px 28px;
            border-top: 1px solid var(--border-subtle);
            color: var(--text-muted);
            font-size: 0.8rem;
            text-align: center;
            background: #FFFFFF;
        }

        /* ================= HERO BANNER ================= */
        .hero-banner {
            background:
                radial-gradient(circle at 88% 15%, rgba(6, 182, 212, 0.28), transparent 42%),
                radial-gradient(circle at 12% 90%, rgba(37, 99, 235, 0.22), transparent 45%),
                linear-gradient(135deg, var(--navy-950) 0%, var(--navy-900) 58%, var(--navy-800) 100%);
            color: #FFFFFF;
            border-radius: var(--radius-xl);
            padding: 28px 32px !important;
            margin-bottom: 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 22px;
            flex-wrap: wrap;
            box-shadow: 0 18px 36px -12px rgba(7, 11, 20, 0.28);
            border: 1px solid rgba(255, 255, 255, 0.08);
            position: relative;
            overflow: hidden;
        }

        .hero-banner .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(6, 182, 212, 0.14);
            color: var(--cyan-400);
            border: 1px solid rgba(34, 211, 238, 0.28);
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            margin-bottom: 10px;
        }

        .hero-banner h1 {
            color: #FFFFFF;
            font-size: 1.65rem;
            font-weight: 800;
            letter-spacing: -0.03em;
            margin-bottom: 6px;
        }

        .hero-banner p {
            color: #94A3B8;
            font-size: 0.9rem;
            max-width: 680px;
            margin-bottom: 0;
        }

        .hero-banner code {
            background: rgba(255, 255, 255, 0.1);
            color: var(--cyan-400);
            border-color: rgba(255, 255, 255, 0.15);
        }

        /* ================= BENTO GRID & KPI CARDS ================= */
        .grid {
            display: grid;
            gap: 18px;
        }

        .grid-2 { grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); }
        .grid-3 { grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); }
        .grid-4 { grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }

        .kpi {
            background: var(--bg-card);
            border-radius: var(--radius-lg);
            padding: 20px 22px;
            border: 1px solid var(--border-subtle);
            box-shadow: var(--shadow-card);
            transition: transform 0.22s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.22s ease;
            position: relative;
            overflow: hidden;
        }

        .kpi::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--cyan-500), var(--blue-600));
            opacity: 0;
            transition: opacity 0.2s ease;
        }

        .kpi:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-hover);
        }

        .kpi:hover::after {
            opacity: 1;
        }

        .kpi.warn {
            background: linear-gradient(180deg, #FFFBEB 0%, #FFFFFF 100%);
            border-color: rgba(245, 158, 11, 0.35);
        }

        .kpi.warn::after {
            background: linear-gradient(90deg, #F59E0B, #EF4444);
            opacity: 1;
        }

        .kpi .label {
            font-size: 0.74rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--text-muted);
            margin-bottom: 8px;
        }

        .kpi .val {
            font-size: 1.85rem;
            font-weight: 800;
            letter-spacing: -0.035em;
            color: var(--navy-900);
            line-height: 1.15;
            margin-bottom: 6px;
        }

        .kpi .sub {
            font-size: 0.82rem;
            color: var(--text-secondary);
            margin-bottom: 0;
        }

        /* ================= CARDS & SECTION HEADERS ================= */
        .card {
            background: var(--bg-card);
            border-radius: var(--radius-lg);
            padding: 24px;
            border: 1px solid var(--border-subtle);
            box-shadow: var(--shadow-card);
        }

        .card-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 18px;
            padding-bottom: 14px;
            border-bottom: 1px solid var(--border-subtle);
        }

        .card-head h2 {
            font-size: 1.12rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            margin-bottom: 3px;
        }

        /* ================= MODERN BORDERLESS TABLE ================= */
        .table-wrap {
            width: 100%;
            overflow-x: auto;
            border-radius: var(--radius-md);
            border: 1px solid var(--border-subtle);
        }

        table.data {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.87rem;
            background: #FFFFFF;
        }

        table.data thead th {
            background: #F8FAFC;
            color: var(--text-muted);
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            padding: 13px 16px;
            text-align: left;
            border-bottom: 1px solid var(--border-subtle);
            white-space: nowrap;
        }

        table.data tbody td {
            padding: 14px 16px;
            border-bottom: 1px solid rgba(15, 23, 42, 0.05);
            vertical-align: middle;
            color: var(--text-main);
        }

        table.data tbody tr {
            transition: background-color 0.15s ease;
        }

        table.data tbody tr:hover {
            background-color: #F4F8FD;
        }

        table.data tbody tr:last-child td {
            border-bottom: none;
        }

        /* ================= PILL BADGES & STATUS INDICATORS ================= */
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 0.74rem;
            font-weight: 700;
            letter-spacing: 0.02em;
            white-space: nowrap;
        }

        .badge::before {
            content: '';
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .badge.aman { background: var(--aman-bg); color: var(--aman-text); }
        .badge.reorder { background: var(--reorder-bg); color: var(--reorder-text); }
        .badge.kritis, .badge.ditolak { background: var(--kritis-bg); color: var(--kritis-text); }
        .badge.menunggu { background: var(--menunggu-bg); color: var(--menunggu-text); }

        /* ================= FORMS, INPUTS & BUTTONS ================= */
        .field { margin-bottom: 15px; }
        .field label {
            display: block;
            font-size: 0.79rem;
            font-weight: 700;
            color: var(--navy-800);
            margin-bottom: 6px;
        }

        .input {
            width: 100%;
            padding: 10px 14px;
            border-radius: var(--radius-sm);
            border: 1px solid #CBD5E1;
            background: var(--bg-subtle);
            font-family: inherit;
            font-size: 0.88rem;
            color: var(--text-main);
            transition: all 0.2s ease;
        }

        .input:focus {
            outline: none;
            background: #FFFFFF;
            border-color: var(--cyan-500);
            box-shadow: 0 0 0 3.5px rgba(6, 182, 212, 0.16);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 18px;
            border-radius: var(--radius-sm);
            font-family: inherit;
            font-size: 0.85rem;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            border: 1px solid transparent;
            transition: all 0.2s ease;
            white-space: nowrap;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--cyan-600) 0%, var(--blue-600) 100%);
            color: #FFFFFF;
            box-shadow: 0 4px 14px rgba(37, 99, 235, 0.24);
        }

        .btn-primary:hover {
            color: #FFFFFF;
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(37, 99, 235, 0.34);
        }

        .btn-outline {
            background: #FFFFFF;
            color: var(--navy-900);
            border-color: #CBD5E1;
        }

        .btn-outline:hover {
            background: #F1F5F9;
            border-color: #94A3B8;
        }

        .btn-sm {
            padding: 6px 12px;
            font-size: 0.78rem;
            border-radius: 7px;
        }

        /* ================= FLASH ALERTS & UTILITIES ================= */
        .flash {
            padding: 14px 18px;
            border-radius: var(--radius-md);
            margin-bottom: 20px;
            font-size: 0.88rem;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: var(--shadow-card);
        }

        .flash.ok { background: #ECFDF5; color: #065F46; border: 1px solid #A7F3D0; }
        .flash.err { background: #FEF2F2; color: #991B1B; border: 1px solid #FECACA; }

        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .small { font-size: 0.8rem; }
        .muted { color: var(--text-muted); }
        .mb-0 { margin-bottom: 0 !important; }

        /* ================= DARK MODE SUPPORT ================= */
        body.dark-mode {
            --bg-app: #090D16;
            --bg-card: #111827;
            --bg-subtle: #1E293B;
            --text-main: #F1F5F9;
            --text-secondary: #CBD5E1;
            --text-muted: #94A3B8;
            --border-subtle: rgba(255, 255, 255, 0.08);
            --border-strong: rgba(255, 255, 255, 0.16);
        }

        body.dark-mode h1,
        body.dark-mode h2,
        body.dark-mode h3,
        body.dark-mode h4,
        body.dark-mode .kpi .val,
        body.dark-mode .field label {
            color: #F8FAFC;
        }

        body.dark-mode table.data { background: #111827; }
        body.dark-mode table.data thead th { background: #1E293B; color: #94A3B8; }
        body.dark-mode table.data tbody tr:hover { background-color: #1E293B; }
        body.dark-mode code { background: #1E293B; color: var(--cyan-400); }
        body.dark-mode .input { background: #1E293B; border-color: #334155; color: #F8FAFC; }
        body.dark-mode .btn-outline { background: #1E293B; color: #F1F5F9; border-color: #334155; }
        body.dark-mode .kpi.warn { background: linear-gradient(180deg, rgba(245, 158, 11, 0.12) 0%, #111827 100%); }
        body.dark-mode .app-footer { background: #0B1120; border-top-color: rgba(255, 255, 255, 0.08); }

        @media (max-width: 900px) {
            .app-navbar, .main-container, .app-footer { padding-left: 16px; padding-right: 16px; }
            .nav-menu { order: 3; width: 100%; overflow-x: auto; border-radius: 12px; }
            .hero-banner { padding: 22px !important; }
            .hero-banner h1 { font-size: 1.35rem; }
        }
    </style>
</head>
<body>

<header class="app-navbar">
    <div class="navbar-inner">
        <!-- Brand Logo -->
        <a href="dashboard.php" class="nav-brand">
            <div class="brand-badge">OS</div>
            <div class="brand-text">
                <span class="brand-title">ORELA-STOCK</span>
                <span class="brand-sub">PT Orela Shipyard &bull; Supply Chain</span>
            </div>
        </a>

        <!-- Menu Navigasi Utama -->
        <nav class="nav-menu">
            <a href="dashboard.php" class="nav-link <?php echo ($halaman_aktif === 'dashboard' || $halaman_aktif === 'index') ? 'active' : ''; ?>">
                Dashboard
            </a>
            <a href="material.php" class="nav-link <?php echo $halaman_aktif === 'material' ? 'active' : ''; ?>">
                Master Material
            </a>
            <a href="transaksi_gudang.php" class="nav-link <?php echo ($halaman_aktif === 'gudang' || $halaman_aktif === 'transaksi_gudang') ? 'active' : ''; ?>">
                Gudang &amp; Opname
            </a>
            <a href="procurement.php" class="nav-link <?php echo $halaman_aktif === 'procurement' ? 'active' : ''; ?>">
                Pengadaan (PR/PO)
            </a>
        </nav>

        <!-- Kontrol Kanan: Tombol Tema, Profil User & Keluar -->
        <div class="nav-actions">
            <button type="button" id="toggleThemeBtn" class="btn-theme" title="Ubah Tema Terang / Gelap">
                <span>&#9680;</span> Tema
            </button>

            <div class="user-pill">
                <div class="user-avatar"><?php echo htmlspecialchars($inisial_user); ?></div>
                <div class="user-meta">
                    <span class="user-name"><?php echo htmlspecialchars($nama_user); ?></span>
                    <span class="user-role"><?php echo htmlspecialchars($label_role); ?></span>
                </div>
            </div>

            <a href="logout.php" class="btn-logout" onclick="return confirm('Yakin ingin keluar dari sistem ORELA-STOCK?');">
                Keluar
            </a>
        </div>
    </div>
</header>

<div class="main-container">