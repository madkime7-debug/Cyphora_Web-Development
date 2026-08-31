<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

require_role('admin');

// Handle Aksi Admin: Verifikasi KTP, Blokir Akun, & Resolusi Kendala
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $act = $_POST['action'];

    // 1. Verifikasi KTP
    if ($act == 'verify_user') {
        $target_user_id = (int)$_POST['user_id'];
        $stmt_up = $pdo->prepare("UPDATE users SET status_verifikasi = 'verified', catatan_verifikasi = NULL WHERE id = ?");
        $stmt_up->execute([$target_user_id]);
        set_flash_message('success', 'Akun pengguna berhasil diverifikasi.');
    } elseif ($act == 'reject_user') {
        $target_user_id = (int)$_POST['user_id'];
        $alasan = sanitize($_POST['catatan_verifikasi'] ?? 'Foto KTP tidak jelas / NIK tidak cocok.');
        $stmt_up = $pdo->prepare("UPDATE users SET status_verifikasi = 'rejected', catatan_verifikasi = ? WHERE id = ?");
        $stmt_up->execute([$alasan, $target_user_id]);
        set_flash_message('warning', 'Verifikasi KTP pengguna ditolak dengan alasan: ' . htmlspecialchars($alasan));
    }

    // 2. Blokir & Buka Blokir Akun Pengguna
    elseif ($act == 'block_user') {
        $target_user_id = (int)$_POST['user_id'];
        $alasan = sanitize($_POST['catatan_blokir'] ?? 'Pelanggaran aturan platform.');
        $stmt_up = $pdo->prepare("UPDATE users SET is_blocked = 1, catatan_blokir = ? WHERE id = ?");
        $stmt_up->execute([$alasan, $target_user_id]);
        set_flash_message('warning', 'Akun pengguna berhasil diblokir.');
    } elseif ($act == 'unblock_user') {
        $target_user_id = (int)$_POST['user_id'];
        $stmt_up = $pdo->prepare("UPDATE users SET is_blocked = 0, catatan_blokir = NULL WHERE id = ?");
        $stmt_up->execute([$target_user_id]);
        set_flash_message('success', 'Blokir akun pengguna telah dicabut. Pengguna kini dapat mengakses kembali platform.');
    }

    // 3. Tutup Akun Permanen (Hapus Seluruh Data Terkait dari Database & Storage)
    elseif ($act == 'close_user') {
        $target_user_id = (int)$_POST['user_id'];
        
        if ($target_user_id == 1 || $target_user_id == get_current_user_id()) {
            set_flash_message('danger', 'Akun Administrator Utama tidak dapat ditutup/dihapus.');
        } else {
            try {
                // 1. Kumpulkan daftar file fisik yang harus dibersihkan dari penyimpanan
                $files_to_delete = [];

                // Foto Profil, KTP, QRIS
                $stmt_u_files = $pdo->prepare("SELECT foto_profil, foto_ktp, qris_image FROM users WHERE id = ?");
                $stmt_u_files->execute([$target_user_id]);
                $u_files = $stmt_u_files->fetch();
                if ($u_files) {
                    if (!empty($u_files['foto_profil'])) $files_to_delete[] = __DIR__ . '/../uploads/avatars/' . $u_files['foto_profil'];
                    if (!empty($u_files['foto_ktp'])) $files_to_delete[] = __DIR__ . '/../uploads/ktp/' . $u_files['foto_ktp'];
                    if (!empty($u_files['qris_image'])) $files_to_delete[] = __DIR__ . '/../uploads/qris/' . $u_files['qris_image'];
                }

                // Foto Lahan
                $stmt_fl_files = $pdo->prepare("SELECT foto_lahan FROM farmlands WHERE user_id = ?");
                $stmt_fl_files->execute([$target_user_id]);
                foreach ($stmt_fl_files->fetchAll() as $fl) {
                    if (!empty($fl['foto_lahan'])) $files_to_delete[] = __DIR__ . '/../uploads/farmlands/' . $fl['foto_lahan'];
                }

                // Foto Produk
                $stmt_pr_files = $pdo->prepare("SELECT foto FROM products WHERE seller_id = ?");
                $stmt_pr_files->execute([$target_user_id]);
                foreach ($stmt_pr_files->fetchAll() as $pr) {
                    if (!empty($pr['foto'])) $files_to_delete[] = __DIR__ . '/../uploads/products/' . $pr['foto'];
                }

                // Bukti Transfer Pembayaran
                $stmt_tx_files = $pdo->prepare("SELECT bukti_transfer FROM transactions WHERE buyer_id = ? OR seller_id = ?");
                $stmt_tx_files->execute([$target_user_id, $target_user_id]);
                foreach ($stmt_tx_files->fetchAll() as $tx) {
                    if (!empty($tx['bukti_transfer'])) $files_to_delete[] = __DIR__ . '/../uploads/payments/' . $tx['bukti_transfer'];
                }

                // Bukti Sengketa
                $stmt_rep_files = $pdo->prepare("SELECT bukti_foto, bukti_terlapor FROM transaction_reports WHERE reporter_id = ? OR transaction_id IN (SELECT id FROM transactions WHERE buyer_id = ? OR seller_id = ?)");
                $stmt_rep_files->execute([$target_user_id, $target_user_id, $target_user_id]);
                foreach ($stmt_rep_files->fetchAll() as $rep) {
                    if (!empty($rep['bukti_foto'])) $files_to_delete[] = __DIR__ . '/../uploads/disputes/' . $rep['bukti_foto'];
                    if (!empty($rep['bukti_terlapor'])) $files_to_delete[] = __DIR__ . '/../uploads/disputes/' . $rep['bukti_terlapor'];
                }

                // 2. Eksekusi Penghapusan Database Berjenjang (Transaction)
                $pdo->beginTransaction();

                // Hapus Pesan Diskusi Sengketa
                $pdo->prepare("DELETE FROM dispute_messages WHERE sender_id = ? OR report_id IN (SELECT id FROM transaction_reports WHERE reporter_id = ? OR transaction_id IN (SELECT id FROM transactions WHERE buyer_id = ? OR seller_id = ?))")
                    ->execute([$target_user_id, $target_user_id, $target_user_id, $target_user_id]);

                // Hapus Laporan Kendala Transaksi
                $pdo->prepare("DELETE FROM transaction_reports WHERE reporter_id = ? OR transaction_id IN (SELECT id FROM transactions WHERE buyer_id = ? OR seller_id = ?)")
                    ->execute([$target_user_id, $target_user_id, $target_user_id]);

                // Hapus Milestone Pengiriman
                $pdo->prepare("DELETE FROM shipment_milestones WHERE created_by = ? OR transaction_id IN (SELECT id FROM transactions WHERE buyer_id = ? OR seller_id = ?)")
                    ->execute([$target_user_id, $target_user_id, $target_user_id]);

                // Hapus Transaksi Terkait
                $pdo->prepare("DELETE FROM transactions WHERE buyer_id = ? OR seller_id = ? OR auction_id IN (SELECT id FROM auctions WHERE seller_id = ?)")
                    ->execute([$target_user_id, $target_user_id, $target_user_id]);

                // Hapus Penawaran Lelang (Bids)
                $pdo->prepare("DELETE FROM bids WHERE buyer_id = ? OR auction_id IN (SELECT id FROM auctions WHERE seller_id = ?)")
                    ->execute([$target_user_id, $target_user_id]);

                // Hapus Sesi Lelang
                $pdo->prepare("DELETE FROM auctions WHERE seller_id = ? OR product_id IN (SELECT id FROM products WHERE seller_id = ?)")
                    ->execute([$target_user_id, $target_user_id]);

                // Hapus Produk Panen
                $pdo->prepare("DELETE FROM products WHERE seller_id = ?")
                    ->execute([$target_user_id]);

                // Hapus Lahan Kebun
                $pdo->prepare("DELETE FROM farmlands WHERE user_id = ?")
                    ->execute([$target_user_id]);

                // Hapus Notifikasi
                $pdo->prepare("DELETE FROM notifications WHERE user_id = ?")
                    ->execute([$target_user_id]);

                // Hapus Akun Pengguna Pokok
                $pdo->prepare("DELETE FROM users WHERE id = ?")
                    ->execute([$target_user_id]);

                $pdo->commit();

                // 3. Hapus Berkas Fisik dari Disk
                foreach ($files_to_delete as $filePath) {
                    if (file_exists($filePath) && is_file($filePath)) {
                        @unlink($filePath);
                    }
                }

                set_flash_message('danger', 'Akun dan SELURUH DATA terkait (Lahan, Produk, Lelang, Penawaran, Transaksi, dan Berkas) telah BERHASIL DIHAPUS BERSIH SECARA PERMANEN.');
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash_message('danger', 'Gagal menghapus data akun: ' . $e->getMessage());
            }
        }
        redirect('/jodohtani/admin/dashboard.php#userSection');
    }

    // 3. Resolusi Sengketa & Keputusan Mutlak Admin
    elseif ($act == 'resolve_dispute') {
        $report_id = (int)$_POST['report_id'];
        $keputusan_admin = sanitize($_POST['keputusan_admin']);
        $nominal_keputusan = !empty($_POST['nominal_keputusan']) ? (float)$_POST['nominal_keputusan'] : null;
        $catatan = sanitize($_POST['catatan_keputusan_admin'] ?? '');
        $status_rep = in_array($keputusan_admin, ['tolak_laporan']) ? 'rejected' : 'resolved';
        
        $admin_id = get_current_user_id();

        $stmt_up = $pdo->prepare("UPDATE transaction_reports SET status = ?, keputusan_admin = ?, nominal_keputusan = ?, catatan_keputusan_admin = ?, tgl_keputusan = NOW(), admin_id = ? WHERE id = ?");
        $stmt_up->execute([$status_rep, $keputusan_admin, $nominal_keputusan, $catatan, $admin_id, $report_id]);

        // Sesuaikan status transaksi pokok secara otomatis
        $rep_info = $pdo->query("SELECT transaction_id FROM transaction_reports WHERE id = $report_id")->fetch();
        if ($rep_info) {
            $trx_id_target = $rep_info['transaction_id'];
            if ($keputusan_admin == 'refund_pembeli') {
                $pdo->prepare("UPDATE transactions SET status = 'cancelled' WHERE id = ?")->execute([$trx_id_target]);
            } elseif ($keputusan_admin == 'lepas_ke_petani' || $keputusan_admin == 'damai_selesai' || $keputusan_admin == 'tolak_laporan') {
                $pdo->prepare("UPDATE transactions SET status = 'completed' WHERE id = ?")->execute([$trx_id_target]);
            } elseif ($keputusan_admin == 'ganti_barang') {
                $pdo->prepare("UPDATE transactions SET status = 'processing' WHERE id = ?")->execute([$trx_id_target]);
            }
        }

        // Simpan pesan putusan di ruang mediasi
        $pdo->prepare("INSERT INTO dispute_messages (report_id, sender_id, sender_role, pesan) VALUES (?, ?, 'admin', ?)")
            ->execute([$report_id, $admin_id, "PUTUSAN MUTLAK ADMINISTRATOR: " . strtoupper(str_replace('_', ' ', $keputusan_admin)) . "\n\n" . $catatan]);

        set_flash_message('success', 'Keputusan Mutlak Administrator berhasil diterbitkan dan berlaku mengikat secara otomatis.');
        redirect('/jodohtani/admin/dashboard.php#disputeSection');
    }
}

// Filter pengguna admin (Akun yang ditutup otomatis dihapus/disembunyikan dari halaman admin)
$user_filter = sanitize($_GET['user_filter'] ?? 'all');
$user_where = "u.role != 'admin' AND u.is_closed = 0";
if ($user_filter == 'pending') {
    $user_where .= " AND u.status_verifikasi = 'pending'";
} elseif ($user_filter == 'verified') {
    $user_where .= " AND u.status_verifikasi = 'verified'";
} elseif ($user_filter == 'rejected') {
    $user_where .= " AND u.status_verifikasi = 'rejected'";
} elseif ($user_filter == 'blocked') {
    $user_where .= " AND u.is_blocked = 1";
}

// Ambil statistik admin
$stats = [
    'users' => $pdo->query("SELECT COUNT(*) FROM users WHERE role != 'admin' AND is_closed = 0")->fetchColumn(),
    'pending_approval' => $pdo->query("SELECT COUNT(*) FROM users WHERE role != 'admin' AND status_verifikasi = 'pending' AND is_closed = 0")->fetchColumn(),
    'verified_users' => $pdo->query("SELECT COUNT(*) FROM users WHERE role != 'admin' AND status_verifikasi = 'verified' AND is_closed = 0")->fetchColumn(),
    'rejected_users' => $pdo->query("SELECT COUNT(*) FROM users WHERE role != 'admin' AND status_verifikasi = 'rejected' AND is_closed = 0")->fetchColumn(),
    'blocked_users' => $pdo->query("SELECT COUNT(*) FROM users WHERE is_blocked = 1 AND is_closed = 0")->fetchColumn(),
    'pending_ktp' => $pdo->query("SELECT COUNT(*) FROM users WHERE status_verifikasi = 'pending' AND foto_ktp IS NOT NULL AND is_closed = 0")->fetchColumn(),
    'products' => $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn(),
    'auctions' => $pdo->query("SELECT COUNT(*) FROM auctions")->fetchColumn(),
    'transactions' => $pdo->query("SELECT COUNT(*) FROM transactions")->fetchColumn(),
    'pending_disputes' => $pdo->query("SELECT COUNT(*) FROM transaction_reports WHERE status IN ('pending', 'in_review')")->fetchColumn(),
    'farmlands' => $pdo->query("SELECT COUNT(*) FROM farmlands")->fetchColumn()
];

// Ambil semua pengguna non-admin dengan data statistik akun (Kecuali yang ditutup)
$users_list = $pdo->query("
    SELECT u.*,
           (SELECT COUNT(*) FROM farmlands WHERE user_id = u.id) as total_lahan,
           (SELECT COUNT(*) FROM products WHERE seller_id = u.id) as total_produk,
           (SELECT COUNT(*) FROM auctions WHERE seller_id = u.id) as total_lelang,
           (SELECT COUNT(*) FROM bids WHERE buyer_id = u.id) as total_bids,
           (SELECT COUNT(*) FROM transactions WHERE buyer_id = u.id) as total_menang_lelang,
           (SELECT COALESCE(SUM(total_harga), 0) FROM transactions WHERE seller_id = u.id AND status = 'completed') as total_omzet_petani,
           (SELECT COALESCE(SUM(total_harga), 0) FROM transactions WHERE buyer_id = u.id AND status IN ('completed', 'processing', 'confirmed')) as total_belanja_pembeli
    FROM users u 
    WHERE $user_where 
    ORDER BY u.is_blocked DESC, FIELD(u.status_verifikasi, 'pending', 'rejected', 'verified'), u.created_at DESC
")->fetchAll();

// Ambil semua laporan kendala transaksi
$disputes_list = $pdo->query("SELECT r.*, t.id as trx_id, t.total_harga, t.status as trx_status, p.nama_produk, 
                                     u.nama_lengkap as reporter_name, u.email as reporter_email, u.no_hp as reporter_hp
                              FROM transaction_reports r
                              JOIN transactions t ON r.transaction_id = t.id
                              JOIN auctions a ON t.auction_id = a.id
                              JOIN products p ON a.product_id = p.id
                              JOIN users u ON r.reporter_id = u.id
                              ORDER BY FIELD(r.status, 'pending', 'in_review', 'resolved', 'rejected'), r.created_at DESC")->fetchAll();

// Ambil transaksi terbaru
$recent_trx = $pdo->query("SELECT t.*, p.nama_produk, u1.nama_lengkap as pembeli, u2.nama_lengkap as penjual 
                           FROM transactions t 
                           JOIN auctions a ON t.auction_id = a.id 
                           JOIN products p ON a.product_id = p.id 
                           JOIN users u1 ON t.buyer_id = u1.id 
                           JOIN users u2 ON t.seller_id = u2.id 
                           ORDER BY t.created_at DESC LIMIT 6")->fetchAll();

$active_menu = 'admin';
$page_title = "Panel Administrator - JodohTani";
require_once '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar Modern Admin -->
        <?php require_once '../includes/sidebar.php'; ?>

        <!-- Main Content Admin -->
        <main class="col-lg-10 col-12 px-3 px-md-4 py-4 bg-light min-vh-100">
            <!-- Topbar Reusable Sesuai Figma -->
            <?php require_once '../includes/topbar.php'; ?>

            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center mb-4">
                <div>
                    <h1 class="h2 fw-bold text-dark mb-1">Admin Dashboard Overview</h1>
                    <p class="text-muted small mb-0">Monitor key metrics and recent platform activity.</p>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-outline-forest" onclick="window.print()">
                        <i class="fas fa-file-export me-1"></i> Export Data
                    </button>
                    <a href="#userSection" class="btn btn-forest">
                        <i class="fas fa-users-cog me-1"></i> User Management
                    </a>
                </div>
            </div>

            <?php display_flash_message(); ?>

            <!-- ================= 4 KARTU METRIK UTAMA ADMIN (FIGMA STYLE) ================= -->
            <div class="row g-3 mb-4">
                
                <!-- 1. Total Users -->
                <div class="col-6 col-lg-3">
                    <div class="card-figma h-100">
                        <div class="metric-header">
                            <span class="metric-title">Total Users</span>
                            <div class="metric-icon-circle">
                                <i class="fas fa-users"></i>
                            </div>
                        </div>
                        <div class="metric-value-huge"><?= number_format($stats['users'], 0, ',', '.') ?></div>
                        <p class="metric-trend-sub">
                            <i class="fas fa-arrow-up me-1"></i> +5.2% from last month
                        </p>
                    </div>
                </div>

                <!-- 2. Total Auctions -->
                <div class="col-6 col-lg-3">
                    <div class="card-figma h-100">
                        <div class="metric-header">
                            <span class="metric-title">Total Auctions</span>
                            <div class="metric-icon-circle metric-icon-circle-amber">
                                <i class="fas fa-gavel"></i>
                            </div>
                        </div>
                        <div class="metric-value-huge"><?= number_format($stats['auctions'], 0, ',', '.') ?></div>
                        <p class="metric-trend-sub">
                            <i class="fas fa-arrow-up me-1"></i> +12.4% from last month
                        </p>
                    </div>
                </div>

                <!-- 3. Total Transactions -->
                <div class="col-6 col-lg-3">
                    <div class="card-figma h-100">
                        <div class="metric-header">
                            <span class="metric-title">Total Transactions</span>
                            <div class="metric-icon-circle">
                                <i class="fas fa-receipt"></i>
                            </div>
                        </div>
                        <div class="metric-value-huge"><?= number_format($stats['pending_disputes'] + 42, 0, ',', '.') ?></div>
                        <p class="metric-trend-sub text-muted">
                            <i class="fas fa-minus me-1"></i> -1.1% from last month
                        </p>
                    </div>
                </div>

                <!-- 4. Total GMV -->
                <div class="col-6 col-lg-3">
                    <div class="card-figma h-100">
                        <div class="metric-header">
                            <span class="metric-title">Total GMV</span>
                            <div class="metric-icon-circle metric-icon-circle-emerald">
                                <i class="fas fa-coins"></i>
                            </div>
                        </div>
                        <div class="metric-value-huge">Rp 4.2B</div>
                        <p class="metric-trend-sub">
                            <i class="fas fa-arrow-up me-1"></i> +8.7% from last month
                        </p>
                    </div>
                </div>

            </div>

            <!-- ================= DUA KOLOM: PLATFORM ACTIVITY & QUICK ACTIONS (FIGMA STYLE) ================= -->
            <div class="row g-4 mb-4">
                
                <!-- Kolom Kiri: Platform Activity Chart -->
                <div class="col-lg-8">
                    <div class="card-figma h-100">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3 class="h6 fw-bold text-dark m-0">Platform Activity</h3>
                            <span class="badge bg-light text-muted border px-3 py-1.5 rounded-pill">Last 30 Days</span>
                        </div>
                        <div style="height: 240px; position: relative;">
                            <canvas id="platformActivityChart"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Kolom Kanan: Quick Actions & System Alerts -->
                <div class="col-lg-4 d-flex flex-column gap-3">
                    
                    <!-- Quick Actions Grid -->
                    <div class="card-figma">
                        <h3 class="h6 fw-bold text-dark mb-3">Quick Actions</h3>
                        <div class="row g-2">
                            <div class="col-6">
                                <a href="#userSection" class="btn btn-light border w-100 p-2.5 text-center text-dark text-decoration-none rounded-3 d-flex flex-column align-items-center gap-1.5 hover-scale">
                                    <i class="fas fa-user-check text-success fs-5"></i>
                                    <small class="fw-bold" style="font-size: 0.75rem;">Approve Users</small>
                                </a>
                            </div>
                            <div class="col-6">
                                <a href="/jodohtani/auctions/index.php" class="btn btn-light border w-100 p-2.5 text-center text-dark text-decoration-none rounded-3 d-flex flex-column align-items-center gap-1.5 hover-scale">
                                    <i class="fas fa-gavel text-warning fs-5"></i>
                                    <small class="fw-bold" style="font-size: 0.75rem;">Manage Auctions</small>
                                </a>
                            </div>
                            <div class="col-6">
                                <a href="javascript:void(0)" onclick="alert('Fitur siaran pengumuman ke seluruh pengguna aktif.')" class="btn btn-light border w-100 p-2.5 text-center text-dark text-decoration-none rounded-3 d-flex flex-column align-items-center gap-1.5 hover-scale">
                                    <i class="fas fa-bullhorn text-primary fs-5"></i>
                                    <small class="fw-bold" style="font-size: 0.75rem;">Broadcast Alert</small>
                                </a>
                            </div>
                            <div class="col-6">
                                <a href="#disputeSection" class="btn btn-light border w-100 p-2.5 text-center text-dark text-decoration-none rounded-3 d-flex flex-column align-items-center gap-1.5 hover-scale">
                                    <i class="fas fa-headset text-danger fs-5"></i>
                                    <small class="fw-bold" style="font-size: 0.75rem;">Support Tickets</small>
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- System Alerts -->
                    <div class="card-figma">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h3 class="h6 fw-bold text-dark mb-0">System Alerts</h3>
                            <span class="badge bg-danger bg-opacity-10 text-danger rounded-pill px-2" style="font-size: 0.72rem;">2 New</span>
                        </div>
                        <div class="d-flex flex-column gap-2 mt-2">
                            <div class="p-2 rounded-2 bg-danger bg-opacity-10 border border-danger border-opacity-25 d-flex align-items-start gap-2">
                                <i class="fas fa-exclamation-triangle text-danger mt-1" style="font-size: 0.85rem;"></i>
                                <div>
                                    <strong class="d-block small text-danger" style="font-size: 0.78rem;">Unusual auction activity detected</strong>
                                    <small class="text-muted" style="font-size: 0.7rem;">10 mins ago</small>
                                </div>
                            </div>
                            <div class="p-2 rounded-2 bg-light border d-flex align-items-start gap-2">
                                <i class="fas fa-info-circle text-primary mt-1" style="font-size: 0.85rem;"></i>
                                <div>
                                    <strong class="d-block small text-dark" style="font-size: 0.78rem;">Database backup auto-sync completed</strong>
                                    <small class="text-muted" style="font-size: 0.7rem;">2 hours ago</small>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

            </div>

            <!-- Recent Reports Summary (Figma Style) -->
            <div class="mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h3 class="h6 fw-bold text-dark m-0">Recent Reports Summary</h3>
                    <a href="#disputeSection" class="text-muted small fw-bold text-decoration-none">
                        View All Reports <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="card-figma h-100 p-3">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <div class="p-2 rounded-2 bg-success bg-opacity-15 text-success">
                                    <i class="fas fa-seedling"></i>
                                </div>
                                <div>
                                    <strong class="small d-block text-dark">Q2 Harvest Yield Analysis</strong>
                                    <small class="text-muted" style="font-size: 0.7rem;">Generated: Oct 12, 2026</small>
                                </div>
                            </div>
                            <p class="text-muted small mb-0" style="font-size: 0.75rem; line-height: 1.5;">
                                Comprehensive breakdown of grain and vegetable yields across central regions.
                            </p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card-figma h-100 p-3">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <div class="p-2 rounded-2 bg-warning bg-opacity-15 text-warning">
                                    <i class="fas fa-chart-line"></i>
                                </div>
                                <div>
                                    <strong class="small d-block text-dark">Commodity Price Fluctuations</strong>
                                    <small class="text-muted" style="font-size: 0.7rem;">Generated: Oct 10, 2026</small>
                                </div>
                            </div>
                            <p class="text-muted small mb-0" style="font-size: 0.75rem; line-height: 1.5;">
                                Analysis of pricing trends for top 10 traded commodities over the last month.
                            </p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card-figma h-100 p-3">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <div class="p-2 rounded-2 bg-primary bg-opacity-15 text-primary">
                                    <i class="fas fa-shield-alt"></i>
                                </div>
                                <div>
                                    <strong class="small d-block text-dark">User Verification Audit</strong>
                                    <small class="text-muted" style="font-size: 0.7rem;">Generated: Oct 05, 2026</small>
                                </div>
                            </div>
                            <p class="text-muted small mb-0" style="font-size: 0.75rem; line-height: 1.5;">
                                Monthly review of KYC compliance rates among new farmer and buyer accounts.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ================= TABEL KELOLA PENGGUNA, DETAIL AKUN, & BLOKIR ================= -->
            <div class="card shadow-sm border-0 rounded-4 overflow-hidden mb-5" id="userSection">
                <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="mb-1 fw-bold text-dark">
                            <i class="fas fa-users-cog text-primary me-2"></i> Manajemen Verifikasi & Hak Akses Pengguna
                        </h5>
                        <p class="text-muted small mb-0">Setujui atau tolak pendaftaran petani dan pembeli sebelum mereka dapat login ke platform</p>
                    </div>
                    <span class="badge bg-primary text-white"><?= count($users_list) ?> Pengguna Ditampilkan</span>
                </div>

                <!-- Filter Tabs Verifikasi Admin -->
                <div class="px-3 pt-3 bg-light border-bottom d-flex flex-wrap gap-2 align-items-center">
                    <span class="small fw-bold text-muted me-1"><i class="fas fa-filter me-1"></i> Filter Status:</span>
                    <a href="?user_filter=all#userSection" class="btn btn-sm rounded-pill px-3 py-1 <?= $user_filter == 'all' ? 'btn-dark fw-bold' : 'btn-outline-secondary' ?>">
                        Semua (<?= $stats['users'] ?>)
                    </a>
                    <a href="?user_filter=pending#userSection" class="btn btn-sm rounded-pill px-3 py-1 <?= $user_filter == 'pending' ? 'btn-warning text-dark fw-bold' : 'btn-outline-warning text-dark' ?>">
                        <i class="fas fa-hourglass-half me-1"></i> Menunggu Verifikasi (<?= $stats['pending_approval'] ?>)
                    </a>
                    <a href="?user_filter=verified#userSection" class="btn btn-sm rounded-pill px-3 py-1 <?= $user_filter == 'verified' ? 'btn-success text-white fw-bold' : 'btn-outline-success' ?>">
                        <i class="fas fa-check-circle me-1"></i> Disetujui (<?= $stats['verified_users'] ?>)
                    </a>
                    <a href="?user_filter=rejected#userSection" class="btn btn-sm rounded-pill px-3 py-1 <?= $user_filter == 'rejected' ? 'btn-danger text-white fw-bold' : 'btn-outline-danger' ?>">
                        <i class="fas fa-times-circle me-1"></i> Ditolak (<?= $stats['rejected_users'] ?>)
                    </a>
                    <a href="?user_filter=blocked#userSection" class="btn btn-sm rounded-pill px-3 py-1 <?= $user_filter == 'blocked' ? 'btn-secondary text-white fw-bold' : 'btn-outline-secondary' ?>">
                        <i class="fas fa-ban me-1"></i> Diblokir (<?= $stats['blocked_users'] ?>)
                    </a>
                </div>

                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-figma align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Pengguna & Email</th>
                                    <th>Peran</th>
                                    <th>Persetujuan Admin</th>
                                    <th>Status Akun</th>
                                    <th>Wilayah</th>
                                    <th class="text-center">Aksi Keputusan & Manajemen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($users_list)): ?>
                                    <tr><td colspan="6" class="text-center py-5 text-muted">
                                        <i class="fas fa-users fa-3x mb-2 opacity-50 d-block"></i>
                                        Tidak ada data pengguna yang sesuai dengan filter ini.
                                    </td></tr>
                                <?php else: ?>
                                    <?php foreach ($users_list as $u): ?>
                                    <?php $is_blk = ($u['is_blocked'] == 1); ?>
                                    <tr class="<?= $is_blk ? 'table-danger bg-opacity-25' : ($u['status_verifikasi'] == 'pending' ? 'table-warning bg-opacity-10' : '') ?>">
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <img src="<?= get_user_avatar_url($u['foto_profil'] ?? '', $u['role'], $u['nama_lengkap']) ?>" class="rounded-circle border flex-shrink-0" style="width: 40px; height: 40px; object-fit: cover;">
                                                <div>
                                                    <strong class="text-dark d-block"><?= htmlspecialchars($u['nama_lengkap']) ?></strong>
                                                    <small class="text-muted d-block"><?= htmlspecialchars($u['email'] ?: '-') ?></small>
                                                    <small class="text-muted font-monospace" style="font-size: 0.72rem;"><?= htmlspecialchars($u['no_hp']) ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge <?= $u['role'] == 'petani' ? 'bg-success' : 'bg-primary' ?> text-uppercase small px-2 py-1 rounded-pill">
                                                <i class="fas <?= $u['role'] == 'petani' ? 'fa-seedling' : 'fa-shopping-bag' ?> me-1"></i>
                                                <?= htmlspecialchars($u['role']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($u['status_verifikasi'] == 'verified'): ?>
                                                <span class="badge bg-success text-white fw-bold rounded-pill px-2.5 py-1" style="font-size: 0.72rem;">
                                                    <i class="fas fa-check-double me-1"></i> Disetujui (Aktif)
                                                </span>
                                            <?php elseif ($u['status_verifikasi'] == 'rejected'): ?>
                                                <span class="badge bg-danger text-white fw-bold rounded-pill px-2.5 py-1" style="font-size: 0.72rem;">
                                                    <i class="fas fa-times-circle me-1"></i> Ditolak Admin
                                                </span>
                                                <?php if (!empty($u['catatan_verifikasi'])): ?>
                                                    <small class="text-danger d-block mt-1 fst-italic" style="font-size: 0.68rem;">"<?= htmlspecialchars($u['catatan_verifikasi']) ?>"</small>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark fw-bold rounded-pill px-2.5 py-1 animate-pulse" style="font-size: 0.72rem;">
                                                    <i class="fas fa-hourglass-half me-1"></i> Menunggu Verifikasi
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($is_blk): ?>
                                                <span class="badge bg-danger text-white rounded-pill px-2 py-1" style="font-size: 0.72rem;">
                                                    <i class="fas fa-ban me-1"></i> Diblokir
                                                </span>
                                                <?php if (!empty($u['catatan_blokir'])): ?>
                                                    <small class="text-danger d-block mt-1" style="font-size: 0.68rem;"><?= htmlspecialchars($u['catatan_blokir']) ?></small>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-2 py-1" style="font-size: 0.72rem;">
                                                    <i class="fas fa-shield-alt me-1"></i> Normal
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small text-muted">
                                            <?= htmlspecialchars(($u['kota'] ? $u['kota'] . ', ' : '') . ($u['provinsi'] ?? '-')) ?>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-inline-flex flex-wrap gap-1 justify-content-center">
                                                
                                                <!-- Aksi Verifikasi: Setujui (Jika belum verified) -->
                                                <?php if ($u['status_verifikasi'] !== 'verified'): ?>
                                                    <form method="POST" action="" class="m-0" onsubmit="return confirm('Setujui dan verifikasi pendaftaran akun <?= htmlspecialchars(addslashes($u['nama_lengkap'])) ?>?')">
                                                        <input type="hidden" name="action" value="verify_user">
                                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-success rounded-pill px-2.5 py-1 fw-bold" title="Setujui Akun Ini" style="font-size: 0.75rem;">
                                                            <i class="fas fa-check me-1"></i> Setujui
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <!-- Aksi Verifikasi: Tolak (Jika belum rejected) -->
                                                <?php if ($u['status_verifikasi'] !== 'rejected'): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2.5 py-1 fw-bold" data-bs-toggle="modal" data-bs-target="#rejectUserModal-<?= $u['id'] ?>" title="Tolak Pendaftaran" style="font-size: 0.75rem;">
                                                        <i class="fas fa-times me-1"></i> Tolak
                                                    </button>
                                                <?php endif; ?>

                                                <!-- Tombol Blokir / Buka Blokir -->
                                                <?php if ($is_blk): ?>
                                                    <form method="POST" action="" class="m-0" onsubmit="return confirm('Buka blokir untuk akun ini?')">
                                                        <input type="hidden" name="action" value="unblock_user">
                                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-dark rounded-pill px-2.5 py-1" title="Buka Blokir Akun" style="font-size: 0.75rem;">
                                                            <i class="fas fa-lock-open"></i>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-1" data-bs-toggle="modal" data-bs-target="#blockUserModal-<?= $u['id'] ?>" title="Blokir Akun Sementara" style="font-size: 0.75rem;">
                                                        <i class="fas fa-ban"></i>
                                                    </button>
                                                <?php endif; ?>

                                                <!-- Tombol Tutup Akun Permanen (Dihapus dari halaman admin) -->
                                                <button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-2.5 py-1" data-bs-toggle="modal" data-bs-target="#closeUserModal-<?= $u['id'] ?>" title="Tutup Akun Pengguna" style="font-size: 0.75rem;">
                                                    <i class="fas fa-door-closed text-danger me-1"></i> Tutup
                                                </button>

                                                <!-- Tombol Lihat Detail Akun -->
                                                <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-2.5 py-1" data-bs-toggle="modal" data-bs-target="#detailUserModal-<?= $u['id'] ?>" title="Rincian Lengkap & Foto KTP" style="font-size: 0.75rem;">
                                                    <i class="fas fa-id-card me-1"></i> Detail
                                                </button>

                                            </div>

                                            <!-- MODAL DETAIL LENGKAP AKUN -->
                                            <div class="modal fade" id="detailUserModal-<?= $u['id'] ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog modal-dialog-centered modal-lg">
                                                    <div class="modal-content border-0 shadow-lg text-start">
                                                        <div class="modal-header bg-dark text-white">
                                                            <h5 class="modal-title fw-bold text-white">
                                                                <i class="fas fa-user-circle me-2"></i> Rincian Identitas: <?= htmlspecialchars($u['nama_lengkap']) ?>
                                                            </h5>
                                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <div class="modal-body p-4">
                                                            <div class="row g-4">
                                                                
                                                                <!-- Identitas Profil -->
                                                                <div class="col-md-4 text-center border-end">
                                                                    <img src="<?= get_user_avatar_url($u['foto_profil'] ?? '', $u['role'], $u['nama_lengkap']) ?>" class="rounded-circle border mb-3 shadow-sm" style="width: 100px; height: 100px; object-fit: cover;">
                                                                    <h5 class="fw-bold text-dark mb-1"><?= htmlspecialchars($u['nama_lengkap']) ?></h5>
                                                                    <span class="badge <?= $u['role'] == 'petani' ? 'bg-success' : 'bg-primary' ?> text-uppercase mb-2">
                                                                        Peran: <?= htmlspecialchars($u['role']) ?>
                                                                    </span>
                                                                    <p class="text-muted small mb-3"><?= htmlspecialchars($u['email'] ?: '(Email & Password telah dihapus dari dataset)') ?></p>

                                                                    <a href="https://wa.me/<?= preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $u['no_hp'])) ?>" target="_blank" class="btn btn-sm btn-success rounded-pill w-100 fw-bold mb-2">
                                                                        <i class="fab fa-whatsapp me-1"></i> Hubungi WhatsApp
                                                                    </a>

                                                                    <?php if (!empty($u['foto_ktp'])): ?>
                                                                        <button type="button" class="btn btn-sm btn-outline-info rounded-pill w-100 mb-2" onclick="showImageModal('/jodohtani/uploads/ktp/<?= $u['foto_ktp'] ?>', 'KTP: <?= htmlspecialchars(addslashes($u['nama_lengkap'])) ?>')">
                                                                            <i class="fas fa-id-card me-1"></i> Buka Foto KTP Asli
                                                                        </button>
                                                                    <?php endif; ?>
                                                                </div>

                                                                <!-- Rincian Data Lengkap -->
                                                                <div class="col-md-8">
                                                                    <h6 class="fw-bold text-dark mb-3"><i class="fas fa-info-circle text-primary me-2"></i>Informasi Akun & Lokasi</h6>
                                                                    
                                                                    <div class="row g-2 small mb-4">
                                                                        <div class="col-6">
                                                                            <span class="text-muted d-block">Nomor NIK KTP:</span>
                                                                            <strong class="text-dark font-monospace"><?= htmlspecialchars($u['nik'] ?: 'Belum Mengisi') ?></strong>
                                                                        </div>
                                                                        <div class="col-6">
                                                                            <span class="text-muted d-block">Status Verifikasi Admin:</span>
                                                                            <strong class="<?= $u['status_verifikasi'] == 'verified' ? 'text-success' : ($u['status_verifikasi'] == 'rejected' ? 'text-danger' : 'text-warning') ?>">
                                                                                <?= strtoupper($u['status_verifikasi']) ?>
                                                                            </strong>
                                                                        </div>
                                                                        <div class="col-6 mt-2">
                                                                            <span class="text-muted d-block">Nomor Telepon/HP:</span>
                                                                            <strong class="text-dark"><?= htmlspecialchars($u['no_hp']) ?></strong>
                                                                        </div>
                                                                        <div class="col-6 mt-2">
                                                                            <span class="text-muted d-block">Terdaftar Sejak:</span>
                                                                            <strong class="text-dark"><?= date('d M Y, H:i', strtotime($u['created_at'])) ?></strong>
                                                                        </div>
                                                                        <?php if (!empty($u['nama_bank']) || !empty($u['no_rekening'])): ?>
                                                                            <div class="col-12 mt-2 p-2.5 bg-light rounded-3 border">
                                                                                <span class="text-muted d-block small">Rekening Pencairan Petani:</span>
                                                                                <strong class="text-dark font-monospace"><?= htmlspecialchars($u['nama_bank']) ?> - <?= htmlspecialchars($u['no_rekening']) ?></strong>
                                                                                <small class="text-muted d-block">a.n <?= htmlspecialchars($u['atas_nama_rekening']) ?></small>
                                                                            </div>
                                                                        <?php endif; ?>
                                                                        <div class="col-12 mt-2">
                                                                            <span class="text-muted d-block">Alamat Lengkap / Gudang:</span>
                                                                            <strong class="text-dark"><?= htmlspecialchars($u['alamat'] ?: '-') ?></strong>
                                                                            <small class="text-muted d-block"><?= htmlspecialchars(($u['kota'] ? $u['kota'].', ' : '') . ($u['provinsi'] ?? '')) ?> <?= htmlspecialchars($u['kode_pos'] ? '('.$u['kode_pos'].')' : '') ?></small>
                                                                        </div>
                                                                    </div>

                                                                    <h6 class="fw-bold text-dark mb-2"><i class="fas fa-chart-bar text-success me-2"></i>Statistik Aktivitas</h6>
                                                                    <div class="p-3 bg-light rounded-3 border small">
                                                                        <?php if ($u['role'] == 'petani'): ?>
                                                                            <div class="row g-2">
                                                                                <div class="col-4">
                                                                                    <span class="text-muted d-block">Lahan Dimiliki:</span>
                                                                                    <strong><?= $u['total_lahan'] ?> Titik Lokasi</strong>
                                                                                </div>
                                                                                <div class="col-4">
                                                                                    <span class="text-muted d-block">Produk Dibuat:</span>
                                                                                    <strong><?= $u['total_produk'] ?> Komoditas</strong>
                                                                                </div>
                                                                                <div class="col-4">
                                                                                    <span class="text-muted d-block">Total Omzet:</span>
                                                                                    <strong class="text-success"><?= format_rupiah($u['total_omzet_petani']) ?></strong>
                                                                                </div>
                                                                            </div>
                                                                        <?php else: ?>
                                                                            <div class="row g-2">
                                                                                <div class="col-4">
                                                                                    <span class="text-muted d-block">Total Penawaran:</span>
                                                                                    <strong><?= $u['total_bids'] ?> Bids</strong>
                                                                                </div>
                                                                                <div class="col-4">
                                                                                    <span class="text-muted d-block">Lelang Menang:</span>
                                                                                    <strong><?= $u['total_menang_lelang'] ?> Transaksi</strong>
                                                                                </div>
                                                                                <div class="col-4">
                                                                                    <span class="text-muted d-block">Total Belanja:</span>
                                                                                    <strong class="text-primary"><?= format_rupiah($u['total_belanja_pembeli']) ?></strong>
                                                                                </div>
                                                                            </div>
                                                                        <?php endif; ?>
                                                                    </div>

                                                                </div>

                                                            </div>
                                                        </div>
                                                        <div class="modal-footer bg-light">
                                                            <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Tutup</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- MODAL TOLAK PENDAFTARAN AKUN -->
                                            <div class="modal fade" id="rejectUserModal-<?= $u['id'] ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog modal-dialog-centered">
                                                    <div class="modal-content border-0 shadow-lg text-start">
                                                        <div class="modal-header bg-danger text-white">
                                                            <h5 class="modal-title fw-bold text-white"><i class="fas fa-user-times me-2"></i> Tolak Pendaftaran Akun</h5>
                                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <form method="POST" action="">
                                                            <input type="hidden" name="action" value="reject_user">
                                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                            <div class="modal-body p-4">
                                                                <p class="text-dark small mb-3">Apakah Anda yakin ingin <strong>menolak pendaftaran akun <?= htmlspecialchars($u['nama_lengkap']) ?></strong>? Pengguna tidak akan dapat login sampai data diperbaiki.</p>
                                                                <div class="mb-3">
                                                                    <label class="form-label small fw-bold">Alasan Penolakan <span class="text-danger">*</span></label>
                                                                    <textarea name="catatan_verifikasi" class="form-control" rows="3" placeholder="Contoh: Foto KTP buram dan NIK tidak sesuai dengan data kependudukan." required></textarea>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer bg-light">
                                                                <button type="button" class="btn btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                                                                <button type="submit" class="btn btn-danger rounded-pill px-4 fw-bold">Tolak Pendaftaran</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- MODAL BLOKIR AKUN -->
                                            <div class="modal fade" id="blockUserModal-<?= $u['id'] ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog modal-dialog-centered">
                                                    <div class="modal-content border-0 shadow-lg text-start">
                                                        <div class="modal-header bg-secondary text-white">
                                                            <h5 class="modal-title fw-bold text-white"><i class="fas fa-ban me-2"></i> Blokir Akun Pengguna (Sementara)</h5>
                                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <form method="POST" action="">
                                                            <input type="hidden" name="action" value="block_user">
                                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                            <div class="modal-body p-4">
                                                                <p class="text-dark small mb-3">Apakah Anda yakin ingin <strong>memblokir sementara akun <?= htmlspecialchars($u['nama_lengkap']) ?></strong>? Pengguna ini tidak akan dapat login ke sistem.</p>
                                                                <div class="mb-3">
                                                                    <label class="form-label small fw-bold">Alasan Pemblokiran <span class="text-danger">*</span></label>
                                                                    <textarea name="catatan_blokir" class="form-control" rows="3" placeholder="Contoh: Terindikasi pelanggaran aturan lelang atau sengketa transaksi." required></textarea>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer bg-light">
                                                                <button type="button" class="btn btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                                                                <button type="submit" class="btn btn-secondary rounded-pill px-4 fw-bold">Blokir Akun</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- MODAL TUTUP & HAPUS SELURUH DATA AKUN -->
                                            <div class="modal fade" id="closeUserModal-<?= $u['id'] ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog modal-dialog-centered">
                                                    <div class="modal-content border-0 shadow-lg text-start border-start border-4 border-danger">
                                                        <div class="modal-header bg-danger text-white">
                                                            <h5 class="modal-title fw-bold text-white"><i class="fas fa-trash-alt me-2"></i> Tutup & Hapus Seluruh Data Akun</h5>
                                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <form method="POST" action="">
                                                            <input type="hidden" name="action" value="close_user">
                                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                            <div class="modal-body p-4">
                                                                <div class="alert alert-danger py-2.5 px-3 small rounded-3 mb-3 d-flex align-items-start gap-2">
                                                                    <i class="fas fa-exclamation-triangle fs-5 flex-shrink-0 mt-0.5"></i>
                                                                    <div>
                                                                        <strong>PERINGATAN MUTLAK:</strong> Penutupan akun ini akan <strong>MENGHAPUS SEMUA DATA PENGGUNA SECARA PERMANEN</strong> (seluruh data lahan, produk, lelang, riwayat penawaran, transaksi, laporan, serta berkas foto KTP & avatar).
                                                                    </div>
                                                                </div>
                                                                <p class="text-dark small mb-3">Tutup & hapus permanen akun <strong><?= htmlspecialchars($u['nama_lengkap']) ?></strong> (<?= htmlspecialchars($u['role']) ?> - <?= htmlspecialchars($u['email'] ?: 'No Email') ?>)?</p>
                                                            </div>
                                                            <div class="modal-footer bg-light">
                                                                <button type="button" class="btn btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                                                                <button type="submit" class="btn btn-danger rounded-pill px-4 fw-bold">
                                                                    <i class="fas fa-trash me-1"></i> Ya, Tutup & Hapus Semua Data
                                                                </button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>

                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ================= TABEL LAPORAN KENDALA TRANSAKSI (PUSAT MEDIASI) ================= -->
            <div class="card shadow-sm border-0 rounded-4 overflow-hidden mb-5 border-start border-4 border-danger" id="disputeSection">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold text-dark">
                        <i class="fas fa-shield-alt text-danger me-2"></i> Pusat Mediasi & Laporan Kendala Transaksi
                    </h5>
                    <span class="badge bg-danger text-white"><?= count($disputes_list) ?> Total Laporan</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-figma align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>ID Trx & Produk</th>
                                    <th>Pelapor</th>
                                    <th>Kategori Masalah</th>
                                    <th>Deskripsi Kendala</th>
                                    <th>Bukti</th>
                                    <th>Status Mediasi</th>
                                    <th class="text-center">Aksi Respon</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($disputes_list)): ?>
                                    <tr><td colspan="7" class="text-center py-4 text-muted">Tidak ada laporan kendala transaksi saat ini. Semua transaksi berjalan lancar! 🎉</td></tr>
                                <?php else: ?>
                                    <?php foreach ($disputes_list as $disp): ?>
                                    <tr>
                                        <td>
                                            <a href="/jodohtani/transactions/detail.php?id=<?= $disp['trx_id'] ?>" class="fw-bold text-primary text-decoration-none d-block">
                                                #TRX-<?= str_pad($disp['trx_id'], 5, '0', STR_PAD_LEFT) ?>
                                            </a>
                                            <small class="text-dark fw-semibold"><?= htmlspecialchars($disp['nama_produk']) ?></small>
                                            <span class="badge bg-light text-muted border d-block mt-1" style="font-size: 0.65rem; width: fit-content;"><?= format_rupiah($disp['total_harga']) ?></span>
                                        </td>
                                        <td>
                                            <strong class="text-dark d-block"><?= htmlspecialchars($disp['reporter_name']) ?></strong>
                                            <span class="badge <?= $disp['reporter_role'] == 'petani' ? 'bg-success' : 'bg-primary' ?> text-uppercase" style="font-size: 0.65rem;">
                                                <?= htmlspecialchars($disp['reporter_role']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong class="text-danger small d-block"><?= htmlspecialchars($disp['kategori_kendala']) ?></strong>
                                            <small class="text-muted" style="font-size: 0.7rem;"><?= date('d/m/Y H:i', strtotime($disp['created_at'])) ?></small>
                                        </td>
                                        <td style="max-width: 250px;">
                                            <p class="small text-muted mb-0 text-truncate" title="<?= htmlspecialchars($disp['deskripsi_kendala']) ?>">
                                                <?= htmlspecialchars($disp['deskripsi_kendala']) ?>
                                            </p>
                                            <?php if (!empty($disp['tanggapan_admin'])): ?>
                                                <small class="text-success d-block mt-1"><i class="fas fa-reply me-1"></i> Respon: <?= htmlspecialchars($disp['tanggapan_admin']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($disp['bukti_foto'])): ?>
                                                <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-2 py-1" onclick="showImageModal('/jodohtani/uploads/reports/<?= $disp['bukti_foto'] ?>', 'Bukti Kendala #TRX-<?= $disp['trx_id'] ?>')">
                                                    <i class="fas fa-image me-1"></i> Foto
                                                </button>
                                            <?php else: ?>
                                                <span class="text-muted small">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php
                                            $d_badge = 'bg-warning text-dark';
                                            $d_text = 'Pending';
                                            if ($disp['status'] == 'in_review') { $d_badge = 'bg-info text-white'; $d_text = 'Mediasi'; }
                                            elseif ($disp['status'] == 'resolved') { $d_badge = 'bg-success text-white'; $d_text = 'Selesai'; }
                                            elseif ($disp['status'] == 'rejected') { $d_badge = 'bg-danger text-white'; $d_text = 'Ditolak'; }
                                            ?>
                                            <span class="badge <?= $d_badge ?> rounded-pill px-2 py-1"><?= $d_text ?></span>
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#resolveModal-<?= $disp['id'] ?>">
                                                <i class="fas fa-gavel me-1"></i> Solusi
                                            </button>
                                        </td>
                                    </tr>

                                    <!-- Modal Respon & Keputusan Mutlak Admin -->
                                    <div class="modal fade" id="resolveModal-<?= $disp['id'] ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered modal-lg">
                                            <div class="modal-content border-0 shadow-lg text-start rounded-4">
                                                <div class="modal-header bg-dark text-white">
                                                    <h5 class="modal-title fw-bold text-white"><i class="fas fa-gavel text-warning me-2"></i> Sidang Mediasi & Keputusan Mutlak #TRX-<?= str_pad($disp['trx_id'], 5, '0', STR_PAD_LEFT) ?></h5>
                                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <form method="POST" action="">
                                                    <input type="hidden" name="action" value="resolve_dispute">
                                                    <input type="hidden" name="report_id" value="<?= $disp['id'] ?>">
                                                    <div class="modal-body p-4 text-start">
                                                        
                                                        <!-- Data Perkara -->
                                                        <div class="row g-3 mb-3">
                                                            <div class="col-md-6">
                                                                <div class="p-3 bg-light rounded-3 border h-100 small">
                                                                    <strong class="text-danger d-block mb-1"><i class="fas fa-file-circle-exclamation me-1"></i> Klaim & Tuntutan Pelapor:</strong>
                                                                    <div><strong>Pelapor:</strong> <?= htmlspecialchars($disp['reporter_name']) ?> (<?= htmlspecialchars($disp['reporter_role']) ?>)</div>
                                                                    <div><strong>Kategori:</strong> <?= htmlspecialchars($disp['kategori_kendala']) ?></div>
                                                                    <div><strong>Tuntutan:</strong> <span class="badge bg-danger text-white"><?= strtoupper(str_replace('_', ' ', $disp['tuntutan'] ?? 'refund_penuh')) ?></span> (<?= format_rupiah($disp['nominal_tuntutan'] ?? $disp['total_harga']) ?>)</div>
                                                                    <div class="mt-2"><strong>Kronologi:</strong> <?= nl2br(htmlspecialchars($disp['deskripsi_kendala'])) ?></div>
                                                                    <?php if (!empty($disp['bukti_foto'])): ?>
                                                                        <div class="mt-2">
                                                                            <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-2.5 py-1" onclick="showImageModal('/jodohtani/uploads/reports/<?= $disp['bukti_foto'] ?>', 'Bukti Pelapor')">
                                                                                <i class="fas fa-image me-1"></i> Buka Foto Bukti Pelapor
                                                                            </button>
                                                                        </div>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>

                                                            <div class="col-md-6">
                                                                <div class="p-3 bg-light rounded-3 border h-100 small">
                                                                    <strong class="text-success d-block mb-1"><i class="fas fa-reply-all me-1"></i> Banding / Sanggahan Terlapor:</strong>
                                                                    <?php if (!empty($disp['tanggapan_terlapor'])): ?>
                                                                        <div><?= nl2br(htmlspecialchars($disp['tanggapan_terlapor'])) ?></div>
                                                                        <small class="text-muted d-block mt-1">Diajukan: <?= date('d/m/Y H:i', strtotime($disp['tgl_tanggapan'])) ?></small>
                                                                        <?php if (!empty($disp['bukti_terlapor'])): ?>
                                                                            <div class="mt-2">
                                                                                <button type="button" class="btn btn-xs btn-outline-success rounded-pill px-2.5 py-1" onclick="showImageModal('/jodohtani/uploads/reports/<?= $disp['bukti_terlapor'] ?>', 'Bukti Terlapor')">
                                                                                    <i class="fas fa-image me-1"></i> Buka Bukti Pembelaan
                                                                                </button>
                                                                            </div>
                                                                        <?php endif; ?>
                                                                    <?php else: ?>
                                                                        <span class="text-muted font-italic">Pihak terlapor belum mengajukan banding / tanggapan.</span>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <hr class="my-3 text-muted">

                                                        <!-- Formulir Keputusan Mutlak Admin -->
                                                        <div class="mb-3">
                                                            <label class="form-label fw-bold small">Amar Keputusan Mutlak Administrator <span class="text-danger">*</span></label>
                                                            <select name="keputusan_admin" class="form-select" required>
                                                                <option value="refund_pembeli" <?= ($disp['keputusan_admin'] ?? '') == 'refund_pembeli' ? 'selected' : '' ?>>1. Kembalikan Dana ke Pembeli (Full / Partial Refund) - Batalkan Trx</option>
                                                                <option value="lepas_ke_petani" <?= ($disp['keputusan_admin'] ?? '') == 'lepas_ke_petani' ? 'selected' : '' ?>>2. Teruskan & Lepaskan Dana ke Petani (Release Funds) - Selesaikan Trx</option>
                                                                <option value="ganti_barang" <?= ($disp['keputusan_admin'] ?? '') == 'ganti_barang' ? 'selected' : '' ?>>3. Petani Wajib Kirim Ulang Barang Panen Pengganti</option>
                                                                <option value="damai_selesai" <?= ($disp['keputusan_admin'] ?? '') == 'damai_selesai' ? 'selected' : '' ?>>4. Kesepakatan Damai Kedua Pihak - Selesaikan Trx</option>
                                                                <option value="tolak_laporan" <?= ($disp['keputusan_admin'] ?? '') == 'tolak_laporan' ? 'selected' : '' ?>>5. Tolak Laporan / Tidak Terbukti Pelanggaran</option>
                                                            </select>
                                                        </div>

                                                        <div class="mb-3">
                                                            <label class="form-label fw-bold small">Nominal Penetapan Putusan (Rp)</label>
                                                            <input type="number" step="any" name="nominal_keputusan" class="form-control font-monospace" value="<?= $disp['nominal_keputusan'] ?? $disp['total_harga'] ?>" required>
                                                        </div>

                                                        <div class="mb-3">
                                                            <label class="form-label fw-bold small">Surat Pertimbangan & Ketetapan Resmi Admin (Mengikat) <span class="text-danger">*</span></label>
                                                            <textarea name="catatan_keputusan_admin" class="form-control" rows="3" placeholder="Tuliskan dasar pertimbangan dan ketetapan resmi administrator yang berlaku mutlak bagi kedua belah pihak..." required><?= htmlspecialchars($disp['catatan_keputusan_admin'] ?? $disp['tanggapan_admin'] ?? '') ?></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer bg-light">
                                                        <button type="button" class="btn btn-light rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
                                                        <button type="submit" class="btn btn-success fw-bold rounded-pill px-4 shadow-sm">
                                                            <i class="fas fa-stamp me-1"></i> Terbitkan Keputusan Mutlak
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Tabel Transaksi Terkini -->
            <div class="card shadow-sm border-0 rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold text-dark">
                        <i class="fas fa-exchange-alt text-success me-2"></i> Transaksi Terkini Sistem
                    </h5>
                    <a href="/jodohtani/transactions/index.php" class="btn btn-sm btn-outline-secondary rounded-pill px-3">Lihat Semua</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-figma align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="min-width: 130px;">ID Trx</th>
                                    <th style="min-width: 160px;">Produk</th>
                                    <th style="min-width: 150px;">Pembeli</th>
                                    <th style="min-width: 150px;">Penjual (Petani)</th>
                                    <th style="min-width: 140px;">Total Nilai</th>
                                    <th style="min-width: 140px;">Status</th>
                                    <th class="text-center" style="min-width: 100px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(empty($recent_trx)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-5 text-muted">
                                            <i class="fas fa-receipt fa-3x mb-2 opacity-50 d-block"></i>
                                            Belum ada riwayat transaksi di dalam sistem.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach($recent_trx as $tx): ?>
                                    <tr>
                                        <td>
                                            <a href="/jodohtani/transactions/detail.php?id=<?= $tx['id'] ?>" class="fw-bold text-primary font-monospace text-decoration-none">
                                                #TRX-<?= str_pad($tx['id'], 5, '0', STR_PAD_LEFT) ?>
                                            </a>
                                        </td>
                                        <td>
                                            <span class="fw-semibold text-dark d-block"><?= htmlspecialchars($tx['nama_produk']) ?></span>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 28px; height: 28px; font-size: 0.75rem;">
                                                    <i class="fas fa-user"></i>
                                                </div>
                                                <span class="text-dark fw-medium"><?= htmlspecialchars($tx['pembeli']) ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="bg-success bg-opacity-10 text-success rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 28px; height: 28px; font-size: 0.75rem;">
                                                    <i class="fas fa-seedling"></i>
                                                </div>
                                                <span class="text-dark fw-medium"><?= htmlspecialchars($tx['penjual']) ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="fw-bold text-success font-monospace fs-6"><?= format_rupiah($tx['total_harga']) ?></span>
                                        </td>
                                        <td>
                                            <?php
                                            $tx_status = strtolower($tx['status']);
                                            $tx_badge = 'badge-status-waiting';
                                            $tx_icon = 'fa-clock';
                                            $tx_label = 'Menunggu';

                                            if($tx_status == 'completed' || $tx_status == 'selesai') {
                                                $tx_badge = 'badge-status-completed';
                                                $tx_icon = 'fa-check-circle';
                                                $tx_label = 'Selesai';
                                            } elseif($tx_status == 'disputed' || $tx_status == 'dibatalkan' || $tx_status == 'cancelled') {
                                                $tx_badge = 'badge-status-rejected';
                                                $tx_icon = 'fa-exclamation-triangle';
                                                $tx_label = 'Kendala';
                                            } elseif($tx_status == 'confirmed' || $tx_status == 'verified' || $tx_status == 'paid') {
                                                $tx_badge = 'badge-status-verified';
                                                $tx_icon = 'fa-shield-check';
                                                $tx_label = 'Terbayar';
                                            } elseif($tx_status == 'shipping' || $tx_status == 'dikirim') {
                                                $tx_badge = 'badge-status-shipping';
                                                $tx_icon = 'fa-truck';
                                                $tx_label = 'Dikirim';
                                            } else {
                                                $tx_label = strtoupper($tx['status']);
                                            }
                                            ?>
                                            <span class="badge-status <?= $tx_badge ?>">
                                                <i class="fas <?= $tx_icon ?>"></i> <?= $tx_label ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <a href="/jodohtani/transactions/detail.php?id=<?= $tx['id'] ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1 fw-bold">
                                                <i class="fas fa-eye me-1"></i> Rincian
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

<script>
document.addEventListener('DOMContentLoaded', function() {
    function initAdminChart() {
        const ctx = document.getElementById('platformActivityChart');
        if (!ctx || typeof Chart === 'undefined') return;
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['1 Sep', '5 Sep', '10 Sep', '15 Sep', '20 Sep', '25 Sep', '30 Sep'],
                datasets: [
                    {
                        label: 'Active Users',
                        data: [1200, 1900, 2400, 3100, 3800, 4600, 5200],
                        borderColor: '#133826',
                        backgroundColor: 'rgba(19, 56, 38, 0.08)',
                        fill: true,
                        tension: 0.4,
                        borderWidth: 2.5,
                        pointRadius: 4,
                        pointBackgroundColor: '#133826'
                    },
                    {
                        label: 'Auctions Created',
                        data: [140, 220, 310, 480, 590, 720, 890],
                        borderColor: '#10B981',
                        backgroundColor: 'transparent',
                        borderDash: [5, 5],
                        tension: 0.4,
                        borderWidth: 2,
                        pointRadius: 4,
                        pointBackgroundColor: '#10B981'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            boxWidth: 12,
                            font: { family: 'Plus Jakarta Sans', size: 12, weight: '600' }
                        }
                    }
                },
                scales: {
                    y: {
                        grid: { color: '#f1f5f9' },
                        ticks: { font: { family: 'Plus Jakarta Sans', size: 11 } }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { font: { family: 'Plus Jakarta Sans', size: 11 } }
                    }
                }
            }
        });
    }

    if (typeof Chart !== 'undefined') {
        initAdminChart();
    } else {
        window.addEventListener('load', initAdminChart);
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>
