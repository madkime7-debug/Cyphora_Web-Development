<?php 
// Utility functions for Tani Mart 

function sanitize($data) { 
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
} 
 
function format_rupiah($angka) { 
    return "Rp " . number_format($angka, 0, ',', '.'); 
} 
 
function redirect($url) { 
    header("Location: $url"); 
    exit(); 
} 
 
function generate_csrf_token() { 
    if (empty($_SESSION['csrf_token'])) { 
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); 
    } 
    return $_SESSION['csrf_token']; 
} 
 
function verify_csrf_token($token) { 
    if (isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token)) { 
        return true; 
    } 
    return false; 
} 
 
function set_flash_message($type, $message) { 
    $_SESSION['flash'] = [ 
        'type' => $type, // 'success', 'danger', 'warning', 'info' 
        'message' => $message 
    ]; 
} 
 
function display_flash_message() { 
    if (isset($_SESSION['flash'])) { 
        $type = $_SESSION['flash']['type']; 
        $message = $_SESSION['flash']['message']; 
        
        echo "<div class='alert alert-{$type} alert-dismissible fade show shadow-sm border-0 rounded-3' role='alert'> 
                <i class='fas " . ($type == 'success' ? 'fa-check-circle' : ($type == 'danger' ? 'fa-exclamation-circle' : 'fa-info-circle')) . " me-2'></i>
                {$message} 
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button> 
              </div>"; 
              
        unset($_SESSION['flash']); 
    } 
}

function get_user_avatar_url($foto_profil, $role = 'pembeli', $nama = '') {
    if (!empty($foto_profil) && (strpos($foto_profil, 'http://') === 0 || strpos($foto_profil, 'https://') === 0)) {
        return $foto_profil;
    }
    if (!empty($foto_profil) && file_exists(__DIR__ . '/../uploads/profiles/' . $foto_profil)) {
        return '/jodohtani/uploads/profiles/' . $foto_profil;
    }
    
    // Default avatar lokal dari folder assets/images/
    if ($role == 'petani') {
        return '/jodohtani/assets/images/avatar-petani.jpg';
    } elseif ($role == 'admin') {
        return '/jodohtani/assets/images/avatar-admin.jpg';
    } else {
        return '/jodohtani/assets/images/avatar-pembeli.jpg';
    }
}

function get_product_image_url($foto, $nama_produk = '') {
    if (!empty($foto) && (strpos($foto, 'http://') === 0 || strpos($foto, 'https://') === 0)) {
        return $foto;
    }
    if (!empty($foto) && file_exists(__DIR__ . '/../uploads/products/' . $foto)) {
        return '/jodohtani/uploads/products/' . $foto;
    }
    if (!empty($foto) && file_exists(__DIR__ . '/../assets/images/products/' . $foto)) {
        return '/jodohtani/assets/images/products/' . $foto;
    }
    
    // Fallback visual lokal berkualitas tinggi sesuai nama komoditas
    $name_lower = strtolower($nama_produk . ' ' . $foto);
    if (strpos($name_lower, 'tomat') !== false) {
        return '/jodohtani/assets/images/products/tomat.jpg';
    } elseif (strpos($name_lower, 'gabah') !== false || strpos($name_lower, 'padi') !== false || strpos($name_lower, 'beras') !== false || strpos($name_lower, 'gkg') !== false) {
        return '/jodohtani/assets/images/products/gabah.jpg';
    } elseif (strpos($name_lower, 'paprika') !== false || strpos($name_lower, 'cabai') !== false || strpos($name_lower, 'cabe') !== false) {
        return '/jodohtani/assets/images/products/paprika.jpg';
    } elseif (strpos($name_lower, 'jagung') !== false) {
        return '/jodohtani/assets/images/products/jagung.jpg';
    } elseif (strpos($name_lower, 'bawang') !== false) {
        return '/jodohtani/assets/images/products/bawang.jpg';
    } elseif (strpos($name_lower, 'kopi') !== false) {
        return '/jodohtani/assets/images/products/kopi.jpg';
    } elseif (strpos($name_lower, 'sawit') !== false) {
        return '/jodohtani/assets/images/products/sawit.jpg';
    } elseif (strpos($name_lower, 'buah') !== false) {
        return '/jodohtani/assets/images/products/buah.jpg';
    }
    
    return '/jodohtani/assets/images/products/sayur.jpg';
}

function get_farmland_image_url($foto) {
    if (!empty($foto) && (strpos($foto, 'http://') === 0 || strpos($foto, 'https://') === 0)) {
        return $foto;
    }
    if (!empty($foto) && file_exists(__DIR__ . '/../uploads/farmlands/' . $foto)) {
        return '/jodohtani/uploads/farmlands/' . $foto;
    }
    return '/jodohtani/assets/images/default-farmland.jpg';
}

/**
 * Hitung jarak antara dua koordinat GPS (Haversine Formula) dalam KM
 */
function calculate_distance_km($lat1, $lon1, $lat2, $lon2) {
    if (empty($lat1) || empty($lon1) || empty($lat2) || empty($lon2)) {
        return 25.0; // Default estimasi radius 25 KM jika titik belum lengkap
    }

    $earthRadius = 6371; // Radius bumi dalam KM
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);

    $a = sin($dLat / 2) * sin($dLat / 2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLon / 2) * sin($dLon / 2);
    
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    $distance = $earthRadius * $c;

    return max(1.0, round($distance, 1));
}

/**
 * Hitung ongkos kirim realistis berdasarkan metode pengiriman, jarak KM, dan volume/berat komoditas
 */
function calculate_shipping_cost($distance_km, $weight = 100, $satuan = 'Kg', $shipping_method = 'kargo_jtr') {
    // 1. Opsi Jemput Sendiri di Kebun (Self Pickup) = Rp 0
    if ($shipping_method == 'pickup') {
        return 0;
    }

    // Normalisasi berat ke Kg / Ton
    $satuan_lower = strtolower($satuan);
    $weight_multiplier = 1.0;
    if (in_array($satuan_lower, ['ton', 'tonase'])) {
        $weight_multiplier = 1.8; // Tarif truk kargo tonase
    } elseif (in_array($satuan_lower, ['kuintal', 'kwintal', 'kw'])) {
        $weight_multiplier = 1.3;
    }

    $distance = max(1.0, (float)$distance_km);
    $cost = 0;

    switch ($shipping_method) {
        case 'truk_petani':
            // Armada Truk Petani Langsung: Rp 3.500/km + base handling Rp 50.000
            $cost = 50000 + ($distance * 3500 * $weight_multiplier);
            break;

        case 'kargo_jtr':
            // Truk Ekspedisi Kargo (JTR / Kargo Pertanian): Rp 4.500/km + base Rp 75.000 (Terpal & Pengikatan Aman)
            $cost = 75000 + ($distance * 4500 * $weight_multiplier);
            break;

        case 'lalamove':
            // Kurir Cepat Kargo (Deliveree / Lalamove): Rp 6.000/km + base Rp 100.000
            $cost = 100000 + ($distance * 6000 * $weight_multiplier);
            break;

        default:
            $cost = 75000 + ($distance * 4500 * $weight_multiplier);
            break;
    }

    // Pembulatan ke kelipatan seribu terdekat
    return (float)(ceil($cost / 1000) * 1000);
}

/**
 * Label nama metode pengiriman
 */
function get_shipping_method_label($method) {
    switch ($method) {
        case 'pickup':
            return 'Dijemput Sendiri di Kebun (Self Pickup)';
        case 'truk_petani':
            return 'Armada Truk Petani (Diantar Langsung)';
        case 'kargo_jtr':
            return 'Ekspedisi Kargo JTR / Pertanian (Terpal & Muatan Aman)';
        case 'lalamove':
            return 'Kurir Cepat Instan (Lalamove / Deliveree)';
        default:
            return 'Ekspedisi Standar Kargo Pertanian';
    }
}

/**
 * Buat kode OTP 6 Digit untuk Verifikasi Email
 */
function generate_email_otp() {
    return (string)mt_rand(100000, 999999);
}

/**
 * Validasi keabsahan format email
 */
function is_valid_real_email($email) {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $domain = substr(strrchr($email, "@"), 1);
    if (empty($domain)) {
        return false;
    }
    return true;
}

/**
 * Kirim Email Verifikasi OTP Asli ke Inbox Pengguna
 */
function send_verification_email($to_email, $user_name, $otp_code, $token = '') {
    require_once __DIR__ . '/mailer.php';
    return send_jodohtani_otp_email($to_email, $user_name, $otp_code, $token);
}

/**
 * Otomatisasi Pemrosesan Lelang yang Telah Melewati Waktu Selesai (Cron / Autopilot Engine)
 */
function process_expired_auctions($pdo) {
    if (!$pdo) return;
    
    try {
        // Ambil semua lelang aktif yang waktunya sudah habis
        $stmt = $pdo->query("SELECT a.*, p.nama_produk FROM auctions a JOIN products p ON a.product_id = p.id WHERE a.status = 'active' AND a.tanggal_selesai <= NOW()");
        $expired_auctions = $stmt->fetchAll();

        foreach ($expired_auctions as $auc) {
            $auction_id = $auc['id'];
            $seller_id = $auc['seller_id'];
            $product_id = $auc['product_id'];
            $nama_produk = $auc['nama_produk'];

            // Set status lelang ke ended
            $pdo->prepare("UPDATE auctions SET status = 'ended' WHERE id = ?")->execute([$auction_id]);

            // Cari tawaran (bid) tertinggi
            $stmt_bid = $pdo->prepare("SELECT buyer_id, harga_penawaran, metode_pengiriman, ongkos_kirim, jarak_km, total_komitmen 
                                       FROM bids WHERE auction_id = ? ORDER BY harga_penawaran DESC LIMIT 1");
            $stmt_bid->execute([$auction_id]);
            $highest_bid = $stmt_bid->fetch();

            if ($highest_bid) {
                // Cek apakah transaksi sudah pernah dibuat sebelumnya
                $stmt_chk_trx = $pdo->prepare("SELECT id FROM transactions WHERE auction_id = ?");
                $stmt_chk_trx->execute([$auction_id]);
                if (!$stmt_chk_trx->fetch()) {
                    $harga_produk = (float)$highest_bid['harga_penawaran'];
                    $ongkos_kirim = (float)($highest_bid['ongkos_kirim'] ?? 0);
                    $total_harga = (float)($highest_bid['total_komitmen'] > 0 ? $highest_bid['total_komitmen'] : ($harga_produk + $ongkos_kirim));
                    $metode_pengiriman = $highest_bid['metode_pengiriman'] ?: 'kargo_jtr';
                    $jarak_km = (float)($highest_bid['jarak_km'] ?? 0);

                    // Buat transaksi resmi dengan perlindungan Rekber
                    $stmt_trx = $pdo->prepare("INSERT INTO transactions (auction_id, buyer_id, seller_id, harga_produk, ongkos_kirim, total_harga, metode_pengiriman, jarak_km, escrow_status, status, tanggal_transaksi) 
                                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', 'pending', NOW())");
                    $stmt_trx->execute([$auction_id, $highest_bid['buyer_id'], $seller_id, $harga_produk, $ongkos_kirim, $total_harga, $metode_pengiriman, $jarak_km]);

                    // Update status produk ke terjual
                    $pdo->prepare("UPDATE products SET status = 'terjual' WHERE id = ?")->execute([$product_id]);

                    // Kirim notifikasi internal ke pemenang dan penjual
                    $pdo->prepare("INSERT INTO notifications (user_id, pesan) VALUES (?, ?)")
                        ->execute([$highest_bid['buyer_id'], "Selamat! Anda memenangkan lelang '$nama_produk' dengan total " . format_rupiah($total_harga) . ". Silakan selesaikan pembayaran ke Rekening Bersama."]);
                    $pdo->prepare("INSERT INTO notifications (user_id, pesan) VALUES (?, ?)")
                        ->execute([$seller_id, "Sesi lelang produk '$nama_produk' telah berakhir dan pemenang lelang telah ditentukan."]);
                }
            } else {
                // Tidak ada yang menawar, kembalikan produk ke status tersedia
                $pdo->prepare("UPDATE products SET status = 'tersedia' WHERE id = ?")->execute([$product_id]);
                $pdo->prepare("INSERT INTO notifications (user_id, pesan) VALUES (?, ?)")
                    ->execute([$seller_id, "Sesi lelang produk '$nama_produk' berakhir tanpa penawar. Produk telah dikembalikan ke inventaris Anda."]);
            }
        }
    } catch (Exception $e) {
        error_log("Error in process_expired_auctions: " . $e->getMessage());
    }
}

/**
 * Upload gambar ke Cloud API (Catbox.moe)
 * Mengatasi limitasi Vercel Read-Only File System
 */
function upload_image_to_cloud($tmp_name, $original_name) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://catbox.moe/user/api.php");
    curl_setopt($ch, CURLOPT_POST, true);
    
    // Fallback safe curl file
    if (class_exists('CURLFile')) {
        $cfile = new CURLFile($tmp_name, mime_content_type($tmp_name), $original_name);
    } else {
        $cfile = '@' . realpath($tmp_name) . ';filename=' . $original_name . ';type=' . mime_content_type($tmp_name);
    }
    
    $post = array(
        'reqtype' => 'fileupload',
        'fileToUpload' => $cfile
    );
    
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code == 200 && filter_var(trim($response), FILTER_VALIDATE_URL)) {
        return trim($response);
    }
    
    return false;
}
?>