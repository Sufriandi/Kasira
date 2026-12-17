# Kasira — Aplikasi POS Kasir & Manajemen Stok UMKM Hybrid Online-Offline

**Kasira** adalah sistem *Point of Sale* (POS) kasir dan manajemen inventaris UMKM yang beroperasi secara **hybrid online-offline** menggunakan Laravel 12 (Blade), Alpine.js, Tailwind CSS (kompilasi lokal Vite), MySQL, dan `localStorage` (`pos_offline_queue`). Seluruh aset CSS, JS, font (`Plus Jakarta Sans Variable`, `IBM Plex Mono`), ikon Lucide lokal, dan grafik (`Chart.js`) dibundel ke `public/build` tanpa ketergantungan eksternal saat *runtime*.

---

## Fitur Utama

- **Autentikasi & Manajemen Shift (FR-01):** Login email/kata sandi, pembatasan peran `owner` dan `cashier` di server (`EnsureRole` middleware), buka/tutup shift kasir dengan perhitungan `expected_cash` dan selisih kas fisik.
- **Manajemen Produk & Kartu Stok (FR-02):** CRUD kategori dan produk (khusus `owner`), stok masuk (`IN`), penyesuaian stok (`ADJUSTMENT`) dengan alasan wajib, kartu stok mutasi lengkap, serta peringatan stok menipis (`stock <= min_stock`).
- **POS Kasir Online & Hybrid Offline-First (FR-03 & FR-04):** Katalog responsif, pencarian nama/SKU instan (`/` dan `Enter`), panel *Nota*, diskon nominal nota, dialog bayar `Tunai`, `QRIS`, dan `Kasbon` dengan keypad numerik, deteksi `navigator.onLine` + sakelar manual, antrean lokal `pos_offline_queue`, serta sinkronisasi atomik dan idempoten (`POST /pos/sync-offline`) berdasarkan `invoice_code`.
- **Struk & Buku Kasbon (FR-05 & FR-06):** Struk thermal 58/80 mm monospasi (`IBM Plex Mono`), cetak langsung dan cetak ulang dari riwayat, pencatatan cicilan/pelunasan piutang kasbon (`kasbon_payments`).
- **Riwayat, Void & Laporan Laba (FR-07):** Filter riwayat transaksi, pembatalan transaksi (`VOID`) atomik oleh `owner` dengan pengembalian stok otomatis, serta laporan omzet kotor, diskon, omzet bersih, HPP, estimasi laba kotor, grafik batang harian (`Chart.js`), dan 5 produk terlaris.

---

## Prasyarat & Instalasi Lokal

- PHP >= 8.2 (ekstensi `pdo_mysql`, `mbstring`, `intl`, `gd`, `fileinfo`, `openssl`)
- Composer
- MySQL 8.x / MariaDB
- Node.js >= 20 & npm

### Langkah Instalasi

```bash
# 1. Pasang dependensi PHP & JS
composer install
npm install

# 2. Salin konfigurasi lingkungan & buat app key
cp .env.example .env
php artisan key:generate

# 3. Sesuaikan koneksi MySQL di .env (DB_DATABASE=kasira, DB_USERNAME=root, dst.)
#    Pastikan database `kasira` (dan `kasira_test` untuk PHPUnit) sudah dibuat di MySQL.

# 4. Migrasi basis data & isi data awal (seeder PRD §5.3)
php artisan migrate:fresh --seed

# 5. Tautkan storage publik untuk foto produk lokal
php artisan storage:link

# 6. Kompilasi seluruh aset frontend (CSS, JS, font, Chart.js) ke public/build
npm run build

# 7. Jalankan server lokal
php artisan serve
```

---

## Akun Uji Bawaan Seeder

| Peran | Email | Kata Sandi | Keterangan |
| :--- | :--- | :--- | :--- |
| **Owner (`owner`)** | `owner@kasira.test` | `password` | Akses penuh semua modul termasuk Stok, Laporan, Void, dan Pengguna. |
| **Cashier (`cashier`)** | `kasir@kasira.test` | `password` | Memiliki 1 shift berstatus `OPEN` dari seeder; akses Kasir, Riwayat, Kasbon, dan Sinkron. |

---

## Menjalankan Pengujian Otomatis

Pastikan basis data uji `kasira_test` tersedia di MySQL (atau sesuaikan di `phpunit.xml`):

```bash
php artisan test
```

Suite pengujian mencakup validasi aturan FR-03.2, pembayaran `TUNAI`/`QRIS`/`KASBON`, pembatasan peran (`owner` vs `cashier`), manajemen stok & penyesuaian, idempotensi & atomisitas sinkronisasi offline, cicilan kasbon, pembatalan transaksi (`VOID`), dan kalkulasi laporan laba.
