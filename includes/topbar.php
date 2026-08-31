<?php
// Reusable Figma Topbar Component
$top_user_name = $_SESSION['user_name'] ?? 'Pengguna';
$top_user_role = $_SESSION['user_role'] ?? 'pembeli';
$top_avatar = get_user_avatar_url($user['foto_profil'] ?? ($user_side['foto_profil'] ?? ''), $top_user_role, $top_user_name);
?>
<div class="app-topbar mb-4 rounded-4 shadow-subtle d-none d-lg-flex">
    <div class="topbar-search-box">
        <i class="fas fa-search topbar-search-icon"></i>
        <form method="GET" action="/jodohtani/auctions/index.php" class="m-0">
            <input type="text" name="search" class="topbar-search-input" placeholder="Cari komoditas, lokasi, atau ID lelang..." value="<?= htmlspecialchars($_GET['search'] ?? '') ?>">
        </form>
    </div>
    <div class="topbar-actions">
        <button type="button" class="topbar-btn-icon" title="Notifikasi" onclick="alert('Tidak ada notifikasi baru.')">
            <i class="far fa-bell"></i>
            <span class="topbar-badge-dot"></span>
        </button>
        <a href="/jodohtani/profile/index.php" class="topbar-btn-icon" title="Pengaturan Akun">
            <i class="fas fa-cog"></i>
        </a>
        <a href="/jodohtani/profile/index.php" class="d-flex align-items-center gap-2 text-decoration-none ms-1">
            <img src="<?= $top_avatar ?>" class="topbar-avatar-img" alt="<?= htmlspecialchars($top_user_name) ?>" loading="lazy" decoding="async">
        </a>
    </div>
</div>
