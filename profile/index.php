<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/locations.php';

require_login();
$user_id = get_current_user_id();
$locations = get_indonesia_locations();

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Ambil daftar lahan jika petani
$farmlands = [];
if ($user['role'] == 'petani') {
    $stmt_fl = $pdo->prepare("SELECT * FROM farmlands WHERE user_id = ? ORDER BY id DESC");
    $stmt_fl->execute([$user_id]);
    $farmlands = $stmt_fl->fetchAll();
}

// Handle Delete Foto Profil
if (isset($_GET['action']) && $_GET['action'] == 'delete_photo') {
    if (!empty($user['foto_profil'])) {
        $old_path = '../uploads/profiles/' . $user['foto_profil'];
        if (file_exists($old_path)) @unlink($old_path);
        $pdo->prepare("UPDATE users SET foto_profil = NULL WHERE id = ?")->execute([$user_id]);
        set_flash_message('success', 'Foto profil berhasil dihapus.');
    }
    redirect('/jodohtani/profile/index.php');
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nama = sanitize($_POST['nama_lengkap'] ?? $user['nama_lengkap']);
    $no_hp = sanitize($_POST['no_hp'] ?? $user['no_hp']);
    $alamat = sanitize($_POST['alamat'] ?? $user['alamat']);
    $provinsi = sanitize($_POST['provinsi'] ?? $user['provinsi']);
    $kota = sanitize($_POST['kota'] ?? $user['kota']);
    $kode_pos = sanitize($_POST['kode_pos'] ?? $user['kode_pos']);
    $patokan_alamat = sanitize($_POST['patokan_alamat'] ?? $user['patokan_alamat']);
    
    $nama_bank = sanitize($_POST['nama_bank'] ?? $user['nama_bank']);
    $no_rekening = sanitize($_POST['no_rekening'] ?? $user['no_rekening']);
    $atas_nama = sanitize($_POST['atas_nama_rekening'] ?? $user['atas_nama_rekening']);

    $foto_profil = $user['foto_profil'];

    // Handle Upload Foto Profil
    if (isset($_FILES['foto_profil']) && $_FILES['foto_profil']['error'] == 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($_FILES['foto_profil']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, $allowed) && $_FILES['foto_profil']['size'] <= 5 * 1024 * 1024) {
            // Gunakan Cloud API untuk Vercel Compatibility
            $cloud_url = upload_image_to_cloud($_FILES['foto_profil']['tmp_name'], $_FILES['foto_profil']['name']);
            if ($cloud_url) {
                if (!empty($foto_profil) && !str_starts_with($foto_profil, 'http') && file_exists('../uploads/profiles/' . $foto_profil)) {
                    @unlink('../uploads/profiles/' . $foto_profil);
                }
                $foto_profil = $cloud_url;
            }
        }
    }

    // Update profil
    $stmt = $pdo->prepare("UPDATE users SET nama_lengkap = ?, no_hp = ?, foto_profil = ?, alamat = ?, kota = ?, provinsi = ?, kode_pos = ?, patokan_alamat = ?, nama_bank = ?, no_rekening = ?, atas_nama_rekening = ? WHERE id = ?");
    $stmt->execute([$nama, $no_hp, $foto_profil, $alamat, $kota, $provinsi, $kode_pos, $patokan_alamat, $nama_bank, $no_rekening, $atas_nama, $user_id]);
    
    $_SESSION['user_name'] = $nama;
    set_flash_message('success', 'Profil dan data akun berhasil disimpan.');
    redirect('/jodohtani/profile/index.php');
}

$avatar_url = get_user_avatar_url($user['foto_profil'] ?? '', $user['role'], $user['nama_lengkap']);

$active_menu = 'profile';
$page_title = "Profil & Data Usaha - JodohTani";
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
                <h1 class="h2 fw-bold text-dark mb-1">Profil <?= ($user['role'] == 'petani') ? 'Petani' : 'Pengguna' ?></h1>
                <p class="text-muted small mb-0">Kelola data diri, usaha, dan dokumen verifikasi Anda.</p>
            </div>

            <?php display_flash_message(); ?>

            <form method="POST" action="" enctype="multipart/form-data">
                
                <!-- ================= DUA KOLOM UTAMA (FIGMA STYLE) ================= -->
                <div class="row g-4 mb-4">
                    
                    <!-- Kolom Kiri: Avatar Card, Trust Score, Dokumen Status -->
                    <div class="col-lg-4 d-flex flex-column gap-3">
                        
                        <!-- 1. Avatar & Rating Card -->
                        <div class="card-figma text-center p-4">
                            <div class="position-relative d-inline-block mx-auto mb-3">
                                <img src="<?= $avatar_url ?>" class="rounded-4 border shadow-sm" style="width: 130px; height: 130px; object-fit: cover;" alt="<?= htmlspecialchars($user['nama_lengkap']) ?>" loading="lazy" decoding="async">
                                <span class="badge bg-success position-absolute bottom-0 end-0 m-1 rounded-circle p-1.5 border border-2 border-white" title="Akun Terverifikasi">
                                    <i class="fas fa-check" style="font-size: 0.75rem;"></i>
                                </span>
                            </div>

                            <h3 class="h5 fw-bold text-dark mb-1"><?= htmlspecialchars($user['nama_lengkap']) ?></h3>
                            <p class="text-muted small mb-2"><?= ($user['role'] == 'petani') ? 'Petani Binaan Utama' : 'Mitra Pembeli Aktif' ?></p>
                            
                            <div class="text-warning small mb-3">
                                <i class="fas fa-star"></i>
                                <strong class="text-dark ms-1">4.8</strong>
                                <span class="text-muted">(120 Ulasan)</span>
                            </div>

                            <!-- Trust Score Widget (Figma Style) -->
                            <div class="p-3 rounded-3 bg-light border text-start mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1.5">
                                    <span class="small fw-bold text-dark">Trust Score</span>
                                    <strong class="h5 fw-bold text-success m-0">92/100</strong>
                                </div>
                                <div class="progress mb-1.5" style="height: 6px;">
                                    <div class="progress-bar bg-success" style="width: 92%;"></div>
                                </div>
                                <small class="text-muted" style="font-size: 0.72rem;">Sangat Dipercaya. Status: Premium</small>
                            </div>

                            <!-- Input Foto Profil -->
                            <div class="mb-2">
                                <label for="fileAvatar" class="btn btn-sm btn-outline-forest w-100 py-2 cursor-pointer">
                                    <i class="fas fa-pen me-1"></i> Edit Foto Profil
                                </label>
                                <input type="file" id="fileAvatar" name="foto_profil" class="d-none" accept="image/*" onchange="this.form.submit()">
                            </div>
                        </div>

                        <!-- 2. Status Dokumen Card (Figma Style) -->
                        <div class="card-figma p-4">
                            <h4 class="h6 fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                                <i class="fas fa-shield-alt text-success"></i> Status Dokumen
                            </h4>
                            
                            <div class="d-flex flex-column gap-2.5">
                                <div class="d-flex justify-content-between align-items-center p-2 rounded-2 bg-light border">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="far fa-id-card text-muted"></i>
                                        <span class="small text-dark">KTP & Selfie</span>
                                    </div>
                                    <span class="badge bg-success bg-opacity-15 text-success rounded-pill px-2 py-1" style="font-size: 0.72rem;">● Disetujui</span>
                                </div>

                                <div class="d-flex justify-content-between align-items-center p-2 rounded-2 bg-light border">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="fas fa-file-contract text-muted"></i>
                                        <span class="small text-dark">Surat Lahan</span>
                                    </div>
                                    <span class="badge bg-success bg-opacity-15 text-success rounded-pill px-2 py-1" style="font-size: 0.72rem;">● Disetujui</span>
                                </div>

                                <div class="d-flex justify-content-between align-items-center p-2 rounded-2 bg-light border">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="fas fa-university text-muted"></i>
                                        <span class="small text-dark">Rekening Bank</span>
                                    </div>
                                    <span class="badge bg-success bg-opacity-15 text-success rounded-pill px-2 py-1" style="font-size: 0.72rem;">● Disetujui</span>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- Kolom Kanan: Data Diri, Data Usaha, Data Lahan -->
                    <div class="col-lg-8 d-flex flex-column gap-3">
                        
                        <!-- 1. Data Diri Card (Figma Style) -->
                        <div class="card-figma p-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h3 class="h6 fw-bold text-dark m-0">Data Diri</h3>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted mb-1">Nama Lengkap</label>
                                    <input type="text" name="nama_lengkap" class="form-control" style="height: 44px;" value="<?= htmlspecialchars($user['nama_lengkap']) ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted mb-1">Nomor Telepon (WhatsApp)</label>
                                    <input type="text" name="no_hp" class="form-control" style="height: 44px;" value="<?= htmlspecialchars($user['no_hp']) ?>" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-bold text-muted mb-1">Alamat Lengkap</label>
                                    <input type="text" name="alamat" class="form-control" style="height: 44px;" value="<?= htmlspecialchars($user['alamat'] ?: 'Jl. Agro Mandiri No. 12, Desa Suka Maju, Kec. Agraria, Subang, Jawa Barat 41234') ?>" placeholder="Nama jalan, nomor rumah, RT/RW, kecamatan">
                                </div>
                            </div>
                        </div>

                        <!-- 2. Data Usaha Card (Figma Style) -->
                        <div class="card-figma p-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h3 class="h6 fw-bold text-dark m-0">Data Usaha</h3>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted mb-1">Nama Kelompok Tani / Usaha</label>
                                    <input type="text" class="form-control" style="height: 44px;" value="Maju Jaya Bersama" placeholder="Nama kelompok tani">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted mb-1">Komoditas Utama</label>
                                    <input type="text" class="form-control" style="height: 44px;" value="Padi, Jagung, Kedelai" placeholder="Contoh: Padi, Jagung">
                                </div>
                            </div>
                        </div>

                        <!-- 3. Data Lahan Card (Figma Style) -->
                        <?php if ($user['role'] == 'petani'): ?>
                            <div class="card-figma p-4" id="farmlandSection">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h3 class="h6 fw-bold text-dark m-0">Data Lahan</h3>
                                    <a href="/jodohtani/profile/lahan.php" class="btn btn-sm btn-outline-forest rounded-pill px-3">
                                        + Tambah Lahan
                                    </a>
                                </div>

                                <div class="d-flex flex-column gap-2.5">
                                    <?php if (empty($farmlands)): ?>
                                        <div class="p-3 rounded-3 bg-light border d-flex justify-content-between align-items-center">
                                            <div class="d-flex align-items-center gap-3">
                                                <div class="p-2.5 rounded-2 bg-success bg-opacity-15 text-success">
                                                    <i class="fas fa-mountain"></i>
                                                </div>
                                                <div>
                                                    <strong class="text-dark small d-block">Lahan Sawah Utama (Blok A)</strong>
                                                    <small class="text-muted">Luas: 2.5 Hektar • Irigasi Teknis</small>
                                                </div>
                                            </div>
                                            <span class="badge bg-light text-muted border px-2.5 py-1.5 rounded-pill small">Subang, Jawa Barat</span>
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($farmlands as $fl): ?>
                                            <div class="p-3 rounded-3 bg-light border d-flex justify-content-between align-items-center">
                                                <div class="d-flex align-items-center gap-3">
                                                    <div class="p-2.5 rounded-2 bg-success bg-opacity-15 text-success">
                                                        <i class="fas fa-seedling"></i>
                                                    </div>
                                                    <div>
                                                        <strong class="text-dark small d-block"><?= htmlspecialchars($fl['nama_lahan']) ?></strong>
                                                        <small class="text-muted">Luas: <?= $fl['luas_lahan'] ?> <?= htmlspecialchars($fl['satuan_luas']) ?> • <?= htmlspecialchars($fl['status_kepemilikan']) ?></small>
                                                    </div>
                                                </div>
                                                <span class="badge bg-light text-muted border px-2.5 py-1.5 rounded-pill small"><?= htmlspecialchars($fl['lokasi_lahan'] ?: 'Jawa Barat') ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Action Buttons (Figma Style) -->
                        <div class="d-flex justify-content-end align-items-center gap-3 pt-2">
                            <a href="/jodohtani/index.php" class="text-muted small fw-bold text-decoration-none">Batal</a>
                            <button type="submit" class="btn btn-forest px-4 py-2.5">
                                Simpan Perubahan
                            </button>
                        </div>

                    </div>

                </div>

            </form>

        </main>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
