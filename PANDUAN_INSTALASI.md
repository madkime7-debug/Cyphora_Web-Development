# Panduan Instalasi dan Penggunaan JodohTani (Tani Mart)

Dokumen ini berisi panduan langkah demi langkah untuk menjalankan aplikasi JodohTani di komputer Anda secara lokal menggunakan XAMPP.

## ⚡ Cara Paling Cepat (1-Klik Tanpa Setup Rumit)
Cukup **klik ganda (double-click)** file `JALANKAN_WEB.bat` di dalam folder proyek. 
Skrip ini akan otomatis mendeteksi PHP lokal (Laragon/XAMPP), mengaktifkan server lokal, dan langsung membuka browser ke halaman web!

> ☁️ Ingin hosting online di **Vercel**? Baca panduan lengkapnya di [PANDUAN_HOSTING_VERCEL.md](PANDUAN_HOSTING_VERCEL.md).

---

## 1. Persiapan Kebutuhan Server (Localhost)
- Pastikan Anda sudah menginstal **XAMPP** atau **Laragon** di komputer Anda.
- XAMPP/Laragon harus memiliki modul **PHP (versi 8.1 / 8.2 atau lebih baru)** dan **MySQL/MariaDB**.

## 2. Cara Menjalankan XAMPP
1. Buka aplikasi **XAMPP Control Panel**.
2. Pada baris **Apache**, klik tombol **Start**.
3. Pada baris **MySQL**, klik tombol **Start**.
   *(Pastikan indikator tulisan Apache dan MySQL berlatar belakang warna hijau. Jika gagal start, pastikan port tidak bentrok dengan aplikasi lain).*

## 3. Penempatan Folder Proyek
1. Buka File Explorer Anda.
2. Pastikan seluruh folder proyek aplikasi ini diletakkan tepat di dalam folder *htdocs* milik instalasi XAMPP Anda.
3. Path (lokasi absolut) wajib folder proyek ini adalah:
   `C:\xampp\htdocs\jodohtani`
   *(Penting: Semua file utama seperti index.php, folder admin, folder config harus berada langsung di dalam folder jodohtani tersebut, tidak boleh ada sub-folder tambahan).*

## 4. Pembuatan Database
1. Buka browser internet Anda (Google Chrome, Edge, Firefox, dll).
2. Ketikkan alamat berikut di baris url atas: `http://localhost/phpmyadmin` lalu tekan Enter.
3. Di panel daftar database sebelah kiri, klik menu **New** (Baru).
4. Pada kolom "Database name" (Nama basis data), ketikkan dengan huruf kecil: `jodotani` (tanpa tanda kutip).
5. Klik tombol **Create** (Buat).

## 5. Import Struktur dan Data Dummy Database
1. Setelah berhasil dibuat, klik / pastikan Anda sedang memilih database `jodotani` di panel sebelah kiri.
2. Pada deretan tab menu di atas halaman utama phpMyAdmin, klik tab **Import**.
3. Di bagian "File to import", klik tombol **Choose File** (Pilih File) atau Browse.
4. Arahkan ke folder proyek Anda dan pilih file `database.sql`:
   Lokasi: `C:\xampp\htdocs\jodohtani\database.sql`
5. Scroll (gulir) ke bagian paling bawah halaman, lalu klik tombol **Import** atau **Go** (Kirim).
6. Tunggu prosesnya. Jika muncul notifikasi bar berwarna hijau, tandanya seluruh struktur tabel dan akun demo berhasil dimasukkan.

## 6. Mengakses Aplikasi
1. Buka tab baru pada browser Anda.
2. Ketikkan alamat website lokal berikut ini:
   `http://localhost/jodohtani`
3. Tekan Enter, dan halaman utama platform JodohTani (Tani Mart) akan terbuka dan siap digunakan!

---

## 7. Akun Demo untuk Simulasi Aplikasi

Gunakan akun-akun berikut pada menu Login untuk menguji alur kerja aplikasi sesuai peran *(role)* masing-masing:

### A. Akun Petani (Farmer)
*Fungsi: Menambahkan produk hasil panen ke inventaris dan membuat sesi lelang baru.*
- **Email:** `budi@gmail.com`
- **Password:** `petani123`

### B. Akun Pembeli (Buyer)
*Fungsi: Menerima rekomendasi Smart Matching dan melakukan penawaran harga (bid).*
- **Email:** `andi@gmail.com`
- **Password:** `pembeli123`

### C. Akun Administrator (Admin)
*Fungsi: Mengelola data pengguna, memonitor seluruh lelang, dan riwayat transaksi.*
- **Email:** `admin@tanimart.com`
- **Password:** `admin123`
