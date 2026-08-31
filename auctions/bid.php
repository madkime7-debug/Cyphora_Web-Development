<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

require_role('pembeli');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $auction_id = (int)($_POST['auction_id'] ?? 0);
    $buyer_id = get_current_user_id();
    $harga_penawaran = (float)($_POST['harga_penawaran'] ?? $_POST['bid_amount'] ?? 0);

    try {
        $pdo->beginTransaction();

        // Validasi auction dengan row-level lock (FOR UPDATE) mencegah race condition
        $stmt = $pdo->prepare("SELECT * FROM auctions WHERE id = ? AND status = 'active' AND tanggal_selesai > NOW() FOR UPDATE");
        $stmt->execute([$auction_id]);
        $auction = $stmt->fetch();

        if (!$auction) {
            $pdo->rollBack();
            set_flash_message('danger', 'Lelang tidak ditemukan atau waktu lelang sudah berakhir.');
            redirect("/jodohtani/auctions/index.php");
        }

        // Validasi harga penawaran
        $min_increment = !empty($auction['kelipatan_bid']) ? (float)$auction['kelipatan_bid'] : 10000;
        $min_bid = $auction['harga_tertinggi'] > 0 ? ($auction['harga_tertinggi'] + $min_increment) : $auction['harga_awal'];

        if ($harga_penawaran < $min_bid) {
            $pdo->rollBack();
            set_flash_message('danger', 'Penawaran harus lebih tinggi dari penawaran tertinggi saat ini (Minimal ' . format_rupiah($min_bid) . ').');
            redirect("/jodohtani/auctions/detail.php?id=$auction_id");
        }

        $metode_pengiriman = sanitize($_POST['metode_pengiriman'] ?? 'kargo_jtr');
        $jarak_km = (float)($_POST['jarak_km'] ?? 25.0);
        $ongkos_kirim = (float)($_POST['ongkos_kirim'] ?? 0);
        $total_komitmen = (float)($_POST['total_komitmen'] ?? ($harga_penawaran + $ongkos_kirim));

        // Cek bid tertinggi milik user sendiri
        $stmt_my_bid = $pdo->prepare("SELECT MAX(harga_penawaran) FROM bids WHERE auction_id = ? AND buyer_id = ?");
        $stmt_my_bid->execute([$auction_id, $buyer_id]);
        $my_highest_bid = $stmt_my_bid->fetchColumn();

        // Simpan bid baru (mendukung multi-bid / outbid re-bid beserta opsi pengiriman & ongkir)
        $stmt_bid = $pdo->prepare("INSERT INTO bids (auction_id, buyer_id, harga_penawaran, metode_pengiriman, ongkos_kirim, jarak_km, total_komitmen) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt_bid->execute([$auction_id, $buyer_id, $harga_penawaran, $metode_pengiriman, $ongkos_kirim, $jarak_km, $total_komitmen]);

        // Update harga tertinggi lelang
        $stmt_update = $pdo->prepare("UPDATE auctions SET harga_tertinggi = ? WHERE id = ?");
        $stmt_update->execute([$harga_penawaran, $auction_id]);

        $pdo->commit();

        $ongkir_info = $ongkos_kirim > 0 ? " (Ongkir: " . format_rupiah($ongkos_kirim) . ")" : " (Ambil Sendiri di Kebun)";
        if ($my_highest_bid && $my_highest_bid < $auction['harga_tertinggi']) {
            set_flash_message('success', 'Berhasil menawar ulang! Anda kembali memimpin dengan tawaran komoditas ' . format_rupiah($harga_penawaran) . $ongkir_info . '.');
        } else {
            set_flash_message('success', 'Penawaran Anda sebesar ' . format_rupiah($harga_penawaran) . $ongkir_info . ' berhasil diajukan!');
        }

        redirect("/jodohtani/auctions/detail.php?id=$auction_id");
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash_message('danger', 'Terjadi kesalahan sistem saat mengajukan penawaran.');
        error_log($e->getMessage());
        redirect("/jodohtani/auctions/detail.php?id=$auction_id");
    }
} else {
    redirect("/jodohtani/auctions/index.php");
}
?>
