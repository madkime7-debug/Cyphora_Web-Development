<?php
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/auth.php';
require_once 'includes/locations.php';

// Redirect if already logged in
if (is_logged_in()) {
    redirect('/jodohtani/index.php');
}

$locations = get_indonesia_locations();
$error = '';
$selected_role = $_GET['role'] ?? ($_POST['role'] ?? 'petani');
if (!in_array($selected_role, ['petani', 'pembeli'])) $selected_role = 'petani';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nama = sanitize($_POST['nama_lengkap'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $no_hp = sanitize($_POST['no_hp'] ?? '');
    $nik = sanitize($_POST['nik'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? $password;
    $role = sanitize($_POST['role'] ?? 'petani');
    $alamat = sanitize($_POST['alamat'] ?? '');
    $provinsi = sanitize($_POST['provinsi'] ?? '');
    $kota = sanitize($_POST['kota'] ?? '');
    $kode_pos = sanitize($_POST['kode_pos'] ?? '');
    $patokan_alamat = sanitize($_POST['patokan_alamat'] ?? '');

    // Validasi input
    if (empty($nama) || empty($email) || empty($no_hp) || empty($password)) {
        $error = "Semua kolom bertanda bintang (*) wajib diisi.";
    } elseif (empty($nik) || strlen($nik) < 16 || !ctype_digit($nik)) {
        $error = "NIK harus terdiri dari 16 digit angka yang valid.";
    } elseif ($password !== $confirm_password) {
        $error = "Password dan Konfirmasi Password tidak cocok.";
    } elseif (strlen($password) < 6) {
        $error = "Password minimal terdiri dari 6 karakter.";
    } elseif (!in_array($role, ['petani', 'pembeli'])) {
        $error = "Peran yang dipilih tidak valid.";
    } else {
        // Cek apakah email sudah terdaftar
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $error = "Email sudah terdaftar. Silakan gunakan email lain atau langsung masuk.";
        } else {
            // Cek apakah NIK sudah digunakan jika diisi
            $nik_exists = false;
            if (!empty($nik)) {
                $stmt_nik = $pdo->prepare("SELECT id FROM users WHERE nik = ?");
                $stmt_nik->execute([$nik]);
                if ($stmt_nik->fetch()) {
                    $nik_exists = true;
                }
            }

            if ($nik_exists) {
                $error = "NIK sudah pernah didaftarkan. Harap gunakan NIK Anda yang sebenarnya.";
            } else {
                $foto_ktp_name = null;

                // Handle Upload Foto KTP jika diunggah
                if (isset($_FILES['foto_ktp']) && $_FILES['foto_ktp']['error'] == 0) {
                    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
                    $filename = $_FILES['foto_ktp']['name'];
                    $filesize = $_FILES['foto_ktp']['size'];
                    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

                    if (!in_array($ext, $allowed)) {
                        $error = "Format foto KTP tidak didukung. Gunakan JPG, PNG, atau WEBP.";
                    } elseif ($filesize > 5 * 1024 * 1024) {
                        $error = "Ukuran file foto KTP maksimal 5MB.";
                    } else {
                        // Gunakan Cloud API untuk Vercel Compatibility
                        $cloud_url = upload_image_to_cloud($_FILES['foto_ktp']['tmp_name'], $_FILES['foto_ktp']['name']);
                        if ($cloud_url) {
                            $foto_ktp_name = $cloud_url;
                        } else {
                            $error = "Gagal mengunggah foto KTP ke cloud. Silakan coba lagi.";
                        }
                    }
                }

                if (empty($error)) {
                    if (!is_valid_real_email($email)) {
                        $error = "Alamat email tidak valid. Harap gunakan format email yang benar.";
                    } else {
                        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                        try {
                            $stmt = $pdo->prepare("INSERT INTO users (nama_lengkap, email, no_hp, nik, foto_ktp, password, role, email_verified, email_verified_at, email_otp, email_otp_expires_at, email_verification_token, status_verifikasi, alamat, kota, provinsi, kode_pos, patokan_alamat) 
                                                   VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW(), NULL, NULL, NULL, 'pending', ?, ?, ?, ?, ?)");
                            $stmt->execute([$nama, $email, $no_hp, $nik, $foto_ktp_name, $hashed_password, $role, $alamat, $kota, $provinsi, $kode_pos, $patokan_alamat]);

                            set_flash_message('success', 'Pendaftaran berhasil! Akun Anda telah terdaftar dan siap digunakan setelah disetujui Administrator. Silakan masuk.');
                            redirect('/jodohtani/login.php?role=' . urlencode($role));
                        } catch (PDOException $e) {
                            $error = "Terjadi kesalahan sistem saat mendaftar. Silakan coba lagi.";
                            error_log($e->getMessage());
                        }
                    }
                }
            }
        }
    }
}

$page_title = "Pendaftaran Akun Baru - JodohTani";
require_once 'includes/header.php';
?>

<style>
/* KTP Upload Area */
.ktp-upload-label {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    width: 100%;
    min-height: 88px;
    border: 2px dashed #16a34a;
    border-radius: 0.6rem;
    cursor: pointer;
    background: #f0fdf4;
    transition: background 0.2s ease, border-color 0.2s ease;
    overflow: hidden;
    text-align: center;
    padding: 0.5rem;
}
.ktp-upload-label:hover {
    background: #dcfce7;
    border-color: #15803d;
}
.ktp-preview-img {
    width: 100%;
    max-height: 120px;
    object-fit: cover;
    border-radius: 0.4rem;
}
</style>

<div class="auth-figma-page register-page">
    <div class="auth-figma-container">
        
        <!-- SISI KIRI: GAMBAR (FIGMA STYLE) -->
        <div class="auth-figma-side-left d-none d-lg-block">
        </div>

        <!-- SISI KANAN: FORMULIR PENDAFTARAN (FIGMA STYLE) -->
        <div class="auth-figma-side-right">
            
            <div class="mb-4 text-start">
                <a href="/jodohtani/index.php" class="text-decoration-none d-inline-block mb-4">
                    <h2 class="logo-text m-0">Tani Mart</h2>
                </a>
                
                <?php if ($selected_role == 'petani'): ?>
                    <h2 class="fw-bold text-dark mb-2">Mari Bergabung</h2>
                    <p class="text-muted small" style="line-height: 1.6;">Daftarkan diri Anda sebagai petani mitra dan perluas jangkauan pasar komoditas Anda secara digital.</p>
                <?php else: ?>
                    <h2 class="fw-bold text-dark mb-2">Akses Komoditas Terbaik.</h2>
                    <p class="text-muted small" style="line-height: 1.6;">Bergabunglah dengan jaringan lelang pertanian nasional untuk pengadaan hasil panen berkualitas dengan transparansi harga.</p>
                <?php endif; ?>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-3 mb-2">
                <div>
                    <h5 class="fw-bold text-dark m-0">Form Registrasi</h5>
                </div>
                <!-- Role Pill Switcher -->
                <div class="btn-group btn-group-sm rounded-pill p-1 bg-light border">
                    <a href="?role=petani" class="btn rounded-pill px-3 fw-bold <?= ($selected_role == 'petani') ? 'btn-forest text-white' : 'btn-light text-muted' ?>" style="font-size: 0.75rem;">Petani</a>
                    <a href="?role=pembeli" class="btn rounded-pill px-3 fw-bold <?= ($selected_role == 'pembeli') ? 'btn-forest text-white' : 'btn-light text-muted' ?>" style="font-size: 0.75rem;">Pembeli</a>
                </div>
            </div>
            <hr class="text-muted opacity-25 mt-0 mb-4">

            <?php display_flash_message(); ?>

            <?php if($error): ?>
                <div class="alert alert-danger d-flex align-items-center rounded-3 mb-3 py-2 px-3 border-0 shadow-sm" role="alert">
                    <i class="fas fa-exclamation-circle me-2 text-danger"></i>
                    <div class="small fw-semibold"><?= $error ?></div>
                </div>
            <?php endif; ?>

            <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="role" value="<?= htmlspecialchars($selected_role) ?>">

                <!-- 1. Nama Lengkap Sesuai KTP -->
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark mb-1">
                        <?= ($selected_role == 'petani') ? 'Nama Lengkap Sesuai KTP' : 'Nama Lengkap / Perusahaan' ?> <span class="text-danger">*</span>
                    </label>
                    <div class="input-with-icon-wrap">
                        <i class="far fa-user input-icon"></i>
                        <input type="text" name="nama_lengkap" class="form-control" placeholder="Contoh: Budi Santoso / PT Agro Jaya" value="<?= isset($_POST['nama_lengkap']) ? htmlspecialchars($_POST['nama_lengkap']) : '' ?>" required>
                    </div>
                </div>

                <!-- 2. Email & WhatsApp -->
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-dark mb-1">Alamat Email <span class="text-danger">*</span></label>
                        <div class="input-with-icon-wrap">
                            <i class="far fa-envelope input-icon"></i>
                            <input type="email" name="email" class="form-control" placeholder="nama@email.com" value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-dark mb-1">Nomor WhatsApp <span class="text-danger">*</span></label>
                        <div class="input-with-icon-wrap">
                            <i class="fas fa-phone input-icon"></i>
                            <input type="tel" name="no_hp" class="form-control" placeholder="08123456789" value="<?= isset($_POST['no_hp']) ? htmlspecialchars($_POST['no_hp']) : '' ?>" required>
                        </div>
                    </div>
                </div>

                <!-- 3. NIK & Foto KTP --> 
                <div class="p-3 rounded-3 border mb-3" style="background: #f0faf6;">
                    <span class="small fw-bold text-dark d-block mb-2">
                        <i class="far fa-id-card text-success me-1"></i>
                        Data Identitas KTP
                        <?php if ($selected_role == 'pembeli'): ?>
                            <span class="badge bg-success-subtle text-success ms-1" style="font-size: 0.7rem;">Wajib untuk verifikasi</span>
                        <?php endif; ?>
                    </span>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">Nomor Induk Kependudukan (NIK) <span class="text-danger">*</span></label>
                            <div class="input-with-icon-wrap">
                                <i class="far fa-id-card input-icon"></i>
                                <input type="text" name="nik" id="nikInput"
                                    class="form-control font-monospace"
                                    placeholder="16 digit NIK sesuai KTP"
                                    maxlength="16" minlength="16"
                                    pattern="[0-9]{16}"
                                    inputmode="numeric"
                                    value="<?= isset($_POST['nik']) ? htmlspecialchars($_POST['nik']) : '' ?>"
                                    required>
                            </div>
                            <div class="form-text" id="nikHelp" style="font-size: 0.75rem;"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">
                                Upload Foto KTP
                                <?php if ($selected_role == 'pembeli'): ?>
                                    <span class="text-danger">*</span>
                                <?php endif; ?>
                            </label>
                            <label for="fotoKtpInput" class="ktp-upload-label" id="ktpUploadLabel">
                                <div class="ktp-upload-placeholder" id="ktpPlaceholder">
                                    <i class="fas fa-cloud-upload-alt fa-lg text-success mb-1"></i>
                                    <span class="small fw-semibold text-success d-block">Klik untuk unggah</span>
                                    <span class="text-muted" style="font-size: 0.72rem;">JPG, PNG, WEBP &bull; Maks. 5MB</span>
                                </div>
                                <img id="ktpPreview" src="" alt="Preview KTP" class="ktp-preview-img d-none">
                            </label>
                            <input type="file" name="foto_ktp" id="fotoKtpInput"
                                class="d-none" accept="image/*"
                                <?= ($selected_role == 'pembeli') ? 'required' : '' ?>>
                            <div id="ktpFileName" class="form-text mt-1" style="font-size: 0.75rem;"></div>
                        </div>
                    </div>
                </div>

                <!-- 4. Wilayah Lahan / Domisili -->
                <div class="p-3 bg-light rounded-3 border mb-3">
                    <span class="small fw-bold text-dark d-block mb-2"><i class="fas fa-map-marker-alt text-success me-1"></i> Lokasi Wilayah / Gudang</span>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <select name="provinsi" id="reg_provinsi" class="form-select" style="font-size: 0.85rem; height: 42px;" required>
                                <option value="">-- Pilih Provinsi --</option>
                                <?php foreach(array_keys($locations) as $prov): ?>
                                    <option value="<?= htmlspecialchars($prov) ?>" <?= (isset($_POST['provinsi']) && $_POST['provinsi'] == $prov) ? 'selected' : '' ?>><?= htmlspecialchars($prov) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <select name="kota" id="reg_kota" class="form-select" style="font-size: 0.85rem; height: 42px;" required>
                                <option value="">-- Pilih Kabupaten / Kota --</option>
                                <?php if(isset($_POST['provinsi']) && isset($locations[$_POST['provinsi']])): ?>
                                    <?php foreach($locations[$_POST['provinsi']] as $c): ?>
                                        <option value="<?= htmlspecialchars($c) ?>" <?= (isset($_POST['kota']) && $_POST['kota'] == $c) ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- 5. Kata Sandi -->
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-dark mb-1">Kata Sandi <span class="text-danger">*</span></label>
                        <div class="input-with-icon-wrap">
                            <i class="fas fa-lock input-icon"></i>
                            <input type="password" name="password" id="regPass1" class="form-control" placeholder="Min. 6 karakter" minlength="6" required>
                            <button type="button" class="btn-eye-toggle" onclick="togglePass('regPass1', 'eyeReg1')">
                                <i class="far fa-eye" id="eyeReg1"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-dark mb-1">Ulangi Sandi <span class="text-danger">*</span></label>
                        <div class="input-with-icon-wrap">
                            <i class="fas fa-lock input-icon"></i>
                            <input type="password" name="confirm_password" id="regPass2" class="form-control" placeholder="Ketik ulang sandi" minlength="6" required>
                            <button type="button" class="btn-eye-toggle" onclick="togglePass('regPass2', 'eyeReg2')">
                                <i class="far fa-eye" id="eyeReg2"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Checkbox Syarat & Ketentuan -->
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" id="termsCheck" required checked>
                    <label class="form-check-label small text-muted" for="termsCheck" style="font-size: 0.8rem;">
                        Saya menyetujui <a href="javascript:void(0)" class="text-success fw-bold">Syarat & Ketentuan</a> serta <a href="javascript:void(0)" class="text-success fw-bold">Kebijakan Privasi</a> Jodoh Tani.
                    </label>
                </div>

                <button type="submit" class="btn btn-forest w-100 py-2 mb-4 rounded-3">
                    Daftar Sekarang <i class="fas fa-arrow-right ms-1"></i>
                </button>

                <!-- Divider -->
                <div class="text-center my-4 text-muted small position-relative">
                    <hr class="m-0 opacity-25">
                    <span class="bg-white px-3 position-relative text-secondary fw-semibold" style="top: -10px; font-size: 0.7rem; letter-spacing: 0.5px;">ATAU</span>
                </div>

                <div class="text-center mb-2">
                    <span class="text-muted small">Sudah punya akun? </span>
                    <a href="/jodohtani/login.php?role=<?= $selected_role ?>" class="text-success fw-bold small text-decoration-none">Masuk di sini</a>
                </div>

            </form>

        </div>

    </div>
</div>

<script>
window.indonesiaLocations = <?= json_encode($locations) ?>;

document.addEventListener('DOMContentLoaded', function() {
    const provSelect = document.getElementById('reg_provinsi');
    const kotaSelect = document.getElementById('reg_kota');

    if (provSelect && kotaSelect) {
        provSelect.addEventListener('change', function() {
            const prov = this.value;
            kotaSelect.innerHTML = '<option value="">-- Pilih Kabupaten / Kota --</option>';
            if (prov && window.indonesiaLocations[prov]) {
                window.indonesiaLocations[prov].forEach(function(c) {
                    const opt = document.createElement('option');
                    opt.value = c;
                    opt.textContent = c;
                    kotaSelect.appendChild(opt);
                });
            }
        });
    }

    // === NIK Real-time Validation ===
    const nikInput = document.getElementById('nikInput');
    const nikHelp  = document.getElementById('nikHelp');
    if (nikInput && nikHelp) {
        nikInput.addEventListener('input', function() {
            // hanya izinkan angka
            this.value = this.value.replace(/\D/g, '');
            const len = this.value.length;
            if (len === 0) {
                nikHelp.textContent = '';
                nikHelp.className = 'form-text';
            } else if (len < 16) {
                nikHelp.textContent = len + '/16 digit';
                nikHelp.className = 'form-text text-warning fw-semibold';
                nikInput.classList.remove('is-valid'); nikInput.classList.add('is-invalid');
            } else {
                nikHelp.textContent = '✓ NIK valid (16 digit)';
                nikHelp.className = 'form-text text-success fw-semibold';
                nikInput.classList.remove('is-invalid'); nikInput.classList.add('is-valid');
            }
        });
    }

    // === KTP Image Preview ===
    const ktpInput       = document.getElementById('fotoKtpInput');
    const ktpPreview     = document.getElementById('ktpPreview');
    const ktpPlaceholder = document.getElementById('ktpPlaceholder');
    const ktpFileName    = document.getElementById('ktpFileName');

    if (ktpInput && ktpPreview) {
        ktpInput.addEventListener('change', function() {
            const file = this.files[0];
            if (!file) return;

            // Size check (5MB)
            if (file.size > 5 * 1024 * 1024) {
                alert('Ukuran file terlalu besar. Maksimal 5MB.');
                this.value = '';
                return;
            }

            const reader = new FileReader();
            reader.onload = function(e) {
                ktpPreview.src = e.target.result;
                ktpPreview.classList.remove('d-none');
                if (ktpPlaceholder) ktpPlaceholder.classList.add('d-none');
                if (ktpFileName) {
                    ktpFileName.textContent = '✓ ' + file.name;
                    ktpFileName.className = 'form-text text-success fw-semibold mt-1';
                }
            };
            reader.readAsDataURL(file);
        });
    }
});

function togglePass(inputId, iconId) {
    const input = document.getElementById(inputId);
    const icon  = document.getElementById(iconId);
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
