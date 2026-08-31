CREATE DATABASE IF NOT EXISTS jodotani;
USE jodotani;

-- Table users
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_lengkap VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NULL,
    no_hp VARCHAR(20) NOT NULL,
    foto_profil VARCHAR(255) NULL,
    nik VARCHAR(20) NULL,
    foto_ktp VARCHAR(255) NULL,
    password VARCHAR(255) NULL,
    role ENUM('admin', 'petani', 'pembeli') NOT NULL,
    email_verified TINYINT(1) DEFAULT 1,
    email_otp VARCHAR(10) NULL,
    email_otp_expires_at DATETIME NULL,
    email_verified_at DATETIME NULL,
    email_verification_token VARCHAR(100) NULL,
    status_verifikasi ENUM('pending', 'verified', 'rejected') DEFAULT 'pending',
    catatan_verifikasi TEXT NULL,
    alamat TEXT,
    kota VARCHAR(100),
    provinsi VARCHAR(100),
    nama_bank VARCHAR(50) NULL,
    no_rekening VARCHAR(50) NULL,
    atas_nama_rekening VARCHAR(100) NULL,
    qris_image VARCHAR(255) NULL,
    is_blocked TINYINT(1) DEFAULT 0,
    catatan_blokir VARCHAR(255) NULL,
    is_closed TINYINT(1) DEFAULT 0,
    alasan_tutup_akun TEXT NULL,
    closed_at DATETIME NULL,
    closed_by INT NULL,
    kode_pos VARCHAR(10) NULL,
    patokan_alamat VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Table farmlands (Lahan Petani)
CREATE TABLE IF NOT EXISTS farmlands (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    nama_lahan VARCHAR(150) NOT NULL,
    luas_lahan DECIMAL(10,2) NOT NULL,
    satuan_luas VARCHAR(20) DEFAULT 'm2',
    lokasi_lahan TEXT NOT NULL,
    latitude DECIMAL(10,8) NULL,
    longitude DECIMAL(11,8) NULL,
    kota VARCHAR(100),
    provinsi VARCHAR(100),
    status_kepemilikan ENUM('Milik Sendiri', 'Sewa', 'Bagi Hasil', 'Tanah Adat') DEFAULT 'Milik Sendiri',
    komoditas_tanam VARCHAR(150),
    foto_lahan VARCHAR(255),
    catatan TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Table categories
CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_kategori VARCHAR(50) NOT NULL,
    deskripsi TEXT
);

-- Table products
CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    seller_id INT NOT NULL,
    category_id INT NOT NULL,
    farmland_id INT NULL,
    nama_produk VARCHAR(150) NOT NULL,
    tanggal_panen DATE NULL,
    deskripsi TEXT,
    foto VARCHAR(255),
    jumlah DECIMAL(10,2) NOT NULL,
    satuan VARCHAR(20) NOT NULL,
    harga_perkilo DECIMAL(15,2) NULL,
    harga_awal DECIMAL(15,2) NOT NULL,
    lokasi VARCHAR(150) NOT NULL,
    status ENUM('tersedia', 'lelang', 'terjual') DEFAULT 'tersedia',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT
);

-- Table auctions
CREATE TABLE IF NOT EXISTS auctions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    seller_id INT NOT NULL,
    harga_awal DECIMAL(15,2) NOT NULL,
    harga_tertinggi DECIMAL(15,2) DEFAULT 0,
    kelipatan_bid DECIMAL(15,2) DEFAULT 10000.00,
    tanggal_mulai DATETIME NOT NULL,
    tanggal_selesai DATETIME NOT NULL,
    status ENUM('draft', 'active', 'ended', 'cancelled') DEFAULT 'draft',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Table bids
CREATE TABLE IF NOT EXISTS bids (
    id INT AUTO_INCREMENT PRIMARY KEY,
    auction_id INT NOT NULL,
    buyer_id INT NOT NULL,
    harga_penawaran DECIMAL(15,2) NOT NULL,
    metode_pengiriman VARCHAR(50) DEFAULT 'kargo_jtr',
    ongkos_kirim DECIMAL(15,2) DEFAULT 0,
    jarak_km DECIMAL(10,2) DEFAULT 0,
    total_komitmen DECIMAL(15,2) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (auction_id) REFERENCES auctions(id) ON DELETE CASCADE,
    FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Table transactions
CREATE TABLE IF NOT EXISTS transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    auction_id INT NOT NULL,
    buyer_id INT NOT NULL,
    seller_id INT NOT NULL,
    harga_produk DECIMAL(15,2) NOT NULL DEFAULT 0,
    ongkos_kirim DECIMAL(15,2) NOT NULL DEFAULT 0,
    total_harga DECIMAL(15,2) NOT NULL,
    metode_pengiriman VARCHAR(50) DEFAULT 'kargo_jtr',
    jarak_km DECIMAL(10,2) DEFAULT 0,
    metode_pembayaran VARCHAR(50) NULL,
    bukti_transfer VARCHAR(255) NULL,
    catatan_pembeli TEXT NULL,
    catatan_penjual TEXT NULL,
    tanggal_bayar DATETIME NULL,
    alamat_pengiriman TEXT NULL,
    ekspedisi VARCHAR(100) NULL,
    no_resi VARCHAR(100) NULL,
    status_pengiriman ENUM('menunggu_kirim', 'sedang_dikemas', 'dalam_perjalanan', 'sedang_diantar', 'sampai_tujuan') DEFAULT 'menunggu_kirim',
    estimasi_tiba DATE NULL,
    tanggal_kirim DATETIME NULL,
    tanggal_diterima DATETIME NULL,
    escrow_status ENUM('unpaid', 'held_in_escrow', 'released_to_seller', 'refunded_to_buyer') DEFAULT 'unpaid',
    escrow_held_at DATETIME NULL,
    escrow_released_at DATETIME NULL,
    escrow_bank_name VARCHAR(50) DEFAULT 'Bank Mandiri (Rekber JodohTani)',
    escrow_account_number VARCHAR(50) DEFAULT '131-00-8899221-7',
    escrow_account_holder VARCHAR(100) DEFAULT 'PT JODOH TANI INDONESIA (ESCROW VAULT)',
    status ENUM('pending', 'waiting_verification', 'confirmed', 'processing', 'completed', 'cancelled', 'disputed') DEFAULT 'pending',
    tanggal_transaksi DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (auction_id) REFERENCES auctions(id) ON DELETE RESTRICT,
    FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE RESTRICT
);

-- Table shipment_milestones (Riwayat Tracking Pengiriman)
CREATE TABLE IF NOT EXISTS shipment_milestones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_id INT NOT NULL,
    status_milestone VARCHAR(100) NOT NULL,
    deskripsi_lokasi VARCHAR(255) NOT NULL,
    waktu_update DATETIME NOT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE
);

-- Table transaction_reports (Pusat Laporan Sengketa, Banding & Mediasi Transaksi)
CREATE TABLE IF NOT EXISTS transaction_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_id INT NOT NULL,
    reporter_id INT NOT NULL,
    reporter_role ENUM('pembeli', 'petani') NOT NULL,
    kategori_kendala VARCHAR(100) NOT NULL,
    deskripsi_kendala TEXT NOT NULL,
    bukti_foto VARCHAR(255) NULL,
    tuntutan ENUM('refund_penuh', 'refund_sebagian', 'ganti_barang', 'lepas_dana', 'lainnya') DEFAULT 'refund_penuh',
    nominal_tuntutan DECIMAL(15,2) NULL,
    tanggapan_terlapor TEXT NULL,
    bukti_terlapor VARCHAR(255) NULL,
    tgl_tanggapan DATETIME NULL,
    status ENUM('pending', 'in_review', 'resolved', 'rejected') DEFAULT 'pending',
    keputusan_admin ENUM('refund_pembeli', 'lepas_ke_petani', 'ganti_barang', 'damai_selesai', 'tolak_laporan') NULL,
    nominal_keputusan DECIMAL(15,2) NULL,
    catatan_keputusan_admin TEXT NULL,
    tgl_keputusan DATETIME NULL,
    admin_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
    FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Table dispute_messages (Pesan Diskusi Banding & Mediasi Sengketa)
CREATE TABLE IF NOT EXISTS dispute_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    report_id INT NOT NULL,
    sender_id INT NOT NULL,
    sender_role ENUM('pembeli', 'petani', 'admin') NOT NULL,
    pesan TEXT NOT NULL,
    lampiran_foto VARCHAR(255) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (report_id) REFERENCES transaction_reports(id) ON DELETE CASCADE
);

-- Table buyer_preferences
CREATE TABLE IF NOT EXISTS buyer_preferences (
    id INT AUTO_INCREMENT PRIMARY KEY,
    buyer_id INT NOT NULL,
    category_id INT,
    min_harga DECIMAL(15,2),
    max_harga DECIMAL(15,2),
    lokasi_prioritas VARCHAR(150),
    FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
);

-- Table favorites
CREATE TABLE IF NOT EXISTS favorites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    product_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);

-- Table notifications
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    pesan TEXT NOT NULL,
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Insert Data dummy categories
INSERT INTO categories (nama_kategori, deskripsi) VALUES
('Sayuran', 'Berbagai jenis sayur mayur segar'),
('Buah', 'Buah-buahan segar hasil panen'),
('Padi', 'Gabah dan beras berkualitas'),
('Jagung', 'Jagung manis dan pakan'),
('Kopi', 'Biji kopi pilihan'),
('Kelapa Sawit', 'Tandan buah segar sawit'),
('Rempah', 'Bumbu dan rempah-rempah tradisional'),
('Hasil Tani Lainnya', 'Hasil pertanian lainnya');

-- Insert Dummy Admin (password: admin123)
INSERT INTO users (nama_lengkap, email, no_hp, nik, password, role, status_verifikasi, alamat, kota, provinsi) VALUES
('Administrator', 'admin@tanimart.com', '081234567890', '3201012345670001', '$2y$12$Wl8IFdjpM2f230bJtZX/K.dQcA1nKxhNGpbc3KPG5qpb.A6mBAG5u', 'admin', 'verified', 'Jl. Pusat Bisnis No. 1', 'Jakarta Pusat', 'DKI Jakarta');

-- Insert Dummy Petani (password: petani123)
INSERT INTO users (nama_lengkap, email, no_hp, nik, password, role, status_verifikasi, alamat, kota, provinsi, nama_bank, no_rekening, atas_nama_rekening) VALUES
('Budi Petani', 'budi@gmail.com', '08122334455', '3204051203850002', '$2y$12$Qi04E7ch69HwwSl7kOT1WePFpf0nMv24WW.xFVX4ZxQkSNWaezpRO', 'petani', 'verified', 'Desa Sukamaju Blok C', 'Bandung', 'Jawa Barat', 'Bank Central Asia (BCA)', '1234567890', 'Budi Petani');

-- Insert Dummy Pembeli (password: pembeli123)
INSERT INTO users (nama_lengkap, email, no_hp, nik, password, role, status_verifikasi, alamat, kota, provinsi) VALUES
('Andi Pembeli', 'andi@gmail.com', '081299887766', '3578011508900003', '$2y$12$1mJ4sy5FKwRMp0GBMIYcoOGaho6qaQVrVhFJLuk7HRM4FPgnoCVyu', 'pembeli', 'verified', 'Jl. Merdeka No. 45', 'Surabaya', 'Jawa Timur');

-- Insert Sample Farmland for Budi Petani
INSERT INTO farmlands (user_id, nama_lahan, luas_lahan, satuan_luas, lokasi_lahan, kota, provinsi, status_kepemilikan, komoditas_tanam, catatan) VALUES
(2, 'Lahan Sawah Cikidang', 5000.00, 'm2', 'Blok Sawah Timur No. 12, Desa Sukamaju', 'Bandung', 'Jawa Barat', 'Milik Sendiri', 'Padi IR64 & Cabai Merah', 'Irigasi lancar, tanah subur siap panen');
