<?php
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/auth.php';

// Fitur verifikasi email telah dinonaktifkan secara penuh
if (is_logged_in()) {
    $role = get_current_user_role();
    if ($role == 'petani') redirect('/jodohtani/dashboard/petani.php');
    elseif ($role == 'pembeli') redirect('/jodohtani/dashboard/pembeli.php');
    elseif ($role == 'admin') redirect('/jodohtani/admin/dashboard.php');
    else redirect('/jodohtani/index.php');
} else {
    set_flash_message('info', 'Verifikasi email tidak diperlukan. Silakan langsung masuk ke akun Anda.');
    redirect('/jodohtani/login.php');
}
?>
