<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Otomatisasi penyelesaian lelang kedaluwarsa & pembuatan transaksi
process_expired_auctions($pdo);

// Ambil detail lelang + data lahan kebun asal
$stmt = $pdo->prepare("SELECT a.*, p.nama_produk, p.deskripsi, p.foto, p.jumlah, p.satuan, p.lokasi, p.farmland_id,
                              c.nama_kategori, u.nama_lengkap as nama_petani, u.no_hp as hp_petani, u.status_verifikasi, u.foto_profil as avatar_petani,
                              fl.id as fl_id, fl.nama_lahan, fl.luas_lahan, fl.satuan_luas, fl.status_kepemilikan, fl.komoditas_tanam, fl.latitude, fl.longitude, fl.foto_lahan, fl.lokasi_lahan
                       FROM auctions a 
                       JOIN products p ON a.product_id = p.id 
                       JOIN categories c ON p.category_id = c.id
                       JOIN users u ON a.seller_id = u.id 
                       LEFT JOIN farmlands fl ON (p.farmland_id = fl.id OR (p.farmland_id IS NULL AND fl.user_id = a.seller_id))
                       WHERE a.id = ?
                       LIMIT 1");
$stmt->execute([$id]);
$auction = $stmt->fetch();

if (!$auction) {
    set_flash_message('danger', 'Lelang tidak ditemukan.');
    redirect('/jodohtani/auctions/index.php');
}

// Ambil riwayat penawaran (bids)
$stmt_bids = $pdo->prepare("SELECT b.*, u.nama_lengkap, u.status_verifikasi, u.foto_profil 
                            FROM bids b 
                            JOIN users u ON b.buyer_id = u.id 
                            WHERE b.auction_id = ? 
                            ORDER BY b.harga_penawaran DESC, b.created_at ASC");
$stmt_bids->execute([$id]);
$bids = $stmt_bids->fetchAll();

$user_id = get_current_user_id();
$user_role = get_current_user_role();
$is_ended = ($auction['status'] == 'ended' || strtotime($auction['tanggal_selesai']) <= time());
$highest_bid = $auction['harga_tertinggi'] ?: $auction['harga_awal'];
$min_increment = !empty($auction['kelipatan_bid']) ? (float)$auction['kelipatan_bid'] : 10000;
$min_bid_required = $highest_bid + $min_increment;

$active_menu = 'auctions';
$page_title = "Detail Lelang - " . htmlspecialchars($auction['nama_produk']);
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

            <!-- Back Navigation & Title -->
            <div class="mb-4">
                <a href="/jodohtani/auctions/index.php" class="text-muted small fw-bold text-decoration-none d-inline-flex align-items-center gap-1 mb-2">
                    <i class="fas fa-arrow-left"></i> Kembali ke Daftar Lelang
                </a>
                <h1 class="h2 fw-bold text-dark mb-1">Detail Lelang</h1>
                <p class="text-muted small mb-0 font-monospace">Lelang #LOT-<?= date('Y', strtotime($auction['created_at'])) ?>-<?= str_pad($auction['id'], 4, '0', STR_PAD_LEFT) ?></p>
            </div>

            <?php display_flash_message(); ?>

            <!-- ================= DUA KOLOM UTAMA (FIGMA STYLE) ================= -->
            <div class="row g-4 mb-4">
                
                <!-- Kolom Kiri: Visual, Judul, Spec Grid, Deskripsi -->
                <div class="col-lg-8">
                    <div class="card-figma mb-4 p-4">
                        
                        <!-- Gambar Produk dengan Badge Sertifikasi -->
                        <div class="position-relative rounded-4 overflow-hidden mb-4" style="height: 360px;">
                            <img src="<?= get_product_image_url($auction['foto'] ?? '', $auction['nama_produk'] ?? '') ?>" alt="<?= htmlspecialchars($auction['nama_produk']) ?>" class="w-100 h-100" style="object-fit: cover;" loading="lazy" decoding="async">
                            <span class="badge bg-dark bg-opacity-75 text-white position-absolute top-0 start-0 m-3 px-3 py-2 rounded-pill fw-bold" style="font-size: 0.78rem;">
                                <i class="fas fa-check-circle text-success me-1"></i> Grade A Certified
                            </span>
                        </div>

                        <!-- Judul & Status Pill -->
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                            <div>
                                <h2 class="h3 fw-bold text-dark mb-1"><?= htmlspecialchars($auction['nama_produk']) ?></h2>
                                <p class="text-muted small m-0">Kategori <?= htmlspecialchars($auction['nama_kategori']) ?> • Asal <?= htmlspecialchars($auction['lokasi']) ?></p>
                            </div>
                            <?php if ($is_ended): ?>
                                <span class="badge bg-secondary rounded-pill px-3 py-2 fw-bold">● Selesai</span>
                            <?php else: ?>
                                <span class="badge bg-success bg-opacity-15 text-success rounded-pill px-3 py-2 fw-bold">● Lelang Berjalan</span>
                            <?php endif; ?>
                        </div>

                        <!-- 4 Grid Spesifikasi Utama (Figma Style) -->
                        <div class="row g-3 my-3">
                            <div class="col-6 col-md-3">
                                <div class="spec-grid-box">
                                    <span class="spec-grid-label">Kuantitas</span>
                                    <p class="spec-grid-val"><?= number_format($auction['jumlah'], 0, ',', '.') ?> <?= htmlspecialchars($auction['satuan']) ?></p>
                                </div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="spec-grid-box">
                                    <span class="spec-grid-label">Lokasi</span>
                                    <p class="spec-grid-val text-truncate" title="<?= htmlspecialchars($auction['lokasi']) ?>"><?= htmlspecialchars(explode(',', $auction['lokasi'])[0] ?? $auction['lokasi']) ?></p>
                                </div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="spec-grid-box">
                                    <span class="spec-grid-label">Kadar Air</span>
                                    <p class="spec-grid-val">11.5%</p>
                                </div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="spec-grid-box">
                                    <span class="spec-grid-label">Defect</span>
                                    <p class="spec-grid-val">&lt; 3%</p>
                                </div>
                            </div>
                        </div>

                        <!-- Deskripsi Produk -->
                        <div class="mt-4">
                            <h4 class="h6 fw-bold text-dark mb-2">Deskripsi Produk</h4>
                            <p class="text-muted small" style="line-height: 1.7;">
                                <?= nl2br(htmlspecialchars($auction['deskripsi'] ?: 'Komoditas hasil panen langsung dari lahan petani terverifikasi. Diproses dan disortir sesuai standar mutu komersial nasional.')) ?>
                            </p>
                        </div>

                    </div>
                </div>

                <!-- Kolom Kanan: Bidding Action Card & Profil Petani (Figma Style) -->
                <div class="col-lg-4 d-flex flex-column gap-3">
                    
                    <!-- Bidding Action Card -->
                    <div class="bidding-box-figma">
                        <div id="bigAuctionCountdownTarget" data-endtime="<?= strtotime($auction['tanggal_selesai']) ?>" style="display:none;"></div>
                        <div class="d-flex align-items-center gap-2 text-danger mb-2">
                            <i class="far fa-clock fs-5"></i>
                            <span class="small fw-bold text-uppercase" style="letter-spacing: 0.05em;">Waktu Tersisa</span>
                        </div>

                        <!-- Countdown Digits -->
                        <div class="d-flex align-items-baseline mb-3">
                            <span class="countdown-digits-huge" id="countHours">00</span><span class="countdown-digits-unit">j</span>
                            <span class="countdown-digits-huge" id="countMins">00</span><span class="countdown-digits-unit">m</span>
                            <span class="countdown-digits-huge text-danger" id="countSecs">00</span><span class="countdown-digits-unit">d</span>
                        </div>

                        <hr class="my-3 text-muted">

                        <div class="mb-3">
                            <small class="text-muted d-block" style="font-size: 0.75rem;">Harga Tertinggi Saat Ini</small>
                            <div class="h3 fw-bold text-dark mb-0">
                                Rp <?= number_format($highest_bid, 0, ',', '.') ?>
                                <small class="text-muted fw-normal" style="font-size: 0.8rem;">/ total</small>
                            </div>
                        </div>

                        <!-- Fallback Inline Script for Timer -->
                        <script>
                            document.addEventListener("DOMContentLoaded", function() {
                                const rawTime = "<?= strtotime($auction['tanggal_selesai']) ?>";
                                const targetMs = parseInt(rawTime) * 1000;
                                const hEl = document.getElementById('countHours');
                                const mEl = document.getElementById('countMins');
                                const sEl = document.getElementById('countSecs');
                                
                                // Fetch server time injected from header
                                const getNow = () => window.serverClockOffset !== undefined ? Date.now() + window.serverClockOffset : Date.now();

                                setInterval(() => {
                                    const diff = targetMs - getNow();
                                    if (diff > 0) {
                                        let h = Math.floor(diff / 3600000);
                                        let m = Math.floor((diff % 3600000) / 60000);
                                        let s = Math.floor((diff % 60000) / 1000);
                                        if (hEl) hEl.textContent = h < 10 ? '0'+h : h;
                                        if (mEl) mEl.textContent = m < 10 ? '0'+m : m;
                                        if (sEl) sEl.textContent = s < 10 ? '0'+s : s;
                                    } else {
                                        if (hEl) hEl.textContent = "00";
                                        if (mEl) mEl.textContent = "00";
                                        if (sEl) sEl.textContent = "00";
                                    }
                                }, 1000);
                            });
                        </script>

                        <?php if ($is_ended): ?>
                            <div class="alert alert-secondary text-center small fw-bold mb-0">
                                <i class="fas fa-flag-checkered me-1"></i> Sesi lelang ini telah selesai.
                            </div>
                        <?php elseif (is_logged_in() && $user_id == $auction['seller_id']): ?>
                            <div class="alert alert-info border-info bg-info bg-opacity-10 text-center small fw-bold mb-3">
                                <i class="fas fa-info-circle me-1"></i> Ini adalah lelang Anda sendiri.
                            </div>
                            <form method="POST" action="/jodohtani/auctions/close.php" class="d-flex flex-column" onsubmit="return confirm('Apakah Anda yakin ingin MENGHENTIKAN lelang ini SEKARANG? Penawar tertinggi saat ini akan otomatis menjadi pemenang.');">
                                <input type="hidden" name="auction_id" value="<?= $auction['id'] ?>">
                                <input type="hidden" name="action" value="force_stop">
                                <button type="submit" class="btn btn-danger w-100 py-2.5">
                                    <i class="fas fa-stop-circle me-1"></i> Hentikan Lelang Sekarang
                                </button>
                            </form>
                        <?php elseif ($user_role == 'pembeli'): ?>
                            <form method="POST" action="/jodohtani/auctions/bid.php" class="d-flex flex-column gap-3" id="formBidCalc">
                                <input type="hidden" name="auction_id" value="<?= $auction['id'] ?>">
                                
                                <div>
                                    <label class="form-label small fw-bold text-dark mb-1">
                                        1. Ajukan Penawaran <small class="text-muted fw-normal">(Min. +Rp <?= number_format($min_increment, 0, ',', '.') ?>)</small>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light border-subtle fw-bold small">Rp</span>
                                        <input type="number" id="calcBidAmount" name="bid_amount" class="form-control fw-bold" min="<?= $min_bid_required ?>" step="<?= $min_increment ?>" value="<?= $min_bid_required ?>" required oninput="calculateShipping()">
                                    </div>
                                </div>
                                
                                <div class="p-3 bg-light rounded-3 border">
                                    <label class="form-label small fw-bold text-dark mb-2">2. Opsi Pengiriman</label>
                                    
                                    <select id="calcDistance" class="form-select form-select-sm mb-2" onchange="calculateShipping()">
                                        <option value="0" data-label="Ambil di tempat">Lokasi Pengiriman: Ambil di Kebun (0 KM)</option>
                                        <option value="15" data-label="Dalam Kota">Lokasi Pengiriman: Dalam Kota (Est. 15 KM)</option>
                                        <option value="50" data-label="Antar Kota">Lokasi Pengiriman: Antar Kota (Est. 50 KM)</option>
                                        <option value="250" data-label="Luar Provinsi">Lokasi Pengiriman: Luar Provinsi (Est. 250 KM)</option>
                                    </select>

                                    <select id="calcMethod" name="metode_pengiriman" class="form-select form-select-sm mb-3" onchange="calculateShipping()">
                                        <option value="ambil_sendiri">Metode: Ambil Sendiri (Gratis)</option>
                                        <option value="armada_petani" style="display:none;">Metode: Kurir Armada Petani (Rp 2.000 / km)</option>
                                        <option value="kargo_jtr" style="display:none;">Metode: Kargo JTR (Flat Rp 150.000)</option>
                                    </select>
                                    
                                    <!-- Ringkasan Biaya -->
                                    <div class="border-top pt-2">
                                        <div class="d-flex justify-content-between small mb-1 text-muted">
                                            <span>Ongkos Kirim:</span>
                                            <span id="displayOngkir" class="fw-bold text-dark">Rp 0</span>
                                        </div>
                                        <div class="d-flex justify-content-between small text-primary fw-bold">
                                            <span>Total Komitmen Escrow:</span>
                                            <span id="displayTotal">Rp 0</span>
                                        </div>
                                    </div>
                                </div>

                                <input type="hidden" id="hiddenJarak" name="jarak_km" value="0">
                                <input type="hidden" id="hiddenOngkir" name="ongkos_kirim" value="0">
                                <input type="hidden" id="hiddenTotal" name="total_komitmen" value="0">

                                <button type="submit" class="btn btn-forest w-100 py-2.5">
                                    <i class="fas fa-gavel me-1"></i> Submit Penawaran
                                </button>
                            </form>

                            <script>
                            function calculateShipping() {
                                const distanceEl = document.getElementById('calcDistance');
                                const methodEl = document.getElementById('calcMethod');
                                const distanceVal = parseInt(distanceEl.value) || 0;
                                
                                // Show/hide methods based on distance
                                Array.from(methodEl.options).forEach(opt => {
                                    if (opt.value === 'ambil_sendiri') {
                                        opt.style.display = distanceVal === 0 ? 'block' : 'none';
                                    } else if (opt.value === 'armada_petani') {
                                        opt.style.display = (distanceVal > 0 && distanceVal <= 50) ? 'block' : 'none';
                                    } else if (opt.value === 'kargo_jtr') {
                                        opt.style.display = distanceVal >= 50 ? 'block' : 'none';
                                    }
                                });

                                // Auto-select sensible default if current choice is hidden
                                if (methodEl.options[methodEl.selectedIndex].style.display === 'none') {
                                    if (distanceVal === 0) methodEl.value = 'ambil_sendiri';
                                    else if (distanceVal <= 50) methodEl.value = 'armada_petani';
                                    else methodEl.value = 'kargo_jtr';
                                }

                                const methodVal = methodEl.value;
                                let ongkir = 0;
                                
                                if (methodVal === 'armada_petani') {
                                    ongkir = distanceVal * 2000;
                                } else if (methodVal === 'kargo_jtr') {
                                    ongkir = 150000;
                                }

                                const bidAmount = parseFloat(document.getElementById('calcBidAmount').value) || 0;
                                const total = bidAmount + ongkir;

                                document.getElementById('hiddenJarak').value = distanceVal;
                                document.getElementById('hiddenOngkir').value = ongkir;
                                document.getElementById('hiddenTotal').value = total;

                                document.getElementById('displayOngkir').textContent = 'Rp ' + ongkir.toLocaleString('id-ID');
                                document.getElementById('displayTotal').textContent = 'Rp ' + total.toLocaleString('id-ID');
                            }
                            
                            // Init on load
                            document.addEventListener('DOMContentLoaded', calculateShipping);
                            </script>
                        <?php elseif (!is_logged_in()): ?>
                            <a href="/jodohtani/login.php?role=pembeli" class="btn btn-forest w-100 py-2.5">
                                Masuk untuk Menawar
                            </a>
                        <?php else: ?>
                            <div class="p-2.5 rounded-3 bg-light border text-center small text-muted">
                                <i class="fas fa-eye text-primary mb-2 fs-5"></i><br>
                                Anda login sebagai <strong><?= htmlspecialchars(ucfirst($user_role)) ?></strong>. Anda hanya dapat memantau penawaran ini (View-Only).
                            </div>
                        <?php endif; ?>

                    </div>

                    <!-- Profil Petani Card (Figma Style) -->
                    <div class="card-figma">
                        <span class="small fw-bold text-muted text-uppercase d-block mb-3" style="font-size: 0.72rem; letter-spacing: 0.05em;">Profil Petani</span>
                        <div class="d-flex align-items-center gap-3">
                            <img src="<?= get_user_avatar_url($auction['avatar_petani'] ?? '', 'petani', $auction['nama_petani']) ?>" class="rounded-3" style="width: 56px; height: 56px; object-fit: cover;" alt="<?= htmlspecialchars($auction['nama_petani']) ?>" loading="lazy" decoding="async">
                            <div>
                                <h4 class="h6 fw-bold text-dark mb-1"><?= htmlspecialchars($auction['nama_petani']) ?></h4>
                                <small class="text-muted d-block" style="font-size: 0.72rem;">Mitra Terverifikasi • Anggota sejak <?= date('Y', strtotime($auction['created_at'])) ?></small>
                                <div class="text-warning small mt-1">
                                    <i class="fas fa-star"></i>
                                    <i class="fas fa-star"></i>
                                    <i class="fas fa-star"></i>
                                    <i class="fas fa-star"></i>
                                    <i class="fas fa-star-half-alt"></i>
                                    <strong class="text-dark ms-1" style="font-size: 0.75rem;">4.8</strong>
                                    <span class="text-muted" style="font-size: 0.72rem;">(124 Lelang)</span>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

            </div>

            <!-- ================= TABEL RIWAYAT PENAWARAN (FIGMA STYLE) ================= -->
            <div class="card-figma">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h3 class="h6 fw-bold text-dark m-0">Riwayat Penawaran</h3>
                    <span class="badge bg-light text-muted border rounded-pill px-3 py-1">Total Bids: <?= count($bids) ?></span>
                </div>

                <div class="table-responsive">
                    <table class="table table-figma align-middle">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Bidder ID</th>
                                <th>Jumlah Penawaran</th>
                                <th class="text-end">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($bids)): ?>
                                <tr>
                                    <td colspan="4" class="text-center py-4 text-muted small">
                                        Belum ada penawaran pada lelang ini. Jadilah yang pertama!
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($bids as $idx => $b): 
                                    $is_top = ($idx === 0);
                                    $masked_id = 'BUY-***-' . str_pad($b['buyer_id'] * 17 % 1000, 3, '0', STR_PAD_LEFT);
                                ?>
                                    <tr>
                                        <td class="text-muted small"><?= date('d M Y, H:i', strtotime($b['created_at'])) ?></td>
                                        <td class="font-monospace fw-bold text-dark">
                                            <i class="fas fa-user-circle text-muted me-1"></i> <?= $masked_id ?>
                                        </td>
                                        <td class="fw-bold text-success">Rp <?= number_format($b['harga_penawaran'], 0, ',', '.') ?></td>
                                        <td class="text-end">
                                            <?php if ($is_top): ?>
                                                <span class="badge-lead-memimpin">TERTINGGI</span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-muted border rounded-pill px-2.5 py-1" style="font-size: 0.72rem;">DILEWATI</span>
                                            <?php endif; ?>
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
