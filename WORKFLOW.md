# Workflow Sistem Tani Mart (JodohTani)

Dokumen ini menjelaskan alur kerja (workflow) utama dari platform Tani Mart, mencakup proses lelang, penawaran (bidding), pencocokan pintar (smart matching), dan transaksi.

## 1. Aktor Utama

Platform ini melibatkan tiga peran pengguna utama:
- **Petani (Farmer)**: Bertanggung jawab untuk mengelola inventaris produk hasil panen dan membuka sesi lelang.
- **Pembeli (Buyer)**: Bertugas mencari produk, mendapatkan rekomendasi otomatis, dan melakukan penawaran harga pada lelang.
- **Admin**: Bertugas memonitor aktivitas pengguna, mengawasi jalannya lelang, dan memverifikasi kelancaran transaksi di dalam platform.

---

## 2. Diagram Alur Kerja (Flowchart)

Berikut adalah representasi visual dari alur kerja sistem Tani Mart:

```mermaid
flowchart TD
    %% Aktor Petani
    subgraph Petani [Alur Kerja Petani]
        P1(Login sebagai Petani) --> P2(Tambah & Kelola Produk di Inventaris)
        P2 --> P3(Buat Sesi Lelang untuk Produk)
        P3 --> P4(Lelang Berjalan & Menunggu Penawaran)
        P4 --> P5{Waktu Lelang Habis?}
        P5 -- Ya --> P6(Pemenang Ditentukan Sistem)
    end

    %% Aktor Pembeli
    subgraph Pembeli [Alur Kerja Pembeli]
        B1(Login sebagai Pembeli) --> B2(Melihat Daftar Semua Lelang)
        B1 --> B3(Menerima Rekomendasi Smart Matching)
        B2 --> B4(Pilih Lelang Spesifik)
        B3 --> B4
        B4 --> B5{Sudah Pernah Bidding \ndi Lelang ini?}
        B5 -- Belum --> B6(Lakukan Bidding/Penawaran)
        B5 -- Sudah --> B7(Tunggu Hasil Lelang)
        B6 --> B7
        B7 --> B8{Apakah Tawaran Tertinggi?}
        B8 -- Ya --> B9(Menang Lelang & Lanjut Pembayaran)
    end

    %% Sistem Transaksi
    subgraph Transaksi [Alur Transaksi & Pengiriman]
        P6 --> T1(Sistem Membuat Pesanan Baru)
        B9 --> T1
        T1 --> T2(Status: Pending)
        T2 --> T3(Pembeli Melakukan Pembayaran)
        T3 --> T4(Status: Confirmed)
        T4 --> T5(Petani Memproses & Mengirim Barang)
        T5 --> T6(Status: Processing)
        T6 --> T7(Pembeli Konfirmasi Barang Diterima)
        T7 --> T8(Status: Completed)
    end
```

---

## 3. Penjelasan Proses Inti

### A. Proses Manajemen Produk & Lelang (Petani)
1. Petani login dan masuk ke **Dashboard Petani**.
2. Petani menambahkan **Produk Baru** (contoh: Padi, Jagung, Sayuran) lengkap dengan deskripsi, gambar, dan jumlah stok.
3. Untuk menjual produk, petani membuka **Sesi Lelang** dengan menentukan:
   - Harga Awal (Starting Price).
   - Batas Waktu Lelang (End Time).
4. Lelang kemudian akan berstatus `Aktif` dan dipublikasikan ke seluruh pembeli di platform.

### B. Proses Bidding / Penawaran (Pembeli)
1. Pembeli melihat daftar lelang yang sedang berlangsung.
2. Sesuai dengan aturan platform, **pembeli hanya diperbolehkan menawar (bid) 1 kali** untuk setiap produk yang dilelang. Aturan ini diterapkan untuk memastikan penawaran yang masuk adalah penawaran final terbaik dari pembeli dan mencegah manipulasi harga (spam bid).
3. Setelah menawar, pembeli hanya perlu menunggu hingga waktu hitung mundur (countdown) lelang berakhir.
4. Saat lelang selesai, sistem secara otomatis mengevaluasi semua penawaran dan menetapkan pembeli dengan nominal tertinggi sebagai **Pemenang Lelang**.

### C. Algoritma Smart Matching (Pencocokan Cerdas)
Untuk memudahkan pembeli menemukan produk yang tepat, sistem menyediakan fitur **Smart Matching** di Dashboard Pembeli. Rekomendasi didasarkan pada:
- **Histori Minat/Kategori**: Jika pembeli sering membeli beras, sistem akan menonjolkan lelang terkait beras.
- **Kedekatan Lokasi**: Memprioritaskan lelang dari petani yang memiliki lokasi (kota/provinsi) terdekat dengan alamat pembeli untuk menghemat ongkos kirim.
- **Kapasitas Pembelian**: Mencocokkan skala lelang (misal lelang tonase besar) dengan pembeli grosir/pabrik (B2B).

### D. Manajemen Transaksi (Fulfillment)
1. **Pending**: Saat lelang dimenangkan, transaksi otomatis dibuat. Menunggu pembeli menyelesaikan pembayaran (transfer/payment gateway).
2. **Confirmed**: Setelah pembayaran diverifikasi, status berubah. Petani mendapat notifikasi untuk segera mengemas produk.
3. **Processing**: Petani mengonfirmasi bahwa produk sedang dalam perjalanan/dikirim.
4. **Completed**: Pembeli menerima produk dan melakukan konfirmasi di dalam aplikasi. Transaksi dianggap selesai dan dana dapat diteruskan ke petani.
