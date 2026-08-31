<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

$is_logged = is_logged_in();
$user_id = get_current_user_id();
$user_role = get_current_user_role();

// Cek apakah mode inventaris pribadi petani (Komoditas Saya) vs Jelajah Komoditas publik/pembeli
$is_farmer_inventory = ($user_role === 'petani' && !isset($_GET['browse']));

// ==========================================
// 1. QUERY & FILTER DATA
// ==========================================
$search_query = isset($_GET['q']) ? sanitize($_GET['q']) : (isset($_GET['search']) ? sanitize($_GET['search']) : '');
$selected_categories = isset($_GET['categories']) && is_array($_GET['categories']) ? array_map('intval', $_GET['categories']) : [];
if (isset($_GET['category']) && (int)$_GET['category'] > 0) {
    $selected_categories[] = (int)$_GET['category'];
}

$filter_prov = sanitize($_GET['provinsi'] ?? '');
$filter_min_price = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? (float)$_GET['min_price'] : 0;
$filter_max_price = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? (float)$_GET['max_price'] : 0;
$filter_grade = sanitize($_GET['grade'] ?? '');
$sort = sanitize($_GET['sort'] ?? 'relevansi');

$sql = "SELECT p.*, c.nama_kategori, u.nama_lengkap as nama_petani,
               (SELECT a.id FROM auctions a WHERE a.product_id = p.id AND a.status = 'active' AND a.tanggal_selesai > NOW() LIMIT 1) as active_auction_id
        FROM products p 
        JOIN categories c ON p.category_id = c.id 
        JOIN users u ON p.seller_id = u.id 
        WHERE 1=1";

$params = [];

if ($is_farmer_inventory) {
    // Sembunyikan barang yang sudah 'terjual' agar gudang terlihat bersih
    $sql .= " AND p.seller_id = ? AND p.status != 'terjual'";
    $params[] = $user_id;
} else {
    // Mode Jelajah Komoditas: Hanya tampilkan yang tersedia atau sedang lelang
    $sql .= " AND p.status IN ('tersedia', 'lelang')";
}

if (!empty($selected_categories)) {
    $placeholders = implode(',', array_fill(0, count($selected_categories), '?'));
    $sql .= " AND p.category_id IN ($placeholders)";
    foreach ($selected_categories as $cid) {
        $params[] = $cid;
    }
}

if (!empty($filter_prov)) {
    $sql .= " AND p.lokasi LIKE ?";
    $params[] = "%$filter_prov%";
}

if ($filter_min_price > 0) {
    $sql .= " AND p.harga_awal >= ?";
    $params[] = $filter_min_price;
}

if ($filter_max_price > 0) {
    $sql .= " AND p.harga_awal <= ?";
    $params[] = $filter_max_price;
}

if ($search_query) {
    $sql .= " AND (p.nama_produk LIKE ? OR p.lokasi LIKE ? OR u.nama_lengkap LIKE ? OR p.deskripsi LIKE ?)";
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
}

// Sorting logic
if ($sort === 'harga_terendah') {
    $sql .= " ORDER BY p.harga_awal ASC";
} elseif ($sort === 'harga_tertinggi') {
    $sql .= " ORDER BY p.harga_awal DESC";
} else {
    $sql .= " ORDER BY p.created_at DESC";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

$categories = $pdo->query("SELECT * FROM categories ORDER BY nama_kategori ASC")->fetchAll();

$active_menu = 'products';
$page_title = $is_farmer_inventory ? "Komoditas Saya - JodohTani" : "Jelajah Komoditas - Buyer Portal";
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

            <?php if ($is_farmer_inventory): ?>
                <!-- ============================================================== -->
                <!-- A. TAMPILAN INVENTARIS PETANI (KOMODITAS SAYA - FIGMA STYLE)   -->
                <!-- ============================================================== -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                    <div>
                        <h1 class="h2 fw-bold text-dark mb-1">Komoditas Saya</h1>
                        <p class="text-muted small mb-0">Kelola inventaris panen, stok gudang, dan sesi lelang komoditas Anda.</p>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <a href="/jodohtani/products/index.php?browse=1" class="btn btn-outline-forest">
                            <i class="fas fa-search me-1"></i> Jelajah Komoditas Publik
                        </a>
                        <a href="/jodohtani/products/create.php" class="btn btn-forest">
                            <i class="fas fa-plus me-1"></i> Tambah Komoditas
                        </a>
                    </div>
                </div>

                <!-- Grid Komoditas Petani -->
                <?php if (empty($products)): ?>
                    <div class="card-figma text-center py-5">
                        <i class="fas fa-seedling fa-3x text-muted opacity-50 mb-3 d-block"></i>
                        <h5 class="fw-bold text-dark mb-1">Belum Ada Komoditas yang Terdaftar</h5>
                        <p class="text-muted small mb-3">Mulai tambahkan hasil panen Anda untuk ditawarkan atau dilelang.</p>
                        <a href="/jodohtani/products/create.php" class="btn btn-forest rounded-pill px-4">
                            + Tambah Komoditas Pertama
                        </a>
                    </div>
                <?php else: ?>
                    <div class="row g-3 mb-4">
                        <?php foreach ($products as $p): 
                            $p_img = get_product_image_url($p['foto'] ?? '', $p['nama_produk']);
                            $is_lelang = ($p['status'] === 'lelang' || !empty($p['active_auction_id']));
                            $is_terjual = ($p['status'] === 'terjual');
                        ?>
                            <div class="col-sm-6 col-lg-4 col-xl-3">
                                <div class="card-figma p-0 h-100 d-flex flex-column overflow-hidden">
                                    <div class="position-relative" style="height: 180px;">
                                        <img src="<?= $p_img ?>" alt="<?= htmlspecialchars($p['nama_produk']) ?>" class="w-100 h-100" style="object-fit: cover;" loading="lazy" decoding="async">
                                        <?php if ($is_lelang): ?>
                                            <span class="badge-status-aktif">● Sedang Lelang</span>
                                        <?php elseif ($is_terjual): ?>
                                            <span class="badge bg-secondary position-absolute top-0 start-0 m-2.5 rounded-pill px-2.5 py-1" style="font-size: 0.72rem;">● Terjual</span>
                                        <?php else: ?>
                                            <span class="badge bg-success position-absolute top-0 start-0 m-2.5 rounded-pill px-2.5 py-1 fw-bold" style="font-size: 0.72rem;">● Aktif</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="p-3 d-flex flex-column justify-content-between flex-fill">
                                        <div>
                                            <small class="text-muted text-uppercase fw-bold d-block mb-1" style="font-size: 0.7rem;">
                                                <?= htmlspecialchars($p['nama_kategori']) ?>
                                            </small>
                                            <h4 class="h6 fw-bold text-dark mb-2 text-truncate" title="<?= htmlspecialchars($p['nama_produk']) ?>">
                                                <?= htmlspecialchars($p['nama_produk']) ?>
                                            </h4>
                                            <small class="text-muted d-block mb-3" style="font-size: 0.75rem;">
                                                <i class="fas fa-map-marker-alt text-danger me-1"></i> <?= htmlspecialchars(explode(',', $p['lokasi'])[0] ?? $p['lokasi']) ?>
                                            </small>
                                        </div>

                                        <div>
                                            <div class="d-flex justify-content-between align-items-center py-2 border-top border-bottom mb-3" style="font-size: 0.78rem;">
                                                <div>
                                                    <span class="text-muted d-block" style="font-size: 0.7rem;">Stok Tersedia</span>
                                                    <strong class="text-dark"><?= number_format($p['jumlah'], 0, ',', '.') ?> <?= htmlspecialchars($p['satuan']) ?></strong>
                                                </div>
                                                <div class="text-end">
                                                    <span class="text-muted d-block" style="font-size: 0.7rem;">Harga Mulai</span>
                                                    <strong class="text-success">Rp <?= number_format($p['harga_awal'] ?: 15000, 0, ',', '.') ?></strong>
                                                </div>
                                            </div>

                                            <div class="d-flex gap-1.5">
                                                <?php if (!$is_lelang && !$is_terjual): ?>
                                                    <a href="/jodohtani/auctions/create.php?product_id=<?= $p['id'] ?>" class="btn btn-sm btn-forest flex-fill py-1.5" style="font-size: 0.78rem;">
                                                        <i class="fas fa-gavel me-1"></i> Buka Lelang
                                                    </a>
                                                <?php endif; ?>
                                                <a href="/jodohtani/products/edit.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-light border py-1.5 px-2.5 text-muted" title="Edit Komoditas">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="/jodohtani/products/delete.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-light border py-1.5 px-2.5 text-danger" onclick="return confirm('Hapus komoditas ini dari daftar?')" title="Hapus">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <!-- ============================================================== -->
                <!-- B. TAMPILAN JELAJAH KOMODITAS (PERSIS SCREENSHOT FIGMA BUYER)  -->
                <!-- ============================================================== -->
                <form method="GET" action="" id="filterForm">
                    <?php if (isset($_GET['browse'])): ?>
                        <input type="hidden" name="browse" value="1">
                    <?php endif; ?>
                    <?php if ($search_query): ?>
                        <input type="hidden" name="q" value="<?= htmlspecialchars($search_query) ?>">
                    <?php endif; ?>

                    <div class="row g-4">
                        
                        <!-- ================= 1. SIDEBAR FILTER KIRI (FIGMA STYLE) ================= -->
                        <div class="col-lg-3 col-xl-3">
                            <!-- Mobile Filter Toggle Button -->
                            <button class="btn btn-outline-forest w-100 d-lg-none mb-3 d-flex align-items-center justify-content-between py-2.5 px-3 rounded-3" type="button" data-bs-toggle="collapse" data-bs-target="#filterCollapse" aria-expanded="false" aria-controls="filterCollapse">
                                <span class="fw-bold"><i class="fas fa-filter me-1.5"></i> Filter Komoditas</span>
                                <i class="fas fa-chevron-down small"></i>
                            </button>

                            <div class="collapse d-lg-block" id="filterCollapse">
                                <div class="card-figma p-4 mb-3 mb-lg-0">
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <h3 class="h6 fw-bold text-dark m-0">Filter</h3>
                                        <a href="/jodohtani/products/index.php<?= isset($_GET['browse']) ? '?browse=1' : '' ?>" class="text-success small fw-bold text-decoration-none">
                                            Reset
                                        </a>
                                    </div>

                                <!-- Filter Kategori Checkboxes -->
                                <div class="mb-4">
                                    <label class="form-label small fw-bold text-dark mb-2">Kategori</label>
                                    <div class="d-flex flex-column gap-2">
                                        <?php 
                                        $common_categories = [
                                            ['id' => 3, 'nama' => 'Sayuran'],
                                            ['id' => 4, 'nama' => 'Buah-buahan'],
                                            ['id' => 1, 'nama' => 'Biji-bijian']
                                        ];
                                        foreach ($common_categories as $cc): 
                                            $isChecked = in_array($cc['id'], $selected_categories);
                                        ?>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="categories[]" value="<?= $cc['id'] ?>" id="cat_<?= $cc['id'] ?>" <?= $isChecked ? 'checked' : '' ?> onchange="this.form.submit()">
                                                <label class="form-check-label small text-muted cursor-pointer" for="cat_<?= $cc['id'] ?>">
                                                    <?= htmlspecialchars($cc['nama']) ?>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                        
                                        <!-- Kategori lainnya dari database -->
                                        <?php foreach ($categories as $c): 
                                            if (in_array($c['id'], [1, 3, 4])) continue;
                                            $isChecked = in_array($c['id'], $selected_categories);
                                        ?>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="categories[]" value="<?= $c['id'] ?>" id="cat_<?= $c['id'] ?>" <?= $isChecked ? 'checked' : '' ?> onchange="this.form.submit()">
                                                <label class="form-check-label small text-muted cursor-pointer" for="cat_<?= $c['id'] ?>">
                                                    <?= htmlspecialchars($c['nama_kategori']) ?>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <!-- Filter Lokasi (Provinsi) -->
                                <div class="mb-4">
                                    <label class="form-label small fw-bold text-dark mb-2">Lokasi (Provinsi)</label>
                                    <select name="provinsi" class="form-select border-subtle" style="font-size: 0.85rem; height: 40px;" onchange="this.form.submit()">
                                        <option value="">Semua Provinsi</option>
                                        <?php
                                        $provinces = ['Jawa Barat', 'Jawa Tengah', 'Jawa Timur', 'Sumatera Utara', 'Lampung', 'Sulawesi Selatan', 'Bengkulu', 'Bali'];
                                        foreach ($provinces as $prov):
                                        ?>
                                            <option value="<?= $prov ?>" <?= ($filter_prov === $prov) ? 'selected' : '' ?>><?= $prov ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <!-- Filter Rentang Harga (per kg) -->
                                <div class="mb-4">
                                    <label class="form-label small fw-bold text-dark mb-2">Rentang Harga (per kg)</label>
                                    <div class="d-flex align-items-center gap-2">
                                        <input type="number" name="min_price" class="form-control form-control-sm text-center border-subtle" placeholder="Min" value="<?= $filter_min_price > 0 ? (int)$filter_min_price : '' ?>" style="height: 38px; font-size: 0.85rem;" onchange="this.form.submit()">
                                        <span class="text-muted">-</span>
                                        <input type="number" name="max_price" class="form-control form-control-sm text-center border-subtle" placeholder="Max" value="<?= $filter_max_price > 0 ? (int)$filter_max_price : '' ?>" style="height: 38px; font-size: 0.85rem;" onchange="this.form.submit()">
                                    </div>
                                </div>

                                <!-- Filter Grade -->
                                <div class="mb-2">
                                    <label class="form-label small fw-bold text-dark mb-2">Grade</label>
                                    <div class="btn-group w-100" role="group">
                                        <input type="radio" class="btn-check" name="grade" id="gradeAll" value="" <?= empty($filter_grade) ? 'checked' : '' ?> onchange="this.form.submit()">
                                        <label class="btn btn-sm btn-outline-secondary" for="gradeAll" style="font-size: 0.8rem;">Semua</label>

                                        <input type="radio" class="btn-check" name="grade" id="gradeA" value="A" <?= ($filter_grade === 'A') ? 'checked' : '' ?> onchange="this.form.submit()">
                                        <label class="btn btn-sm btn-outline-secondary" for="gradeA" style="font-size: 0.8rem;">A</label>

                                        <input type="radio" class="btn-check" name="grade" id="gradeB" value="B" <?= ($filter_grade === 'B') ? 'checked' : '' ?> onchange="this.form.submit()">
                                        <label class="btn btn-sm btn-outline-secondary" for="gradeB" style="font-size: 0.8rem;">B</label>

                                        <input type="radio" class="btn-check" name="grade" id="gradeC" value="C" <?= ($filter_grade === 'C') ? 'checked' : '' ?> onchange="this.form.submit()">
                                        <label class="btn btn-sm btn-outline-secondary" for="gradeC" style="font-size: 0.8rem;">C</label>
                                    </div>
                                </div>

                            </div>
                        </div>
                    </div>

                        <!-- ================= 2. GRID PRODUK KANAN (FIGMA STYLE) ================= -->
                        <div class="col-lg-9 col-xl-9">
                            
                            <!-- Header Grid & Sort Dropdown -->
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <span class="text-muted small fw-medium">
                                    Menampilkan <?= count($products) ?> komoditas
                                </span>
                                
                                <div class="d-flex align-items-center gap-2">
                                    <span class="text-muted small">Urutkan:</span>
                                    <select name="sort" class="form-select form-select-sm border-subtle" style="width: auto; font-size: 0.85rem; height: 36px;" onchange="this.form.submit()">
                                        <option value="relevansi" <?= ($sort === 'relevansi') ? 'selected' : '' ?>>Relevansi</option>
                                        <option value="harga_terendah" <?= ($sort === 'harga_terendah') ? 'selected' : '' ?>>Harga Terendah</option>
                                        <option value="harga_tertinggi" <?= ($sort === 'harga_tertinggi') ? 'selected' : '' ?>>Harga Tertinggi</option>
                                        <option value="terbaru" <?= ($sort === 'terbaru') ? 'selected' : '' ?>>Terbaru</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Cards Grid -->
                            <?php if (empty($products)): ?>
                                <div class="card-figma text-center py-5">
                                    <i class="fas fa-search fa-3x text-muted opacity-50 mb-3 d-block"></i>
                                    <h5 class="fw-bold text-dark mb-1">Tidak Ada Komoditas Ditemukan</h5>
                                    <p class="text-muted small mb-3">Coba sesuaikan filter atau gunakan kata kunci pencarian yang lain.</p>
                                    <a href="/jodohtani/products/index.php<?= isset($_GET['browse']) ? '?browse=1' : '' ?>" class="btn btn-forest rounded-pill px-4">
                                        Reset Filter
                                    </a>
                                </div>
                            <?php else: ?>
                                <div class="row g-3 mb-4">
                                    <?php foreach ($products as $p): 
                                        $p_img = get_product_image_url($p['foto'] ?? '', $p['nama_produk']);
                                        $p_grade = ($p['id'] % 2 == 0) ? 'Grade B' : 'Grade A';
                                        $p_price = (float)$p['harga_awal'];
                                        
                                        // Label kategori singkat sesuai Figma (Sayuran, Biji-bijian, Buah)
                                        $cat_short = $p['nama_kategori'];
                                        if (strpos($cat_short, 'Sayur') !== false) $cat_short = 'Sayuran';
                                        elseif (strpos($cat_short, 'Padi') !== false || strpos($cat_short, 'Jagung') !== false) $cat_short = 'Biji-bijian';
                                        elseif (strpos($cat_short, 'Buah') !== false) $cat_short = 'Buah';

                                        $auction_id = $p['active_auction_id'] ?? null;
                                        $link_detail = $auction_id ? "/jodohtani/auctions/detail.php?id=$auction_id" : "/jodohtani/auctions/index.php?q=" . urlencode($p['nama_produk']);
                                    ?>
                                        <div class="col-sm-6 col-xl-4">
                                            <div class="card-figma p-0 h-100 d-flex flex-column overflow-hidden">
                                                
                                                <!-- Foto + Grade Badge Overlay (Figma Style) -->
                                                <div class="position-relative" style="height: 185px;">
                                                    <img src="<?= $p_img ?>" alt="<?= htmlspecialchars($p['nama_produk']) ?>" class="w-100 h-100" style="object-fit: cover;" loading="lazy" decoding="async">
                                                    <span class="badge bg-dark bg-opacity-80 text-white position-absolute top-0 end-0 m-2.5 rounded-pill px-2.5 py-1" style="font-size: 0.72rem;">
                                                        <i class="far fa-star text-warning me-1"></i> <?= $p_grade ?>
                                                    </span>
                                                </div>

                                                <!-- Content Body (Figma Style) -->
                                                <div class="p-3 d-flex flex-column justify-content-between flex-fill">
                                                    <div>
                                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                                            <h4 class="h6 fw-bold text-dark mb-0" style="line-height: 1.35;">
                                                                <?= htmlspecialchars($p['nama_produk']) ?>
                                                            </h4>
                                                            <span class="badge bg-light text-muted border" style="font-size: 0.68rem; font-weight: 500; padding: 3px 8px; border-radius: 6px;">
                                                                <?= htmlspecialchars($cat_short) ?>
                                                            </span>
                                                        </div>
                                                        
                                                        <small class="text-muted d-block mb-3" style="font-size: 0.75rem;">
                                                            <i class="fas fa-map-marker-alt text-danger me-1"></i> <?= htmlspecialchars(explode(',', $p['lokasi'])[0] ?? $p['lokasi']) ?>, <?= htmlspecialchars(explode(',', $p['lokasi'])[1] ?? 'Indonesia') ?>
                                                        </small>
                                                    </div>

                                                    <div>
                                                        <div class="d-flex justify-content-between align-items-end mb-3" style="font-size: 0.78rem;">
                                                            <div>
                                                                <span class="text-muted d-block" style="font-size: 0.7rem;">Tersedia</span>
                                                                <strong class="text-dark"><?= number_format($p['jumlah'], 0, ',', '.') ?> <?= htmlspecialchars($p['satuan']) ?></strong>
                                                            </div>
                                                            <div class="text-end">
                                                                <span class="text-muted d-block" style="font-size: 0.7rem;">Harga Estimasi</span>
                                                                <span class="text-muted small">Rp <strong class="text-dark fs-6"><?= number_format($p_price, 0, ',', '.') ?></strong>/<?= htmlspecialchars($p['satuan']) ?></span>
                                                            </div>
                                                        </div>

                                                        <a href="<?= $link_detail ?>" class="btn btn-sm btn-outline-forest w-100 py-2 fw-semibold" style="border-radius: 8px;">
                                                            Lihat Detail
                                                        </a>
                                                    </div>
                                                </div>

                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Pagination Controls (Figma Style) -->
                                <div class="d-flex justify-content-end align-items-center gap-1 mt-4">
                                    <button type="button" class="btn btn-sm btn-light border px-2.5 py-1 text-muted" disabled style="border-radius: 6px;">
                                        <i class="fas fa-chevron-left" style="font-size: 0.75rem;"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-dark px-3 py-1 fw-bold" style="border-radius: 6px; background-color: var(--forest-main); border-color: var(--forest-main);">
                                        1
                                    </button>
                                    <button type="button" class="btn btn-sm btn-light border px-3 py-1 text-muted" style="border-radius: 6px;">
                                        2
                                    </button>
                                    <button type="button" class="btn btn-sm btn-light border px-3 py-1 text-muted" style="border-radius: 6px;">
                                        3
                                    </button>
                                    <span class="text-muted px-1">...</span>
                                    <button type="button" class="btn btn-sm btn-light border px-2.5 py-1 text-muted" style="border-radius: 6px;">
                                        <i class="fas fa-chevron-right" style="font-size: 0.75rem;"></i>
                                    </button>
                                </div>
                            <?php endif; ?>

                        </div>

                    </div>
                </form>
            <?php endif; ?>

        </main>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
