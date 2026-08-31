<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

$is_logged = is_logged_in();
$user_id = get_current_user_id();
$user_role = get_current_user_role();

// Cek apakah mode "Lelang Saya" (khusus Petani)
$is_my_auction = isset($_GET['my']) && $_GET['my'] == 1;
if ($is_my_auction) {
    require_role('petani');
}

// Otomatisasi penyelesaian lelang kedaluwarsa & pembuatan transaksi
process_expired_auctions($pdo);

// Filter & Pencarian
$search = isset($_GET['q']) ? sanitize($_GET['q']) : (isset($_GET['search']) ? sanitize($_GET['search']) : '');
$category_id = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$sort = sanitize($_GET['sort'] ?? 'ending_soon');
$status_view = sanitize($_GET['status'] ?? ($is_my_auction ? 'all' : 'active'));

// Query Semua Lelang Aktif
$sql = "SELECT a.*, p.nama_produk, p.foto, p.jumlah, p.satuan, p.lokasi, c.nama_kategori, 
               u.nama_lengkap as nama_petani, u.foto_profil as avatar_petani,
               (SELECT COUNT(*) FROM bids WHERE auction_id = a.id) as total_bids
        FROM auctions a 
        JOIN products p ON a.product_id = p.id 
        JOIN categories c ON p.category_id = c.id
        JOIN users u ON a.seller_id = u.id 
        WHERE 1=1";
        
$params = [];

if ($is_my_auction) {
    // Lelang Saya: Hanya tampilkan yang aktif (active/draft) dan belum kedaluwarsa
    $sql .= " AND a.seller_id = ? AND a.status IN ('active', 'draft') AND a.tanggal_selesai > NOW()";
    $params[] = $user_id;
} else {
    if ($status_view == 'active' || empty($status_view)) {
        $sql .= " AND a.status = 'active' AND a.tanggal_selesai > NOW()";
    } elseif ($status_view == 'ended') {
        $sql .= " AND (a.status = 'ended' OR a.tanggal_selesai <= NOW())";
    }
}

if ($search) {
    $sql .= " AND (p.nama_produk LIKE ? OR p.lokasi LIKE ? OR u.nama_lengkap LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($category_id) {
    $sql .= " AND p.category_id = ?";
    $params[] = $category_id;
}

// Pengurutan
if ($sort == 'ending_soon') {
    $sql .= " ORDER BY a.tanggal_selesai ASC";
} elseif ($sort == 'price_low') {
    $sql .= " ORDER BY COALESCE(NULLIF(a.harga_tertinggi, 0), a.harga_awal) ASC";
} elseif ($sort == 'price_high') {
    $sql .= " ORDER BY COALESCE(NULLIF(a.harga_tertinggi, 0), a.harga_awal) DESC";
} elseif ($sort == 'most_bids') {
    $sql .= " ORDER BY total_bids DESC";
} else {
    $sql .= " ORDER BY a.created_at DESC";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$auctions = $stmt->fetchAll();

// Query 3 Lelang Paling Segera Berakhir (Ending Soon Section)
$stmt_urgent = $pdo->query("SELECT a.*, p.nama_produk, p.foto, p.jumlah, p.satuan, p.lokasi, c.nama_kategori,
                                   (SELECT COUNT(*) FROM bids WHERE auction_id = a.id) as total_bids
                            FROM auctions a
                            JOIN products p ON a.product_id = p.id
                            JOIN categories c ON p.category_id = c.id
                            WHERE a.status = 'active' AND a.tanggal_selesai > NOW()
                            ORDER BY a.tanggal_selesai ASC LIMIT 3");
$urgent_auctions = $stmt_urgent->fetchAll();

$categories = $pdo->query("SELECT * FROM categories ORDER BY nama_kategori ASC")->fetchAll();

$active_menu = 'auctions';
$page_title = $is_my_auction ? "Lelang Saya - JodohTani" : "Bursa Lelang Komoditas - JodohTani";
require_once '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar Shell -->
        <?php require_once '../includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="col-lg-10 col-12 px-3 px-md-4 py-4 min-vh-100" style="background-color: var(--bg-body);">
            
            <!-- Topbar Reusable Sesuai Figma -->
            <?php require_once '../includes/topbar.php'; ?>

            <!-- Page Title & Header Actions (Figma Style) -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h1 class="h2 fw-bold text-dark mb-1">
                        <?= $is_my_auction ? 'Lelang Saya' : 'Bursa Lelang Komoditas' ?>
                    </h1>
                    <p class="text-muted small mb-0">
                        <?= $is_my_auction ? 'Kelola sesi lelang yang Anda buka untuk pembeli.' : 'Temukan penawaran terbaik untuk hasil panen berkualitas dari petani terverifikasi.' ?>
                    </p>
                </div>

                <!-- Controls Kanan: Filter & Sort -->
                <div class="d-flex align-items-center gap-2">
                    <!-- Dropdown Kategori Filter -->
                    <div class="dropdown">
                        <button class="btn btn-outline-forest dropdown-toggle" type="button" data-bs-toggle="dropdown">
                            <i class="fas fa-sliders-h me-1"></i> Filter
                        </button>
                        <ul class="dropdown-menu shadow-sm border-0 p-2" style="min-width: 220px;">
                            <li><a class="dropdown-item rounded-2 <?= empty($category_id) ? 'active bg-success' : '' ?>" href="?">Semua Kategori</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <?php foreach ($categories as $cat): ?>
                                <li>
                                    <a class="dropdown-item rounded-2 <?= ($category_id == $cat['id']) ? 'active bg-success' : '' ?>" href="?category=<?= $cat['id'] ?>&sort=<?= $sort ?>">
                                        <?= htmlspecialchars($cat['nama_kategori']) ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <!-- Dropdown Sort -->
                    <select class="form-select border-subtle" style="font-size: 0.88rem; font-weight: 600; width: auto;" onchange="location = this.value;">
                        <option value="?sort=ending_soon&category=<?= $category_id ?>" <?= ($sort == 'ending_soon') ? 'selected' : '' ?>>Segera Berakhir</option>
                        <option value="?sort=newest&category=<?= $category_id ?>" <?= ($sort == 'newest') ? 'selected' : '' ?>>Terbaru</option>
                        <option value="?sort=price_low&category=<?= $category_id ?>" <?= ($sort == 'price_low') ? 'selected' : '' ?>>Harga Terendah</option>
                        <option value="?sort=price_high&category=<?= $category_id ?>" <?= ($sort == 'price_high') ? 'selected' : '' ?>>Harga Tertinggi</option>
                        <option value="?sort=most_bids&category=<?= $category_id ?>" <?= ($sort == 'most_bids') ? 'selected' : '' ?>>Penawar Terbanyak</option>
                    </select>

                    <?php if ($user_role == 'petani'): ?>
                        <a href="/jodohtani/auctions/create.php" class="btn btn-forest">
                            <i class="fas fa-plus me-1"></i> Buat Lelang
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <?php display_flash_message(); ?>

            <!-- ================= SECTION 1: SEGERA BERAKHIR (FIGMA STYLE) ================= -->
            <?php if (!$is_my_auction && !empty($urgent_auctions)): ?>
                <div class="card-figma mb-4 p-4 border-start border-4 border-danger" style="background: linear-gradient(180deg, #ffffff 0%, #fdf8f8 100%);">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <i class="fas fa-fire-alt text-danger fs-5"></i>
                            <h3 class="h5 fw-bold text-dark m-0">Segera Berakhir</h3>
                        </div>
                        <a href="?sort=ending_soon" class="text-danger small fw-bold text-decoration-none">
                            Lihat Semua <i class="fas fa-arrow-right ms-1"></i>
                        </a>
                    </div>

                    <div class="row g-3">
                        <?php foreach ($urgent_auctions as $ua): 
                            $ua_img = get_product_image_url($ua['foto'] ?? '', $ua['nama_produk'] ?? '');
                            $highest_or_start = ((float)($ua['harga_tertinggi'] ?? 0) > 0) ? (float)$ua['harga_tertinggi'] : (float)$ua['harga_awal'];
                        ?>
                            <div class="col-md-4">
                                <div class="urgent-auction-card">
                                    <div class="urgent-card-img-wrap">
                                        <img src="<?= $ua_img ?>" alt="<?= htmlspecialchars($ua['nama_produk']) ?>" class="urgent-card-img" loading="lazy" decoding="async">
                                        <div class="urgent-badge-countdown">
                                            <i class="far fa-clock"></i>
                                            <span class="auction-countdown countdown-short" data-end="<?= strtotime($ua['tanggal_selesai']) ?>">Menghitung...</span>
                                        </div>
                                    </div>
                                    <div class="p-3 d-flex flex-column justify-content-between flex-fill">
                                        <div>
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <span class="category-chip-amber"><?= htmlspecialchars($ua['nama_kategori']) ?></span>
                                                <small class="text-muted" style="font-size: 0.75rem;">
                                                    <i class="fas fa-map-marker-alt text-danger me-1"></i> <?= htmlspecialchars(explode(',', $ua['lokasi'])[0] ?? $ua['lokasi']) ?>
                                                </small>
                                            </div>
                                            <h4 class="h6 fw-bold text-dark mb-2" style="line-height: 1.3;">
                                                <a href="/jodohtani/auctions/detail.php?id=<?= $ua['id'] ?>" class="text-dark text-decoration-none">
                                                    <?= htmlspecialchars($ua['nama_produk']) ?> - <?= number_format($ua['jumlah'], 0, ',', '.') ?> <?= htmlspecialchars($ua['satuan']) ?>
                                                </a>
                                            </h4>
                                        </div>
                                        <div class="pt-2 border-top mt-2">
                                            <small class="text-muted d-block" style="font-size: 0.72rem;">Tawaran Tertinggi Saat Ini</small>
                                            <strong class="h5 fw-bold text-success d-block mb-2">Rp <?= number_format($highest_or_start, 0, ',', '.') ?></strong>
                                            <a href="/jodohtani/auctions/detail.php?id=<?= $ua['id'] ?>" class="btn btn-sm btn-outline-forest w-100 py-1.5 fw-bold">
                                                Ikuti Lelang
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- ================= SECTION 2: SEMUA LELANG AKTIF (FIGMA STYLE) ================= -->
            <div class="mb-3 d-flex justify-content-between align-items-center">
                <h3 class="h5 fw-bold text-dark m-0">Semua Lelang Aktif</h3>
                <small class="text-muted">Menampilkan <?= count($auctions) ?> lelang komoditas</small>
            </div>

            <?php if (empty($auctions)): ?>
                <div class="card-figma text-center py-5">
                    <i class="fas fa-search-minus fa-3x text-muted opacity-50 mb-3 d-block"></i>
                    <h5 class="fw-bold text-dark mb-1">Tidak Ada Lelang yang Ditemukan</h5>
                    <p class="text-muted small mb-3">Coba ubah kata kunci pencarian atau bersihkan filter kategori Anda.</p>
                    <a href="/jodohtani/auctions/index.php" class="btn btn-forest rounded-pill px-4">
                        Reset Filter
                    </a>
                </div>
            <?php else: ?>
                <div class="row g-3 mb-4">
                    <?php foreach ($auctions as $auc): 
                        $auc_img = get_product_image_url($auc['foto'] ?? '', $auc['nama_produk'] ?? '');
                        $highest_bid = ((float)($auc['harga_tertinggi'] ?? 0) > 0) ? (float)$auc['harga_tertinggi'] : (float)$auc['harga_awal'];
                        $is_ended = ($auc['status'] == 'ended' || strtotime($auc['tanggal_selesai']) <= time());
                    ?>
                        <div class="col-sm-6 col-lg-4 col-xl-3">
                            <div class="auction-card-figma">
                                <div class="position-relative">
                                    <img src="<?= $auc_img ?>" alt="<?= htmlspecialchars($auc['nama_produk']) ?>" class="auction-img-top" loading="lazy" decoding="async">
                                    <?php if ($is_ended): ?>
                                        <span class="badge bg-secondary position-absolute top-0 start-0 m-2.5 rounded-pill px-2.5 py-1" style="font-size: 0.72rem;">● Selesai</span>
                                    <?php else: ?>
                                        <span class="badge-status-aktif">● Aktif</span>
                                    <?php endif; ?>
                                </div>

                                <div class="p-3 d-flex flex-column justify-content-between flex-fill">
                                    <div>
                                        <div class="d-flex justify-content-between align-items-center mb-1.5">
                                            <span class="text-muted font-monospace small" style="font-size: 0.72rem;">ID: #LT-<?= str_pad($auc['id'], 4, '0', STR_PAD_LEFT) ?></span>
                                            <span class="text-muted small fw-semibold" style="font-size: 0.72rem;">
                                                <i class="far fa-clock me-1 text-danger"></i>
                                                <span class="auction-countdown countdown-short" data-end="<?= strtotime($auc['tanggal_selesai']) ?>">Menghitung...</span>
                                            </span>
                                        </div>

                                        <h4 class="h6 fw-bold text-dark mb-2 text-truncate" title="<?= htmlspecialchars($auc['nama_produk']) ?>">
                                            <a href="/jodohtani/auctions/detail.php?id=<?= $auc['id'] ?>" class="text-dark text-decoration-none">
                                                <?= htmlspecialchars($auc['nama_produk']) ?>
                                            </a>
                                        </h4>

                                        <div class="d-flex flex-wrap gap-1 mb-3">
                                            <span class="tag-spec-pill">Volume: <?= number_format($auc['jumlah'], 0, ',', '.') ?> <?= htmlspecialchars($auc['satuan']) ?></span>
                                            <span class="tag-spec-pill"><?= htmlspecialchars(explode(',', $auc['lokasi'])[0] ?? $auc['lokasi']) ?></span>
                                        </div>
                                    </div>

                                    <div class="pt-2 border-top">
                                        <div class="d-flex justify-content-between align-items-end mb-2">
                                            <div>
                                                <small class="text-muted d-block" style="font-size: 0.7rem;">
                                                    <?= ($auc['total_bids'] > 0) ? 'Penawaran Saat Ini' : 'Harga Awal' ?>
                                                </small>
                                                <strong class="h6 fw-bold text-success m-0">Rp <?= number_format($highest_bid, 0, ',', '.') ?></strong>
                                            </div>
                                            <span class="badge bg-light text-muted border rounded-pill px-2" style="font-size: 0.72rem;">
                                                <?= $auc['total_bids'] ?> Bids
                                            </span>
                                        </div>

                                        <a href="/jodohtani/auctions/detail.php?id=<?= $auc['id'] ?>" class="btn btn-sm <?= ($auc['total_bids'] > 0) ? 'btn-outline-forest' : 'btn-forest' ?> w-100 py-1.5 fw-bold">
                                            <?= ($auc['total_bids'] > 0) ? 'Lihat Detail' : 'Pasang Bid Pertama' ?>
                                        </a>
                                    </div>

                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </main>
    </div>
</div>

<!-- Fallback Inline Script for Timers -->
<script>
document.addEventListener("DOMContentLoaded", function() {
    const countdowns = document.querySelectorAll('.auction-countdown');
    const getNow = () => window.serverClockOffset !== undefined ? Date.now() + window.serverClockOffset : Date.now();
    
    // Initial Tick
    tick();
    
    setInterval(tick, 1000);

    function tick() {
        const now = getNow();
        countdowns.forEach(el => {
            if(el.getAttribute('data-ended') === 'true') return;
            const raw = el.getAttribute('data-end');
            if(!raw) return;
            
            let targetMs = parseInt(raw) * 1000;
            const diff = targetMs - now;
            
            if (diff <= 0) {
                el.textContent = "Selesai";
                el.classList.remove('text-danger', 'bg-danger', 'bg-opacity-10');
                el.classList.add('text-muted');
                el.setAttribute('data-ended', 'true');
            } else {
                let d = Math.floor(diff / 86400000);
                let h = Math.floor((diff % 86400000) / 3600000);
                let m = Math.floor((diff % 3600000) / 60000);
                let s = Math.floor((diff % 60000) / 1000);
                
                let hStr = h < 10 ? '0'+h : h;
                let mStr = m < 10 ? '0'+m : m;
                let sStr = s < 10 ? '0'+s : s;
                
                if(el.classList.contains('countdown-short')) {
                    el.textContent = d > 0 ? d + "h " + hStr + "j" : hStr + ":" + mStr + ":" + sStr;
                } else {
                    el.textContent = d > 0 ? d + "h " + hStr + "j " + mStr + "m " + sStr + "d" : hStr + "j " + mStr + "m " + sStr + "d";
                }
            }
        });
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>
