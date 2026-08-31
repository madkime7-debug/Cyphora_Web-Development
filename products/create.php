<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/locations.php';

require_role('petani');
$user_id = get_current_user_id();
$locations = get_indonesia_locations();

// Fetch farmlands of this farmer for optional auto-select
$stmt_fl = $pdo->prepare("SELECT * FROM farmlands WHERE user_id = ?");
$stmt_fl->execute([$user_id]);
$my_farmlands = $stmt_fl->fetchAll();

// Auto-update schema to ensure the new columns exist
try {
    $pdo->exec("ALTER TABLE products ADD COLUMN tanggal_panen DATE NULL AFTER nama_produk");
    $pdo->exec("ALTER TABLE products ADD COLUMN harga_perkilo DECIMAL(15,2) NULL AFTER satuan");
} catch (PDOException $e) { /* Ignore if exists */ }

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nama = sanitize($_POST['nama_produk']);
    $tanggal_panen = !empty($_POST['tanggal_panen']) ? sanitize($_POST['tanggal_panen']) : null;
    $kategori = (int)$_POST['category_id'];
    $farmland_id = !empty($_POST['farmland_id']) ? (int)$_POST['farmland_id'] : null;
    $deskripsi = sanitize($_POST['deskripsi']);
    $jumlah = (float)$_POST['jumlah'];
    $satuan = sanitize($_POST['satuan']);
    $harga_perkilo = (float)($_POST['harga_perkilo'] ?? 0);
    
    // Auto-calculate total price
    $harga = $jumlah * $harga_perkilo;
    
    $lokasi_kota = sanitize($_POST['kota'] ?? '');
    $lokasi_prov = sanitize($_POST['provinsi'] ?? '');
    $lokasi_detail = sanitize($_POST['lokasi_detail'] ?? '');
    $lokasi = trim(($lokasi_detail ? $lokasi_detail . ', ' : '') . ($lokasi_kota ? $lokasi_kota . ', ' : '') . $lokasi_prov);
    if (empty($lokasi)) $lokasi = sanitize($_POST['lokasi_manual'] ?? 'Indonesia');
    
    $foto_name = null;
    $error = '';

    // Handle Upload Gambar
    if (isset($_FILES['foto']) && $_FILES['foto']['error'] == 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $filename = $_FILES['foto']['name'];
        $filesize = $_FILES['foto']['size'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowed)) {
            $error = "Format file tidak didukung. Gunakan JPG, PNG, atau WEBP.";
        } elseif ($filesize > 5 * 1024 * 1024) {
            $error = "Ukuran file foto maksimal 5MB.";
        } else {
            // Gunakan Cloud API untuk Vercel Compatibility
            $cloud_url = upload_image_to_cloud($_FILES['foto']['tmp_name'], $_FILES['foto']['name']);
            if ($cloud_url) {
                $foto_name = $cloud_url;
            } else {
                $error = "Gagal mengunggah foto produk ke cloud. Silakan coba lagi.";
            }
        }
    }

    if (empty($error)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO products (seller_id, category_id, farmland_id, nama_produk, tanggal_panen, deskripsi, foto, jumlah, satuan, harga_perkilo, harga_awal, lokasi, status) 
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'tersedia')");
            $stmt->execute([$user_id, $kategori, $farmland_id, $nama, $tanggal_panen, $deskripsi, $foto_name, $jumlah, $satuan, $harga_perkilo, $harga, $lokasi]);
            
            set_flash_message('success', 'Produk berhasil ditambahkan ke inventaris hasil panen Anda.');
            redirect('/jodohtani/products/index.php');
        } catch (PDOException $e) {
            $error = "Terjadi kesalahan sistem saat menyimpan produk.";
            error_log($e->getMessage());
        }
    }
}

$categories = $pdo->query("SELECT * FROM categories")->fetchAll();

$active_menu = 'products';
$page_title = "Tambah Produk Tani Baru - JodohTani";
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

            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center mb-4">
                <div>
                    <h1 class="h2 fw-bold text-dark mb-1">Tambah Komoditas Baru</h1>
                    <p class="text-muted small mb-0">Daftarkan hasil panen ke inventaris Anda untuk kemudian dilelangkan.</p>
                </div>
                <a href="/jodohtani/products/index.php" class="btn btn-outline-forest">
                    <i class="fas fa-arrow-left me-1"></i> Kembali
                </a>
            </div>

            <?php if(isset($error) && $error): ?>
                <div class="alert alert-danger rounded-3 mb-4"><?= $error ?></div>
            <?php endif; ?>

            <div class="card-figma col-lg-9 mx-auto p-4 p-md-5">
                <form method="POST" action="" enctype="multipart/form-data">
                    
                    <h6 class="fw-bold text-dark mb-3"><i class="fas fa-info-circle text-success me-2"></i>Informasi Pokok Produk</h6>

                    <div class="row mb-3">
                        <div class="col-md-8 mb-3 mb-md-0">
                            <label class="form-label">Nama Produk Komoditas <span class="text-danger">*</span></label>
                            <input type="text" name="nama_produk" class="form-control form-control-lg" placeholder="Contoh: Beras Pandan Wangi Super Organik" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Tanggal Panen <span class="text-danger">*</span></label>
                            <input type="date" name="tanggal_panen" class="form-control form-control-lg" required max="<?= date('Y-m-d') ?>">
                        </div>
                    </div>
                    
                    <div class="row mb-3">
                        <div class="col-md-6 mb-3 mb-md-0">
                            <label class="form-label">Kategori Komoditas <span class="text-danger">*</span></label>
                            <select name="category_id" class="form-select" required>
                                <option value="">-- Pilih Kategori --</option>
                                <?php foreach($categories as $c): ?>
                                    <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nama_kategori']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Harga Per Kilo/Satuan (Rp) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold">Rp</span>
                                <input type="number" id="inputHargaPerkilo" name="harga_perkilo" class="form-control" placeholder="Contoh: 15000" required min="1" step="100">
                            </div>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-4 mb-3 mb-md-0">
                            <label class="form-label">Volume Hasil Panen <span class="text-danger">*</span></label>
                            <input type="number" step="any" id="inputJumlah" name="jumlah" class="form-control" placeholder="Contoh: 500" required min="0.1">
                        </div>
                        <div class="col-md-4 mb-3 mb-md-0">
                            <label class="form-label">Satuan <span class="text-danger">*</span></label>
                            <select name="satuan" class="form-select" required>
                                <option value="Kg">Kilogram (Kg)</option>
                                <option value="Ton">Ton</option>
                                <option value="Kuintal">Kuintal</option>
                                <option value="Ikat">Ikat</option>
                                <option value="Karung">Karung</option>
                                <option value="Liter">Liter</option>
                                <option value="Buah">Buah</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Total Estimasi Harga</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light border-subtle fw-bold">Rp</span>
                                <input type="text" id="displayTotalHarga" class="form-control fw-bold text-success bg-white" placeholder="0" readonly>
                            </div>
                            <!-- Form tetap mengirimkan harga_awal agar tidak rusak -->
                            <input type="hidden" id="inputHargaAwal" name="harga_awal" value="0">
                        </div>
                    </div>

                    <hr class="my-4 text-muted opacity-25">

                    <h6 class="fw-bold text-dark mb-3"><i class="fas fa-map-marked-alt text-success me-2"></i>Asal Lahan & Lokasi Panen</h6>

                    <?php if (!empty($my_farmlands)): ?>
                        <div class="mb-3 p-3 bg-light rounded-3 border">
                            <label class="form-label small fw-bold text-dark"><i class="fas fa-seedling text-success me-1"></i> Pilih Dari Lahan Terdaftar Saya (Otomatis Isi Alamat):</label>
                            <select name="farmland_id" id="select_farmland" class="form-select">
                                <option value="">-- Pilih Lahan (Opsional) --</option>
                                <?php foreach($my_farmlands as $fl): ?>
                                    <option value="<?= $fl['id'] ?>" data-prov="<?= htmlspecialchars($fl['provinsi']) ?>" data-kota="<?= htmlspecialchars($fl['kota']) ?>" data-loc="<?= htmlspecialchars($fl['lokasi_lahan']) ?>">
                                        <?= htmlspecialchars($fl['nama_lahan']) ?> (<?= htmlspecialchars($fl['kota']) ?>, <?= htmlspecialchars($fl['provinsi']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="row mb-3">
                        <div class="col-md-6 mb-3 mb-md-0">
                            <label class="form-label">Provinsi Asal Panen <span class="text-danger">*</span></label>
                            <select name="provinsi" id="select_provinsi" class="form-select" required>
                                <option value="">-- Pilih Provinsi --</option>
                                <?php foreach(array_keys($locations) as $prov): ?>
                                    <option value="<?= htmlspecialchars($prov) ?>"><?= htmlspecialchars($prov) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Kota / Kabupaten <span class="text-danger">*</span></label>
                            <select name="kota" id="select_kota" class="form-select" required disabled>
                                <option value="">-- Pilih Kota / Kabupaten --</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Detail Lokasi / Kebun / Gudang</label>
                        <input type="text" name="lokasi_detail" id="input_lokasi_detail" class="form-control" placeholder="Contoh: Kebun Sukamaju Blok C">
                    </div>

                    <hr class="my-4 text-muted opacity-25">

                    <h6 class="fw-bold text-dark mb-3"><i class="fas fa-camera text-success me-2"></i>Foto & Deskripsi Kualitas</h6>

                    <div class="mb-3">
                        <label class="form-label">Foto Produk Hasil Panen (JPG, PNG, WEBP)</label>
                        <input type="file" name="foto" class="form-control" accept="image/*" data-preview="prodPreview">
                        <img id="prodPreview" class="image-preview-box mt-2" style="max-height: 160px;" alt="Pratinjau Foto Produk">
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Deskripsi Lengkap Kualitas & Keterangan Panen</label>
                        <textarea name="deskripsi" class="form-control" rows="4" placeholder="Jelaskan jenis varietas, masa simpan, metode perawatan (organik/non-organik), dan spesifikasi lainnya..."></textarea>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="/jodohtani/products/index.php" class="btn btn-light border py-2.5 px-4">Batal</a>
                        <button type="submit" class="btn btn-forest py-2.5 px-4">
                            <i class="fas fa-save me-1"></i> Simpan Komoditas ke Inventaris
                        </button>
                    </div>
                </form>
            </div>

        </main>
    </div>
</div>

<script>
window.indonesiaLocations = <?= json_encode($locations) ?>;

// Auto fill location from farmland selector
const flSelect = document.getElementById('select_farmland');
if (flSelect) {
    flSelect.addEventListener('change', function() {
        const opt = this.options[this.selectedIndex];
        const prov = opt.getAttribute('data-prov');
        const kota = opt.getAttribute('data-kota');
        const loc = opt.getAttribute('data-loc');

        if (prov) {
            const provEl = document.getElementById('select_provinsi');
            provEl.value = prov;
            
            const kotaEl = document.getElementById('select_kota');
            kotaEl.innerHTML = '<option value="">-- Pilih Kota / Kabupaten --</option>';
            if (window.indonesiaLocations[prov]) {
                window.indonesiaLocations[prov].forEach(function(c) {
                    const o = document.createElement('option');
                    o.value = c;
                    o.textContent = c;
                    if (c === kota) o.selected = true;
                    kotaEl.appendChild(o);
                });
                kotaEl.disabled = false;
            }
        }
        if (loc) {
            document.getElementById('input_lokasi_detail').value = loc;
        }
    });
}

// Auto-calculate Total Price
const inputJumlah = document.getElementById('inputJumlah');
const inputHargaPerkilo = document.getElementById('inputHargaPerkilo');
const displayTotalHarga = document.getElementById('displayTotalHarga');
const inputHargaAwal = document.getElementById('inputHargaAwal');

function calculateTotal() {
    const jumlah = parseFloat(inputJumlah.value) || 0;
    const hargaPerkilo = parseFloat(inputHargaPerkilo.value) || 0;
    const total = jumlah * hargaPerkilo;
    
    inputHargaAwal.value = total;
    displayTotalHarga.value = total.toLocaleString('id-ID');
}

if(inputJumlah && inputHargaPerkilo) {
    inputJumlah.addEventListener('input', calculateTotal);
    inputHargaPerkilo.addEventListener('input', calculateTotal);
}

</script>

<?php require_once '../includes/footer.php'; ?>
