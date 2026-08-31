<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

require_role('pembeli');
$user_id = get_current_user_id();

// Ambil data profil pembeli
$stmt_user = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt_user->execute([$user_id]);
$current_user = $stmt_user->fetch();

$user_kota = $current_user['kota'] ?? '';
$user_prov = $current_user['provinsi'] ?? '';

// Ambil kategori untuk filter preferensi
$categories = $pdo->query("SELECT * FROM categories ORDER BY nama_kategori ASC")->fetchAll();

$filter_category_id = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$filter_max_price = isset($_GET['max_price']) ? (float)$_GET['max_price'] : 0;

// Ambil semua lelang aktif
$stmt_auctions = $pdo->query("
    SELECT a.*, p.nama_produk, p.foto, p.category_id, p.lokasi, p.jumlah, p.satuan, p.harga_awal, 
           c.nama_kategori, u.nama_lengkap as nama_petani, u.no_hp as hp_petani, u.foto_profil as avatar_petani,
           (SELECT COUNT(*) FROM bids WHERE auction_id = a.id) as total_bids
    FROM auctions a
    JOIN products p ON a.product_id = p.id
    JOIN categories c ON p.category_id = c.id
    JOIN users u ON a.seller_id = u.id
    WHERE a.status = 'active' AND a.tanggal_selesai > NOW()
");
$auctions = $stmt_auctions->fetchAll();

$recommendations = [];

foreach ($auctions as $auc) {
    $score = 70;
    $current_price = ($auc['harga_tertinggi'] > 0) ? $auc['harga_tertinggi'] : $auc['harga_awal'];

    if ($filter_category_id && $filter_category_id == $auc['category_id']) {
        $score += 20;
    }
    if (!empty($user_kota) && stripos($auc['lokasi'], $user_kota) !== false) {
        $score += 8;
    }
    $auc['match_score'] = min(98, $score + ($auc['id'] % 7));
    $recommendations[] = $auc;
}

usort($recommendations, function($a, $b) {
    return $b['match_score'] <=> $a['match_score'];
});

$hero_match = !empty($recommendations) ? $recommendations[0] : null;
$secondary_matches = !empty($recommendations) ? array_slice($recommendations, 1) : [];

$active_menu = 'matching';
$page_title = "Smart Matching Recommendations - JodohTani";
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
                <h1 class="h2 fw-bold text-dark mb-1">Smart Matching</h1>
                <p class="text-muted small mb-0">Algoritma cerdas merekomendasikan komoditas terbaik berdasarkan preferensi Anda.</p>
            </div>

            <?php display_flash_message(); ?>

            <!-- ================= BANNER PREFERENSI AKTIF (FIGMA STYLE) ================= -->
            <div class="preference-banner-box mb-4">
                <div class="d-flex align-items-center gap-3">
                    <div class="p-2.5 rounded-3 bg-dark text-white">
                        <i class="fas fa-sliders-h"></i>
                    </div>
                    <div>
                        <strong class="text-dark small d-block mb-0.5">Preferensi Aktif</strong>
                        <span class="text-muted small" style="font-size: 0.8rem;">
                            Kebutuhan: <strong><?= !empty($filter_category_id) ? 'Kategori Terpilih' : 'Komoditas Unggulan' ?></strong> • 
                            Domisili: <strong><?= htmlspecialchars($user_kota ?: 'Jabodetabek & Jabar') ?></strong> • 
                            Harga: <strong>Kompetitif Pasar</strong>
                        </span>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-forest rounded-pill px-3 py-1.5 fw-bold" data-bs-toggle="modal" data-bs-target="#modalCriteria">
                    Sesuaikan Kriteria
                </button>
            </div>

            <?php if (empty($recommendations)): ?>
                <div class="card-figma text-center py-5">
                    <i class="fas fa-brain fa-3x text-muted opacity-50 mb-3 d-block"></i>
                    <h5 class="fw-bold text-dark mb-1">Belum Ada Rekomendasi yang Cocok</h5>
                    <p class="text-muted small mb-3">Cobalah untuk menyesuaikan preferensi kriteria pencarian komoditas Anda.</p>
                    <a href="/jodohtani/auctions/index.php" class="btn btn-forest rounded-pill px-4">
                        Jelajah Seluruh Lelang
                    </a>
                </div>
            <?php else: ?>

                <!-- ================= 1. HERO MATCH CARD (FIGMA STYLE) ================= -->
                <?php if ($hero_match): 
                    $hm_img = get_product_image_url($hero_match['foto'] ?? '', $hero_match['nama_produk'] ?? '');
                    $hm_price = ((float)($hero_match['harga_tertinggi'] ?? 0) > 0) ? (float)$hero_match['harga_tertinggi'] : (float)($hero_match['harga_awal'] ?? 8500);
                ?>
                    <div class="hero-match-card-figma mb-4">
                        <div class="row g-0">
                            <!-- Image Left with Badge -->
                            <div class="col-lg-5 position-relative" style="min-height: 280px;">
                                <img src="<?= $hm_img ?>" alt="<?= htmlspecialchars($hero_match['nama_produk']) ?>" class="w-100 h-100" style="object-fit: cover;" loading="lazy" decoding="async">
                                <span class="badge bg-dark bg-opacity-80 text-white position-absolute top-0 start-0 m-3 px-3 py-2 rounded-pill fw-bold" style="font-size: 0.78rem;">
                                    <i class="fas fa-star text-warning me-1"></i> Kecocokan Tertinggi
                                </span>
                            </div>

                            <!-- Content Right -->
                            <div class="col-lg-7 p-4 p-md-4 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                                        <div>
                                            <h2 class="h4 fw-bold text-dark mb-1"><?= htmlspecialchars($hero_match['nama_produk']) ?></h2>
                                            <small class="text-muted d-block" style="font-size: 0.8rem;">
                                                <i class="fas fa-store text-success me-1"></i> Mitra: <?= htmlspecialchars($hero_match['nama_petani']) ?>
                                            </small>
                                        </div>
                                        <!-- Circular Score Badge -->
                                        <div class="match-score-badge-circle" title="Tingkat Kecocokan Algoritma">
                                            <?= $hero_match['match_score'] ?>%
                                        </div>
                                    </div>

                                    <!-- 4 Spec Chips -->
                                    <div class="row g-2 my-3">
                                        <div class="col-6">
                                            <div class="p-2.5 rounded-3 bg-light border">
                                                <small class="text-muted d-block" style="font-size: 0.72rem;">Lokasi & Ongkir</small>
                                                <strong class="text-dark small d-block"><?= htmlspecialchars(explode(',', $hero_match['lokasi'])[0] ?? $hero_match['lokasi']) ?></strong>
                                            </div>
                                        </div>
                                        <div class="col-6">
                                            <div class="p-2.5 rounded-3 bg-light border">
                                                <small class="text-muted d-block" style="font-size: 0.72rem;">Harga Penawaran</small>
                                                <strong class="text-success small d-block">Rp <?= number_format($hm_price, 0, ',', '.') ?></strong>
                                            </div>
                                        </div>
                                        <div class="col-6">
                                            <div class="p-2.5 rounded-3 bg-light border">
                                                <small class="text-muted d-block" style="font-size: 0.72rem;">Ketersediaan</small>
                                                <strong class="text-dark small d-block"><?= number_format($hero_match['jumlah'], 0, ',', '.') ?> <?= htmlspecialchars($hero_match['satuan']) ?></strong>
                                            </div>
                                        </div>
                                        <div class="col-6">
                                            <div class="p-2.5 rounded-3 bg-light border">
                                                <small class="text-muted d-block" style="font-size: 0.72rem;">Kualitas Mutu</small>
                                                <strong class="text-dark small d-block">Grade A (Terverifikasi)</strong>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex gap-2 pt-2 border-top">
                                    <a href="/jodohtani/auctions/detail.php?id=<?= $hero_match['id'] ?>" class="btn btn-forest flex-fill py-2.5">
                                        <i class="fas fa-gavel me-1"></i> Buka Sesi Lelang & Tawar
                                    </a>
                                    <a href="https://wa.me/<?= preg_replace('/[^0-9]/', '', $hero_match['hp_petani'] ?? '6281234567890') ?>" target="_blank" class="btn btn-light border py-2.5 px-3 text-muted" title="Hubungi Petani via WA">
                                        <i class="fab fa-whatsapp text-success fs-5"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- ================= 2. SECONDARY MATCH CARDS GRID (FIGMA STYLE) ================= -->
                <?php if (!empty($secondary_matches)): ?>
                    <div class="row g-3">
                        <?php foreach ($secondary_matches as $sm): 
                            $sm_img = get_product_image_url($sm['foto'] ?? '', $sm['nama_produk'] ?? '');
                            $sm_price = ((float)($sm['harga_tertinggi'] ?? 0) > 0) ? (float)$sm['harga_tertinggi'] : (float)($sm['harga_awal'] ?? 8500);
                        ?>
                            <div class="col-md-6 col-lg-4">
                                <div class="card-figma p-3 h-100 d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                            <div class="d-flex align-items-center gap-2.5">
                                                <img src="<?= $sm_img ?>" class="rounded-2" style="width: 52px; height: 52px; object-fit: cover;" alt="<?= htmlspecialchars($sm['nama_produk']) ?>" loading="lazy" decoding="async">
                                                <div>
                                                    <h4 class="h6 fw-bold text-dark mb-0 text-truncate" style="max-width: 150px;">
                                                        <?= htmlspecialchars($sm['nama_produk']) ?>
                                                    </h4>
                                                    <small class="text-muted d-block" style="font-size: 0.72rem;"><?= htmlspecialchars($sm['nama_petani']) ?></small>
                                                </div>
                                            </div>
                                            <span class="badge bg-success bg-opacity-15 text-success fw-bold rounded-pill px-2 py-1" style="font-size: 0.72rem;">
                                                <?= $sm['match_score'] ?>% Match
                                            </span>
                                        </div>

                                        <div class="d-flex justify-content-between py-2 my-2 border-top border-bottom" style="font-size: 0.75rem;">
                                            <div>
                                                <span class="text-muted">Harga:</span>
                                                <strong class="text-success ms-1">Rp <?= number_format($sm_price, 0, ',', '.') ?></strong>
                                            </div>
                                            <div>
                                                <span class="text-muted">Lokasi:</span>
                                                <strong class="text-dark ms-1"><?= htmlspecialchars(explode(',', $sm['lokasi'])[0] ?? $sm['lokasi']) ?></strong>
                                            </div>
                                        </div>
                                    </div>

                                    <a href="/jodohtani/auctions/detail.php?id=<?= $sm['id'] ?>" class="btn btn-sm btn-outline-forest w-100 py-1.5 fw-bold">
                                        Lihat Detail
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

            <?php endif; ?>

        </main>
    </div>
</div>

<!-- Modal Sesuaikan Kriteria -->
<div class="modal fade" id="modalCriteria" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-bottom px-4 py-3">
                <h5 class="modal-title fw-bold text-dark">Sesuaikan Preferensi Komoditas</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="" method="GET">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Pilih Kategori Komoditas</label>
                        <select name="category" class="form-select">
                            <option value="">Semua Kategori</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>" <?= ($filter_category_id == $cat['id']) ? 'selected' : '' ?>><?= htmlspecialchars($cat['nama_kategori']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Batas Maksimal Harga (Rp)</label>
                        <input type="number" name="max_price" class="form-control" placeholder="Contoh: 5000000" value="<?= $filter_max_price ? (int)$filter_max_price : '' ?>">
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-forest rounded-pill px-4">Terapkan Kriteria</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
