<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

require_role('petani');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $auction_id = (int)$_POST['auction_id'];
    $seller_id = get_current_user_id();

    $user_role = get_current_user_role();
    // Validasi auction kepemilikan petani atau admin
    if ($user_role === 'admin') {
        $stmt = $pdo->prepare("SELECT * FROM auctions WHERE id = ? AND status = 'active'");
        $stmt->execute([$auction_id]);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM auctions WHERE id = ? AND seller_id = ? AND status = 'active'");
        $stmt->execute([$auction_id, $seller_id]);
    }
    $auction = $stmt->fetch();

    if (!$auction) {
        set_flash_message('danger', 'Lelang tidak valid atau sudah berakhir.');
        redirect("/jodohtani/auctions/index.php");
    }
    $actual_seller_id = $auction['seller_id'];

    try {
        $pdo->beginTransaction();

        // Cari bid tertinggi
        $stmt_bid = $pdo->prepare("SELECT buyer_id, harga_penawaran, metode_pengiriman, ongkos_kirim, jarak_km, total_komitmen 
                                   FROM bids WHERE auction_id = ? ORDER BY harga_penawaran DESC LIMIT 1");
        $stmt_bid->execute([$auction_id]);
        $highest_bid = $stmt_bid->fetch();

        // Update status auction
        $stmt_update = $pdo->prepare("UPDATE auctions SET status = 'ended', tanggal_selesai = NOW() WHERE id = ?");
        $stmt_update->execute([$auction_id]);

        if ($highest_bid) {
            $harga_produk = (float)$highest_bid['harga_penawaran'];
            $ongkos_kirim = (float)($highest_bid['ongkos_kirim'] ?? 0);
            $total_harga = (float)($highest_bid['total_komitmen'] > 0 ? $highest_bid['total_komitmen'] : ($harga_produk + $ongkos_kirim));
            $metode_pengiriman = $highest_bid['metode_pengiriman'] ?: 'kargo_jtr';
            $jarak_km = (float)($highest_bid['jarak_km'] ?? 0);

            // Buat transaksi dengan perlindungan rekening bersama (Escrow Vault)
            $stmt_trx = $pdo->prepare("INSERT INTO transactions (auction_id, buyer_id, seller_id, harga_produk, ongkos_kirim, total_harga, metode_pengiriman, jarak_km, escrow_status, status, tanggal_transaksi) 
                                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', 'pending', NOW())");
            $stmt_trx->execute([$auction_id, $highest_bid['buyer_id'], $actual_seller_id, $harga_produk, $ongkos_kirim, $total_harga, $metode_pengiriman, $jarak_km]);
            
            // Update status produk
            $stmt_prod = $pdo->prepare("UPDATE products SET status = 'terjual' WHERE id = ?");
            $stmt_prod->execute([$auction['product_id']]);
            
            set_flash_message('success', 'Lelang ditutup. Pemenang telah ditentukan dan tagihan Rekening Bersama (Escrow) dibuat.');
        } else {
            // Tidak ada yang bid, kembalikan status produk
            $stmt_prod = $pdo->prepare("UPDATE products SET status = 'tersedia' WHERE id = ?");
            $stmt_prod->execute([$auction['product_id']]);
            
            set_flash_message('warning', 'Lelang ditutup tanpa pemenang. Produk kembali tersedia.');
        }

        $pdo->commit();
        redirect("/jodohtani/dashboard/petani.php");
    } catch (PDOException $e) {
        $pdo->rollBack();
        set_flash_message('danger', 'Terjadi kesalahan sistem.');
        error_log($e->getMessage());
        redirect("/jodohtani/auctions/detail.php?id=$auction_id");
    }
} else {
    redirect("/jodohtani/auctions/index.php?my=1");
}
?>
