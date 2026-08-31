<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

require_role('petani');
$user_id = get_current_user_id();
$user_role = get_current_user_role();

// Otomatisasi penyelesaian lelang kedaluwarsa & pembuatan transaksi
process_expired_auctions($pdo);

// Query Riwayat Lelang (Sudah Selesai atau Dibatalkan)
$sql = "SELECT a.*, p.nama_produk, p.foto, p.jumlah, p.satuan, 
               (SELECT COUNT(*) FROM bids WHERE auction_id = a.id) as total_bids,
               t.id as id_transaksi, t.total_harga, t.status as status_transaksi, 
               u.nama_lengkap as nama_pembeli, u.id as id_pembeli
        FROM auctions a 
        JOIN products p ON a.product_id = p.id 
        LEFT JOIN transactions t ON t.auction_id = a.id
        LEFT JOIN users u ON t.buyer_id = u.id
        WHERE a.seller_id = ? AND a.status IN ('ended', 'cancelled')
        ORDER BY a.tanggal_selesai DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute([$user_id]);
$histories = $stmt->fetchAll();

$active_menu = 'history_lelang';
$page_title = "Riwayat Lelang - JodohTani";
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

            <?php display_flash_message(); ?>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h1 class="h2 fw-bold text-dark mb-1">Riwayat Lelang</h1>
                    <p class="text-muted small mb-0">Daftar lelang yang telah selesai atau dibatalkan beserta informasi pemenangnya.</p>
                </div>
            </div>

            <!-- TABEL RIWAYAT LELANG (FIGMA STYLE) -->
            <div class="card-figma">
                <div class="table-responsive">
                    <table class="table table-figma align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Info Lelang</th>
                                <th>Komoditas</th>
                                <th>Pemenang (Pembeli)</th>
                                <th>Hasil Penjualan</th>
                                <th>Status Lelang</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($histories)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-5 text-muted">
                                        <i class="fas fa-history fa-3x mb-2 opacity-50 d-block"></i>
                                        Belum ada riwayat lelang yang selesai.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($histories as $h): ?>
                                <tr>
                                    <td>
                                        <strong class="text-primary font-monospace d-block">#LOT-<?= date('Y', strtotime($h['tanggal_mulai'])) ?>-<?= str_pad($h['id'], 4, '0', STR_PAD_LEFT) ?></strong>
                                        <small class="text-muted">Selesai: <?= date('d M Y, H:i', strtotime($h['tanggal_selesai'])) ?></small>
                                        <div class="text-muted small mt-1">
                                            <i class="fas fa-users me-1"></i> <?= $h['total_bids'] ?> Bids
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <img src="<?= $h['foto'] ? '/jodohtani/uploads/products/'.$h['foto'] : 'https://images.unsplash.com/photo-1542838132-92c53300491e?auto=format&fit=crop&w=100&q=80' ?>" 
                                                 class="rounded-3 me-3 border" style="width:48px;height:48px;object-fit:cover;">
                                            <div>
                                                <strong class="text-dark d-block"><?= htmlspecialchars($h['nama_produk']) ?></strong>
                                                <small class="text-muted"><?= number_format($h['jumlah'], 0, ',', '.') ?> <?= htmlspecialchars($h['satuan']) ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($h['status'] == 'ended' && $h['id_pembeli']): ?>
                                            <strong class="text-dark d-block"><?= htmlspecialchars($h['nama_pembeli']) ?></strong>
                                            <span class="font-monospace text-muted small">ID: BUY-***-<?= str_pad($h['id_pembeli'] * 17 % 1000, 3, '0', STR_PAD_LEFT) ?></span>
                                        <?php elseif ($h['status'] == 'ended' && $h['total_bids'] == 0): ?>
                                            <span class="text-muted fst-italic">Tidak ada pemenang (0 Bid)</span>
                                        <?php else: ?>
                                            <span class="text-muted fst-italic">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($h['status'] == 'ended' && $h['id_pembeli']): ?>
                                            <strong class="text-success fs-6"><?= format_rupiah($h['harga_tertinggi']) ?></strong>
                                            <?php if ($h['id_transaksi']): ?>
                                                <small class="text-muted d-block mt-1" style="font-size:0.75rem;">
                                                    <a href="/jodohtani/transactions/detail.php?id=<?= $h['id_transaksi'] ?>" class="text-decoration-none">
                                                        TRX-<?= str_pad($h['id_transaksi'], 5, '0', STR_PAD_LEFT) ?> <i class="fas fa-external-link-alt ms-1"></i>
                                                    </a>
                                                </small>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <strong class="text-muted">Rp 0</strong>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($h['status'] == 'ended'): ?>
                                            <span class="badge bg-success bg-opacity-10 text-success border border-success rounded-pill px-3 py-1">SELESAI</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary rounded-pill px-3 py-1">DIBATALKAN</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <a href="/jodohtani/auctions/detail.php?id=<?= $h['id'] ?>" class="btn btn-sm btn-outline-forest rounded-pill px-3">
                                            Detail Lelang
                                        </a>
                                    </td>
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
