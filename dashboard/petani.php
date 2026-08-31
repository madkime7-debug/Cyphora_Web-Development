<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

require_role('petani');
$user_id = get_current_user_id();

// Ambil data user lengkap
$stmt_u = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt_u->execute([$user_id]);
$current_user = $stmt_u->fetch();

// Target farmer ID (jika admin sedang melihat, gunakan data sample petani aktif)
$target_farmer_id = $user_id;
if (($current_user['role'] ?? '') === 'admin') {
    $sample_fid = (int)$pdo->query("SELECT id FROM users WHERE role = 'petani' LIMIT 1")->fetchColumn();
    if ($sample_fid) $target_farmer_id = $sample_fid;
}

// Ambil statistik petani
$stats = [
    'total_produk' => $pdo->query("SELECT COUNT(*) FROM products WHERE seller_id = $target_farmer_id")->fetchColumn(),
    'lelang_aktif' => $pdo->query("SELECT COUNT(*) FROM auctions WHERE seller_id = $target_farmer_id AND status = 'active' AND tanggal_selesai > NOW()")->fetchColumn(),
    'lahan_count' => $pdo->query("SELECT COUNT(*) FROM farmlands WHERE user_id = $target_farmer_id")->fetchColumn(),
    'transaksi_selesai' => $pdo->query("SELECT COUNT(*) FROM transactions WHERE seller_id = $target_farmer_id AND status = 'completed'")->fetchColumn(),
    'perlu_kirim' => $pdo->query("SELECT COUNT(*) FROM transactions WHERE seller_id = $target_farmer_id AND status = 'confirmed'")->fetchColumn(),
    'pendapatan' => $pdo->query("SELECT COALESCE(SUM(total_harga), 0) FROM transactions WHERE seller_id = $target_farmer_id AND status = 'completed'")->fetchColumn(),
    'saldo_wallet' => $current_user['saldo_wallet'] ?? 0
];

// Ambil 3 lelang aktif untuk widget Waktu Lelang
$stmt_waktu = $pdo->prepare("SELECT a.*, p.nama_produk, p.foto 
                             FROM auctions a 
                             JOIN products p ON a.product_id = p.id 
                             WHERE a.seller_id = ? AND a.status = 'active' AND a.tanggal_selesai > NOW()
                             ORDER BY a.tanggal_selesai ASC LIMIT 3");
$stmt_waktu->execute([$target_farmer_id]);
$active_countdown_auctions = $stmt_waktu->fetchAll();

// Ambil komoditas untuk widget Statistik Komoditas
$stmt_prod_stats = $pdo->prepare("SELECT * FROM products WHERE seller_id = ? ORDER BY id DESC LIMIT 4");
$stmt_prod_stats->execute([$target_farmer_id]);
$farmer_products = $stmt_prod_stats->fetchAll();

// Ambil 5 pesanan terbaru
$stmt_orders = $pdo->prepare("SELECT t.*, p.nama_produk, u.nama_lengkap as nama_pembeli 
                              FROM transactions t 
                              JOIN auctions a ON t.auction_id = a.id 
                              JOIN products p ON a.product_id = p.id 
                              JOIN users u ON t.buyer_id = u.id 
                              WHERE t.seller_id = ? 
                              ORDER BY t.created_at DESC LIMIT 5");
$stmt_orders->execute([$target_farmer_id]);
$recent_orders = $stmt_orders->fetchAll();

$active_menu = 'dashboard';
$page_title = "Dashboard Petani - Agro-Management";
require_once '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar Modern Petani -->
        <?php require_once '../includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="col-lg-10 col-12 px-3 px-md-4 py-4 min-vh-100" style="background-color: var(--bg-body);">
            
            <!-- Topbar Reusable Sesuai Figma -->
            <?php require_once '../includes/topbar.php'; ?>

            <!-- Page Title Header -->
            <div class="mb-4">
                <h1 class="h2 fw-bold text-dark mb-1">Ringkasan Hari Ini</h1>
                <p class="text-muted small mb-0">Pantau performa penjualan dan lelang aktif Anda.</p>
            </div>

            <?php display_flash_message(); ?>

            <!-- ================= 3 KARTU METRIK UTAMA (FIGMA STYLE) ================= -->
            <div class="row g-3 mb-4">
                
                <!-- 1. Saldo Wallet -->
                <div class="col-md-4">
                    <div class="card-figma h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="metric-header">
                                <span class="metric-title">Saldo Wallet</span>
                                <div class="metric-icon-circle metric-icon-circle-emerald">
                                    <i class="fas fa-wallet"></i>
                                </div>
                            </div>
                            <div class="metric-value-huge">
                                Rp <?= number_format($stats['saldo_wallet'], 0, ',', '.') ?>
                            </div>
                            <p class="metric-trend-sub mb-3">
                                <i class="fas fa-arrow-up me-1"></i> +15% dari bulan lalu
                            </p>
                        </div>
                        <a href="/jodohtani/profile/index.php#walletSection" class="btn btn-forest w-100 py-2">
                            <i class="fas fa-money-bill-wave me-1"></i> Tarik Dana
                        </a>
                    </div>
                </div>

                <!-- 2. Total Pendapatan -->
                <div class="col-md-4">
                    <div class="card-figma h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="metric-header">
                                <span class="metric-title">Total Pendapatan</span>
                                <div class="metric-icon-circle">
                                    <i class="fas fa-chart-line"></i>
                                </div>
                            </div>
                            <div class="metric-value-huge">
                                Rp <?= number_format($stats['pendapatan'], 0, ',', '.') ?>
                            </div>
                            <p class="text-muted small fw-semibold mb-2">Tahun ini</p>
                        </div>
                        <!-- Mini Bar Visual -->
                        <div class="d-flex align-items-end gap-1.5 pt-2" style="height: 38px;">
                            <div class="flex-fill bg-success bg-opacity-25 rounded-top" style="height: 40%;"></div>
                            <div class="flex-fill bg-success bg-opacity-25 rounded-top" style="height: 65%;"></div>
                            <div class="flex-fill bg-success bg-opacity-25 rounded-top" style="height: 35%;"></div>
                            <div class="flex-fill bg-success bg-opacity-25 rounded-top" style="height: 85%;"></div>
                            <div class="flex-fill bg-success bg-opacity-25 rounded-top" style="height: 55%;"></div>
                            <div class="flex-fill bg-success rounded-top" style="height: 100%;"></div>
                        </div>
                    </div>
                </div>

                <!-- 3. Lelang Aktif (Dark Forest Green Card) -->
                <div class="col-md-4">
                    <div class="card-figma-forest h-100 d-flex flex-column justify-content-between text-center p-4">
                        <div class="d-flex justify-content-between align-items-center w-100">
                            <span class="text-white text-opacity-80 fw-bold small">Lelang Aktif</span>
                            <i class="fas fa-gavel text-white text-opacity-75 fs-5"></i>
                        </div>
                        <div class="my-auto py-2">
                            <div class="display-4 fw-bold text-white mb-1">
                                <?= $stats['lelang_aktif'] ?>
                            </div>
                            <small class="text-white text-opacity-75">Komoditas sedang dilelang</small>
                        </div>
                        <a href="/jodohtani/auctions/index.php" class="btn btn-light text-success fw-bold w-100 py-2 rounded-3 shadow-sm">
                            <i class="far fa-eye me-1"></i> Lihat Lelang
                        </a>
                    </div>
                </div>

            </div>

            <!-- ================= DUA WIDGET TENGAH (FIGMA STYLE) ================= -->
            <div class="row g-3 mb-4">
                
                <!-- Widget Kiri: Statistik Komoditas -->
                <div class="col-lg-7">
                    <div class="card-figma h-100">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3 class="h6 fw-bold text-dark m-0">Statistik Komoditas</h3>
                            <a href="/jodohtani/products/index.php" class="text-muted small fw-bold text-decoration-none">
                                Lihat Semua <i class="fas fa-arrow-right ms-1"></i>
                            </a>
                        </div>

                        <?php if (empty($farmer_products)): ?>
                            <div class="text-center py-4 text-muted small">
                                <i class="fas fa-seedling fs-2 mb-2 text-success opacity-50 d-block"></i>
                                Belum ada komoditas terdaftar.
                                <div class="mt-2">
                                    <a href="/jodohtani/products/create.php" class="btn btn-sm btn-forest rounded-pill px-3">
                                        + Tambah Komoditas
                                    </a>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-3">
                                <?php 
                                $sample_percentages = [85, 45, 60, 20];
                                foreach ($farmer_products as $idx => $prod): 
                                    $pct = $sample_percentages[$idx % count($sample_percentages)];
                                ?>
                                    <div>
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="small fw-bold text-dark"><?= htmlspecialchars($prod['nama_produk']) ?> (Stok: <?= number_format($prod['jumlah'], 0, ',', '.') ?> <?= htmlspecialchars($prod['satuan']) ?>)</span>
                                            <span class="small fw-bold text-muted"><?= $pct ?>%</span>
                                        </div>
                                        <div class="progress" style="height: 7px; background-color: var(--bg-subtle);">
                                            <div class="progress-bar" role="progressbar" style="width: <?= $pct ?>%; background-color: <?= ($pct > 70) ? 'var(--forest-main)' : (($pct > 40) ? 'var(--primary)' : 'var(--amber-main)') ?>;"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Widget Kanan: Waktu Lelang -->
                <div class="col-lg-5">
                    <div class="card-figma h-100">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3 class="h6 fw-bold text-dark m-0">Waktu Lelang</h3>
                            <span class="badge bg-light text-muted border"><?= count($active_countdown_auctions) ?> Berjalan</span>
                        </div>

                        <?php if (empty($active_countdown_auctions)): ?>
                            <div class="text-center py-4 text-muted small">
                                <i class="fas fa-hourglass-half fs-2 mb-2 text-warning opacity-50 d-block"></i>
                                Tidak ada lelang aktif saat ini.
                                <div class="mt-2">
                                    <a href="/jodohtani/auctions/create.php" class="btn btn-sm btn-forest rounded-pill px-3">
                                        + Buka Sesi Lelang
                                    </a>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-2.5">
                                <?php foreach ($active_countdown_auctions as $aca): ?>
                                    <div class="d-flex align-items-center justify-content-between p-2.5 rounded-3 bg-light border">
                                        <div class="d-flex align-items-center gap-2.5">
                                            <div class="p-2 rounded-2 bg-white border text-success">
                                                <i class="fas fa-leaf"></i>
                                            </div>
                                            <div>
                                                <a href="/jodohtani/auctions/detail.php?id=<?= $aca['id'] ?>" class="text-dark fw-bold small text-decoration-none d-block">
                                                    <?= htmlspecialchars(strlen($aca['nama_produk']) > 20 ? substr($aca['nama_produk'], 0, 20).'...' : $aca['nama_produk']) ?>
                                                </a>
                                                <small class="text-danger fw-bold" style="font-size: 0.75rem;">
                                                    <i class="far fa-clock me-1"></i> <span class="auction-countdown countdown-short" data-end="<?= strtotime($aca['tanggal_selesai']) ?>">Menghitung...</span>
                                                </small>
                                            </div>
                                        </div>
                                        <a href="/jodohtani/auctions/detail.php?id=<?= $aca['id'] ?>" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-1" style="font-size: 0.75rem;">
                                            Detail
                                        </a>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

            <!-- ================= TABEL PESANAN TERBARU (FIGMA STYLE) ================= -->
            <div class="card-figma">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h3 class="h6 fw-bold text-dark m-0">Pesanan Terbaru</h3>
                    <a href="/jodohtani/transactions/index.php" class="text-muted small fw-bold text-decoration-none">
                        Kelola Semua <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>

                <div class="table-responsive">
                    <table class="table table-figma align-middle">
                        <thead>
                            <tr>
                                <th>ID Pesanan</th>
                                <th>Komoditas</th>
                                <th>Pembeli</th>
                                <th>Tanggal</th>
                                <th>Status</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recent_orders)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4 text-muted small">Belum ada pesanan masuk.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($recent_orders as $ord): ?>
                                    <tr>
                                        <td class="fw-bold text-dark font-monospace">#ORD-<?= str_pad($ord['id'], 4, '0', STR_PAD_LEFT) ?></td>
                                        <td><?= htmlspecialchars($ord['nama_produk']) ?></td>
                                        <td><?= htmlspecialchars($ord['nama_pembeli']) ?></td>
                                        <td class="text-muted small"><?= date('d M Y', strtotime($ord['created_at'])) ?></td>
                                        <td>
                                            <?php if ($ord['status'] == 'completed'): ?>
                                                <span class="badge bg-success bg-opacity-15 text-success rounded-pill px-2.5 py-1">Selesai</span>
                                            <?php elseif ($ord['status'] == 'shipped' || $ord['status'] == 'confirmed'): ?>
                                                <span class="badge bg-warning bg-opacity-25 text-warning-emphasis rounded-pill px-2.5 py-1">Dikirim</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary bg-opacity-15 text-secondary rounded-pill px-2.5 py-1">Menunggu</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end fw-bold text-dark">Rp <?= number_format($ord['total_harga'], 0, ',', '.') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </main>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
