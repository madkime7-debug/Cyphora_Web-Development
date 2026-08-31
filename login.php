<?php
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/auth.php';

// Redirect if already logged in
if (is_logged_in()) {
    $role = get_current_user_role();
    if ($role == 'petani') redirect('/jodohtani/dashboard/petani.php');
    elseif ($role == 'pembeli') redirect('/jodohtani/dashboard/pembeli.php');
    elseif ($role == 'admin') redirect('/jodohtani/admin/dashboard.php');
    else redirect('/jodohtani/index.php');
}

$error = '';
$selected_role = $_GET['role'] ?? ($_POST['active_role'] ?? 'petani');
if (!in_array($selected_role, ['petani', 'pembeli'])) $selected_role = 'petani';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $identifier = sanitize($_POST['email_or_phone'] ?? $_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($identifier) || empty($password)) {
        $error = "Nomor HP / NIK / Email dan kata sandi wajib diisi.";
    } else {
        $stmt = $pdo->prepare("SELECT id, nama_lengkap, email, no_hp, nik, password, role, is_blocked, catatan_blokir, is_closed, alasan_tutup_akun, status_verifikasi, catatan_verifikasi FROM users WHERE email = ? OR no_hp = ? OR nik = ?");
        $stmt->execute([$identifier, $identifier, $identifier]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['is_closed'] == 1) {
                $alasan_tutup = htmlspecialchars($user['alasan_tutup_akun'] ?: 'Akun telah ditutup permanen oleh administrator.');
                $error = "Akun Anda telah <strong>DITUTUP OLEH ADMINISTRATOR</strong>.<br><div class='p-2 bg-light rounded-2 mt-1 border text-danger small'><strong>Alasan:</strong> $alasan_tutup</div>";
            } elseif ($user['is_blocked'] == 1) {
                $error = "Akun Anda telah dinonaktifkan/diblokir oleh Administrator. Alasan: " . htmlspecialchars($user['catatan_blokir'] ?: 'Pelanggaran aturan platform.');
            } elseif ($user['role'] !== 'admin' && $user['status_verifikasi'] === 'pending') {
                $error = "Akun Anda saat ini <strong>MENUNGGU PERSETUJUAN ADMINISTRATOR</strong>.<br><small class='text-muted mt-1 d-block'>Demi keamanan lelang, akun baru diverifikasi oleh Admin. Mohon menunggu 1x24 jam.</small>";
            } elseif ($user['role'] !== 'admin' && $user['status_verifikasi'] === 'rejected') {
                $alasan_tolak = htmlspecialchars($user['catatan_verifikasi'] ?: 'Dokumen / data identitas tidak memenuhi syarat.');
                $error = "Pendaftaran akun Anda <strong>DITOLAK</strong> oleh Administrator.<br><div class='p-2 bg-light rounded-2 mt-1 border text-danger small'><strong>Alasan:</strong> $alasan_tolak</div>";
            } else {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['nama_lengkap'];
                $_SESSION['user_role'] = $user['role'];

                set_flash_message('success', 'Selamat datang kembali, ' . htmlspecialchars($user['nama_lengkap']) . '!');
                
                if ($user['role'] == 'petani') {
                    redirect('/jodohtani/dashboard/petani.php');
                } elseif ($user['role'] == 'pembeli') {
                    redirect('/jodohtani/dashboard/pembeli.php');
                } elseif ($user['role'] == 'admin') {
                    redirect('/jodohtani/admin/dashboard.php');
                } else {
                    redirect('/jodohtani/index.php');
                }
            }
        } else {
            $error = "Nomor HP / NIK / Email atau kata sandi tidak cocok.";
        }
    }
}

$page_title = "Masuk ke Akun - JodohTani";
require_once 'includes/header.php';
?>

<div class="auth-figma-page login-page">
    <div class="auth-figma-container">
        
        <!-- SISI KIRI: GAMBAR (FIGMA STYLE) -->
        <div class="auth-figma-side-left d-none d-lg-block">
        </div>

        <!-- SISI KANAN: FORMULIR LOGIN (FIGMA STYLE) -->
        <div class="auth-figma-side-right">
            
            <div class="mb-4 text-start">
                <a href="/jodohtani/index.php" class="text-decoration-none d-inline-block mb-4">
                    <h2 class="logo-text m-0">Tani Mart</h2>
                </a>
                <h3 class="fw-bold text-dark mb-1">Selamat Datang Kembali</h3>
                <p class="text-muted small mb-3">Silakan masuk ke akun <?= ($selected_role == 'petani') ? 'Petani' : 'Portal Pembeli' ?> Anda.</p>
                <hr class="text-muted opacity-25 mt-0 mb-4">
            </div>

            <?php display_flash_message(); ?>

            <?php if($error): ?>
                <div class="alert alert-danger d-flex align-items-center rounded-3 mb-3 py-2 px-3 border-0 shadow-sm" role="alert">
                    <i class="fas fa-exclamation-circle me-2 text-danger"></i>
                    <div class="small fw-semibold"><?= $error ?></div>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <input type="hidden" name="active_role" value="<?= htmlspecialchars($selected_role) ?>">

                <!-- Input Nomor HP / NIK / Email -->
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark mb-1">
                        <?= ($selected_role == 'petani') ? 'Nomor HP atau NIK' : 'Email atau Nomor HP' ?>
                    </label>
                    <div class="input-with-icon-wrap">
                        <i class="far <?= ($selected_role == 'petani') ? 'fa-id-card' : 'fa-user' ?> input-icon"></i>
                        <input type="text" name="email_or_phone" class="form-control" 
                               placeholder="<?= ($selected_role == 'petani') ? 'Contoh: 08123456789 atau 3201...' : 'Masukkan email atau no. HP' ?>" 
                               value="<?= isset($_POST['email_or_phone']) ? htmlspecialchars($_POST['email_or_phone']) : '' ?>" required>
                    </div>
                </div>

                <!-- Input Kata Sandi -->
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-bold text-dark m-0">Kata Sandi</label>
                        <a href="javascript:void(0)" onclick="alert('Silakan hubungi administrator untuk mereset kata sandi akun Anda.')" class="text-muted small fw-bold text-decoration-none" style="font-size: 0.75rem;">Lupa sandi?</a>
                    </div>
                    <div class="input-with-icon-wrap">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" name="password" id="loginPass" class="form-control" placeholder="••••••••" required>
                        <button type="button" class="btn-eye-toggle" onclick="togglePassword('loginPass', 'eyeIcon')">
                            <i class="far fa-eye" id="eyeIcon"></i>
                        </button>
                    </div>
                </div>

                <!-- Checkbox Ingat Saya -->
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" id="rememberMe" checked>
                    <label class="form-check-label small text-muted" for="rememberMe">
                        Ingat saya di perangkat ini
                    </label>
                </div>

                <!-- Tombol Submit Utama -->
                <button type="submit" class="btn btn-forest w-100 py-2 mb-4 rounded-3">
                    Masuk <i class="fas fa-arrow-right ms-1"></i>
                </button>

                <!-- Divider & Role Switcher Sesuai Mockup Figma -->
                <div class="text-center my-4 text-muted small position-relative">
                    <hr class="m-0 opacity-25">
                    <span class="bg-white px-3 position-relative text-secondary fw-semibold" style="top: -10px; font-size: 0.7rem; letter-spacing: 0.5px;">ATAU</span>
                </div>

                <div class="text-center mb-3">
                    <span class="text-muted small">Belum punya akun? </span>
                    <a href="/jodohtani/register.php?role=<?= $selected_role ?>" class="text-success fw-bold small text-decoration-none">Daftar sebagai <?= ucfirst($selected_role) ?></a>
                </div>

                <div class="d-flex justify-content-center">
                    <?php if ($selected_role == 'petani'): ?>
                        <a href="?role=pembeli" class="btn btn-amber-role py-1.5 px-4 rounded-3" style="font-size: 0.8rem;">
                            <i class="fas fa-shopping-bag me-1"></i> Masuk sebagai Pembeli
                        </a>
                    <?php else: ?>
                        <a href="?role=petani" class="btn btn-amber-role py-1.5 px-4 rounded-3" style="font-size: 0.8rem;">
                            <i class="fas fa-tractor me-1"></i> Masuk sebagai Petani
                        </a>
                    <?php endif; ?>
                </div>

            </form>

        </div>

    </div>
</div>

<script>
function togglePassword(inputId, iconId) {
    const input = document.getElementById(inputId);
    const icon = document.getElementById(iconId);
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

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
