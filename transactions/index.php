<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

require_login();
$user_id = get_current_user_id();
$user_role = get_current_user_role();

// Ambil info user
$stmt_u = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt_u->execute([$user_id]);
$current_user = $stmt_u->fetch();

$status_filter = sanitize($_GET['status'] ?? 'all');

// Query disesuaikan dengan role & filter status
$sql = "SELECT t.*, p.nama_produk, p.foto, p.jumlah, p.satuan, a.tanggal_selesai, 
               u1.nama_lengkap as pembeli, u2.nama_lengkap as penjual,
               (SELECT COUNT(*) FROM transaction_reports WHERE transaction_id = t.id) as dispute_count
        FROM transactions t 
        JOIN auctions a ON t.auction_id = a.id 
        JOIN products p ON a.product_id = p.id 
        JOIN users u1 ON t.buyer_id = u1.id 
        JOIN users u2 ON t.seller_id = u2.id ";

$where = [];
$params = [];

if ($user_role == 'petani') {
    $where[] = "t.seller_id = ?";
    $params[] = $user_id;
} elseif ($user_role == 'pembeli') {
    $where[] = "t.buyer_id = ?";
    $params[] = $user_id;
}

if ($status_filter != 'all') {
    if ($status_filter == 'disputed') {
        $where[] = "(t.status = 'disputed' OR (SELECT COUNT(*) FROM transaction_reports WHERE transaction_id = t.id) > 0)";
    } else {
        $where[] = "t.status = ?";
        $params[] = $status_filter;
    }
}

if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY t.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

$active_menu = 'transactions';
require_once '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar Modern -->
        <?php require_once '../includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="col-lg-10 col-12 px-3 px-md-4 py-4 min-vh-100" style="background-color: var(--bg-body);">
            
            <!-- Topbar Reusable Sesuai Figma -->
            <?php require_once '../includes/topbar.php'; ?>

            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center mb-4">
                <div>
                    <h1 class="h2 fw-bold text-dark mb-1">
                        Daftar Pesanan & Transaksi
                    </h1>
                    <p class="text-muted small mb-0">Pantau status pembayaran, tracking kurir armada, serta penyelesaian lelang.</p>
                </div>
                <a href="<?= $user_role == 'petani' ? '/jodohtani/products/create.php' : '/jodohtani/auctions/index.php' ?>" class="btn btn-forest">
                    <i class="fas <?= $user_role == 'petani' ? 'fa-plus' : 'fa-gavel' ?> me-1"></i> <?= $user_role == 'petani' ? 'Tambah Komoditas' : 'Jelajah Lelang' ?>
                </a>
            </div>

            <?php display_flash_message(); ?>

            <!-- Status Filter Pills -->
            <div class="d-flex flex-wrap gap-2 mb-4">
                <a href="?status=all" class="btn btn-sm rounded-pill px-3 <?= $status_filter == 'all' ? 'btn-dark fw-bold' : 'btn-light border' ?>">
                    Semua
                </a>
                <a href="?status=pending" class="btn btn-sm rounded-pill px-3 <?= $status_filter == 'pending' ? 'btn-warning text-dark fw-bold' : 'btn-light border' ?>">
                    Menunggu Pembayaran
                </a>
                <a href="?status=waiting_verification" class="btn btn-sm rounded-pill px-3 <?= $status_filter == 'waiting_verification' ? 'btn-info text-white fw-bold' : 'btn-light border' ?>">
                    Verifikasi Dana
                </a>
                <a href="?status=confirmed" class="btn btn-sm rounded-pill px-3 <?= $status_filter == 'confirmed' ? 'btn-primary text-white fw-bold' : 'btn-light border' ?>">
                    Disiapkan
                </a>
                <a href="?status=processing" class="btn btn-sm rounded-pill px-3 <?= $status_filter == 'processing' ? 'btn-success text-white fw-bold' : 'btn-light border' ?>">
                    Pengiriman
                </a>
                <a href="?status=completed" class="btn btn-sm rounded-pill px-3 <?= $status_filter == 'completed' ? 'btn-forest text-white fw-bold' : 'btn-light border' ?>">
                    Selesai
                </a>
                <a href="?status=disputed" class="btn btn-sm rounded-pill px-3 <?= $status_filter == 'disputed' ? 'btn-danger text-white fw-bold' : 'btn-light border text-danger' ?>">
                    <i class="fas fa-exclamation-triangle me-1"></i> Ada Kendala
                </a>
            </div>

            <!-- Tabel Transaksi -->
            <div class="card-figma p-0 overflow-hidden mb-4">
                <div class="table-responsive">
                    <table class="table table-figma align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>ID Trx & Waktu</th>
                                    <th>Komoditas Panen</th>
                                    <th><?= $user_role == 'petani' ? 'Pembeli' : 'Penjual (Petani)' ?></th>
                                    <th>Total Nilai</th>
                                    <th>Status Pesanan</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($transactions)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-5 text-muted">
                                            <i class="fas fa-receipt fa-3x mb-2 opacity-50 d-block"></i>
                                            Tidak ada transaksi yang ditemukan untuk filter ini.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($transactions as $t): ?>
                                    <tr>
                                        <td>
                                            <strong class="text-primary font-monospace d-block">#TRX-<?= str_pad($t['id'], 5, '0', STR_PAD_LEFT) ?></strong>
                                            <small class="text-muted"><?= date('d M Y, H:i', strtotime($t['created_at'])) ?> WIB</small>
                                            <?php if ($t['dispute_count'] > 0): ?>
                                                <span class="badge bg-danger text-white d-block mt-1" style="font-size: 0.65rem; width: fit-content;">
                                                    <i class="fas fa-shield-alt me-1"></i> Ada Komplain
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <img src="<?= $t['foto'] ? '/jodohtani/uploads/products/'.$t['foto'] : 'https://images.unsplash.com/photo-1542838132-92c53300491e?auto=format&fit=crop&w=100&q=80' ?>" 
                                                     class="rounded-3 me-3 border" style="width:48px;height:48px;object-fit:cover;">
                                                <div>
                                                    <strong class="text-dark d-block"><?= htmlspecialchars($t['nama_produk']) ?></strong>
                                                    <small class="text-muted"><?= number_format($t['jumlah'], 0, ',', '.') ?> <?= htmlspecialchars($t['satuan']) ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <strong class="text-dark d-block"><?= htmlspecialchars($user_role == 'petani' ? $t['pembeli'] : $t['penjual']) ?></strong>
                                            <span class="badge bg-light text-muted border small"><?= $user_role == 'petani' ? 'Pembeli' : 'Petani Penjual' ?></span>
                                        </td>
                                        <td>
                                            <strong class="text-success fs-6"><?= format_rupiah($t['total_harga']) ?></strong>
                                            <?php if (!empty($t['ongkos_kirim']) && $t['ongkos_kirim'] > 0): ?>
                                                <small class="text-muted d-block" style="font-size: 0.72rem;">(Termasuk Ongkir <?= format_rupiah($t['ongkos_kirim']) ?>)</small>
                                            <?php endif; ?>
                                            <span class="badge bg-light text-success border small mt-1" style="font-size: 0.65rem;">
                                                <i class="fas fa-shield-alt me-1"></i> Rekber Escrow
                                            </span>
                                        </td>
                                        <td>
                                            <?php
                                            $badge_class = 'badge-status-waiting';
                                            $label = 'Menunggu Pembayaran';
                                            if ($t['status'] == 'waiting_verification') {
                                                $badge_class = 'badge-status-pending';
                                                $label = 'Verifikasi Pembayaran';
                                            } elseif ($t['status'] == 'confirmed') {
                                                $badge_class = 'badge-status-verified';
                                                $label = 'Pembayaran Diterima';
                                            } elseif ($t['status'] == 'processing') {
                                                $badge_class = 'badge-status-waiting';
                                                $label = 'Sedang Dikirim';
                                            } elseif ($t['status'] == 'completed') {
                                                $badge_class = 'badge-status-completed';
                                                $label = 'Selesai';
                                            } elseif ($t['status'] == 'disputed') {
                                                $badge_class = 'badge-status-rejected';
                                                $label = 'Dalam Mediasi';
                                            }
                                            ?>
                                            <span class="badge-status <?= $badge_class ?>"><?= $label ?></span>
                                            
                                            <?php if (!empty($t['ekspedisi']) || !empty($t['no_resi'])): ?>
                                                <div class="mt-1">
                                                    <span class="badge bg-light text-dark border small" style="font-size: 0.68rem;">
                                                        <i class="fas fa-truck-fast text-success me-1"></i><?= htmlspecialchars($t['ekspedisi'] ?: 'Kurir') ?> <?= !empty($t['no_resi']) ? '('.htmlspecialchars($t['no_resi']).')' : '' ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <a href="/jodohtani/transactions/detail.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                                <i class="fas fa-eye me-1"></i> Rincian & Aksi
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </main>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
