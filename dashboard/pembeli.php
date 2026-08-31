<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

require_role('pembeli');
$user_id = get_current_user_id();

// Ambil data user lengkap
$stmt_u = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt_u->execute([$user_id]);
$current_user = $stmt_u->fetch();

// Ambil statistik pembeli
$target_buyer_id = $user_id;
if (($current_user['role'] ?? '') === 'admin') {
    $sample_buyer_id = (int)$pdo->query("SELECT id FROM users WHERE role = 'pembeli' LIMIT 1")->fetchColumn();
    if ($sample_buyer_id) $target_buyer_id = $sample_buyer_id;
}

$total_lelang_aktif = (int)$pdo->query("SELECT COUNT(*) FROM auctions WHERE status = 'active' AND tanggal_selesai > NOW()")->fetchColumn();
$total_my_bids = (int)$pdo->query("SELECT COUNT(DISTINCT auction_id) FROM bids WHERE buyer_id = $target_buyer_id")->fetchColumn();
$total_won = (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE buyer_id = $target_buyer_id")->fetchColumn();
$total_shipping = (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE buyer_id = $target_buyer_id AND status IN ('confirmed', 'processing', 'shipped')")->fetchColumn();

// Ambil sesi penawaran lelang yang sedang berjalan untuk pembeli
$stmt_active_bids = $pdo->prepare("SELECT b.auction_id, MAX(b.harga_penawaran) as my_bid,
                                          a.status as auction_status, a.harga_tertinggi, a.tanggal_selesai, a.harga_awal,
                                          p.nama_produk, p.foto, p.jumlah, p.satuan, p.lokasi,
                                          u.nama_lengkap as nama_petani
                                   FROM bids b 
                                   JOIN auctions a ON b.auction_id = a.id 
                                   JOIN products p ON a.product_id = p.id 
                                   JOIN users u ON a.seller_id = u.id
                                   WHERE b.buyer_id = ? AND a.status = 'active' AND a.tanggal_selesai > NOW()
                                   GROUP BY b.auction_id, a.status, a.harga_tertinggi, a.tanggal_selesai, a.harga_awal, p.nama_produk, p.foto, p.jumlah, p.satuan, p.lokasi, u.nama_lengkap
                                   ORDER BY a.tanggal_selesai ASC LIMIT 6");
$stmt_active_bids->execute([$target_buyer_id]);
$my_active_bids = $stmt_active_bids->fetchAll();

// Ambil rekomendasi komoditas berdasarkan minat
$stmt_recom = $pdo->query("SELECT a.id as auction_id, p.nama_produk, p.foto, p.harga_awal, p.jumlah, p.satuan, u.nama_lengkap as nama_petani, a.harga_tertinggi
                           FROM auctions a
                           JOIN products p ON a.product_id = p.id
                           JOIN users u ON a.seller_id = u.id
                           WHERE a.status = 'active' AND a.tanggal_selesai > NOW()
                           ORDER BY a.created_at DESC LIMIT 4");
$recommended_crops = $stmt_recom->fetchAll();

$active_menu = 'dashboard';
$page_title = "Dashboard Pembeli - Buyer Portal";
require_once '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar Modern Pembeli -->
        <?php require_once '../includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="col-lg-10 col-12 px-3 px-md-4 py-4 min-vh-100" style="background-color: var(--bg-body);">
            
            <!-- Topbar Reusable Sesuai Figma -->
            <?php require_once '../includes/topbar.php'; ?>

            <!-- Header -->
            <div class="mb-4">
                <h1 class="h2 fw-bold text-dark mb-1">Dashboard</h1>
                <p class="text-muted small mb-0">Ringkasan aktivitas lelang dan pesanan Anda.</p>
            </div>

            <?php display_flash_message(); ?>

            <!-- ================= 4 KARTU METRIK UTAMA (FIGMA STYLE) ================= -->
            <div class="row g-3 mb-4">
                
                <!-- 1. Lelang Aktif -->
                <div class="col-6 col-md-3">
                    <div class="card-figma h-100">
                        <div class="metric-header">
                            <span class="metric-title">Lelang Aktif</span>
                            <div class="metric-icon-circle">
                                <i class="fas fa-gavel"></i>
                            </div>
                        </div>
                        <div class="metric-value-huge">
                            <?= $total_lelang_aktif ?>
                        </div>
                        <p class="metric-trend-sub">
                            <i class="fas fa-arrow-up me-1"></i> +2 dari minggu lalu
                        </p>
                    </div>
                </div>

                <!-- 2. Total Bid -->
                <div class="col-6 col-md-3">
                    <div class="card-figma h-100">
                        <div class="metric-header">
                            <span class="metric-title">Total Bid</span>
                            <div class="metric-icon-circle metric-icon-circle-amber">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>
                        </div>
                        <div class="metric-value-huge">
                            <?= $total_my_bids ?>
                        </div>
                        <p class="text-muted small fw-semibold mb-0">Menunggu hasil</p>
                    </div>
                </div>

                <!-- 3. Dimenangkan -->
                <div class="col-6 col-md-3">
                    <div class="card-figma h-100">
                        <div class="metric-header">
                            <span class="metric-title">Dimenangkan</span>
                            <div class="metric-icon-circle metric-icon-circle-emerald">
                                <i class="fas fa-trophy"></i>
                            </div>
                        </div>
                        <div class="metric-value-huge">
                            <?= $total_won ?>
                        </div>
                        <p class="text-muted small fw-semibold mb-0">Bulan ini</p>
                    </div>
                </div>

                <!-- 4. Pesanan Baru -->
                <div class="col-6 col-md-3">
                    <div class="card-figma h-100">
                        <div class="metric-header">
                            <span class="metric-title">Pesanan Baru</span>
                            <div class="metric-icon-circle">
                                <i class="fas fa-truck"></i>
                            </div>
                        </div>
                        <div class="metric-value-huge">
                            <?= $total_shipping ?>
                        </div>
                        <p class="text-muted small fw-semibold mb-0">Dalam pengiriman</p>
                    </div>
                </div>

            </div>

            <!-- ================= DUA KOLOM UTAMA (FIGMA STYLE) ================= -->
            <div class="row g-4 mb-4">
                
                <!-- Kolom Kiri: Lelang Anda (Berjalan) -->
                <div class="col-lg-8" id="myBidsSection">
                    <div class="card-figma h-100">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3 class="h6 fw-bold text-dark m-0">Lelang Anda (Berjalan)</h3>
                            <a href="/jodohtani/auctions/index.php" class="text-muted small fw-bold text-decoration-none">
                                Lihat Semua <i class="fas fa-arrow-right ms-1"></i>
                            </a>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-figma align-middle">
                                <thead>
                                    <tr>
                                        <th>Komoditas</th>
                                        <th>Bid Tertinggi</th>
                                        <th>Status Anda</th>
                                        <th class="text-end">Sisa Waktu</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($my_active_bids)): ?>
                                        <tr>
                                            <td colspan="4" class="text-center py-4 text-muted small">
                                                <i class="fas fa-gavel fs-3 text-muted opacity-50 mb-2 d-block"></i>
                                                Anda belum memasang penawaran pada lelang yang sedang berjalan.
                                                <div class="mt-2">
                                                    <a href="/jodohtani/auctions/index.php" class="btn btn-sm btn-forest rounded-pill px-3">
                                                        Jelajah Lelang
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($my_active_bids as $b): 
                                            $is_leading = ($b['my_bid'] >= $b['harga_tertinggi']);
                                            $prod_img = get_product_image_url($b['foto'] ?? '', $b['nama_produk'] ?? '');
                                        ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2.5">
                                                        <img src="<?= $prod_img ?>" class="rounded-3 shadow-xs" style="width: 44px; height: 44px; object-fit: cover;" alt="<?= htmlspecialchars($b['nama_produk']) ?>" loading="lazy" decoding="async">
                                                        <div>
                                                            <a href="/jodohtani/auctions/detail.php?id=<?= $b['auction_id'] ?>" class="text-dark fw-bold small text-decoration-none d-block">
                                                                <?= htmlspecialchars($b['nama_produk']) ?>
                                                            </a>
                                                            <small class="text-muted" style="font-size: 0.75rem;">Petani: <?= htmlspecialchars($b['nama_petani']) ?></small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="fw-bold text-dark">
                                                    Rp <?= number_format(((float)$b['harga_tertinggi'] > 0) ? (float)$b['harga_tertinggi'] : (float)$b['harga_awal'], 0, ',', '.') ?>
                                                </td>
                                                <td>
                                                    <?php if ($is_leading): ?>
                                                        <span class="badge-lead-memimpin">MEMIMPIN</span>
                                                    <?php else: ?>
                                                        <span class="badge-outbid-terkalahkan">TERKALAHKAN</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end">
                                                    <span class="text-danger fw-bold font-monospace" style="font-size: 0.85rem;">
                                                        <span class="auction-countdown countdown-short" data-end="<?= strtotime($b['tanggal_selesai']) ?>">Menghitung...</span>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Kolom Kanan: Rekomendasi Komoditas (Figma Style) -->
                <div class="col-lg-4">
                    <div class="card-figma h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="mb-3">
                                <h3 class="h6 fw-bold text-dark mb-0">Rekomendasi Komoditas</h3>
                                <small class="text-muted" style="font-size: 0.78rem;">Berdasarkan minat Anda</small>
                            </div>

                            <div class="d-flex flex-column gap-3 mb-3">
                                <?php if (empty($recommended_crops)): ?>
                                    <div class="text-center py-4 text-muted small">
                                        Tidak ada rekomendasi saat ini.
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($recommended_crops as $rc): 
                                        $rc_img = get_product_image_url($rc['foto'] ?? '', $rc['nama_produk'] ?? '');
                                    ?>
                                        <a href="/jodohtani/auctions/detail.php?id=<?= $rc['auction_id'] ?>" class="d-flex align-items-center justify-content-between p-2 rounded-3 border bg-light text-decoration-none text-dark transition-all">
                                            <div class="d-flex align-items-center gap-2.5">
                                                <img src="<?= $rc_img ?>" class="rounded-2" style="width: 48px; height: 48px; object-fit: cover;" alt="<?= htmlspecialchars($rc['nama_produk']) ?>" loading="lazy" decoding="async">
                                                <div>
                                                    <strong class="small d-block text-dark"><?= htmlspecialchars(strlen($rc['nama_produk']) > 18 ? substr($rc['nama_produk'], 0, 18).'...' : $rc['nama_produk']) ?></strong>
                                                    <small class="text-muted d-block" style="font-size: 0.72rem;">Petani: <?= htmlspecialchars($rc['nama_petani']) ?></small>
                                                    <small class="text-success fw-bold" style="font-size: 0.75rem;">Mulai Rp <?= number_format($rc['harga_awal'] ?: 15000, 0, ',', '.') ?>/kg</small>
                                                </div>
                                            </div>
                                            <i class="fas fa-chevron-right text-muted small me-1"></i>
                                        </a>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <a href="/jodohtani/matching/recommendation.php" class="btn btn-outline-forest w-100 py-2">
                            Lihat Lebih Banyak
                        </a>
                    </div>
                </div>

            </div>

        </main>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
