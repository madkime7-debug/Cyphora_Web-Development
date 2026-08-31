# 🚀 Panduan Hosting JodohTani di Vercel

Panduan lengkap untuk mendeploy website JodohTani (PHP Native + MySQL) ke **Vercel** secara gratis.

---

## 📋 Langkah-langkah Utama

Hosting PHP di Vercel memerlukan 2 komponen:
1. **Cloud MySQL Database Gratis** (tempat menyimpan data pengguna, lelang, transaksi).
2. **Vercel Project** (tempat menjalankan file PHP dan aset web).

---

## 🗄️ Langkah 1: Buat Database MySQL Cloud Gratis

Karena Vercel adalah serverless hosting untuk kode aplikasi, basis data MySQL perlu dihosting di penyedia Cloud Database gratis. Pilihan rekomendasi gratis tercepat:

### Opsi A: TiDB Cloud Serverless (Sangat Direkomendasikan - Gratis Selamanya)
1. Buka [https://tidbcloud.com](https://tidbcloud.com) dan daftar/login dengan akun Google/GitHub.
2. Buat cluster baru tipe **Serverless (Free)**.
3. Klik **Connect**, pilih format **General**, catat:
   - `Host`
   - `Port` (4000)
   - `User`
   - `Password`
   - `Database` (buat database `jodotani`)
4. Buka menu **SQL Editor** atau gunakan DBeaver/HeidiSQL/phpMyAdmin lokal untuk mengimpor isi file `database.sql`.

### Opsi B: Aiven / Railway / Clever Cloud
- **Railway.app**: Buat project baru > Add MySQL Database > Ambil `DATABASE_URL`.
- **Aiven.io**: Buat Free MySQL Service > Ambil kredensial koneksi.

---

## ⚙️ Langkah 2: Konfigurasi Vercel

File konfigurasi `vercel.json` dan `.env.example` sudah disediakan di dalam proyek ini:
- `vercel.json` menggunakan runtime `@vercel/php` untuk memproses seluruh script PHP.
- `config/database.php` sudah otomatis mendeteksi environment variable cloud (`DATABASE_URL` atau `DB_HOST`, `DB_PORT`, dll.).

---

## 🌐 Langkah 3: Deploy ke Vercel

### Menggunakan GitHub + Vercel Dashboard (Paling Mudah):
1. Unggah (*Push*) repository proyek ini ke **GitHub** akun Anda.
2. Buka dashboard [https://vercel.com](https://vercel.com).
3. Klik **Add New...** > **Project**.
4. Pilih repository GitHub proyek JodohTani Anda, lalu klik **Import**.
5. Di bagian **Environment Variables**, tambahkan kredensial database Cloud Anda:

| Key | Value Contoh |
|---|---|
| `DB_HOST` | `gateway01.us-east-1.prod.aws.tidbcloud.com` |
| `DB_PORT` | `4000` |
| `DB_DATABASE` | `jodotani` |
| `DB_USERNAME` | `xxxxxx.root` |
| `DB_PASSWORD` | `kata_sandi_db_anda` |
| `DB_SSL` | `true` |

> *Atau jika menggunakan format URL lengkap satu baris:*
> `DATABASE_URL` = `mysql://user:password@host:port/database_name`

6. Klik tombol **Deploy** 🚀.
7. Selesai! Website JodohTani Anda kini aktif di domain `https://nama-project.vercel.app`.

---

## 💻 Menjalankan di Komputer Lokal Secara Praktis

Cukup **klik ganda (double-click)** file:
`JALANKAN_WEB.bat`

Skrip ini otomatis mendeteksi PHP dari Laragon/XAMPP, menjalankan server lokal, dan langsung membuka browser Anda ke [http://localhost:8000/jodohtani/index.php](http://localhost:8000/jodohtani/index.php).
