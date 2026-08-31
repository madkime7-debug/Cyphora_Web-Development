<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/locations.php';

require_role('petani');
$user_id = get_current_user_id();
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$locations = get_indonesia_locations();

$user_role = get_current_user_role();
if ($user_role === 'admin') {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$id]);
} else {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND seller_id = ?");
    $stmt->execute([$id, $user_id]);
}
$product = $stmt->fetch();

if (!$product) {
    set_flash_message('danger', 'Produk tidak ditemukan atau tidak memiliki akses.');
    redirect('/jodohtani/products/index.php');
}

if ($product['status'] != 'tersedia') {
    set_flash_message('warning', 'Produk yang sedang dilelang atau terjual tidak dapat diedit.');
    redirect('/jodohtani/products/index.php');
}

// Fetch farmlands of this farmer
$stmt_fl = $pdo->prepare("SELECT * FROM farmlands WHERE user_id = ?");
$stmt_fl->execute([$user_id]);
$my_farmlands = $stmt_fl->fetchAll();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nama = sanitize($_POST['nama_produk']);
    $kategori = (int)$_POST['category_id'];
    $farmland_id = !empty($_POST['farmland_id']) ? (int)$_POST['farmland_id'] : null;
    $deskripsi = sanitize($_POST['deskripsi']);
    $jumlah = (float)$_POST['jumlah'];
    $satuan = sanitize($_POST['satuan']);
    $harga = (float)$_POST['harga_awal'];
    $lokasi = sanitize($_POST['lokasi']);
    
    $foto_name = $product['foto'];
    $error = '';

    if (isset($_FILES['foto']) && $_FILES['foto']['error'] == 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $filename = $_FILES['foto']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowed)) {
            $error = "Format file foto tidak didukung.";
        } else {
            // Gunakan Cloud API untuk Vercel Compatibility
            $cloud_url = upload_image_to_cloud($_FILES['foto']['tmp_name'], $_FILES['foto']['name']);
            if ($cloud_url) {
                // Hapus foto lokal lama jika ada
                if ($foto_name && !str_starts_with($foto_name, 'http') && file_exists('../uploads/products/' . $foto_name)) {
                    @unlink('../uploads/products/' . $foto_name);
                }
                $foto_name = $cloud_url;
            } else {
                $error = "Gagal mengunggah foto produk ke cloud.";
            }
        }
    }

    if (empty($error)) {
        $stmt = $pdo->prepare("UPDATE products SET category_id=?, farmland_id=?, nama_produk=?, deskripsi=?, foto=?, jumlah=?, satuan=?, harga_awal=?, lokasi=? WHERE id=?");
        $stmt->execute([$kategori, $farmland_id, $nama, $deskripsi, $foto_name, $jumlah, $satuan, $harga, $lokasi, $id]);
        
        set_flash_message('success', 'Informasi produk berhasil diperbarui.');
        redirect('/jodohtani/products/index.php');
    }
}

$categories = $pdo->query("SELECT * FROM categories")->fetchAll();

$active_menu = 'products';
$page_title = "Edit Produk - " . htmlspecialchars($product['nama_produk']);
require_once '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar Shell -->
        <?php require_once '../includes/sidebar.php'; ?>

        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4 min-vh-100" style="background-color: var(--bg-body);">
            
            <!-- Topbar Reusable Sesuai Figma -->
            <?php require_once '../includes/topbar.php'; ?>

            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center mb-4">
                <div>
                    <h1 class="h2 fw-bold text-dark mb-1">Edit Komoditas</h1>
                    <p class="text-muted small mb-0">Perbarui spesifikasi, kuantitas stok, atau foto hasil panen Anda.</p>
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
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Nama Produk <span class="text-danger">*</span></label>
                        <input type="text" name="nama_produk" class="form-control" value="<?= htmlspecialchars($product['nama_produk']) ?>" required>
                    </div>
                    
                    <div class="row mb-3">
                        <div class="col-md-6 mb-3 mb-md-0">
                            <label class="form-label small fw-bold">Kategori <span class="text-danger">*</span></label>
                            <select name="category_id" class="form-select" required>
                                <?php foreach($categories as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= ($product['category_id'] == $c['id']) ? 'selected' : '' ?>><?= htmlspecialchars($c['nama_kategori']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Harga Buka (Rp) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold small">Rp</span>
                                <input type="number" name="harga_awal" class="form-control" value="<?= (int)$product['harga_awal'] ?>" required min="1000">
                            </div>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6 mb-3 mb-md-0">
                            <label class="form-label small fw-bold">Jumlah Stok <span class="text-danger">*</span></label>
                            <input type="number" step="any" name="jumlah" class="form-control" value="<?= $product['jumlah'] ?>" required min="0.1">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Satuan <span class="text-danger">*</span></label>
                            <select name="satuan" class="form-select" required>
                                <?php foreach(['Kg', 'Ton', 'Kuintal', 'Ikat', 'Karung', 'Liter', 'Buah'] as $s): ?>
                                    <option value="<?= $s ?>" <?= ($product['satuan'] == $s) ? 'selected' : '' ?>><?= $s ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">Lokasi Panen / Alamat <span class="text-danger">*</span></label>
                        <input type="text" name="lokasi" class="form-control" value="<?= htmlspecialchars($product['lokasi']) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">Foto Produk (Opsional ganti)</label>
                        <input type="file" name="foto" class="form-control" accept="image/*">
                        <?php if ($product['foto']): ?>
                            <img src="/jodohtani/uploads/products/<?= $product['foto'] ?>" class="rounded-3 mt-2 border" style="max-height: 140px; object-fit: cover;" alt="Foto Produk">
                        <?php endif; ?>
                    </div>

                    <div class="mb-4">
                        <label class="form-label small fw-bold">Deskripsi Lengkap Kualitas & Panen</label>
                        <textarea name="deskripsi" class="form-control" rows="4"><?= htmlspecialchars($product['deskripsi']) ?></textarea>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="/jodohtani/products/index.php" class="btn btn-light border py-2.5 px-4">Batal</a>
                        <button type="submit" class="btn btn-forest py-2.5 px-4">
                            <i class="fas fa-save me-1"></i> Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>

        </main>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
