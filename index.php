<?php
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/auth.php';

$page_title = "JodohTani - Platform Lelang & Ekosistem Pertanian Modern";
require_once 'includes/header.php';
require_once 'includes/navbar.php';

// Ambil statistik
$stats = [
    'petani' => $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'petani'")->fetchColumn(),
    'pembeli' => $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'pembeli'")->fetchColumn(),
    'produk' => $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn(),
    'lelang' => $pdo->query("SELECT COUNT(*) FROM auctions")->fetchColumn(),
    'farmlands' => $pdo->query("SELECT COUNT(*) FROM farmlands")->fetchColumn()
];

// Ambil lelang terbaru yang aktif
$stmt = $pdo->query("SELECT a.*, p.nama_produk, p.foto, p.lokasi, p.jumlah, p.satuan, c.nama_kategori, u.nama_lengkap as nama_petani 
                     FROM auctions a 
                     JOIN products p ON a.product_id = p.id 
                     JOIN categories c ON p.category_id = c.id
                     JOIN users u ON a.seller_id = u.id 
                     WHERE a.status = 'active' AND a.tanggal_selesai > NOW() 
                     ORDER BY a.created_at DESC LIMIT 4");
$latest_auctions = $stmt->fetchAll();
?>

<main>
    <!-- Hero Section -->
    <section class="hero-section text-center text-lg-start pt-4 pb-5">
        <div class="container position-relative z-1">
            <!-- Integrated Top Bar Header with Gradient Navbar -->
            <nav class="landing-navbar d-flex justify-content-between align-items-center">
                <a href="/jodohtani/index.php" class="text-decoration-none d-flex align-items-center">
                    <img src="/jodohtani/assets/images/logo-white.svg" alt="Tani Mart" style="height: 48px;">
                </a>
                <div class="d-flex align-items-center gap-2">
                    <?php if (!is_logged_in()): ?>
                        <a href="/jodohtani/login.php" class="btn btn-outline-light btn-sm rounded-pill px-3">Masuk</a>
                        <a href="/jodohtani/register.php" class="btn btn-warning btn-sm rounded-pill px-3 fw-bold text-dark">Daftar</a>
                    <?php else: ?>
                        <?php 
                            $r = get_current_user_role();
                            $d_link = ($r == 'petani') ? '/jodohtani/dashboard/petani.php' : (($r == 'pembeli') ? '/jodohtani/dashboard/pembeli.php' : '/jodohtani/admin/dashboard.php');
                        ?>
                        <a href="<?= $d_link ?>" class="btn btn-warning btn-sm rounded-pill px-4 fw-bold text-dark shadow-sm">
                            <i class="fas fa-tachometer-alt me-1"></i> Dashboard (<?= ucfirst($r) ?>)
                        </a>
                        <a href="/jodohtani/logout.php" class="btn btn-outline-light btn-sm rounded-pill px-3">
                            <i class="fas fa-sign-out-alt"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </nav>

            <div class="row align-items-center g-5">
                <div class="col-lg-7">
                    <span class="badge bg-warning text-dark px-3 py-2 rounded-pill fw-bold mb-3 shadow-sm">
                        <i class="fas fa-shield-alt me-1"></i> Platform Lelang Tani Terverifikasi KTP
                    </span>
                    <h1 class="hero-title text-white">
                        Hubungkan Hasil Panen Tani dengan Pasar Terbuka
                    </h1>
                    <p class="hero-subtitle text-white opacity-90">
                        Tani Mart memotong rantai tengkulak yang panjang, membantu petani mendapatkan harga lelang terbaik secara transparan dan pembeli memperoleh komoditas segar langsung dari lahan terpercaya.
                    </p>
                    <div class="d-flex flex-wrap gap-3 justify-content-center justify-content-lg-start">
                        <?php if (!is_logged_in()): ?>
                            <a href="/jodohtani/register.php" class="btn btn-secondary-custom btn-lg px-5 py-3 rounded-pill shadow">
                                <i class="fas fa-user-plus me-2"></i> Daftar Akun Sekarang
                            </a>
                        <?php endif; ?>
                        <a href="/jodohtani/auctions/index.php" class="btn btn-outline-light btn-lg px-4 py-3 rounded-pill">
                            <i class="fas fa-gavel me-2"></i> Jelajahi Bursa Lelang
                        </a>
                    </div>
                </div>

                <div class="col-lg-5 d-none d-lg-block">
                    <div class="card shadow-2xl border-0 rounded-4 overflow-hidden bg-white bg-opacity-10 backdrop-blur p-3 border border-white border-opacity-25 text-white reveal-on-scroll reveal-slide-right">
                        <div class="p-3">
                            <h5 class="fw-bold mb-3"><i class="fas fa-chart-line text-warning me-2"></i>Kenapa Tani Mart?</h5>
                            <div class="d-flex align-items-start gap-3 mb-3">
                                <div class="bg-success text-white rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                    <i class="fas fa-check"></i>
                                </div>
                                <div>
                                    <strong class="d-block text-white">Verifikasi KTP Resmi</strong>
                                    <small class="opacity-75">Seluruh petani dan pembeli diautentikasi dengan NIK dan berkas KTP.</small>
                                </div>
                            </div>
                            <div class="d-flex align-items-start gap-3 mb-3">
                                <div class="bg-warning text-dark rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                    <i class="fas fa-gavel"></i>
                                </div>
                                <div>
                                    <strong class="d-block text-white">Lelang Transparan & Real-Time</strong>
                                    <small class="opacity-75">Sistem bidding dinamis dengan perlindungan penawaran terlewati.</small>
                                </div>
                            </div>
                            <div class="d-flex align-items-start gap-3">
                                <div class="bg-info text-white rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                    <i class="fas fa-seedling"></i>
                                </div>
                                <div>
                                    <strong class="d-block text-white">Integrasi Data Lahan Pertanian</strong>
                                    <small class="opacity-75">Lahan petani tercatat jelas dengan lokasi terstandarisasi.</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Statistik Section -->
    <section class="py-5 bg-white border-bottom shadow-sm position-relative">
        <div class="container">
            <div class="row text-center g-4">
                <div class="col-6 col-md-3 reveal-on-scroll stagger-1">
                    <h2 class="display-6 fw-bold text-primary-custom mb-1" data-counter="true"><?= number_format($stats['petani']) ?>+</h2>
                    <p class="text-muted fw-semibold small mb-0"><i class="fas fa-user-check text-success me-1"></i> Petani Terverifikasi</p>
                </div>
                <div class="col-6 col-md-3 reveal-on-scroll stagger-2">
                    <h2 class="display-6 fw-bold text-primary-custom mb-1" data-counter="true"><?= number_format($stats['pembeli']) ?>+</h2>
                    <p class="text-muted fw-semibold small mb-0"><i class="fas fa-shopping-cart text-primary me-1"></i> Pembeli Aktif</p>
                </div>
                <div class="col-6 col-md-3 reveal-on-scroll stagger-3">
                    <h2 class="display-6 fw-bold text-primary-custom mb-1" data-counter="true"><?= number_format($stats['produk']) ?>+</h2>
                    <p class="text-muted fw-semibold small mb-0"><i class="fas fa-boxes text-warning me-1"></i> Komoditas Panen</p>
                </div>
                <div class="col-6 col-md-3 reveal-on-scroll stagger-4">
                    <h2 class="display-6 fw-bold text-primary-custom mb-1" data-counter="true"><?= number_format($stats['lelang']) ?>+</h2>
                    <p class="text-muted fw-semibold small mb-0"><i class="fas fa-gavel text-danger me-1"></i> Sesi Lelang</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Kategori Section -->
    <section class="py-5 bg-light">
        <div class="container">
            <div class="text-center mb-5">
                <span class="badge bg-success bg-opacity-10 text-success fw-bold px-3 py-2 rounded-pill mb-2">
                    <i class="fas fa-th-large me-1"></i> Komoditas Unggulan
                </span>
                <h3 class="fw-bold text-dark display-6 mb-2">Kategori Hasil Pertanian</h3>
                <p class="text-muted mx-auto" style="max-width: 550px;">Temukan beragam hasil bumi bermutu tinggi siap lelang dari para petani lokal</p>
            </div>

            <div class="row g-3 justify-content-center">
                <?php
                $categories = $pdo->query("SELECT * FROM categories")->fetchAll();
                $icons = [
                    'Sayuran'=>'fa-carrot', 
                    'Buah'=>'fa-apple-alt', 
                    'Padi'=>'fa-seedling', 
                    'Jagung'=>'fa-wheat-awn', 
                    'Kopi'=>'fa-mug-hot', 
                    'Kelapa Sawit'=>'fa-tree', 
                    'Rempah'=>'fa-pepper-hot', 
                    'Hasil Tani Lainnya'=>'fa-leaf'
                ];
                foreach($categories as $cat):
                    $icon = isset($icons[$cat['nama_kategori']]) ? $icons[$cat['nama_kategori']] : 'fa-leaf';
                ?>
                <div class="col-6 col-md-4 col-lg-3">
                    <a href="/jodohtani/auctions/index.php?category=<?= $cat['id'] ?>" class="text-decoration-none">
                        <div class="cat-card p-4 text-center h-100">
                            <div class="cat-icon-wrapper">
                                <i class="fas <?= $icon ?>"></i>
                            </div>
                            <h6 class="fw-bold text-dark mb-1"><?= htmlspecialchars($cat['nama_kategori']) ?></h6>
                            <small class="text-muted"><?= htmlspecialchars($cat['deskripsi']) ?></small>
                        </div>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Lelang Terbaru -->
    <section class="py-5 bg-white">
        <div class="container">
            <div class="d-flex justify-content-between align-items-end mb-4">
                <div>
                    <span class="badge bg-danger bg-opacity-10 text-danger fw-bold px-3 py-2 rounded-pill mb-2">
                        <i class="fas fa-fire me-1"></i> Sesi Live
                    </span>
                    <h3 class="fw-bold text-dark mb-1">Lelang Terbaru Sedang Berlangsung</h3>
                    <p class="text-muted small mb-0">Ajukan penawaran terbaik Anda sebelum waktu habis</p>
                </div>
                <a href="/jodohtani/auctions/index.php" class="btn btn-outline-primary rounded-pill px-4">
                    Lihat Semua Lelang <i class="fas fa-arrow-right ms-1"></i>
                </a>
            </div>

            <div class="row g-4">
                <?php if(empty($latest_auctions)): ?>
                    <div class="col-12 text-center py-5">
                        <i class="fas fa-gavel fa-3x text-muted opacity-50 mb-3 d-block"></i>
                        <h5 class="text-muted">Belum ada lelang aktif saat ini.</h5>
                    </div>
                <?php else: ?>
                    <?php foreach($latest_auctions as $auction): ?>
                    <div class="col-md-6 col-lg-3">
                        <div class="product-card h-100">
                            <span class="card-badge badge-active">
                                <i class="fas fa-clock me-1"></i> Aktif
                            </span>
                            <img src="<?= $auction['foto'] ? '/jodohtani/uploads/products/'.$auction['foto'] : 'https://images.unsplash.com/photo-1542838132-92c53300491e?auto=format&fit=crop&w=600&q=80' ?>" 
                                 class="product-img" alt="<?= htmlspecialchars($auction['nama_produk']) ?>" loading="lazy" decoding="async">
                            
                            <div class="p-4 d-flex flex-column" style="min-height: 230px;">
                                <span class="badge bg-light text-success border small mb-1 align-self-start"><?= htmlspecialchars($auction['nama_kategori']) ?></span>
                                <h5 class="fw-bold text-dark mb-1 text-truncate" title="<?= htmlspecialchars($auction['nama_produk']) ?>">
                                    <?= htmlspecialchars($auction['nama_produk']) ?>
                                </h5>
                                
                                <p class="text-muted small mb-2">
                                    <i class="fas fa-user-circle text-success me-1"></i> <?= htmlspecialchars($auction['nama_petani']) ?><br>
                                    <i class="fas fa-map-marker-alt text-danger me-1"></i> <?= htmlspecialchars($auction['lokasi']) ?>
                                </p>

                                <div class="bg-light p-2.5 rounded-3 border mb-3 text-center">
                                    <span class="text-muted small d-block" style="font-size: 0.75rem;">Tawaran Tertinggi:</span>
                                    <span class="fw-bold text-success fs-5">
                                        <?= $auction['harga_tertinggi'] > 0 ? format_rupiah($auction['harga_tertinggi']) : format_rupiah($auction['harga_awal']) ?>
                                    </span>
                                </div>

                                <div class="mt-auto">
                                    <div class="text-center small fw-bold text-danger mb-2 auction-countdown p-2 bg-danger bg-opacity-10 rounded-3" 
                                         data-endtime="<?= strtotime($auction['tanggal_selesai']) ?>" 
                                         data-id="<?= $auction['id'] ?>">
                                        Menghitung waktu...
                                    </div>
                                    <a href="/jodohtani/auctions/detail.php?id=<?= $auction['id'] ?>" class="btn btn-primary-custom w-100 rounded-pill fw-bold">
                                        <i class="fas <?= (is_logged_in() && get_current_user_role() == 'petani') ? 'fa-chart-line' : 'fa-hand-holding-usd' ?> me-1"></i>
                                        <?= (is_logged_in() && get_current_user_role() == 'petani') ? 'Pantau Lelang' : 'Ikuti Lelang' ?>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Call to Action Banner -->
    <section class="py-5 bg-primary-dark text-white text-center">
        <div class="container py-4">
            <h2 class="fw-bold text-white mb-3">Siap Bergabung dengan Petani Unggulan Indonesia?</h2>
            <p class="text-white opacity-75 mb-4 mx-auto" style="max-width: 600px;">
                Daftarkan akun Anda dalam hitungan menit, lakukan verifikasi KTP, dan mulai bertransaksi komoditas pertanian dengan aman, transparan, dan adil.
            </p>
            <div class="d-flex justify-content-center gap-3">
                <a href="/jodohtani/register.php" class="btn btn-secondary-custom btn-lg px-5 py-3 rounded-pill fw-bold shadow">
                    <i class="fas fa-user-plus me-1"></i> Daftar Sekarang
                </a>
            </div>
        </div>
    </section>
</main>

<?php require_once 'includes/footer.php'; ?>
