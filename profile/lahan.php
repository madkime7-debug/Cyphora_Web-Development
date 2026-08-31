<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/locations.php';

require_role('petani');
$user_id = get_current_user_id();
$locations = get_indonesia_locations();

$stmt_u = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt_u->execute([$user_id]);
$current_user = $stmt_u->fetch();

// Handle Actions (Create, Update, Delete)
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action == 'add') {
        $nama_lahan = sanitize($_POST['nama_lahan']);
        $luas_lahan = (float)$_POST['luas_lahan'];
        $satuan_luas = sanitize($_POST['satuan_luas'] ?? 'm2');
        $lokasi_lahan = sanitize($_POST['lokasi_lahan']);
        $latitude = !empty($_POST['latitude']) ? (float)$_POST['latitude'] : -6.917464;
        $longitude = !empty($_POST['longitude']) ? (float)$_POST['longitude'] : 107.619123;
        $provinsi = sanitize($_POST['provinsi']);
        $kota = sanitize($_POST['kota']);
        $status_kepemilikan = sanitize($_POST['status_kepemilikan']);
        $komoditas_tanam = sanitize($_POST['komoditas_tanam']);
        $catatan = sanitize($_POST['catatan']);

        $foto_lahan = null;
        if (isset($_FILES['foto_lahan']) && $_FILES['foto_lahan']['error'] == 0) {
            $allowed = ['jpg', 'jpeg', 'png', 'webp'];
            $ext = strtolower(pathinfo($_FILES['foto_lahan']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowed) && $_FILES['foto_lahan']['size'] <= 5 * 1024 * 1024) {
                // Gunakan Cloud API untuk Vercel Compatibility
                $cloud_url = upload_image_to_cloud($_FILES['foto_lahan']['tmp_name'], $_FILES['foto_lahan']['name']);
                if ($cloud_url) {
                    $foto_lahan = $cloud_url;
                }
            }
        }

        try {
            $stmt = $pdo->prepare("INSERT INTO farmlands (user_id, nama_lahan, luas_lahan, satuan_luas, lokasi_lahan, latitude, longitude, kota, provinsi, status_kepemilikan, komoditas_tanam, foto_lahan, catatan) 
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$user_id, $nama_lahan, $luas_lahan, $satuan_luas, $lokasi_lahan, $latitude, $longitude, $kota, $provinsi, $status_kepemilikan, $komoditas_tanam, $foto_lahan, $catatan]);
            set_flash_message('success', 'Lahan baru berhasil disimpan dan dipetakan di GPS.');
        } catch (PDOException $e) {
            set_flash_message('danger', 'Gagal menambahkan lahan: ' . $e->getMessage());
        }
        redirect('/jodohtani/profile/lahan.php');

    } elseif ($action == 'edit') {
        $lahan_id = (int)$_POST['lahan_id'];
        $nama_lahan = sanitize($_POST['nama_lahan']);
        $luas_lahan = (float)$_POST['luas_lahan'];
        $satuan_luas = sanitize($_POST['satuan_luas'] ?? 'm2');
        $lokasi_lahan = sanitize($_POST['lokasi_lahan']);
        $latitude = !empty($_POST['latitude']) ? (float)$_POST['latitude'] : -6.917464;
        $longitude = !empty($_POST['longitude']) ? (float)$_POST['longitude'] : 107.619123;
        $provinsi = sanitize($_POST['provinsi']);
        $kota = sanitize($_POST['kota']);
        $status_kepemilikan = sanitize($_POST['status_kepemilikan']);
        $komoditas_tanam = sanitize($_POST['komoditas_tanam']);
        $catatan = sanitize($_POST['catatan']);

        // Check ownership
        $stmt_check = $pdo->prepare("SELECT foto_lahan FROM farmlands WHERE id = ? AND user_id = ?");
        $stmt_check->execute([$lahan_id, $user_id]);
        $existing = $stmt_check->fetch();

        if ($existing) {
            $foto_lahan = $existing['foto_lahan'];
            if (isset($_FILES['foto_lahan']) && $_FILES['foto_lahan']['error'] == 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'webp'];
                $ext = strtolower(pathinfo($_FILES['foto_lahan']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowed) && $_FILES['foto_lahan']['size'] <= 5 * 1024 * 1024) {
                    // Gunakan Cloud API untuk Vercel Compatibility
                    $cloud_url = upload_image_to_cloud($_FILES['foto_lahan']['tmp_name'], $_FILES['foto_lahan']['name']);
                    if ($cloud_url) {
                        $foto_lahan = $cloud_url;
                    }
                }
            }

            try {
                $stmt = $pdo->prepare("UPDATE farmlands SET nama_lahan = ?, luas_lahan = ?, satuan_luas = ?, lokasi_lahan = ?, latitude = ?, longitude = ?, kota = ?, provinsi = ?, status_kepemilikan = ?, komoditas_tanam = ?, foto_lahan = ?, catatan = ? WHERE id = ? AND user_id = ?");
                $stmt->execute([$nama_lahan, $luas_lahan, $satuan_luas, $lokasi_lahan, $latitude, $longitude, $kota, $provinsi, $status_kepemilikan, $komoditas_tanam, $foto_lahan, $catatan, $lahan_id, $user_id]);
                set_flash_message('success', 'Data lahan dan koordinat peta berhasil diperbarui.');
            } catch (PDOException $e) {
                set_flash_message('danger', 'Gagal memperbarui data lahan: ' . $e->getMessage());
            }
        }
        redirect('/jodohtani/profile/lahan.php');

    } elseif ($action == 'delete') {
        $lahan_id = (int)$_POST['lahan_id'];
        $stmt = $pdo->prepare("DELETE FROM farmlands WHERE id = ? AND user_id = ?");
        $stmt->execute([$lahan_id, $user_id]);
        set_flash_message('success', 'Data lahan berhasil dihapus.');
        redirect('/jodohtani/profile/lahan.php');
    }
}

// Fetch all farmlands of current farmer
$stmt = $pdo->prepare("SELECT * FROM farmlands WHERE user_id = ? ORDER BY created_at DESC");
$stmt->execute([$user_id]);
$farmlands = $stmt->fetchAll();

// Total luas summary
$total_luas_m2 = 0;
foreach ($farmlands as $fl) {
    if ($fl['satuan_luas'] == 'Hektar') $total_luas_m2 += ($fl['luas_lahan'] * 10000);
    elseif ($fl['satuan_luas'] == 'Are') $total_luas_m2 += ($fl['luas_lahan'] * 100);
    else $total_luas_m2 += $fl['luas_lahan'];
}

$active_menu = 'farmlands';
$page_title = "Manajemen Lahan Pertanian - JodohTani";
require_once '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar Modern Petani -->
        <?php require_once '../includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="col-lg-10 col-12 px-3 px-md-4 py-4 bg-light min-vh-100">
            
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-2 pb-3 mb-4 border-bottom">
                <div>
                    <h1 class="h3 fw-bold text-dark mb-1">Manajemen Lahan & Peta Kebun</h1>
                    <p class="text-muted small mb-0">Petakan kebun pertanian Anda dengan GPS, catat luas, dan tampilkan ke calon pembeli</p>
                </div>
                <button type="button" class="btn btn-success fw-bold shadow-sm rounded-pill px-4 py-2" data-bs-toggle="modal" data-bs-target="#modalAddLahan">
                    <i class="fas fa-plus-circle me-1.5"></i> Tambah Lahan Baru
                </button>
            </div>

            <?php display_flash_message(); ?>

            <!-- Ringkasan Statistik Lahan -->
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="stat-widget p-3 rounded-4 bg-white border shadow-xs d-flex align-items-center justify-content-between">
                        <div>
                            <span class="text-muted small fw-semibold d-block mb-1">Total Lahan Terdaftar</span>
                            <h3 class="fw-bold mb-0 text-dark"><?= count($farmlands) ?> <span class="fs-6 text-muted fw-normal">Lokasi</span></h3>
                        </div>
                        <div class="stat-icon stat-icon-emerald rounded-4 p-3 bg-success bg-opacity-10 text-success fs-4">
                            <i class="fas fa-seedling"></i>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-widget p-3 rounded-4 bg-white border shadow-xs d-flex align-items-center justify-content-between">
                        <div>
                            <span class="text-muted small fw-semibold d-block mb-1">Total Estimasi Luas</span>
                            <h3 class="fw-bold mb-0 text-dark"><?= number_format($total_luas_m2 / 10000, 2) ?> <span class="fs-6 text-muted fw-normal">Hektar</span></h3>
                            <small class="text-muted">(~<?= number_format($total_luas_m2, 0, ',', '.') ?> m²)</small>
                        </div>
                        <div class="stat-icon stat-icon-purple rounded-4 p-3 bg-primary bg-opacity-10 text-primary fs-4">
                            <i class="fas fa-vector-square"></i>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-widget p-3 rounded-4 bg-white border shadow-xs d-flex align-items-center justify-content-between">
                        <div>
                            <span class="text-muted small fw-semibold d-block mb-1">Terpetakan GPS</span>
                            <h3 class="fw-bold mb-0 text-success"><?= count($farmlands) ?> <span class="fs-6 text-muted fw-normal">Titik Koordinat</span></h3>
                            <small class="text-muted">Siap Ditampilkan ke Pembeli</small>
                        </div>
                        <div class="stat-icon stat-icon-blue rounded-4 p-3 bg-info bg-opacity-10 text-info fs-4">
                            <i class="fas fa-map-marked-alt"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- PETA SEBARAN LAHAN PETANI (INTERACTIVE MAP OVERVIEW) -->
            <div class="card shadow-sm border-0 rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold text-dark">
                        <i class="fas fa-map-marked-alt text-success me-2"></i> Peta Sebaran Seluruh Lahan Pertanian Saya
                    </h5>
                    <span class="badge bg-success bg-opacity-10 text-success fw-bold px-3 py-1 rounded-pill small">
                        Live OpenStreetMap
                    </span>
                </div>
                <div class="card-body p-3">
                    <div id="allFarmlandsMap" class="map-container rounded-4" style="height: 380px;"></div>
                </div>
            </div>

            <!-- TABEL DAFTAR LAHAN -->
            <div class="card shadow-sm border-0 rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold text-dark"><i class="fas fa-list text-primary me-2"></i>Daftar Lahan Terdaftar</h5>
                    <span class="badge bg-light text-muted border"><?= count($farmlands) ?> Lahan</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-figma align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Nama Lahan & Foto</th>
                                    <th>Luas Lahan</th>
                                    <th>Komoditas Tanam</th>
                                    <th>Status Kepemilikan</th>
                                    <th>Titik GPS & Wilayah</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($farmlands)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-5 text-muted">
                                        <i class="fas fa-seedling fa-3x mb-2 opacity-50 d-block"></i>
                                        Anda belum mendaftarkan lahan pertanian. Klik tombol <strong>"Tambah Lahan Baru"</strong> di atas untuk memetakan kebun Anda.
                                    </td>
                                </tr>
                                <?php else: ?>
                                    <?php foreach ($farmlands as $fl): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <img src="<?= $fl['foto_lahan'] ? '/jodohtani/uploads/farmlands/'.$fl['foto_lahan'] : 'https://images.unsplash.com/photo-1500937386664-56d1dfef3854?auto=format&fit=crop&w=120&q=80' ?>" 
                                                     class="rounded-3 me-3 border cursor-pointer" style="width: 54px; height: 54px; object-fit: cover;" 
                                                     alt="Foto Lahan" onclick="showImageModal(this.src, 'Lahan: <?= htmlspecialchars(addslashes($fl['nama_lahan'])) ?>')">
                                                <div>
                                                    <strong class="text-dark d-block"><?= htmlspecialchars($fl['nama_lahan']) ?></strong>
                                                    <small class="text-muted"><?= htmlspecialchars($fl['lokasi_lahan']) ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <strong><?= number_format($fl['luas_lahan'], 2) ?></strong> <?= htmlspecialchars($fl['satuan_luas']) ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-success border px-2 py-1">
                                                <?= htmlspecialchars($fl['komoditas_tanam'] ?: 'Bermacam Komoditas') ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge bg-primary bg-opacity-10 text-primary fw-bold px-2 py-1 rounded-pill">
                                                <?= htmlspecialchars($fl['status_kepemilikan']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="small fw-semibold text-dark">
                                                <?= htmlspecialchars(($fl['kota'] ? $fl['kota'].', ' : '') . ($fl['provinsi'] ?? '-')) ?>
                                            </div>
                                            <?php if (!empty($fl['latitude']) && !empty($fl['longitude'])): ?>
                                                <a href="https://www.google.com/maps?q=<?= $fl['latitude'] ?>,<?= $fl['longitude'] ?>" target="_blank" class="small text-decoration-none text-success">
                                                    <i class="fas fa-map-marker-alt text-danger me-1"></i> <?= round($fl['latitude'], 4) ?>, <?= round($fl['longitude'], 4) ?>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-inline-flex gap-1">
                                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2.5" 
                                                        onclick="openEditLahanModal(<?= htmlspecialchars(json_encode($fl)) ?>)" title="Edit Lahan">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <form method="POST" action="" class="m-0" onsubmit="return confirm('Hapus data lahan ini?')">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="lahan_id" value="<?= $fl['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2.5" title="Hapus Lahan">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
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

        </main>
    </div>
</div>

<!-- ================= MODAL TAMBAH LAHAN (EXTRA-LARGE 2-COLUMN LAYOUT) ================= -->
<div class="modal fade" id="modalAddLahan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <form method="POST" action="" enctype="multipart/form-data" class="modal-content border-0 shadow-lg rounded-4 overflow-hidden" style="max-height: 90vh; display: flex; flex-direction: column;">
            <input type="hidden" name="action" value="add">
            
            <div class="modal-header bg-success text-white py-3 px-4 flex-shrink-0">
                <h5 class="modal-title fw-bold text-white d-flex align-items-center gap-2">
                    <i class="fas fa-seedling"></i> Tambah & Petakan Lahan Pertanian Baru
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <div class="modal-body p-4" style="overflow-y: auto; flex-grow: 1;">
                <div class="row g-4">
                    
                    <!-- KOLOM KIRI: IDENTITAS & DATA LOKASI -->
                    <div class="col-lg-6 border-end-lg pe-lg-4">
                        <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                            <span class="badge bg-success rounded-circle p-1.5"><i class="fas fa-info text-white"></i></span>
                            1. Data Pokok Lahan
                        </h6>

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Nama / Kode Identitas Lahan <span class="text-danger">*</span></label>
                            <input type="text" name="nama_lahan" class="form-control" placeholder="Contoh: Kebun Sayur Lereng Cisarua Blok A" required>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-7">
                                <label class="form-label fw-bold small">Luas Lahan <span class="text-danger">*</span></label>
                                <input type="number" step="any" name="luas_lahan" class="form-control" placeholder="Contoh: 2.5" required min="0.01">
                            </div>
                            <div class="col-sm-5">
                                <label class="form-label fw-bold small">Satuan <span class="text-danger">*</span></label>
                                <select name="satuan_luas" class="form-select" required>
                                    <option value="Hektar">Hektar (Ha)</option>
                                    <option value="m2" selected>Meter² (m²)</option>
                                    <option value="Are">Are</option>
                                    <option value="Bahu">Bahu / Rante</option>
                                </select>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label fw-bold small">Status Kepemilikan <span class="text-danger">*</span></label>
                                <select name="status_kepemilikan" class="form-select" required>
                                    <option value="Milik Sendiri">Milik Sendiri (SHM/Girik)</option>
                                    <option value="Sewa">Sewa / Kontrak</option>
                                    <option value="Bagi Hasil">Bagi Hasil (Moro/Maron)</option>
                                    <option value="Tanah Adat">Tanah Adat / Ulayat</option>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label fw-bold small">Komoditas Tanam</label>
                                <input type="text" name="komoditas_tanam" class="form-control" placeholder="Contoh: Padi IR64 & Cabai">
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label fw-bold small">Provinsi <span class="text-danger">*</span></label>
                                <select name="provinsi" id="select_prov_add" class="form-select" required>
                                    <option value="">-- Pilih Provinsi --</option>
                                    <?php foreach(array_keys($locations) as $p): ?>
                                        <option value="<?= htmlspecialchars($p) ?>"><?= htmlspecialchars($p) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label fw-bold small">Kota / Kabupaten <span class="text-danger">*</span></label>
                                <select name="kota" id="select_kota_add" class="form-select" required disabled>
                                    <option value="">-- Pilih Kota / Kabupaten --</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Alamat Jalan / Patokan Kebun <span class="text-danger">*</span></label>
                            <textarea name="lokasi_lahan" class="form-control" rows="2" placeholder="Nama Dusun, Blok Kebun, RT/RW, Patokan..." required></textarea>
                        </div>
                    </div>

                    <!-- KOLOM KANAN: PETA GPS & FOTO -->
                    <div class="col-lg-6 ps-lg-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                <span class="badge bg-danger rounded-circle p-1.5"><i class="fas fa-map-pin text-white"></i></span>
                                2. Titik Koordinat GPS Peta
                            </h6>
                            <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-3 py-1 fw-semibold" onclick="locateUserGPS('add')">
                                <i class="fas fa-crosshairs me-1 text-danger"></i> Ambil Titik GPS Saya
                            </button>
                        </div>
                        
                        <p class="text-muted small mb-2" style="font-size: 0.78rem;">
                            Klik pada peta atau geser pin merah untuk menandai letak kebun Anda secara tepat.
                        </p>
                        
                        <!-- Leaflet Map Container -->
                        <div id="mapPickerAdd" class="map-picker mb-2"></div>

                        <!-- Live Coordinates Inputs -->
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small text-muted mb-1">Latitude (Lintang)</label>
                                <input type="text" name="latitude" id="lat_add" class="form-control form-control-sm font-monospace bg-light" value="-6.917464" required readonly>
                            </div>
                            <div class="col-6">
                                <label class="form-label small text-muted mb-1">Longitude (Bujur)</label>
                                <input type="text" name="longitude" id="lng_add" class="form-control form-control-sm font-monospace bg-light" value="107.619123" required readonly>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Unggah Foto Kebun / Lahan</label>
                            <input type="file" name="foto_lahan" class="form-control form-control-sm" accept="image/*" data-preview="previewFotoLahanAdd">
                            <img id="previewFotoLahanAdd" class="image-preview-box mt-2 rounded-3 border" style="max-height: 110px; display: none;" alt="Pratinjau Foto Lahan">
                        </div>

                        <div class="mb-2">
                            <label class="form-label fw-bold small">Catatan Tambahan (Kondisi Tanah, Irigasi, Akses Jalan)</label>
                            <textarea name="catatan" class="form-control form-control-sm" rows="2" placeholder="Contoh: Tanah gembur vulkanik, irigasi lancar, akses jalan muat truk."></textarea>
                        </div>
                    </div>

                </div>
            </div>

            <div class="modal-footer bg-light py-3 px-4 border-top flex-shrink-0">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success fw-bold rounded-pill px-5 shadow-sm">
                    <i class="fas fa-save me-1.5"></i> Simpan Data Lahan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL EDIT LAHAN (EXTRA-LARGE 2-COLUMN LAYOUT) ================= -->
<div class="modal fade" id="modalEditLahan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <form method="POST" action="" enctype="multipart/form-data" class="modal-content border-0 shadow-lg rounded-4 overflow-hidden" style="max-height: 90vh; display: flex; flex-direction: column;">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="lahan_id" id="edit_lahan_id">
            
            <div class="modal-header bg-primary text-white py-3 px-4 flex-shrink-0">
                <h5 class="modal-title fw-bold text-white d-flex align-items-center gap-2">
                    <i class="fas fa-edit"></i> Edit & Perbarui Data Lahan Pertanian
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <div class="modal-body p-4" style="overflow-y: auto; flex-grow: 1;">
                <div class="row g-4">
                    
                    <!-- KOLOM KIRI: DATA POKOK -->
                    <div class="col-lg-6 border-end-lg pe-lg-4">
                        <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                            <span class="badge bg-primary rounded-circle p-1.5"><i class="fas fa-info text-white"></i></span>
                            1. Data Pokok Lahan
                        </h6>

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Nama / Kode Identitas Lahan <span class="text-danger">*</span></label>
                            <input type="text" name="nama_lahan" id="edit_nama_lahan" class="form-control" required>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-7">
                                <label class="form-label fw-bold small">Luas Lahan <span class="text-danger">*</span></label>
                                <input type="number" step="any" name="luas_lahan" id="edit_luas_lahan" class="form-control" required min="0.01">
                            </div>
                            <div class="col-sm-5">
                                <label class="form-label fw-bold small">Satuan <span class="text-danger">*</span></label>
                                <select name="satuan_luas" id="edit_satuan_luas" class="form-select" required>
                                    <option value="Hektar">Hektar (Ha)</option>
                                    <option value="m2">Meter² (m²)</option>
                                    <option value="Are">Are</option>
                                    <option value="Bahu">Bahu / Rante</option>
                                </select>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label fw-bold small">Status Kepemilikan <span class="text-danger">*</span></label>
                                <select name="status_kepemilikan" id="edit_status_kepemilikan" class="form-select" required>
                                    <option value="Milik Sendiri">Milik Sendiri (SHM/Girik)</option>
                                    <option value="Sewa">Sewa / Kontrak</option>
                                    <option value="Bagi Hasil">Bagi Hasil (Moro/Maron)</option>
                                    <option value="Tanah Adat">Tanah Adat / Ulayat</option>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label fw-bold small">Komoditas Tanam</label>
                                <input type="text" name="komoditas_tanam" id="edit_komoditas_tanam" class="form-control">
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label fw-bold small">Provinsi <span class="text-danger">*</span></label>
                                <select name="provinsi" id="select_prov_edit" class="form-select" required>
                                    <option value="">-- Pilih Provinsi --</option>
                                    <?php foreach(array_keys($locations) as $p): ?>
                                        <option value="<?= htmlspecialchars($p) ?>"><?= htmlspecialchars($p) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label fw-bold small">Kota / Kabupaten <span class="text-danger">*</span></label>
                                <select name="kota" id="select_kota_edit" class="form-select" required>
                                    <option value="">-- Pilih Kota / Kabupaten --</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Alamat Jalan / Patokan Kebun <span class="text-danger">*</span></label>
                            <textarea name="lokasi_lahan" id="edit_lokasi_lahan" class="form-control" rows="2" required></textarea>
                        </div>
                    </div>

                    <!-- KOLOM KANAN: PETA & FOTO -->
                    <div class="col-lg-6 ps-lg-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                <span class="badge bg-primary rounded-circle p-1.5"><i class="fas fa-map-pin text-white"></i></span>
                                2. Titik Koordinat GPS Peta
                            </h6>
                            <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-3 py-1 fw-semibold" onclick="locateUserGPS('edit')">
                                <i class="fas fa-crosshairs me-1 text-danger"></i> Ambil Titik GPS Saya
                            </button>
                        </div>

                        <p class="text-muted small mb-2" style="font-size: 0.78rem;">
                            Geser pin atau klik lokasi baru pada peta untuk memindahkan titik koordinat.
                        </p>

                        <!-- Leaflet Map Container -->
                        <div id="mapPickerEdit" class="map-picker mb-2"></div>

                        <!-- Live Coordinates Inputs -->
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small text-muted mb-1">Latitude</label>
                                <input type="text" name="latitude" id="lat_edit" class="form-control form-control-sm font-monospace bg-light" required readonly>
                            </div>
                            <div class="col-6">
                                <label class="form-label small text-muted mb-1">Longitude</label>
                                <input type="text" name="longitude" id="lng_edit" class="form-control form-control-sm font-monospace bg-light" required readonly>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Foto Kebun (Biarkan kosong jika tidak diubah)</label>
                            <input type="file" name="foto_lahan" class="form-control form-control-sm" accept="image/*" data-preview="previewFotoLahanEdit">
                            <img id="previewFotoLahanEdit" class="image-preview-box mt-2 rounded-3 border" style="max-height: 110px;" alt="Foto Lahan">
                        </div>

                        <div class="mb-2">
                            <label class="form-label fw-bold small">Catatan Tambahan</label>
                            <textarea name="catatan" id="edit_catatan" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                    </div>

                </div>
            </div>

            <div class="modal-footer bg-light py-3 px-4 border-top flex-shrink-0">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary fw-bold rounded-pill px-5 shadow-sm">
                    <i class="fas fa-save me-1.5"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
window.indonesiaLocations = <?= json_encode($locations) ?>;
const farmlandsData = <?= json_encode($farmlands) ?>;

// Koordinat default provinsi Indonesia untuk auto-pan map
const provinceCoordinates = {
    'Aceh': [4.695135, 96.7493993],
    'Sumatera Utara': [2.1153547, 99.5450974],
    'Sumatera Barat': [-0.7399397, 100.8000051],
    'Riau': [0.293347, 101.7068294],
    'Kepulauan Riau': [3.9456514, 108.1428669],
    'Jambi': [-1.4851831, 102.4380581],
    'Sumatera Selatan': [-3.3194374, 104.1694653],
    'Bangka Belitung': [-2.7410513, 106.4405872],
    'Bengkulu': [-3.5778471, 102.3463875],
    'Lampung': [-4.5585849, 105.4068079],
    'DKI Jakarta': [-6.2087634, 106.845599],
    'Jawa Barat': [-6.917464, 107.619123],
    'Jawa Tengah': [-7.150975, 110.1402594],
    'DI Yogyakarta': [-7.8753849, 110.4262088],
    'Jawa Timur': [-7.5360639, 112.2384017],
    'Banten': [-6.4058172, 106.0640179],
    'Bali': [-8.4095178, 115.188916],
    'Nusa Tenggara Barat': [-8.6529334, 117.3616476],
    'Nusa Tenggara Timur': [-8.6573819, 121.0793705],
    'Kalimantan Barat': [-0.2787808, 111.4752851],
    'Kalimantan Tengah': [-1.6814878, 113.3823545],
    'Kalimantan Selatan': [-3.0926415, 115.2837585],
    'Kalimantan Timur': [0.5386586, 116.419389],
    'Kalimantan Utara': [3.0730929, 116.0413889],
    'Sulawesi Utara': [0.6246932, 123.9750018],
    'Sulawesi Tengah': [-1.4300254, 121.4456179],
    'Sulawesi Selatan': [-3.6687994, 119.9740534],
    'Sulawesi Tenggara': [-4.14491, 122.174605],
    'Gorontalo': [0.6999372, 122.4467238],
    'Sulawesi Barat': [-2.8441371, 119.2320784],
    'Maluku': [-3.2384616, 130.1452734],
    'Maluku Utara': [1.5709993, 127.8087693],
    'Papua': [-4.269928, 138.0803529],
    'Papua Barat': [-1.3361154, 133.1747162]
};

// Custom Glowing Pin Icon Maker
function createCustomMapPin() {
    return L.divIcon({
        className: 'custom-map-pin',
        html: '<div class="pin-pulse"></div><div class="pin-head"><i class="fas fa-location-dot"></i></div>',
        iconSize: [38, 38],
        iconAnchor: [19, 38],
        popupAnchor: [0, -38]
    });
}

// Chained Select Location Helpers with Auto-Pan
function setupChainedLocation(provId, kotaId, mode, defaultKota = '') {
    const provEl = document.getElementById(provId);
    const kotaEl = document.getElementById(kotaId);
    if (!provEl || !kotaEl) return;

    provEl.addEventListener('change', function() {
        const prov = this.value;
        kotaEl.innerHTML = '<option value="">-- Pilih Kota / Kabupaten --</option>';
        if (prov && window.indonesiaLocations[prov]) {
            window.indonesiaLocations[prov].forEach(function(c) {
                const opt = document.createElement('option');
                opt.value = c;
                opt.textContent = c;
                if (c === defaultKota) opt.selected = true;
                kotaEl.appendChild(opt);
            });
            kotaEl.disabled = false;

            // Auto-pan map to province center
            if (provinceCoordinates[prov]) {
                const [pLat, pLng] = provinceCoordinates[prov];
                if (mode === 'add' && addPickerMap && addMarker) {
                    addPickerMap.flyTo([pLat, pLng], 10, { duration: 1 });
                    addMarker.setLatLng([pLat, pLng]);
                    document.getElementById('lat_add').value = pLat.toFixed(7);
                    document.getElementById('lng_add').value = pLng.toFixed(7);
                } else if (mode === 'edit' && editPickerMap && editMarker) {
                    editPickerMap.flyTo([pLat, pLng], 10, { duration: 1 });
                    editMarker.setLatLng([pLat, pLng]);
                    document.getElementById('lat_edit').value = pLat.toFixed(7);
                    document.getElementById('lng_edit').value = pLng.toFixed(7);
                }
            }
        } else {
            kotaEl.disabled = true;
        }
    });
}

setupChainedLocation('select_prov_add', 'select_kota_add', 'add');
setupChainedLocation('select_prov_edit', 'select_kota_edit', 'edit');

// ================= LEAFLET MAPS IMPLEMENTATION =================
let overviewMap, addPickerMap, addMarker, editPickerMap, editMarker;

function initOverviewMap() {
    if (typeof L === 'undefined') return;
    const mapContainer = document.getElementById('allFarmlandsMap');
    if (!mapContainer || overviewMap) return;

    // 1. Initialise Overview Map
    overviewMap = L.map('allFarmlandsMap').setView([-6.917464, 107.619123], 8);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap'
    }).addTo(overviewMap);

    const bounds = [];
    farmlandsData.forEach(function(fl) {
        const lat = parseFloat(fl.latitude) || -6.917464;
        const lng = parseFloat(fl.longitude) || 107.619123;
        bounds.push([lat, lng]);

        const imgUrl = fl.foto_lahan ? '/jodohtani/uploads/farmlands/' + fl.foto_lahan : 'https://images.unsplash.com/photo-1500937386664-56d1dfef3854?auto=format&fit=crop&w=300&q=80';
        const popupContent = `
            <div style="min-width: 200px;">
                <img src="${imgUrl}" style="width: 100%; height: 110px; object-fit: cover; border-radius: 8px; margin-bottom: 8px;">
                <h6 style="font-weight: 700; margin-bottom: 2px; color: #0f172a;">${fl.nama_lahan}</h6>
                <div style="font-size: 0.8rem; color: #059669; font-weight: 600; margin-bottom: 4px;">
                    <i class="fas fa-vector-square me-1"></i> Luas: ${fl.luas_lahan} ${fl.satuan_luas}
                </div>
                <div style="font-size: 0.75rem; color: #64748b; margin-bottom: 6px;">
                    <i class="fas fa-seedling text-warning me-1"></i> ${fl.komoditas_tanam || 'Komoditas Campuran'}
                </div>
                <div style="font-size: 0.75rem; color: #475569; margin-bottom: 8px;">
                    <i class="fas fa-map-marker-alt text-danger me-1"></i> ${fl.lokasi_lahan}
                </div>
                <a href="https://www.google.com/maps?q=${lat},${lng}" target="_blank" class="btn btn-sm btn-success w-100 rounded-pill text-white py-1" style="font-size: 0.75rem;">
                    <i class="fas fa-directions me-1"></i> Buka Google Maps
                </a>
            </div>
        `;

        L.marker([lat, lng], { icon: createCustomMapPin() }).addTo(overviewMap).bindPopup(popupContent);
    });

    if (bounds.length > 0) {
        overviewMap.fitBounds(bounds, { padding: [40, 40], maxZoom: 14 });
    }
}

document.addEventListener('DOMContentLoaded', function() {
    if (typeof L !== 'undefined') {
        initOverviewMap();
    } else {
        window.addEventListener('load', initOverviewMap);
    }

    // 2. Setup Add Map Picker on Modal Show
    const modalAddEl = document.getElementById('modalAddLahan');
    modalAddEl.addEventListener('shown.bs.modal', function () {
        setTimeout(function() {
            if (!addPickerMap) {
                const initialLat = -6.917464, initialLng = 107.619123;
                addPickerMap = L.map('mapPickerAdd').setView([initialLat, initialLng], 13);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '&copy; OpenStreetMap'
                }).addTo(addPickerMap);

                addMarker = L.marker([initialLat, initialLng], { 
                    draggable: true,
                    icon: createCustomMapPin()
                }).addTo(addPickerMap);
                
                function updateAddCoords(lat, lng) {
                    document.getElementById('lat_add').value = lat.toFixed(7);
                    document.getElementById('lng_add').value = lng.toFixed(7);
                }

                addMarker.on('dragend', function (e) {
                    const pos = e.target.getLatLng();
                    updateAddCoords(pos.lat, pos.lng);
                });

                addPickerMap.on('click', function (e) {
                    addMarker.setLatLng(e.latlng);
                    updateAddCoords(e.latlng.lat, e.latlng.lng);
                });
            } else {
                addPickerMap.invalidateSize();
            }
        }, 150);
    });

    // 3. Setup Edit Map Picker on Modal Show
    const modalEditEl = document.getElementById('modalEditLahan');
    modalEditEl.addEventListener('shown.bs.modal', function () {
        if (editPickerMap) {
            editPickerMap.invalidateSize();
        }
    });
});

function openEditLahanModal(fl) {
    document.getElementById('edit_lahan_id').value = fl.id;
    document.getElementById('edit_nama_lahan').value = fl.nama_lahan;
    document.getElementById('edit_luas_lahan').value = fl.luas_lahan;
    document.getElementById('edit_satuan_luas').value = fl.satuan_luas;
    document.getElementById('edit_status_kepemilikan').value = fl.status_kepemilikan;
    document.getElementById('edit_komoditas_tanam').value = fl.komoditas_tanam || '';
    document.getElementById('edit_lokasi_lahan').value = fl.lokasi_lahan;
    document.getElementById('edit_catatan').value = fl.catatan || '';

    const lat = parseFloat(fl.latitude) || -6.917464;
    const lng = parseFloat(fl.longitude) || 107.619123;
    document.getElementById('lat_edit').value = lat.toFixed(7);
    document.getElementById('lng_edit').value = lng.toFixed(7);

    // Set Province & City
    const provEl = document.getElementById('select_prov_edit');
    provEl.value = fl.provinsi || '';
    
    const kotaEl = document.getElementById('select_kota_edit');
    kotaEl.innerHTML = '<option value="">-- Pilih Kota / Kabupaten --</option>';
    if (fl.provinsi && window.indonesiaLocations[fl.provinsi]) {
        window.indonesiaLocations[fl.provinsi].forEach(function(c) {
            const opt = document.createElement('option');
            opt.value = c;
            opt.textContent = c;
            if (c === fl.kota) opt.selected = true;
            kotaEl.appendChild(opt);
        });
        kotaEl.disabled = false;
    }

    const previewImg = document.getElementById('previewFotoLahanEdit');
    if (fl.foto_lahan) {
        previewImg.src = '/jodohtani/uploads/farmlands/' + fl.foto_lahan;
        previewImg.style.display = 'block';
    } else {
        previewImg.style.display = 'none';
    }

    const modal = new bootstrap.Modal(document.getElementById('modalEditLahan'));
    modal.show();

    setTimeout(function() {
        if (!editPickerMap) {
            editPickerMap = L.map('mapPickerEdit').setView([lat, lng], 13);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap'
            }).addTo(editPickerMap);

            editMarker = L.marker([lat, lng], { 
                draggable: true,
                icon: createCustomMapPin()
            }).addTo(editPickerMap);

            function updateEditCoords(lt, lg) {
                document.getElementById('lat_edit').value = lt.toFixed(7);
                document.getElementById('lng_edit').value = lg.toFixed(7);
            }

            editMarker.on('dragend', function (e) {
                const pos = e.target.getLatLng();
                updateEditCoords(pos.lat, pos.lng);
            });

            editPickerMap.on('click', function (e) {
                editMarker.setLatLng(e.latlng);
                updateEditCoords(e.latlng.lat, e.latlng.lng);
            });
        } else {
            editPickerMap.setView([lat, lng], 13);
            editMarker.setLatLng([lat, lng]);
            editPickerMap.invalidateSize();
        }
    }, 250);
}

function locateUserGPS(mode) {
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function(pos) {
            const lat = pos.coords.latitude;
            const lng = pos.coords.longitude;
            if (mode === 'add' && addPickerMap && addMarker) {
                addPickerMap.flyTo([lat, lng], 15, { duration: 1 });
                addMarker.setLatLng([lat, lng]);
                document.getElementById('lat_add').value = lat.toFixed(7);
                document.getElementById('lng_add').value = lng.toFixed(7);
            } else if (mode === 'edit' && editPickerMap && editMarker) {
                editPickerMap.flyTo([lat, lng], 15, { duration: 1 });
                editMarker.setLatLng([lat, lng]);
                document.getElementById('lat_edit').value = lat.toFixed(7);
                document.getElementById('lng_edit').value = lng.toFixed(7);
            }
        }, function(err) {
            alert('Tidak dapat mendeteksi lokasi otomatis. Silakan klik langsung pada peta untuk menandai titik kebun.');
        });
    } else {
        alert('Browser Anda tidak mendukung deteksi lokasi otomatis.');
    }
}
</script>

<?php require_once '../includes/footer.php'; ?>
