<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

$is_logged_side = is_logged_in();
$user_id_side = get_current_user_id();
$user_role_side = get_current_user_role() ?: 'pembeli';
$user_name_side = $_SESSION['user_name'] ?? 'Pengguna';
$current_page_side = $active_menu ?? '';

// Ambil info user
$user_side = null;
if ($is_logged_side) {
    global $pdo;
    if (isset($pdo)) {
        $stmt_s = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt_s->execute([$user_id_side]);
        $user_side = $stmt_s->fetch();
        if ($user_side) {
            $user_name_side = $user_side['nama_lengkap'];
        }
    }
}
$avatar_side = get_user_avatar_url($user_side['foto_profil'] ?? '', $user_role_side, $user_name_side);

// Subtitle Brand sesuai Figma
$brand_subtitle = 'Buyer Portal';
if ($user_role_side == 'petani') $brand_subtitle = 'Agro-Management';
elseif ($user_role_side == 'admin') $brand_subtitle = 'Agricultural Admin';

$dash_target = '/jodohtani/index.php';
if ($user_role_side == 'petani') $dash_target = '/jodohtani/dashboard/petani.php';
elseif ($user_role_side == 'pembeli') $dash_target = '/jodohtani/dashboard/pembeli.php';
elseif ($user_role_side == 'admin') $dash_target = '/jodohtani/admin/dashboard.php';

// Helper render menu list (dipakai oleh desktop sidebar dan mobile offcanvas drawer)
function render_sidebar_menu_items($role, $current_page) {
    ob_start();
    ?>
    <ul class="sidebar-menu-list mb-3">
        <?php if ($role == 'petani'): ?>
            <!-- ================= MENU PETANI (AGRO-MANAGEMENT) ================= -->
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'dashboard') ? 'active' : '' ?>" href="/jodohtani/dashboard/petani.php">
                    <i class="fas fa-th-large nav-icon"></i> <span>Dashboard</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'products') ? 'active' : '' ?>" href="/jodohtani/products/index.php">
                    <i class="fas fa-seedling nav-icon"></i> <span>Komoditas Saya</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'create_auction') ? 'active' : '' ?>" href="/jodohtani/auctions/create.php">
                    <i class="fas fa-cart-plus nav-icon"></i> <span>Buat Lelang</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'auctions') ? 'active' : '' ?>" href="/jodohtani/auctions/index.php?my=1">
                    <i class="fas fa-gavel nav-icon"></i> <span>Lelang Saya</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'history_lelang') ? 'active' : '' ?>" href="/jodohtani/auctions/history.php">
                    <i class="fas fa-history nav-icon"></i> <span>Riwayat Lelang</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'pricing') ? 'active' : '' ?>" href="/jodohtani/analytics/harga.php">
                    <i class="fas fa-chart-line nav-icon"></i> <span>Analisis Harga</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'orders') ? 'active' : '' ?>" href="/jodohtani/transactions/index.php">
                    <i class="fas fa-shopping-bag nav-icon"></i> <span>Pesanan</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'wallet') ? 'active' : '' ?>" href="/jodohtani/dashboard/petani.php#walletSection">
                    <i class="fas fa-wallet nav-icon"></i> <span>Wallet</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'shipping') ? 'active' : '' ?>" href="/jodohtani/transactions/index.php">
                    <i class="fas fa-truck nav-icon"></i> <span>Pengiriman</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'profile') ? 'active' : '' ?>" href="/jodohtani/profile/index.php">
                    <i class="fas fa-user nav-icon"></i> <span>Profil & Lahan</span>
                </a>
            </li>

        <?php elseif ($role == 'pembeli'): ?>
            <!-- ================= MENU PEMBELI (BUYER PORTAL) ================= -->
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'dashboard') ? 'active' : '' ?>" href="/jodohtani/dashboard/pembeli.php">
                    <i class="fas fa-th-large nav-icon"></i> <span>Dashboard</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'products') ? 'active' : '' ?>" href="/jodohtani/products/index.php">
                    <i class="fas fa-search nav-icon"></i> <span>Jelajah Komoditas</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'auctions') ? 'active' : '' ?>" href="/jodohtani/auctions/index.php">
                    <i class="fas fa-gavel nav-icon"></i> <span>Lelang</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'my_bids') ? 'active' : '' ?>" href="/jodohtani/dashboard/pembeli.php#myBidsSection">
                    <i class="fas fa-history nav-icon"></i> <span>Lelang Saya</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'matching') ? 'active' : '' ?>" href="/jodohtani/matching/recommendation.php">
                    <i class="fas fa-brain nav-icon"></i> <span>Smart Matching</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'orders') ? 'active' : '' ?>" href="/jodohtani/transactions/index.php">
                    <i class="fas fa-shopping-cart nav-icon"></i> <span>Pesanan</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'payments') ? 'active' : '' ?>" href="/jodohtani/transactions/index.php">
                    <i class="fas fa-money-check-alt nav-icon"></i> <span>Pembayaran</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'history') ? 'active' : '' ?>" href="/jodohtani/transactions/index.php?status=completed">
                    <i class="fas fa-receipt nav-icon"></i> <span>Riwayat Pembelian</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'profile') ? 'active' : '' ?>" href="/jodohtani/profile/index.php">
                    <i class="fas fa-user nav-icon"></i> <span>Profil</span>
                </a>
            </li>

        <?php elseif ($role == 'admin'): ?>
            <!-- ================= MENU ADMIN (AGRICULTURAL ADMIN) ================= -->
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'dashboard' || $current_page == 'admin') ? 'active' : '' ?>" href="/jodohtani/admin/dashboard.php">
                    <i class="fas fa-th-large nav-icon"></i> <span>Dashboard Admin</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'users') ? 'active' : '' ?>" href="/jodohtani/admin/dashboard.php#userSection">
                    <i class="fas fa-users nav-icon"></i> <span>User Management</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'auctions') ? 'active' : '' ?>" href="/jodohtani/auctions/index.php">
                    <i class="fas fa-gavel nav-icon"></i> <span>Auction Monitoring</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'transactions') ? 'active' : '' ?>" href="/jodohtani/transactions/index.php">
                    <i class="fas fa-exchange-alt nav-icon"></i> <span>Transaction Monitoring</span>
                </a>
            </li>
            <li>
                <a class="sidebar-menu-link <?= ($current_page == 'reports') ? 'active' : '' ?>" href="/jodohtani/admin/dashboard.php#disputeSection">
                    <i class="fas fa-file-alt nav-icon"></i> <span>Reports & Moderation</span>
                </a>
            </li>
            

        <?php endif; ?>
    </ul>
    <?php
    return ob_get_clean();
}
?>

<!-- ================= 1. MOBILE & TABLET TOPBAR (Layar < 992px) ================= -->
<header class="mobile-topbar d-lg-none px-3 py-2.5 d-flex align-items-center justify-content-between sticky-top bg-white border-bottom shadow-xs">
    <div class="d-flex align-items-center gap-2">
        <button class="btn btn-light border-subtle p-2 rounded-3 text-dark d-flex align-items-center justify-content-center" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-controls="mobileSidebar" aria-label="Buka Menu" style="width: 38px; height: 38px;">
            <i class="fas fa-bars fs-6"></i>
        </button>
        <a href="<?= $dash_target ?>" class="d-flex align-items-center gap-2 text-decoration-none">
            <img src="/jodohtani/assets/images/logo-icon.png" alt="Tani Mart" style="width: 32px; height: 32px; object-fit: contain;" class="rounded-2" loading="lazy" decoding="async">
            <span class="fw-bold text-dark fs-6">Tani<span style="color: #ea580c;">Mart</span></span>
        </a>
    </div>

    <div class="d-flex align-items-center gap-2">
        <?php if ($is_logged_side): ?>
            <a href="/jodohtani/profile/index.php">
                <img src="<?= $avatar_side ?>" class="topbar-avatar-img" style="width: 34px; height: 34px;" alt="<?= htmlspecialchars($user_name_side) ?>" loading="lazy" decoding="async">
            </a>
            <a href="/jodohtani/logout.php" class="btn btn-sm btn-outline-danger rounded-pill px-2.5 py-1" style="font-size: 0.75rem;" title="Keluar">
                <i class="fas fa-sign-out-alt"></i>
            </a>
        <?php else: ?>
            <a href="/jodohtani/login.php" class="btn btn-sm btn-forest rounded-pill px-3 py-1 text-white" style="font-size: 0.8rem;">
                Masuk
            </a>
        <?php endif; ?>
    </div>
</header>

<!-- ================= 2. MOBILE & TABLET OFFCANVAS DRAWER (Layar < 992px) ================= -->
<div class="offcanvas offcanvas-start modern-sidebar p-3 d-lg-none" tabindex="-1" id="mobileSidebar" aria-labelledby="mobileSidebarLabel" style="width: 285px; background: #065F46;">
    <div class="offcanvas-header p-0 mb-3">
        <div class="sidebar-brand-panel">
            <a href="<?= $dash_target ?>" class="sidebar-brand-link text-decoration-none">
                <img src="/jodohtani/assets/images/logo-icon.png" alt="Tani Mart" class="rounded-3" style="width: 38px; height: 38px; object-fit: contain; filter: drop-shadow(0 1px 3px rgba(0,0,0,0.25));" loading="lazy" decoding="async">
                <div>
                    <span class="brand-title-main fs-6">Tani<span style="color: #fbbf24;">Mart</span></span>
                    <span class="brand-subtitle-role"><?= $brand_subtitle ?></span>
                </div>
            </a>
            <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
    </div>
    
    <div class="offcanvas-body p-0 d-flex flex-column justify-content-between">
        <div class="overflow-y-auto">
            <?= render_sidebar_menu_items($user_role_side, $current_page_side) ?>
        </div>

        <div class="sidebar-footer-box pt-3 border-top mt-auto">
            <?php if ($user_role_side == 'pembeli'): ?>
                <a href="/jodohtani/auctions/index.php" class="btn-sidebar-cta mb-2">
                    <i class="fas fa-gavel"></i> Mulai Lelang
                </a>
            <?php else: ?>
                <a href="https://wa.me/6281234567890" target="_blank" class="btn btn-sm btn-outline-light w-100 rounded-pill py-1.5 mb-2 fw-bold" style="font-size: 0.78rem;">
                    <i class="far fa-question-circle me-1"></i> Bantuan
                </a>
            <?php endif; ?>

            <?php if ($is_logged_side): ?>
                <a href="/jodohtani/logout.php" class="btn btn-sm btn-outline-light w-100 rounded-pill py-1.5 fw-bold" style="font-size: 0.78rem; border-color: rgba(255,255,255,0.4); color: rgba(255,255,255,0.85);">
                    <i class="fas fa-sign-out-alt me-1"></i> Keluar
                </a>
            <?php else: ?>
                <a href="/jodohtani/login.php" class="btn-sidebar-cta">
                    <i class="fas fa-sign-in-alt"></i> Masuk Akun
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ================= 3. DESKTOP SIDEBAR STATIC (Layar >= 992px) ================= -->
<nav class="col-lg-2 d-none d-lg-block modern-sidebar" id="sidebarMenu">
    
    <!-- Brand Header sesuai Figma -->
    <div class="sidebar-brand-wrapper">
        <div class="sidebar-brand-panel">
            <a href="<?= $dash_target ?>" class="sidebar-brand-link">
                <img src="/jodohtani/assets/images/logo-icon.png" alt="Tani Mart" class="rounded-3" style="width: 40px; height: 40px; object-fit: contain; filter: drop-shadow(0 1px 3px rgba(0,0,0,0.25));" loading="lazy" decoding="async">
                <div>
                    <span class="brand-title-main">Tani<span style="color: #fbbf24;">Mart</span></span>
                    <span class="brand-subtitle-role"><?= $brand_subtitle ?></span>
                </div>
            </a>
        </div>
    </div>

    <!-- Menu List -->
    <?= render_sidebar_menu_items($user_role_side, $current_page_side) ?>

    <!-- Sidebar Footer -->
    <div class="sidebar-footer-box mt-auto">
        <?php if ($user_role_side == 'pembeli'): ?>
            <a href="/jodohtani/auctions/index.php" class="btn-sidebar-cta mb-3">
                <i class="fas fa-gavel"></i> Mulai Lelang
            </a>
        <?php else: ?>
            <a href="https://wa.me/6281234567890" target="_blank" class="btn btn-sm btn-outline-light w-100 rounded-pill py-1.5 mb-3 fw-bold" style="font-size: 0.78rem; border-color: rgba(255,255,255,0.4); color: rgba(255,255,255,0.85);">
                <i class="far fa-question-circle me-1"></i> Bantuan
            </a>
        <?php endif; ?>

        <?php if ($is_logged_side): ?>
            <a href="/jodohtani/logout.php" class="btn btn-sm w-100 rounded-pill py-1.5 fw-bold" style="font-size: 0.78rem; background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.3); color: rgba(255,255,255,0.9);">
                <i class="fas fa-sign-out-alt me-1"></i> Keluar
            </a>
        <?php else: ?>
            <a href="/jodohtani/login.php" class="btn-sidebar-cta">
                <i class="fas fa-sign-in-alt"></i> Masuk Akun
            </a>
        <?php endif; ?>
    </div>

</nav>
