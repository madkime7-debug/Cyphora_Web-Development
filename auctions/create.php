<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

require_role('petani');
$user_id = get_current_user_id();
$product_id = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;

// Ambil daftar produk yang berstatus 'tersedia' milik petani ini
$stmt_available = $pdo->prepare("SELECT * FROM products WHERE seller_id = ? AND status = 'tersedia' ORDER BY id DESC");
$stmt_available->execute([$user_id]);
$available_products = $stmt_available->fetchAll();

$selected_product = null;
if ($product_id > 0) {
    foreach ($available_products as $p) {
        if ($p['id'] == $product_id) {
            $selected_product = $p;
            break;
        }
    }
}
if (!$selected_product && !empty($available_products)) {
    $selected_product = $available_products[0];
    $product_id = $selected_product['id'];
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $target_pid = (int)($_POST['product_id'] ?? $product_id);
    $durasi_jam = (int)($_POST['durasi_jam'] ?? 24);
    $harga_buka = (float)($_POST['harga_awal'] ?? ($selected_product['harga_awal'] ?? 100000));
    $min_increment = (float)($_POST['kelipatan_bid'] ?? 10000);

    if ($target_pid <= 0) {
        $error = "Pilih komoditas dari inventaris Anda terlebih dahulu.";
    } elseif ($durasi_jam <= 0) {
        $error = "Durasi lelang minimal 1 jam.";
    } elseif ($harga_buka <= 0) {
        $error = "Harga pembukaan lelang harus lebih dari Rp 0.";
    } else {
        $tanggal_mulai = date('Y-m-d H:i:s');
        $tanggal_selesai = date('Y-m-d H:i:s', strtotime("+$durasi_jam hours"));
        
        try {
            $pdo->beginTransaction();
            
            // Buat lelang baru
            $stmt = $pdo->prepare("INSERT INTO auctions (product_id, seller_id, harga_awal, kelipatan_bid, tanggal_mulai, tanggal_selesai, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$target_pid, $user_id, $harga_buka, $min_increment, $tanggal_mulai, $tanggal_selesai]);
            
            // Update status produk
            $stmt2 = $pdo->prepare("UPDATE products SET status = 'lelang' WHERE id = ?");
            $stmt2->execute([$target_pid]);
            
            $pdo->commit();
            set_flash_message('success', 'Sesi lelang berhasil diterbitkan dan sekarang aktif di bursa lelang JodohTani!');
            redirect('/jodohtani/auctions/index.php?my=1');
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "Terjadi kesalahan sistem saat membuat lelang.";
            error_log($e->getMessage());
        }
    }
}

$active_menu = 'create_auction';
$page_title = "Buat Lelang Baru - Agro-Management";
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

            <!-- Page Title -->
            <div class="mb-4">
                <h1 class="h2 fw-bold text-dark mb-1">Buat Lelang Baru</h1>
                <p class="text-muted small mb-0">Lengkapi informasi di bawah ini untuk memulai lelang komoditas Anda.</p>
            </div>

            <!-- Step Indicator (Figma Style) -->
            <div class="d-flex justify-content-center align-items-center gap-3 mb-4 py-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="rounded-circle bg-dark text-white d-inline-flex align-items-center justify-content-center fw-bold" style="width: 28px; height: 28px; font-size: 0.8rem;">1</span>
                    <span class="small fw-bold text-dark">Detail Komoditas</span>
                </div>
                <div style="width: 40px; height: 2px; background: #cbd5e1;"></div>
                <div class="d-flex align-items-center gap-2">
                    <span class="rounded-circle bg-light border text-muted d-inline-flex align-items-center justify-content-center fw-bold" style="width: 28px; height: 28px; font-size: 0.8rem;">2</span>
                    <span class="small text-muted">Harga & Waktu</span>
                </div>
                <div style="width: 40px; height: 2px; background: #cbd5e1;"></div>
                <div class="d-flex align-items-center gap-2">
                    <span class="rounded-circle bg-light border text-muted d-inline-flex align-items-center justify-content-center fw-bold" style="width: 28px; height: 28px; font-size: 0.8rem;">3</span>
                    <span class="small text-muted">Konfirmasi</span>
                </div>
            </div>

            <?php display_flash_message(); ?>
            <?php if($error): ?>
                <div class="alert alert-danger rounded-3 mb-4"><?= $error ?></div>
            <?php endif; ?>

            <?php if (empty($available_products)): ?>
                <div class="card-figma text-center py-5">
                    <i class="fas fa-box-open fa-3x text-muted opacity-50 mb-3 d-block"></i>
                    <h5 class="fw-bold text-dark mb-1">Semua Komoditas Anda Sedang Dilelang / Belum Ada</h5>
                    <p class="text-muted small mb-3">Tambahkan produk komoditas panen terlebih dahulu ke inventaris Anda.</p>
                    <a href="/jodohtani/products/create.php" class="btn btn-forest rounded-pill px-4">
                        + Tambah Komoditas Baru
                    </a>
                </div>
            <?php else: ?>
                <div class="card-figma col-lg-9 mx-auto p-4 p-md-5">
                    
                    <form method="POST" action="">
                        
                        <!-- 1. Pilih Komoditas -->
                        <div class="mb-4">
                            <h3 class="h6 fw-bold text-dark mb-3">Pilih Komoditas</h3>
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label class="form-label small fw-bold text-muted">Komoditas Anda <span class="text-danger">*</span></label>
                                    <select name="product_id" id="productSelector" class="form-select border-subtle" style="height: 44px; font-size: 0.88rem;" required>
                                        <?php foreach ($available_products as $ap): ?>
                                            <option value="<?= $ap['id'] ?>" data-qty="<?= $ap['jumlah'] ?>" data-unit="<?= $ap['satuan'] ?>" data-price="<?= $ap['harga_awal'] ?>" <?= ($ap['id'] == $product_id) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($ap['nama_produk']) ?> (Stok: <?= number_format($ap['jumlah'], 0, ',', '.') ?> <?= $ap['satuan'] ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-muted">Kuantitas</label>
                                    <div class="input-group" style="height: 44px;">
                                        <input type="text" id="qtyDisplay" class="form-control bg-light" value="<?= number_format($selected_product['jumlah'] ?? 0, 0, ',', '.') ?>" readonly>
                                        <span class="input-group-text bg-light small" id="unitDisplay"><?= htmlspecialchars($selected_product['satuan'] ?? 'Kg') ?></span>
                                    </div>
                                    <small class="text-muted" style="font-size: 0.72rem;">Tersedia di gudang</small>
                                </div>
                            </div>
                        </div>

                        <!-- Insight Pasar Alert (Figma Style) -->
                        <div class="p-3 rounded-3 bg-warning bg-opacity-10 border border-warning border-opacity-25 d-flex align-items-start gap-2.5 mb-4">
                            <i class="fas fa-info-circle text-warning fs-5 mt-0.5"></i>
                            <div>
                                <strong class="small fw-bold text-dark d-block">Insight Pasar Saat Ini</strong>
                                <small class="text-muted" style="font-size: 0.78rem; line-height: 1.5;">
                                    Harga rata-rata komoditas ini bulan ini berada di level stabil dengan permintaan pasar yang tinggi. Tentukan harga pembukaan yang wajar untuk menarik penawar awal.
                                </small>
                            </div>
                        </div>

                        <!-- 2. Pengaturan Harga -->
                        <div class="mb-4">
                            <h3 class="h6 fw-bold text-dark mb-3">Pengaturan Harga</h3>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted">Harga Awal / Pembukaan <span class="text-danger">*</span></label>
                                    <div class="input-group" style="height: 44px;">
                                        <span class="input-group-text bg-light small">Rp</span>
                                        <input type="number" name="harga_awal" id="hargaAwalInput" class="form-control" value="<?= (int)($selected_product['harga_awal'] ?? 100000) ?>" min="1000" step="1000" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted">Minimum Kenaikan Bid (Kelipatan) <span class="text-danger">*</span></label>
                                    <select name="kelipatan_bid" class="form-select border-subtle" style="height: 44px; font-size: 0.88rem;">
                                        <option value="1000">Rp 1.000</option>
                                        <option value="5000">Rp 5.000</option>
                                        <option value="10000" selected>Rp 10.000</option>
                                        <option value="25000">Rp 25.000</option>
                                        <option value="50000">Rp 50.000</option>
                                        <option value="100000">Rp 100.000</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- 3. Jadwal Pelaksanaan -->
                        <div class="mb-4">
                            <h3 class="h6 fw-bold text-dark mb-3">Jadwal Pelaksanaan</h3>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted">Waktu Mulai Lelang</label>
                                    <input type="text" class="form-control bg-light" style="height: 44px;" value="<?= date('d M Y, H:i') ?> WIB (Langsung aktif)" readonly>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted">Durasi Lelang <span class="text-danger">*</span></label>
                                    <select name="durasi_jam" class="form-select border-subtle" style="height: 44px; font-size: 0.88rem;">
                                        <option value="12">12 Jam</option>
                                        <option value="24" selected>24 Jam (1 Hari)</option>
                                        <option value="48">48 Jam (2 Hari)</option>
                                        <option value="72">72 Jam (3 Hari)</option>
                                        <option value="168">168 Jam (7 Hari)</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <hr class="my-4 text-muted">

                        <!-- Action Buttons -->
                        <div class="d-flex justify-content-between align-items-center">
                            <a href="/jodohtani/products/index.php" class="text-muted small fw-bold text-decoration-none">
                                Batal
                            </a>
                            <button type="submit" class="btn btn-forest py-2.5 px-4">
                                Terbitkan Sesi Lelang <i class="fas fa-arrow-right ms-1"></i>
                            </button>
                        </div>

                    </form>

                </div>
            <?php endif; ?>

        </main>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const sel = document.getElementById('productSelector');
    const qtyDisp = document.getElementById('qtyDisplay');
    const unitDisp = document.getElementById('unitDisplay');
    const priceDisp = document.getElementById('hargaAwalInput');

    if (sel) {
        sel.addEventListener('change', function() {
            const opt = this.options[this.selectedIndex];
            if (opt) {
                if (qtyDisp) qtyDisp.value = Number(opt.getAttribute('data-qty')).toLocaleString('id-ID');
                if (unitDisp) unitDisp.textContent = opt.getAttribute('data-unit');
                if (priceDisp) priceDisp.value = opt.getAttribute('data-price');
            }
        });
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>
