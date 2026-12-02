# Purchasing

[![Tests](https://github.com/IStisna-lab/IStisna-lab-purchasing/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/IStisna-lab/IStisna-lab-purchasing/actions/workflows/tests.yml)

Aplikasi **Purchasing** adalah sistem pengadaan dan form order barang berbasis web yang dibangun menggunakan **Laravel** dan **Tailwind CSS**. 

## Persyaratan (Requirements)
Sebelum menjalankan aplikasi, pastikan komputer Anda telah terinstal perangkat lunak berikut:
1. **PHP** (versi 8.4 atau terbaru, sesuai `composer.json` dan `Dockerfile`)
2. **Composer**
3. **Node.js** dan **NPM** (Untuk compile asset Tailwind CSS via Vite)
4. **MySQL** / XAMPP (Untuk database)

## Cara Instalasi & Menjalankan Aplikasi

Ikuti langkah-langkah di bawah ini untuk menjalankan project di komputer lokal Anda:

### 1. Clone Project
```bash
git clone git@github.com:IStisna-lab/IStisna-lab-purchasing.git
cd IStisna-lab-purchasing
```
Jika SSH belum dikonfigurasi, gunakan HTTPS:
```bash
git clone https://github.com/IStisna-lab/IStisna-lab-purchasing.git
```

Atau ekstrak folder project ke directory lokal (misal `htdocs` bila memakai XAMPP).

### 2. Install Dependensi PHP (Composer)
Buka terminal/CMD di dalam folder project, lalu jalankan:
```bash
composer install
```

### 3. Install Dependensi JavaScript (NPM)
Masih di terminal yang sama, jalankan:
```bash
npm install
```

### 4. Konfigurasi Environment (`.env`)
1. Copy file `.env.example` dan ubah namanya menjadi `.env`.
   ```bash
   cp .env.example .env
   ```
2. Buka file `.env` dan atur koneksi database Anda (sesuaikan dengan database di MySQL/XAMPP):
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=nama_database_anda
   DB_USERNAME=root
   DB_PASSWORD=
   ```
3. Generate App Key dengan perintah:
   ```bash
   php artisan key:generate
   ```

### 5. Migrasi & Seeding Database
Buat terlebih dahulu database kosong di phpMyAdmin atau DBMS Anda sesuai nama di file `.env`. Setelah itu, jalankan perintah ini untuk membangun tabel dan mengisi data awal (dummy data):
```bash
php artisan migrate:fresh --seed
```
*Perintah ini sangat penting karena akan membuatkan akun awal untuk bisa Login!*

### 6. Build Asset Frontend (Wajib)
Tampilan aplikasi menggunakan Tailwind CSS yang di-compile melalui Vite:

- Untuk pengembangan (hot reload):
  ```bash
  npm run dev
  ```
- Untuk pemakaian normal/produksi (sekali build):
  ```bash
  npm run build
  ```

### 7. Link Storage (Lampiran)
Agar file lampiran yang diupload dapat diakses, jalankan:
```bash
php artisan storage:link
```

### 8. Menjalankan Server

**Tanpa Vite dev server (cukup 1 terminal):**
```bash
php artisan serve
```

**Atau mode pengembangan (2 terminal):**

Terminal 1 (Laravel backend):
```bash
php artisan serve
```

Terminal 2 (Tailwind/Vite hot reload):
```bash
npm run dev
```

### 9. Login
Buka browser dan akses alamat `http://127.0.0.1:8000`. 
Gunakan kredensial berikut untuk masuk (Berdasarkan hasil _Seeding_ database):

**Akun Admin:**
- **NIK (ID Number):** `123456789`

**Akun PIC (pembuat order):**
- **NIK (ID Number):** `987654321`

**Akun Purchasing:**
- **NIK (ID Number):** `111222333`

**Akun Keuangan:**
- **NIK (ID Number):** `222333444`

**Akun Gudang:**
- **NIK (ID Number):** `333444555`

*(Catatan: Aplikasi ini menggunakan login NIK saja tanpa password, dan pendaftaran mandiri dinonaktifkan — akun dikelola Administrator).*

**Alur order barang:** PIC buat & kirim order → Gudang cek item → Purchasing setuju → dikirim ke Keuangan → Keuangan setuju → Purchasing persetujuan akhir ("Selesaikan Order") → Selesai → Cek Kondisi (Gudang, PIC, Purchasing) → Serah Terima Barang (otomatis menambah stok ke database inventory).

---

## Setup Docker & Integrasi Database Inventory (`artimuco_inventory`)

Aplikasi ini terhubung dengan database aplikasi inventory (`artimuco_inventory`) secara multi-gudang (`Gudang Bandung` & `Gudang Jakarta`) untuk:
1. Autocomplete nama barang saat membuat order (+ fallback ke tabel `custom_items` bila barang diketik manual).
2. Pengecekan stok gabungan & rincian per gudang di tahap Gudang.
3. Penambahan stok otomatis ke `inv_consumables` (dan pembuatan item baru bila belum terdaftar) saat konfirmasi **Serah Terima**.

### Konfigurasi `.env` saat memakai Docker
Jangan mengisi `DB_INVENTORY_HOST=127.0.0.1` di dalam container Docker (karena `127.0.0.1` mengarah ke container aplikasi itu sendiri). Kosongkan agar otomatis mengikuti `DB_HOST`:
```env
DB_HOST=db
INVENTORY_ENABLED=true
DB_INVENTORY_DATABASE=artimuco_inventory
DB_INVENTORY_USERNAME=laravel
DB_INVENTORY_PASSWORD=secret
INVENTORY_DEFAULT_WAREHOUSE=bandung
INVENTORY_DEFAULT_CATEGORY_ID=CAT-03
INVENTORY_DEFAULT_UNIT=pcs
```

### Migrasi & Hak Akses MySQL / MariaDB
Setelah menarik perubahan kode, jalankan migrasi di dalam container aplikasi:
```bash
php artisan migrate
```
Pastikan user MySQL inventory (`laravel`) memiliki izin `SELECT, INSERT, UPDATE` pada `inv_consumables` serta `SELECT` pada `inv_category` dan `inv_warehouses`:
```sql
GRANT SELECT, INSERT, UPDATE ON artimuco_inventory.inv_consumables TO 'laravel'@'%';
GRANT SELECT ON artimuco_inventory.inv_category TO 'laravel'@'%';
GRANT SELECT ON artimuco_inventory.inv_warehouses TO 'laravel'@'%';
FLUSH PRIVILEGES;
```

## Fitur Tambahan
- **Export CSV Order:** Tersedia tombol **Export CSV** di halaman `/order` (`GET /order/export`) yang mengikuti filter pencarian, status, dan tab aktif.
- **Kelola Barang Manual (Admin):** Menu **Master Data → Barang Manual** (`/custom-items`) untuk mengedit atau membersihkan daftar item manual.
- **Indikator Order Tertahan (SLA):** Dashboard menampilkan daftar order yang menunggu persetujuan lebih dari 3 hari.

## Konfigurasi Tambahan (opsional)

**API Karyawan eksternal** — verifikasi NIK saat login dan sinkronisasi data pegawai. Nonaktif secara default; bila dimatikan, login memakai tabel `ar_employee` lokal (`EMPLOYEE_API_FALLBACK_LOCAL=true`).

```env
EMPLOYEE_API_ENABLED=false
EMPLOYEE_API_LOGIN_URL=
EMPLOYEE_API_LIST_URL=
EMPLOYEE_API_KEY=
EMPLOYEE_API_KEY_HEADER=X-API-KEY
EMPLOYEE_API_FALLBACK_LOCAL=true
```

**Feature flag** — tombol *Edit Item* oleh Gudang:
```env
FEATURE_GUDANG_EDIT_ITEM=false
```

## Menjalankan Tes

```bash
php artisan test
```
CI menjalankan suite yang sama di GitHub Actions (`.github/workflows/tests.yml`) pada setiap push ke `main` dan setiap pull request.

---

Semoga berhasil! Jika ada kendala, pastikan versi PHP dan Node.js sudah sesuai.
