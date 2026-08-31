<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

require_role('petani');
$user_id = get_current_user_id();

if (isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    
    $user_role = get_current_user_role();
    // Cek kepemilikan dan status
    if ($user_role === 'admin') {
        $stmt = $pdo->prepare("SELECT id, foto, status FROM products WHERE id = ?");
        $stmt->execute([$id]);
    } else {
        $stmt = $pdo->prepare("SELECT id, foto, status FROM products WHERE id = ? AND seller_id = ?");
        $stmt->execute([$id, $user_id]);
    }
    $product = $stmt->fetch();
    
    if ($product) {
        if ($product['status'] == 'tersedia') {
            // Hapus gambar jika ada
            if ($product['foto']) {
                $file_path = '../uploads/products/' . $product['foto'];
                if (file_exists($file_path)) {
                    unlink($file_path);
                }
            }
            
            // Hapus data
            $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
            $stmt->execute([$id]);
            
            set_flash_message('success', 'Produk berhasil dihapus.');
        } else {
            set_flash_message('danger', 'Produk tidak dapat dihapus karena sedang dalam proses lelang atau sudah terjual.');
        }
    } else {
        set_flash_message('danger', 'Produk tidak ditemukan atau Anda tidak memiliki akses.');
    }
}

redirect('/jodohtani/products/index.php');
?>
