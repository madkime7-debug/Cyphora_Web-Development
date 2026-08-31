<?php
session_start();

function is_logged_in() {
    return isset($_SESSION['user_id']);
}

function require_login() {
    if (!is_logged_in()) {
        set_flash_message('warning', 'Silakan login terlebih dahulu untuk mengakses halaman ini.');
        redirect('/jodohtani/login.php');
    }

    // Cek apakah akun terblokir atau ditutup oleh Admin
    global $pdo;
    if (isset($pdo) && isset($_SESSION['user_id'])) {
        $stmt_blk = $pdo->prepare("SELECT is_blocked, catatan_blokir, is_closed, alasan_tutup_akun FROM users WHERE id = ?");
        $stmt_blk->execute([$_SESSION['user_id']]);
        $u_status = $stmt_blk->fetch();
        
        if ($u_status) {
            if ($u_status['is_closed'] == 1) {
                $reason = !empty($u_status['alasan_tutup_akun']) ? ': ' . $u_status['alasan_tutup_akun'] : '.';
                session_unset();
                session_destroy();
                session_start();
                set_flash_message('danger', 'Akun Anda telah DITUTUP oleh Administrator' . htmlspecialchars($reason));
                redirect('/jodohtani/login.php');
            } elseif ($u_status['is_blocked'] == 1) {
                $reason = !empty($u_status['catatan_blokir']) ? ': ' . $u_status['catatan_blokir'] : '.';
                session_unset();
                session_destroy();
                session_start();
                set_flash_message('danger', 'Akun Anda telah dinonaktifkan/diblokir oleh Administrator' . htmlspecialchars($reason));
                redirect('/jodohtani/login.php');
            }
        }
    }
}

function is_admin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

function require_role($role) {
    require_login();
    
    // Administrator memiliki akses PENUH ke seluruh halaman & fitur (Petani, Pembeli, Admin)
    if (is_admin()) {
        return true;
    }
    
    $current_role = $_SESSION['user_role'] ?? '';
    $allowed = is_array($role) ? in_array($current_role, $role) : ($current_role === $role);
    
    if (!$allowed) {
        set_flash_message('danger', 'Akses ditolak. Anda tidak memiliki izin untuk halaman ini.');
        
        // Redirect berdasarkan role
        if ($current_role == 'petani') {
            redirect('/jodohtani/dashboard/petani.php');
        } elseif ($current_role == 'pembeli') {
            redirect('/jodohtani/dashboard/pembeli.php');
        } elseif ($current_role == 'admin') {
            redirect('/jodohtani/admin/dashboard.php');
        } else {
            redirect('/jodohtani/index.php');
        }
    }
}

function get_current_user_id() {
    return isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
}

function get_current_user_name() {
    return isset($_SESSION['user_name']) ? $_SESSION['user_name'] : null;
}

function get_current_user_role() {
    return isset($_SESSION['user_role']) ? $_SESSION['user_role'] : null;
}
?>
