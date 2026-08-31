<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

require_login();
$user_id = get_current_user_id();
$user_role = get_current_user_role();
$trx_id = isset($_POST['id']) ? (int)$_POST['id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);

// Ambil data transaksi lengkap
$sql = "SELECT t.*, p.nama_produk, p.foto, p.jumlah, p.satuan, a.harga_awal, a.tanggal_selesai,
               u1.nama_lengkap as pembeli, u1.no_hp as hp_pembeli, u1.alamat as alamat_pembeli, u1.kota as kota_pembeli, u1.provinsi as prov_pembeli, u1.email as email_pembeli, u1.foto_profil as avatar_pembeli, u1.patokan_alamat as patokan_pembeli, u1.kode_pos as kode_pos_pembeli,
               u2.nama_lengkap as penjual, u2.no_hp as hp_penjual, u2.alamat as alamat_penjual, u2.kota as kota_penjual, u2.provinsi as prov_penjual, u2.email as email_penjual, u2.foto_profil as avatar_penjual,
               u2.nama_bank, u2.no_rekening, u2.atas_nama_rekening, u2.qris_image
        FROM transactions t 
        JOIN auctions a ON t.auction_id = a.id 
        JOIN products p ON a.product_id = p.id 
        JOIN users u1 ON t.buyer_id = u1.id 
        JOIN users u2 ON t.seller_id = u2.id 
        WHERE t.id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$trx_id]);
$trx = $stmt->fetch();

if (!$trx) {
    set_flash_message('danger', 'Transaksi tidak ditemukan.');
    redirect('/jodohtani/transactions/index.php');
}

// Cek hak akses
if ($user_role == 'petani' && $trx['seller_id'] != $user_id) {
    redirect('/jodohtani/transactions/index.php');
} elseif ($user_role == 'pembeli' && $trx['buyer_id'] != $user_id) {
    redirect('/jodohtani/transactions/index.php');
}

// Proses Aksi Transaksi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 1. Pembeli Upload Bukti Pembayaran ke Rekber JodohTani
    if ($user_role == 'pembeli' && $action == 'submit_payment' && in_array($trx['status'], ['pending', 'waiting_verification'])) {
        $metode = sanitize($_POST['metode_pembayaran'] ?? 'Transfer Rekber Mandiri');
        $catatan_pembeli = sanitize($_POST['catatan_pembeli'] ?? '');
        
        $bukti_file = $trx['bukti_transfer'];
        $error = '';

        if (isset($_FILES['bukti_transfer']) && $_FILES['bukti_transfer']['error'] == 0) {
            $allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
            $ext = strtolower(pathinfo($_FILES['bukti_transfer']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowed) && $_FILES['bukti_transfer']['size'] <= 5 * 1024 * 1024) {
                $dir = '../uploads/payments/';
                if (!is_dir($dir)) mkdir($dir, 0777, true);
                $bukti_file = 'pay_' . time() . '_' . uniqid() . '.' . $ext;
                move_uploaded_file($_FILES['bukti_transfer']['tmp_name'], $dir . $bukti_file);
            } else {
                $error = "Format file bukti tidak didukung atau ukuran melebihi 5MB.";
            }
        } elseif (empty($bukti_file)) {
            $error = "Harap unggah bukti transfer pembayaran ke Rekber JodohTani.";
        }

        if (empty($error)) {
            $stmt_up = $pdo->prepare("UPDATE transactions SET metode_pembayaran = ?, bukti_transfer = ?, catatan_pembeli = ?, tanggal_bayar = NOW(), status = 'waiting_verification', escrow_status = 'held_in_escrow', escrow_held_at = NOW() WHERE id = ?");
            $stmt_up->execute([$metode, $bukti_file, $catatan_pembeli, $trx_id]);

            // Catat milestone rekber
            $pdo->prepare("INSERT INTO shipment_milestones (transaction_id, status_milestone, deskripsi_lokasi, waktu_update, created_by) 
                           VALUES (?, 'Pembayaran Masuk ke Rekber Website', 'Pembeli mentransfer dana tagihan komoditas + ongkir ke Rekening Bersama Escrow JodohTani.', NOW(), ?)")
                ->execute([$trx_id, $user_id]);

            set_flash_message('success', 'Bukti transfer ke Rekber JodohTani berhasil diunggah. Dana aman ditampung di sistem.');
            redirect("/jodohtani/transactions/detail.php?id=$trx_id");
        } else {
            set_flash_message('danger', $error);
        }
    }

    // 2. Verifikasi Pembayaran Masuk ke Rekber JodohTani
    elseif (($user_role == 'petani' || $user_role == 'admin') && $action == 'verify_payment' && in_array($trx['status'], ['waiting_verification', 'pending'])) {
        $stmt_up = $pdo->prepare("UPDATE transactions SET status = 'confirmed', escrow_status = 'held_in_escrow' WHERE id = ?");
        $stmt_up->execute([$trx_id]);
        
        // Log milestone
        $total_str = format_rupiah($trx['total_harga']);
        $pdo->prepare("INSERT INTO shipment_milestones (transaction_id, status_milestone, deskripsi_lokasi, waktu_update, created_by) 
                       VALUES (?, 'Dana Terkunci Aman di Rekber Website', 'Dana sebesar $total_str telah diamankan di Rekber JodohTani. Petani diinstruksikan segera mempersiapkan dan mengirimkan pesanan.', NOW(), ?)")
            ->execute([$trx_id, $user_id]);

        set_flash_message('success', 'Pembayaran berhasil dikonfirmasi di Rekber! Petani dapat segera mengirimkan barang dengan aman.');
        redirect("/jodohtani/transactions/detail.php?id=$trx_id");
    }

    // 3. Petani Update Informasi & Status Pengiriman (Tracker)
    elseif (($user_role == 'petani' || $user_role == 'admin') && $action == 'update_shipment') {
        $ekspedisi = sanitize($_POST['ekspedisi'] ?? '');
        $no_resi = sanitize($_POST['no_resi'] ?? '');
        $status_pengiriman = sanitize($_POST['status_pengiriman'] ?? 'dalam_perjalanan');
        $estimasi_tiba = !empty($_POST['estimasi_tiba']) ? sanitize($_POST['estimasi_tiba']) : null;
        $catatan_checkpoint = sanitize($_POST['catatan_checkpoint'] ?? '');

        $sql_ship = "UPDATE transactions SET ekspedisi = ?, no_resi = ?, status_pengiriman = ?, estimasi_tiba = ?, status = 'processing'";
        $params_ship = [$ekspedisi, $no_resi, $status_pengiriman, $estimasi_tiba];

        if ($status_pengiriman == 'dalam_perjalanan' && empty($trx['tanggal_kirim'])) {
            $sql_ship .= ", tanggal_kirim = NOW()";
        } elseif ($status_pengiriman == 'sampai_tujuan') {
            $sql_ship .= ", tanggal_diterima = NOW()";
        }
        $sql_ship .= " WHERE id = ?";
        $params_ship[] = $trx_id;

        $pdo->prepare($sql_ship)->execute($params_ship);

        // Tambah log milestone checkpoint
        $label_milestone = 'Pengiriman Diperbarui';
        if ($status_pengiriman == 'sedang_dikemas') $label_milestone = 'Sedang Dikemas & Disortir';
        elseif ($status_pengiriman == 'dalam_perjalanan') $label_milestone = 'Diserahkan ke Kurir / Armada Berangkat';
        elseif ($status_pengiriman == 'sedang_diantar') $label_milestone = 'Kurir Menuju Alamat Penerima';
        elseif ($status_pengiriman == 'sampai_tujuan') $label_milestone = 'Paket Telah Tiba di Alamat Tujuan';

        $desc = $catatan_checkpoint ?: ($ekspedisi . ' - Resi/Armada: ' . ($no_resi ?: 'Tanpa Resi'));
        $pdo->prepare("INSERT INTO shipment_milestones (transaction_id, status_milestone, deskripsi_lokasi, waktu_update, created_by) VALUES (?, ?, ?, NOW(), ?)")->execute([$trx_id, $label_milestone, $desc, $user_id]);

        set_flash_message('success', 'Informasi pelacakan pengiriman berhasil diperbarui.');
        redirect("/jodohtani/transactions/detail.php?id=$trx_id");
    }

    // 4. Pembeli Konfirmasi Paket Diterima & Pelepasan Dana Rekber ke Rekening Petani
    elseif (($user_role == 'pembeli' || $user_role == 'admin') && ($action == 'complete_order' || $action == 'release_escrow')) {
        $stmt_up = $pdo->prepare("UPDATE transactions SET status = 'completed', status_pengiriman = 'sampai_tujuan', tanggal_diterima = NOW(), escrow_status = 'released_to_seller', escrow_released_at = NOW() WHERE id = ?");
        $stmt_up->execute([$trx_id]);

        $bank_payout_info = ($trx['nama_bank'] ?: 'Bank Petani') . ' ' . ($trx['no_rekening'] ?: '-') . ' a.n ' . ($trx['atas_nama_rekening'] ?: $trx['penjual']);
        $total_str = format_rupiah($trx['total_harga']);

        $pdo->prepare("INSERT INTO shipment_milestones (transaction_id, status_milestone, deskripsi_lokasi, waktu_update, created_by) 
                       VALUES (?, 'Pesanan Diterima & Dana Dicairkan ke Petani', 'Pembeli mengonfirmasi hasil panen telah sampai. Dana sebesar $total_str resmi dicairkan dari Rekber Website ke rekening petani: $bank_payout_info.', NOW(), ?)")
            ->execute([$trx_id, $user_id]);

        set_flash_message('success', 'Terima kasih! Pesanan selesai dan dana sebesar ' . $total_str . ' telah resmi dicairkan ke rekening bank Petani.');
        redirect("/jodohtani/transactions/detail.php?id=$trx_id");
    }

    // 5. Pengajuan Sengketa / Komplain Baru (Dispute)
    elseif ($action == 'submit_dispute_report') {
        $kategori = sanitize($_POST['kategori_kendala'] ?? 'Kendala Kualitas Barang');
        $tuntutan = sanitize($_POST['tuntutan'] ?? 'refund_penuh');
        $nominal_tuntutan = !empty($_POST['nominal_tuntutan']) ? (float)$_POST['nominal_tuntutan'] : $trx['total_harga'];
        $deskripsi = sanitize($_POST['deskripsi_kendala'] ?? '');
        $bukti_foto = null;

        if (isset($_FILES['bukti_foto']) && $_FILES['bukti_foto']['error'] == 0) {
            $allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
            $ext = strtolower(pathinfo($_FILES['bukti_foto']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowed) && $_FILES['bukti_foto']['size'] <= 5 * 1024 * 1024) {
                $dir = '../uploads/reports/';
                if (!is_dir($dir)) mkdir($dir, 0777, true);
                $bukti_foto = 'rep_' . $trx_id . '_' . time() . '.' . $ext;
                move_uploaded_file($_FILES['bukti_foto']['tmp_name'], $dir . $bukti_foto);
            }
        }

        if (!empty($deskripsi)) {
            $stmt_rep = $pdo->prepare("INSERT INTO transaction_reports (transaction_id, reporter_id, reporter_role, kategori_kendala, tuntutan, nominal_tuntutan, deskripsi_kendala, bukti_foto, status) 
                                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
            $stmt_rep->execute([$trx_id, $user_id, $user_role, $kategori, $tuntutan, $nominal_tuntutan, $deskripsi, $bukti_foto]);
            $report_id = $pdo->lastInsertId();

            // Set transaksi menjadi disputed
            $pdo->prepare("UPDATE transactions SET status = 'disputed' WHERE id = ?")->execute([$trx_id]);

            // Catat pesan pembuka di mediasi
            $pdo->prepare("INSERT INTO dispute_messages (report_id, sender_id, sender_role, pesan, lampiran_foto) VALUES (?, ?, ?, ?, ?)")
                ->execute([$report_id, $user_id, $user_role, "Pengajuan Komplain Resmi: " . $deskripsi, $bukti_foto]);

            set_flash_message('success', 'Laporan sengketa berhasil diajukan. Pihak lawan diberikan kesempatan mengajukan tanggapan/banding.');
            redirect("/jodohtani/transactions/detail.php?id=$trx_id");
        } else {
            set_flash_message('danger', 'Harap jelaskan rincian kendala transaksi.');
        }
    }

    // 6. Tanggapan / Pengajuan Banding dari Pihak Terlapor
    elseif ($action == 'submit_dispute_appeal') {
        $report_id = (int)$_POST['report_id'];
        $tanggapan = sanitize($_POST['tanggapan_terlapor'] ?? '');
        $bukti_terlapor = null;

        if (isset($_FILES['bukti_terlapor']) && $_FILES['bukti_terlapor']['error'] == 0) {
            $allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
            $ext = strtolower(pathinfo($_FILES['bukti_terlapor']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowed) && $_FILES['bukti_terlapor']['size'] <= 5 * 1024 * 1024) {
                $dir = '../uploads/reports/';
                if (!is_dir($dir)) mkdir($dir, 0777, true);
                $bukti_terlapor = 'appeal_' . $report_id . '_' . time() . '.' . $ext;
                move_uploaded_file($_FILES['bukti_terlapor']['tmp_name'], $dir . $bukti_terlapor);
            }
        }

        if (!empty($tanggapan)) {
            $stmt_app = $pdo->prepare("UPDATE transaction_reports SET tanggapan_terlapor = ?, bukti_terlapor = ?, tgl_tanggapan = NOW(), status = 'in_review' WHERE id = ?");
            $stmt_app->execute([$tanggapan, $bukti_terlapor, $report_id]);

            // Simpan ke pesan mediasi
            $pdo->prepare("INSERT INTO dispute_messages (report_id, sender_id, sender_role, pesan, lampiran_foto) VALUES (?, ?, ?, ?, ?)")
                ->execute([$report_id, $user_id, $user_role, "Sanggahan / Banding Terlapor: " . $tanggapan, $bukti_terlapor]);

            set_flash_message('success', 'Banding & pembelaan Anda berhasil dikirimkan ke ruang mediasi Admin.');
            redirect("/jodohtani/transactions/detail.php?id=$trx_id");
        }
    }

    // 7. Kirim Pesan Diskusi Sengketa
    elseif ($action == 'send_dispute_message') {
        $report_id = (int)$_POST['report_id'];
        $pesan = sanitize($_POST['pesan'] ?? '');
        $lampiran = null;

        if (isset($_FILES['lampiran']) && $_FILES['lampiran']['error'] == 0) {
            $allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
            $ext = strtolower(pathinfo($_FILES['lampiran']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowed) && $_FILES['lampiran']['size'] <= 5 * 1024 * 1024) {
                $dir = '../uploads/reports/';
                if (!is_dir($dir)) mkdir($dir, 0777, true);
                $lampiran = 'msg_' . time() . '.' . $ext;
                move_uploaded_file($_FILES['lampiran']['tmp_name'], $dir . $lampiran);
            }
        }

        if (!empty($pesan)) {
            $pdo->prepare("INSERT INTO dispute_messages (report_id, sender_id, sender_role, pesan, lampiran_foto) VALUES (?, ?, ?, ?, ?)")
                ->execute([$report_id, $user_id, $user_role, $pesan, $lampiran]);
            redirect("/jodohtani/transactions/detail.php?id=$trx_id#disputeSection");
        }
    }

    // 8. Update Alamat Pengiriman oleh Pembeli
    elseif ($user_role == 'pembeli' && $action == 'update_shipping_address') {
        $alamat_baru = sanitize($_POST['alamat_pengiriman']);
        $save_default = isset($_POST['save_as_default']) && $_POST['save_as_default'] == 1;

        if (!empty($alamat_baru)) {
            $pdo->prepare("UPDATE transactions SET alamat_pengiriman = ? WHERE id = ?")->execute([$alamat_baru, $trx_id]);
            if ($save_default) {
                $pdo->prepare("UPDATE users SET alamat = ? WHERE id = ?")->execute([$alamat_baru, $user_id]);
            }
            set_flash_message('success', 'Alamat pengiriman hasil panen berhasil diperbarui.');
            redirect("/jodohtani/transactions/detail.php?id=$trx_id");
        }
    }
}

// Ambil riwayat log pengiriman (Milestones)
$stmt_ms = $pdo->prepare("SELECT * FROM shipment_milestones WHERE transaction_id = ? ORDER BY waktu_update DESC");
$stmt_ms->execute([$trx_id]);
$milestones = $stmt_ms->fetchAll();

// Ambil laporan kendala (Disputes)
$stmt_rep = $pdo->prepare("SELECT r.*, u.nama_lengkap as reporter_name, u.foto_profil as reporter_avatar 
                           FROM transaction_reports r 
                           JOIN users u ON r.reporter_id = u.id 
                           WHERE r.transaction_id = ? 
                           ORDER BY r.created_at DESC");
$stmt_rep->execute([$trx_id]);
$active_menu = 'transactions';
$page_title = "Detail Transaksi #TRX-" . str_pad($trx['id'], 5, '0', STR_PAD_LEFT);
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
        
        <!-- Header Navigasi & Aksi -->
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="badge bg-dark rounded-pill px-3 py-1 font-monospace fs-6">#TRX-<?= str_pad($trx['id'], 5, '0', STR_PAD_LEFT) ?></span>
                    <?php
                    $badge_trx = 'bg-warning text-dark';
                    $label_trx = 'Menunggu Pembayaran';
                    if ($trx['status'] == 'waiting_verification') { $badge_trx = 'bg-info text-white'; $label_trx = 'Verifikasi Dana'; }
                    elseif ($trx['status'] == 'confirmed') { $badge_trx = 'bg-primary text-white'; $label_trx = 'Dikonfirmasi (Siap Dikirim)'; }
                    elseif ($trx['status'] == 'processing') { $badge_trx = 'bg-primary text-white'; $label_trx = 'Sedang Dikirim'; }
                    elseif ($trx['status'] == 'completed') { $badge_trx = 'bg-success text-white'; $label_trx = 'Selesai'; }
                    elseif ($trx['status'] == 'disputed') { $badge_trx = 'bg-danger text-white'; $label_trx = 'Dalam Sengketa / Mediasi'; }
                    elseif ($trx['status'] == 'cancelled') { $badge_trx = 'bg-secondary text-white'; $label_trx = 'Dibatalkan'; }
                    ?>
                    <span class="badge <?= $badge_trx ?> rounded-pill px-3 py-1 fw-bold"><?= $label_trx ?></span>
                </div>
                <p class="text-muted small mb-0">Tanggal Transaksi: <?= date('d F Y, H:i', strtotime($trx['created_at'])) ?> WIB</p>
            </div>
            
            <div class="d-flex gap-2">
                <a href="/jodohtani/transactions/index.php" class="btn btn-outline-secondary rounded-pill px-4">
                    <i class="fas fa-arrow-left me-1"></i> Daftar Transaksi
                </a>
                <button type="button" class="btn btn-outline-danger rounded-pill px-3 fw-bold shadow-xs" data-bs-toggle="modal" data-bs-target="#modalReportIssue">
                    <i class="fas fa-shield-alt me-1"></i> Ajukan Komplain / Sengketa
                </button>
            </div>
        </div>

        <?php display_flash_message(); ?>

        <!-- ================= 1. FITUR TRACKER PENGIRIMAN BARANG ================= -->
        <div class="card shipment-tracker-card p-4 mb-4 border-0 shadow-sm">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div>
                    <h5 class="fw-bold text-dark mb-1"><i class="fas fa-truck-fast text-success me-2"></i>Pelacak Pengiriman Hasil Tani</h5>
                    <p class="text-muted small mb-0">Pantau pergerakan komoditas panen dari kebun petani hingga sampai ke tangan Anda</p>
                </div>
                
                <?php if ($user_role == 'petani' || $user_role == 'admin'): ?>
                    <button type="button" class="btn btn-sm btn-success rounded-pill px-4 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#modalUpdateShipment">
                        <i class="fas fa-edit me-1"></i> Update Status & Resi Kurir
                    </button>
                <?php endif; ?>
            </div>

            <?php
            // Hitung persentase progress tracker
            $p_step = 1;
            $progress_width = '10%';
            $cur_ship = $trx['status_pengiriman'] ?? 'menunggu_kirim';
            if ($cur_ship == 'sedang_dikemas') { $p_step = 2; $progress_width = '35%'; }
            elseif ($cur_ship == 'dalam_perjalanan') { $p_step = 3; $progress_width = '60%'; }
            elseif ($cur_ship == 'sedang_diantar') { $p_step = 4; $progress_width = '85%'; }
            elseif ($cur_ship == 'sampai_tujuan' || $trx['status'] == 'completed') { $p_step = 5; $progress_width = '100%'; }
            ?>

            <!-- Visual Tracker Timeline Bar -->
            <div class="tracker-timeline my-2">
                <div class="tracker-timeline-bar">
                    <div class="tracker-progress-line" style="width: <?= $progress_width ?>;"></div>

                    <div class="tracker-node <?= $p_step >= 1 ? ($p_step == 1 ? 'active' : 'completed') : '' ?>">
                        <div class="tracker-icon-circle"><i class="fas fa-receipt"></i></div>
                        <div class="tracker-node-label">Dikonfirmasi</div>
                    </div>
                    <div class="tracker-node <?= $p_step >= 2 ? ($p_step == 2 ? 'active' : 'completed') : '' ?>">
                        <div class="tracker-icon-circle"><i class="fas fa-box-open"></i></div>
                        <div class="tracker-node-label">Sedang Dikemas</div>
                    </div>
                    <div class="tracker-node <?= $p_step >= 3 ? ($p_step == 3 ? 'active' : 'completed') : '' ?>">
                        <div class="tracker-icon-circle"><i class="fas fa-truck-moving"></i></div>
                        <div class="tracker-node-label">Dalam Perjalanan</div>
                    </div>
                    <div class="tracker-node <?= $p_step >= 4 ? ($p_step == 4 ? 'active' : 'completed') : '' ?>">
                        <div class="tracker-icon-circle"><i class="fas fa-shipping-fast"></i></div>
                        <div class="tracker-node-label">Sedang Diantar</div>
                    </div>
                    <div class="tracker-node <?= $p_step >= 5 ? 'completed' : '' ?>">
                        <div class="tracker-icon-circle"><i class="fas fa-circle-check"></i></div>
                        <div class="tracker-node-label">Sampai Tujuan</div>
                    </div>
                </div>
            </div>

            <!-- Detail Resi & Ekspedisi Card -->
            <div class="p-3 bg-light rounded-4 border">
                <div class="row g-3 align-items-center">
                    <div class="col-md-3">
                        <span class="text-muted small d-block">Ekspedisi / Armada:</span>
                        <strong class="text-dark fs-6"><?= htmlspecialchars($trx['ekspedisi'] ?: 'Kurir Armada Petani') ?></strong>
                    </div>
                    <div class="col-md-3">
                        <span class="text-muted small d-block">No. Resi / Surat Jalan:</span>
                        <?php if (!empty($trx['no_resi'])): ?>
                            <div class="d-flex align-items-center gap-1">
                                <span class="font-monospace fw-bold text-primary fs-6" id="resiNumber"><?= htmlspecialchars($trx['no_resi']) ?></span>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill" onclick="navigator.clipboard.writeText('<?= htmlspecialchars($trx['no_resi']) ?>'); alert('Nomor Resi berhasil disalin!');" title="Salin Resi">
                                    <i class="fas fa-copy"></i>
                                </button>
                            </div>
                        <?php else: ?>
                            <span class="text-muted small font-italic">Menunggu input resi</span>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-3">
                        <span class="text-muted small d-block">Estimasi Waktu Tiba:</span>
                        <strong class="text-dark"><?= !empty($trx['estimasi_tiba']) ? date('d M Y', strtotime($trx['estimasi_tiba'])) : '2 - 4 Hari Kerja' ?></strong>
                    </div>
                    <div class="col-md-3 text-md-end">
                        <?php if ($user_role == 'pembeli' && $trx['status'] == 'processing'): ?>
                            <form method="POST" action="" class="m-0" onsubmit="return confirm('Konfirmasi bahwa hasil panen telah sampai dengan selamat dan sesuai pesanan?')">
                                <input type="hidden" name="action" value="complete_order">
                                <button type="submit" class="btn btn-sm btn-success rounded-pill px-4 fw-bold shadow-sm">
                                    <i class="fas fa-box-check me-1"></i> Paket Diterima
                                </button>
                            </form>
                        <?php elseif ($trx['status'] == 'completed'): ?>
                            <span class="badge bg-success bg-opacity-15 text-success py-2 px-3 rounded-pill fw-bold">
                                <i class="fas fa-check-double me-1"></i> Transaksi Selesai
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Log Checkpoint Riwayat Perjalanan -->
                <?php if (!empty($milestones)): ?>
                    <div class="mt-3 pt-3 border-top">
                        <span class="fw-bold small text-dark d-block mb-2"><i class="fas fa-clock-rotate-left me-1"></i> Riwayat Checkpoint Perjalanan:</span>
                        <div class="timeline-log small ps-2">
                            <?php foreach ($milestones as $ms): ?>
                                <div class="mb-2 d-flex align-items-start gap-2">
                                    <i class="fas fa-circle-dot text-success mt-1" style="font-size: 0.65rem;"></i>
                                    <div>
                                        <strong class="text-dark"><?= htmlspecialchars($ms['status_milestone']) ?></strong>
                                        <span class="text-muted ms-1">- <?= htmlspecialchars($ms['deskripsi_lokasi']) ?></span>
                                        <small class="text-muted d-block" style="font-size: 0.72rem;"><?= date('d/m/Y H:i', strtotime($ms['waktu_update'])) ?> WIB</small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ================= 2. PUSAT SENGKETA & BANDING (DISPUTE RESOLUTION COURT) ================= -->
        <?php if (!empty($reports)): ?>
        <div class="card shadow-sm border-0 rounded-4 p-4 mb-4 border-start border-4 border-danger" id="disputeSection">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-danger mb-0">
                    <i class="fas fa-gavel me-2"></i> Pusat Mediasi Sengketa & Pengajuan Banding
                </h5>
                <span class="badge bg-danger text-white rounded-pill px-3 py-1"><?= count($reports) ?> Berkas Sengketa</span>
            </div>

            <?php foreach ($reports as $rep): ?>
                <div class="p-3 bg-light rounded-4 border mb-4">
                    
                    <!-- Header Berkas -->
                    <div class="d-flex justify-content-between align-items-center mb-3 border-bottom pb-2">
                        <div>
                            <span class="badge <?= $rep['reporter_role'] == 'petani' ? 'bg-success' : 'bg-primary' ?> text-uppercase rounded-pill me-2">
                                Pelapor: <?= htmlspecialchars($rep['reporter_role']) ?>
                            </span>
                            <strong class="text-dark"><?= htmlspecialchars($rep['reporter_name']) ?></strong>
                        </div>
                        <?php
                        $d_badge = 'bg-warning text-dark';
                        $d_text = 'Menunggu Tanggapan / Review';
                        if ($rep['status'] == 'in_review') { $d_badge = 'bg-info text-white'; $d_text = 'Sedang Ditinjau Admin'; }
                        elseif ($rep['status'] == 'resolved') { $d_badge = 'bg-success text-white'; $d_text = 'Keputusan Resmi Diterbitkan'; }
                        elseif ($rep['status'] == 'rejected') { $d_badge = 'bg-danger text-white'; $d_text = 'Sengketa Ditolak'; }
                        ?>
                        <span class="badge <?= $d_badge ?> rounded-pill px-3 py-1"><?= $d_text ?></span>
                    </div>

                    <!-- Tuntutan & Rincian Klaim Pelapor -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="p-3 bg-white rounded-3 border">
                                <span class="text-muted small d-block">Kategori & Tuntutan:</span>
                                <strong class="text-danger d-block"><?= htmlspecialchars($rep['kategori_kendala']) ?></strong>
                                <span class="badge bg-danger bg-opacity-10 text-danger fw-bold mt-1">
                                    Tuntutan: <?= strtoupper(str_replace('_', ' ', $rep['tuntutan'] ?? 'refund_penuh')) ?>
                                    (<?= format_rupiah($rep['nominal_tuntutan'] ?? $trx['total_harga']) ?>)
                                </span>
                                
                                <p class="small text-dark mt-2 mb-0"><?= nl2br(htmlspecialchars($rep['deskripsi_kendala'])) ?></p>
                                
                                <?php if (!empty($rep['bukti_foto'])): ?>
                                    <div class="mt-2">
                                        <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-3 py-1" onclick="showImageModal('/jodohtani/uploads/reports/<?= $rep['bukti_foto'] ?>', 'Bukti Pelapor')">
                                            <i class="fas fa-image me-1"></i> Lihat Foto Bukti Pelapor
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Tanggapan Pembelaan / Banding Terlapor -->
                        <div class="col-md-6">
                            <div class="p-3 bg-white rounded-3 border h-100">
                                <span class="text-muted small d-block">Tanggapan / Sanggahan Pihak Terlapor:</span>
                                
                                <?php if (!empty($rep['tanggapan_terlapor'])): ?>
                                    <strong class="text-success d-block small mb-1"><i class="fas fa-check-circle me-1"></i> Banding Telah Diajukan:</strong>
                                    <p class="small text-dark mb-2"><?= nl2br(htmlspecialchars($rep['tanggapan_terlapor'])) ?></p>
                                    
                                    <?php if (!empty($rep['bukti_terlapor'])): ?>
                                        <button type="button" class="btn btn-xs btn-outline-success rounded-pill px-3 py-1" onclick="showImageModal('/jodohtani/uploads/reports/<?= $rep['bukti_terlapor'] ?>', 'Bukti Banding Terlapor')">
                                            <i class="fas fa-image me-1"></i> Lihat Bukti Sanggahan
                                        </button>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div class="alert alert-warning py-2 px-3 small mb-2">
                                        <i class="fas fa-clock me-1"></i> Belum ada sanggahan dari pihak terlapor.
                                    </div>
                                    
                                    <!-- Jika user saat ini adalah terlapor, tampilkan tombol ajukan banding -->
                                    <?php if ($user_id != $rep['reporter_id']): ?>
                                        <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold" data-bs-toggle="modal" data-bs-target="#modalAppealDispute-<?= $rep['id'] ?>">
                                            <i class="fas fa-reply me-1"></i> Ajukan Tanggapan & Banding
                                        </button>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- ================= KEPUTUSAN MUTLAK ADMINISTRATOR ================= -->
                    <?php if (!empty($rep['keputusan_admin']) || !empty($rep['catatan_keputusan_admin'])): ?>
                        <div class="tribunal-verdict-box mb-3">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <h6 class="fw-bold text-success mb-0">
                                    <i class="fas fa-stamp text-success me-2 fs-5"></i> SURAT KEPUTUSAN MUTLAK ADMINISTRATOR
                                </h6>
                                <span class="badge bg-success text-white rounded-pill px-3 py-1">Mengikat Kedua Pihak</span>
                            </div>
                            
                            <div class="row g-2 small mb-2">
                                <div class="col-md-6">
                                    <span class="text-muted d-block">Amar Putusan Admin:</span>
                                    <strong class="text-dark fs-6"><?= strtoupper(str_replace('_', ' ', $rep['keputusan_admin'])) ?></strong>
                                </div>
                                <div class="col-md-6">
                                    <span class="text-muted d-block">Nominal Penetapan:</span>
                                    <strong class="text-success fs-6"><?= format_rupiah($rep['nominal_keputusan'] ?? $trx['total_harga']) ?></strong>
                                </div>
                            </div>
                            
                            <div class="p-3 bg-white rounded-3 border">
                                <span class="text-muted small d-block mb-1">Pertimbangan & Keputusan Resmi:</span>
                                <p class="mb-0 text-dark small fw-semibold"><?= nl2br(htmlspecialchars($rep['catatan_keputusan_admin'])) ?></p>
                            </div>
                            <div class="mt-2 text-end text-muted" style="font-size: 0.72rem;">
                                Ditetapkan pada: <?= !empty($rep['tgl_keputusan']) ? date('d F Y, H:i', strtotime($rep['tgl_keputusan'])) : '-' ?> WIB
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Percakapan Mediasi Sengketa (Dispute Thread) -->
                    <?php
                    $stmt_msg = $pdo->prepare("SELECT m.*, u.nama_lengkap FROM dispute_messages m JOIN users u ON m.sender_id = u.id WHERE m.report_id = ? ORDER BY m.created_at ASC");
                    $stmt_msg->execute([$rep['id']]);
                    $messages = $stmt_msg->fetchAll();
                    ?>
                    
                    <div class="mt-3 pt-3 border-top">
                        <span class="fw-bold text-dark small d-block mb-2"><i class="fas fa-comments text-primary me-1"></i> Ruang Diskusi & Mediasi:</span>
                        
                        <div class="p-3 bg-white rounded-4 border mb-3" style="max-height: 280px; overflow-y: auto;">
                            <?php if (empty($messages)): ?>
                                <p class="text-muted small text-center my-3">Belum ada percakapan mediasi.</p>
                            <?php else: ?>
                                <?php foreach ($messages as $msg): ?>
                                    <div class="dispute-bubble <?= $msg['sender_role'] ?> p-2.5 mb-2 rounded-3 border">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <strong class="small text-dark"><?= htmlspecialchars($msg['nama_lengkap']) ?> (<?= ucfirst($msg['sender_role']) ?>)</strong>
                                            <span class="text-muted" style="font-size: 0.68rem;"><?= date('d/m H:i', strtotime($msg['created_at'])) ?></span>
                                        </div>
                                        <p class="small mb-1 text-dark"><?= nl2br(htmlspecialchars($msg['pesan'])) ?></p>
                                        <?php if (!empty($msg['lampiran_foto'])): ?>
                                            <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill py-0.5" onclick="showImageModal('/jodohtani/uploads/reports/<?= $msg['lampiran_foto'] ?>', 'Lampiran')">
                                                <i class="fas fa-paperclip me-1"></i> Lihat Lampiran
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <!-- Form Balas Diskusi -->
                        <?php if ($rep['status'] != 'resolved'): ?>
                        <form method="POST" action="" enctype="multipart/form-data" class="d-flex gap-2">
                            <input type="hidden" name="action" value="send_dispute_message">
                            <input type="hidden" name="report_id" value="<?= $rep['id'] ?>">
                            <input type="text" name="pesan" class="form-control form-control-sm rounded-pill px-3" placeholder="Ketik pesan mediasi / klarifikasi..." required>
                            <input type="file" name="lampiran" class="form-control form-control-sm rounded-pill" style="max-width: 160px;" accept="image/*">
                            <button type="submit" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold">
                                <i class="fas fa-paper-plane"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>

                </div>

                <!-- Modal Form Pengajuan Banding Terlapor -->
                <div class="modal fade" id="modalAppealDispute-<?= $rep['id'] ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content border-0 shadow-lg rounded-4">
                            <div class="modal-header bg-primary text-white">
                                <h6 class="modal-title fw-bold text-white"><i class="fas fa-reply me-1"></i> Form Sanggahan & Banding Sengketa</h6>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <form method="POST" action="" enctype="multipart/form-data">
                                <input type="hidden" name="action" value="submit_dispute_appeal">
                                <input type="hidden" name="report_id" value="<?= $rep['id'] ?>">
                                
                                <div class="modal-body p-4">
                                    <div class="mb-3">
                                        <label class="form-label fw-bold small">Sanggahan & Argumen Pembelaan Anda <span class="text-danger">*</span></label>
                                        <textarea name="tanggapan_terlapor" class="form-control" rows="4" placeholder="Jelaskan kronologi dari sisi Anda, bukti penimbangan, kondisi saat dikemas..." required></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label fw-bold small">Lampirkan Foto / Bukti Pembelaan</label>
                                        <input type="file" name="bukti_terlapor" class="form-control" accept="image/*,application/pdf">
                                    </div>
                                </div>
                                <div class="modal-footer bg-light">
                                    <button type="button" class="btn btn-light rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                                    <button type="submit" class="btn btn-primary fw-bold rounded-pill px-4">Kirim Banding</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- ================= 3. INFORMASI PESANAN & PEMBAYARAN ================= -->
        <div class="row g-4">
            
            <!-- Kolom Kiri: Detail Produk & Pembayaran -->
            <div class="col-lg-7">
                
                <!-- Rincian Produk -->
                <div class="card shadow-sm border-0 rounded-4 p-4 mb-4">
                    <h5 class="fw-bold text-dark mb-3"><i class="fas fa-box-open text-success me-2"></i>Rincian Komoditas Panen</h5>
                    
                    <div class="d-flex align-items-center gap-3 p-3 bg-light rounded-4 border mb-3">
                        <img src="<?= $trx['foto'] ? '/jodohtani/uploads/products/'.$trx['foto'] : 'https://images.unsplash.com/photo-1542838132-92c53300491e?auto=format&fit=crop&w=200&q=80' ?>" 
                             class="rounded-3 border" style="width: 80px; height: 80px; object-fit: cover;" alt="<?= htmlspecialchars($trx['nama_produk']) ?>">
                        <div class="flex-grow-1">
                            <h5 class="fw-bold text-dark mb-1"><?= htmlspecialchars($trx['nama_produk']) ?></h5>
                            <span class="text-muted small d-block">Volume Panen: <strong><?= number_format($trx['jumlah'], 0, ',', '.') ?> <?= htmlspecialchars($trx['satuan']) ?></strong></span>
                            <span class="text-muted small">Harga Pemenang Lelang: <?= format_rupiah($trx['total_harga']) ?></span>
                        </div>
                    </div>

                    <div class="p-3 bg-light rounded-4 border mb-3">
                        <div class="d-flex justify-content-between small text-muted mb-1.5">
                            <span>Harga Komoditas Panen:</span>
                            <strong class="text-dark"><?= format_rupiah($trx['harga_produk'] > 0 ? $trx['harga_produk'] : $trx['total_harga']) ?></strong>
                        </div>
                        <div class="d-flex justify-content-between small text-muted mb-1.5">
                            <span>Ongkos Kirim (<?= get_shipping_method_label($trx['metode_pengiriman'] ?? 'kargo_jtr') ?>):</span>
                            <strong class="text-success"><?= $trx['ongkos_kirim'] > 0 ? ('+ ' . format_rupiah($trx['ongkos_kirim'])) : 'Rp 0 (Ambil di Kebun)' ?></strong>
                        </div>
                        <?php if (!empty($trx['jarak_km'])): ?>
                            <div class="text-muted small mb-2" style="font-size: 0.72rem;">
                                <i class="fas fa-route me-1 text-primary"></i> Estimasi Jarak Pengiriman: <strong><?= number_format($trx['jarak_km'], 1) ?> KM</strong> (Kebun Petani ➔ Alamat Pembeli)
                            </div>
                        <?php endif; ?>
                        <hr class="my-2 border-dashed">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold text-dark fs-6">Total Tagihan (Beban Pembeli):</span>
                            <h4 class="fw-bold text-success mb-0"><?= format_rupiah($trx['total_harga']) ?></h4>
                        </div>
                    </div>
                </div>

                <!-- ================= 2. REKENING BERSAMA (ESCROW VAULT) JODOHTANI ================= -->
                <div class="card shadow-sm border-0 rounded-4 p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <h5 class="fw-bold text-dark mb-0">
                            <i class="fas fa-shield-alt text-success me-2"></i>Rekening Bersama (Escrow Vault)
                        </h5>
                        <?php
                        $escrow_badge = 'bg-warning text-dark';
                        $escrow_label = 'Menunggu Pembayaran';
                        $esc_st = $trx['escrow_status'] ?? 'unpaid';
                        if ($esc_st == 'held_in_escrow') { $escrow_badge = 'bg-primary text-white'; $escrow_label = '🛡️ Dana Terkunci Aman di Rekber'; }
                        elseif ($esc_st == 'released_to_seller') { $escrow_badge = 'bg-success text-white'; $escrow_label = '✅ Dana Telah Dicairkan ke Petani'; }
                        elseif ($esc_st == 'refunded_to_buyer') { $escrow_badge = 'bg-danger text-white'; $escrow_label = '↩️ Dana Dikembalikan ke Pembeli'; }
                        ?>
                        <span class="badge <?= $escrow_badge ?> rounded-pill px-3 py-1.5 fw-bold small"><?= $escrow_label ?></span>
                    </div>

                    <!-- Informasi Jaminan Escrow -->
                    <div class="p-3 bg-light rounded-4 border mb-4">
                        <div class="d-flex align-items-start gap-2 mb-2">
                            <i class="fas fa-circle-info text-primary fs-5 mt-0.5"></i>
                            <div class="small text-muted" style="line-height: 1.5;">
                                <strong class="text-dark d-block mb-0.5">Perantara Pembayaran Aman (Escrow Website):</strong>
                                Pembayaran ditampung di Rekening Bersama resmi JodohTani. Dana <strong>TIDAK AKAN</strong> langsung masuk ke rekening petani sebelum barang pesanan sampai di tangan pembeli dengan baik.
                            </div>
                        </div>

                        <!-- Data Rekening Escrow Penampung -->
                        <div class="p-3 bg-white rounded-3 border mt-3">
                            <span class="text-muted small d-block mb-1">Rekening Penampung Resmi JodohTani (Rekber):</span>
                            <div class="row g-2 small">
                                <div class="col-md-6">
                                    <span class="text-muted d-block">Bank Rekber:</span>
                                    <strong class="text-dark"><?= htmlspecialchars($trx['escrow_bank_name'] ?: 'Bank Mandiri (Rekber JodohTani)') ?></strong>
                                </div>
                                <div class="col-md-6">
                                    <span class="text-muted d-block">Nomor Rekening Rekber:</span>
                                    <strong class="text-primary fs-6 font-monospace"><?= htmlspecialchars($trx['escrow_account_number'] ?: '131-00-8899221-7') ?></strong>
                                </div>
                                <div class="col-12 mt-1">
                                    <span class="text-muted d-block">Atas Nama Rekber:</span>
                                    <strong class="text-dark"><?= htmlspecialchars($trx['escrow_account_holder'] ?: 'PT JODOH TANI INDONESIA (ESCROW VAULT)') ?></strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- KONDISI 1: Pembeli Belum Bayar -->
                    <?php if ($user_role == 'pembeli' && $trx['status'] == 'pending'): ?>
                        <form method="POST" action="" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="submit_payment">
                            <div class="mb-3">
                                <label class="form-label fw-bold small">Metode Transfer ke Rekber JodohTani <span class="text-danger">*</span></label>
                                <select name="metode_pembayaran" class="form-select" required>
                                    <option value="Transfer Bank Mandiri (Rekber)">Transfer Bank Mandiri (Rekber)</option>
                                    <option value="Transfer Bank BCA (Rekber)">Transfer Bank BCA (Rekber)</option>
                                    <option value="Transfer Bank BRI (Rekber)">Transfer Bank BRI (Rekber)</option>
                                    <option value="QRIS Escrow JodohTani">QRIS Escrow JodohTani (Instan)</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold small">Unggah Foto Bukti Transfer ke Rekber <span class="text-danger">*</span></label>
                                <input type="file" name="bukti_transfer" class="form-control" accept="image/*,application/pdf" data-preview="payPreview" required>
                                <img id="payPreview" class="image-preview-box mt-2" style="max-height: 140px; display: none;" alt="Pratinjau Bukti">
                            </div>
                            <button type="submit" class="btn btn-success fw-bold rounded-pill px-5 py-2.5 w-100 shadow-sm">
                                <i class="fas fa-lock me-1"></i> Bayar & Kunci Dana di Rekber JodohTani
                            </button>
                        </form>

                    <!-- KONDISI 2: Menunggu Verifikasi Admin / Penjual -->
                    <?php elseif ($trx['status'] == 'waiting_verification'): ?>
                        <div class="alert alert-info small mb-3">
                            <i class="fas fa-clock me-1"></i> Bukti transfer ke Rekber telah diunggah. Menunggu konfirmasi masuknya mutasi dana.
                        </div>
                        <?php if (!empty($trx['bukti_transfer'])): ?>
                            <div class="mb-3 text-center">
                                <button type="button" class="btn btn-outline-primary rounded-pill btn-sm px-4" onclick="showImageModal('/jodohtani/uploads/payments/<?= $trx['bukti_transfer'] ?>', 'Bukti Transfer Rekber')">
                                    <i class="fas fa-file-invoice-dollar me-1"></i> Lihat Bukti Transfer Rekber
                                </button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($user_role == 'petani' || $user_role == 'admin'): ?>
                            <form method="POST" action="" class="d-flex gap-2">
                                <input type="hidden" name="action" value="verify_payment">
                                <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold w-100">
                                    <i class="fas fa-check-circle me-1"></i> Konfirmasi Dana Masuk di Rekber
                                </button>
                            </form>
                        <?php endif; ?>

                    <!-- KONDISI 3: Dana Terkunci di Rekber (Barang Sedang Dikirim) -->
                    <?php elseif (in_array($trx['status'], ['confirmed', 'processing'])): ?>
                        <div class="p-3 bg-primary bg-opacity-10 rounded-3 border border-primary border-opacity-25 mb-3">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <i class="fas fa-vault text-primary fs-5"></i>
                                <strong class="text-primary">Dana Terkunci Aman di Rekber Website</strong>
                            </div>
                            <p class="small text-muted mb-0">
                                Dana pembeli sebesar <strong><?= format_rupiah($trx['total_harga']) ?></strong> telah ditampung dan dijamin aman di Rekber JodohTani. Petani dipersilakan mengantar/mengirim pesanan tanpa khawatir gagal bayar.
                            </p>
                        </div>

                        <!-- Tombol Konfirmasi Penerimaan & Pelepasan Dana untuk Pembeli -->
                        <?php if ($user_role == 'pembeli' || $user_role == 'admin'): ?>
                            <div class="p-3 bg-light rounded-4 border text-center">
                                <span class="d-block text-muted small mb-2">Apakah komoditas panen telah sampai dan sesuai?</span>
                                <form method="POST" action="" onsubmit="return confirm('Konfirmasi penerimaan barang dan lepaskan dana ke rekening petani? Tindakan ini akan langsung mencairkan dana ke rekening penjual.');">
                                    <input type="hidden" name="action" value="release_escrow">
                                    <button type="submit" class="btn btn-success btn-lg fw-bold rounded-pill px-4 py-2.5 w-100 shadow-sm">
                                        <i class="fas fa-key me-2"></i> Konfirmasi Barang Sampai & Lepaskan Dana ke Petani
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>

                    <!-- KONDISI 4: Dana Telah Dicairkan ke Petani (Transaksi Selesai) -->
                    <?php elseif ($trx['status'] == 'completed'): ?>
                        <div class="p-3 bg-success bg-opacity-10 rounded-4 border border-success border-opacity-25 mb-2">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <i class="fas fa-circle-check text-success fs-4"></i>
                                <strong class="text-success fs-6">Sertifikat Pencairan Dana Rekber Resmi (Payout Certificate)</strong>
                            </div>
                            <div class="p-3 bg-white rounded-3 border small">
                                <div class="row g-2">
                                    <div class="col-6">
                                        <span class="text-muted d-block">Bank Tujuan Pencairan:</span>
                                        <strong><?= htmlspecialchars($trx['nama_bank'] ?: 'Bank Petani') ?></strong>
                                    </div>
                                    <div class="col-6">
                                        <span class="text-muted d-block">Nomor Rekening Petani:</span>
                                        <strong class="text-success font-monospace fs-6"><?= htmlspecialchars($trx['no_rekening'] ?: '-') ?></strong>
                                    </div>
                                    <div class="col-6">
                                        <span class="text-muted d-block">Penerima Dana:</span>
                                        <strong><?= htmlspecialchars($trx['atas_nama_rekening'] ?: $trx['penjual']) ?></strong>
                                    </div>
                                    <div class="col-6">
                                        <span class="text-muted d-block">Nominal Dicairkan:</span>
                                        <strong class="text-success fs-6"><?= format_rupiah($trx['total_harga']) ?></strong>
                                    </div>
                                </div>
                                <div class="mt-2 pt-2 border-top text-muted" style="font-size: 0.7rem;">
                                    <i class="fas fa-clock me-1"></i> Waktu Pelepasan Dana: <?= !empty($trx['escrow_released_at']) ? date('d F Y, H:i', strtotime($trx['escrow_released_at'])) : date('d F Y, H:i', strtotime($trx['updated_at'])) ?> WIB
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>
            </div>

            <!-- Kolom Kanan: Alamat Tujuan & Kontak Pihak -->
            <div class="col-lg-5">
                
                <!-- Alamat Tujuan Pengiriman -->
                <div class="card shadow-sm border-0 rounded-4 p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="fw-bold text-dark mb-0"><i class="fas fa-location-dot text-danger me-2"></i>Alamat Tujuan Pengiriman</h6>
                        <?php if ($user_role == 'pembeli' && $trx['status'] != 'completed'): ?>
                            <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-2.5" data-bs-toggle="modal" data-bs-target="#modalEditAddress">
                                <i class="fas fa-edit me-1"></i> Ubah
                            </button>
                        <?php endif; ?>
                    </div>

                    <?php
                    $display_address = !empty($trx['alamat_pengiriman']) ? $trx['alamat_pengiriman'] : $trx['alamat_pembeli'];
                    ?>

                    <div class="p-3 bg-light rounded-3 border small">
                        <strong class="d-block text-dark mb-1"><?= htmlspecialchars($trx['pembeli']) ?></strong>
                        <p class="text-muted mb-2"><?= nl2br(htmlspecialchars($display_address ?: 'Alamat belum diatur')) ?></p>
                        
                        <?php if (!empty($trx['kode_pos_pembeli'])): ?>
                            <span class="badge bg-white text-muted border me-1">Kode Pos: <?= htmlspecialchars($trx['kode_pos_pembeli']) ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if ($user_role == 'petani'): ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill w-100 mt-2" onclick="navigator.clipboard.writeText('<?= htmlspecialchars(addslashes($display_address)) ?>'); alert('Alamat pengiriman berhasil disalin!');">
                            <i class="fas fa-copy me-1"></i> Salin Alamat Pengiriman
                        </button>
                    <?php endif; ?>
                </div>

                <!-- Kontak Pihak Transaksi -->
                <div class="card shadow-sm border-0 rounded-4 p-4 mb-4">
                    <h6 class="fw-bold text-dark mb-3"><i class="fas fa-address-book text-primary me-2"></i>Kontak Pihak Terkait</h6>
                    
                    <div class="d-flex align-items-center justify-content-between p-2.5 bg-light rounded-3 border mb-2">
                        <div>
                            <span class="text-muted small d-block">Petani (Penjual):</span>
                            <strong class="text-dark small"><?= htmlspecialchars($trx['penjual']) ?></strong>
                        </div>
                        <?php if (!empty($trx['hp_penjual'])): ?>
                            <a href="https://wa.me/<?= preg_replace('/[^0-9]/', '', $trx['hp_penjual']) ?>?text=Halo%20Pak%20<?= urlencode($trx['penjual']) ?>,%20mengenai%20pesanan%20lelang%20TRX-<?= $trx['id'] ?>" target="_blank" class="btn btn-xs btn-success rounded-pill px-3 py-1 fw-bold">
                                <i class="fab fa-whatsapp me-1"></i> WA
                            </a>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex align-items-center justify-content-between p-2.5 bg-light rounded-3 border">
                        <div>
                            <span class="text-muted small d-block">Pembeli:</span>
                            <strong class="text-dark small"><?= htmlspecialchars($trx['pembeli']) ?></strong>
                        </div>
                        <?php if (!empty($trx['hp_pembeli'])): ?>
                            <a href="https://wa.me/<?= preg_replace('/[^0-9]/', '', $trx['hp_pembeli']) ?>?text=Halo%20Kak%20<?= urlencode($trx['pembeli']) ?>,%20mengenai%20pesanan%20hasil%20tani%20TRX-<?= $trx['id'] ?>" target="_blank" class="btn btn-xs btn-success rounded-pill px-3 py-1 fw-bold">
                                <i class="fab fa-whatsapp me-1"></i> WA
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        </div>

        </main>
    </div>
</div>

<!-- ================= MODAL UPDATE PENGIRIMAN (PETANI) ================= -->
<div class="modal fade" id="modalUpdateShipment" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-success text-white">
                <h6 class="modal-title fw-bold text-white"><i class="fas fa-truck-fast me-2"></i> Update Status & Resi Pengiriman</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="update_shipment">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-bold small">Ekspedisi / Armada Pengiriman <span class="text-danger">*</span></label>
                        <select name="ekspedisi" class="form-select" required>
                            <option value="J&T Cargo" <?= $trx['ekspedisi'] == 'J&T Cargo' ? 'selected' : '' ?>>J&T Cargo / Express</option>
                            <option value="SiCepat Gokil" <?= $trx['ekspedisi'] == 'SiCepat Gokil' ? 'selected' : '' ?>>SiCepat Cargo (Gokil)</option>
                            <option value="JNE Trucking (JTR)" <?= $trx['ekspedisi'] == 'JNE Trucking (JTR)' ? 'selected' : '' ?>>JNE Trucking (JTR)</option>
                            <option value="Armada Truk Petani Sendiri" <?= $trx['ekspedisi'] == 'Armada Truk Petani Sendiri' ? 'selected' : '' ?>>Armada Truk Petani Sendiri</option>
                            <option value="Lalamove / Deliveree" <?= $trx['ekspedisi'] == 'Lalamove / Deliveree' ? 'selected' : '' ?>>Lalamove / Deliveree</option>
                            <option value="Ambil Langsung di Kebun" <?= $trx['ekspedisi'] == 'Ambil Langsung di Kebun' ? 'selected' : '' ?>>Ambil Langsung di Kebun (Self Pickup)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Nomor Resi / No. Plat Truk / Surat Jalan</label>
                        <input type="text" name="no_resi" class="form-control font-monospace" placeholder="Contoh: JT889102931 / D 1234 ABC" value="<?= htmlspecialchars($trx['no_resi'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Status Tahapan Pengiriman <span class="text-danger">*</span></label>
                        <select name="status_pengiriman" class="form-select" required>
                            <option value="sedang_dikemas" <?= $trx['status_pengiriman'] == 'sedang_dikemas' ? 'selected' : '' ?>>1. Sedang Dikemas & Disortir di Kebun</option>
                            <option value="dalam_perjalanan" <?= $trx['status_pengiriman'] == 'dalam_perjalanan' ? 'selected' : '' ?>>2. Diserahkan ke Kurir / Truk Berangkat</option>
                            <option value="sedang_diantar" <?= $trx['status_pengiriman'] == 'sedang_diantar' ? 'selected' : '' ?>>3. Kurir Sedang Mengantar ke Alamat</option>
                            <option value="sampai_tujuan" <?= $trx['status_pengiriman'] == 'sampai_tujuan' ? 'selected' : '' ?>>4. Telah Tiba & Diterima Pembeli</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Estimasi Tanggal Tiba</label>
                        <input type="date" name="estimasi_tiba" class="form-control" value="<?= htmlspecialchars($trx['estimasi_tiba'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Catatan Checkpoint Lokasi / Supir</label>
                        <textarea name="catatan_checkpoint" class="form-control" rows="2" placeholder="Contoh: Muatan 2 ton telah meluncur dari Cisarua menuju Jakarta via Tol Jagorawi"></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-light rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success fw-bold rounded-pill px-4">Simpan & Perbarui</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ================= MODAL LAPOR KENDALA SENGKETA (PEMBELI/PETANI) ================= -->
<div class="modal fade" id="modalReportIssue" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-danger text-white">
                <h6 class="modal-title fw-bold text-white"><i class="fas fa-shield-alt me-2"></i> Ajukan Laporan Kendala & Sengketa</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="action" value="submit_dispute_report">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-bold small">Kategori Kendala <span class="text-danger">*</span></label>
                        <select name="kategori_kendala" class="form-select" required>
                            <option value="Kualitas Hasil Panen Tidak Sesuai / Busuk">Kualitas Hasil Panen Tidak Sesuai / Busuk</option>
                            <option value="Jumlah / Timbangan Tani Kurang">Jumlah / Timbangan Tani Kurang</option>
                            <option value="Pengiriman Terlambat / Barang Rusak di Jalan">Pengiriman Terlambat / Barang Rusak di Jalan</option>
                            <option value="Kendala Verifikasi Pembayaran">Kendala Verifikasi Pembayaran</option>
                            <option value="Lainnya">Lainnya</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Tuntutan Penyelesaian <span class="text-danger">*</span></label>
                        <select name="tuntutan" class="form-select" required>
                            <option value="refund_penuh">Pengembalian Dana Penuh (100% Full Refund)</option>
                            <option value="refund_sebagian">Pengembalian Dana Sebagian (Partial Refund)</option>
                            <option value="ganti_barang">Kirim Ulang / Penggantian Barang Panen</option>
                            <option value="lepas_dana">Pelepasan Dana ke Petani (Release Funds)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Nominal Tuntutan (Rp)</label>
                        <input type="number" step="any" name="nominal_tuntutan" class="form-control font-monospace" value="<?= $trx['total_harga'] ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Penjelasan Kronologi Masalah <span class="text-danger">*</span></label>
                        <textarea name="deskripsi_kendala" class="form-control" rows="3" placeholder="Jelaskan secara detail kondisi barang saat diterima, kekurangan timbangan..." required></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Lampirkan Bukti Foto / Video</label>
                        <input type="file" name="bukti_foto" class="form-control" accept="image/*,application/pdf">
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-light rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger fw-bold rounded-pill px-4">Kirim Laporan Resmi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ================= MODAL EDIT ALAMAT PENGIRIMAN ================= -->
<div class="modal fade" id="modalEditAddress" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-primary text-white">
                <h6 class="modal-title fw-bold text-white"><i class="fas fa-location-dot me-2"></i> Tentukan Alamat Pengiriman</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="update_shipping_address">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-bold small">Alamat Lengkap Pengiriman <span class="text-danger">*</span></label>
                        <textarea name="alamat_pengiriman" class="form-control" rows="3" placeholder="Jl. Raya Pertanian No. 12, RT 01/RW 02..." required><?= htmlspecialchars($display_address) ?></textarea>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="save_as_default" value="1" id="saveDefCheck" checked>
                        <label class="form-check-label small" for="saveDefCheck">
                            Simpan sebagai alamat default di profil akun saya
                        </label>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-light rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary fw-bold rounded-pill px-4">Simpan Alamat</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
