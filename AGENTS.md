# Project Conventions

Laravel order-form (formbarang-rai) — internal order workflow app.

## Stack
- Laravel (Blade + Tailwind), MySQL, PHPUnit.
- OS: Linux; shell: bash.

## Key facts
- **Login is NIK-only** (ID number), no password. User model uses table `ar_employee`, NIK field `id_number`. Kolom `is_exit` JANGAN dipakai sebagai gate login: di data aktual `is_exit = 1` dipakai akun-akun aktif (semua user ber-role), sehingga filter `is_exit = 0` akan memblokir user valid.
- Status workflow tersedia sebagai konstanta di `Order::STATUS_*` (`STATUS_DRAFT`, `STATUS_WAITING_GUDANG`, dst.). Gunakan konstanta itu di kode baru, bukan string literal.
- Roles: `admin`, `pic`, `purchase`, `keuangan`, `gudang`, plus `staff`/`sales` (data-only, most employees are `staff`).
- Workflow: `Draft` → `Menunggu Gudang` → `Menunggu Purchasing` → `Menunggu Keuangan` → `Menunggu Purchasing (Final)` → `Selesai`. Also `Ditolak`.
- `Barang Sampai` is a legacy status: only read, never set (the mark-arrived flow was removed).
- `Order` uses `$timestamps = false` (no created_at/updated_at). `OrderItem` DOES use timestamps (migration has created_at/updated_at, seeder fills them).

## Routes / controllers
- `OrderController` = CRUD + list + cek-barang. `OrderWorkflowController` = 9 workflow actions. `SerahTerimaController` = serah terima module.
- READ-ONLY order detail shows fields as display text (NOT `<input>`), so buttons must NOT submit the full `update` form. Use dedicated workflow routes:
  - `POST /order/{id}/submit-to-gudang` → `OrderWorkflowController@submitToGudang`
  - workflow actions are all POSTs: `gudang-approve`, `gudang-reject`, `gudang-edit`, `finish-gudang`, `approve-purchasing`, `reject-purchasing`, `send-to-finance`, `approve-finance`, `reject-finance`
- Guard logic lives in `resources/views/orderbarang/create.blade.php` top block (`$canKirimGudang`, `$canActPurchase`, `$canActFinance`, etc.).

## Gudang Item Checking & Stock Adjustment
- Pada status `Menunggu Gudang`, role `gudang` dapat:
  - **Tolak item (`gudang-reject`)**: memilih alasan penolakan (disimpan ke `order_item_rejections`).
  - **Setujui item (`gudang-approve`)**:
    - Opsi 1 (Beli Penuh): stok gudang kosong, diajukan beli sesuai QTY penuh.
    - Opsi 2 (Ada Stok Gudang / Parsial): misal dipesan 5, stok di gudang ada 2, QTY disesuaikan menjadi 3 unit yang diajukan ke purchasing. Nilai `original_qty = 5`, `stok_gudang = 2`, `qty = 3`.
  - **Edit item (`gudang-edit`)**: mengubah spesifikasi, QTY, dan stok gudang dengan alasan wajib diisi.
- Setiap penyesuaian atau pengeditan oleh gudang dicatat otomatis ke tabel `order_item_histories` lengkap dengan tanggal, jam (`created_at`), nama user pengubah, perubahan QTY, dan catatan.
- Riwayat ditampilkan di card melayang detail item (`itemDetailModal`) dan kartu rangkuman di halaman detail order.
- **Semua item ditolak = order ditolak.** Saat item terakhir ditolak (`gudang-reject`), order langsung difinalisasi tanpa menunggu tombol *Selesai Cek & Kirim*: item pindah ke `order_item_rejections`, `status = Ditolak`, `is_gudang_approved = 2` (jangan `1`, kalau tidak tahap Gudang di daftar order tampil centang hijau), `grand_total = 0`. Tombol *Selesai Cek & Kirim* (`finish-gudang`) tetap dipakai untuk kasus campuran (ada item disetujui) dan memakai helper yang sama (`completeGudangCheck()`).

## Cek Kondisi barang
- Routes: `GET /cek-barang` (`order.cekbarang`), `GET /cek-barang/{id}` (`order.cekbarang.form`), `POST /cek-barang/{id}/save` (`order.cekbarang.save`).
- Access: `admin`, `gudang`, `pic` (own orders only, `ordered_by = user`), `purchase` (semua order).
- Eligible orders: `status` in `['Selesai', 'Barang Sampai']` (status TIDAK berubah setelah dicek).
- **3 blok role, diisi paralel** (tiap role login sendiri, hanya bisa edit bloknya):
  - `gudang` → `kondisi_gudang` (Baik/Rusak/Kurang) + `keterangan_gudang`
  - `pic` → `kondisi_pemesan` (Sesuai/Tidak Sesuai) + `keterangan_pemesan`
  - `purchase` → `kondisi_purchasing` (Valid/Tidak Valid) + `keterangan_purchasing`
  - `admin` boleh mengisi ketiga blok.
- Definisi blok (label/kolom/opsi/rules) terpusat di `Order::CEK_BLOCK_CONFIG` (dipakai controller + view).
- Lacak siapa & kapan per role di `orders`: `{gudang,pemesan,purchasing}_checked_by/at`.
- `arrival_checked_by/at` diisi otomatis saat KETIGA blok selesai (`Order::isArrivalFullyChecked()`); dipakai sebagai gate Serah Terima.
- Field blok role lain yang ikut terkirim diabaikan (controller hanya memproses blok milik role login).

## Serah Terima barang
- Routes: `GET /serah-terima` (`order.serahterima`), `GET /serah-terima/{id}` (`order.serahterima.form`), `POST /serah-terima/{id}/konfirmasi` (`order.serahterima.konfirmasi`).
- Access: role `admin` (all access), `gudang` (all orders) + `pic` (own orders only, `ordered_by = user`).
- Eligible orders: `status = 'Selesai'` AND `arrival_checked_at` must be set (barang sudah dicek kondisi dulu).
- Konfirmasi writes `handed_over_by`, `handed_over_at`, `received_by`; it does NOT change `status` (order stays `Selesai`).
- Penandatangan are picked from a dropdown of ALL employees (not role-restricted — real signatories are often `staff`).

## Jenis & Nama Project
- Jenis project tetap: `Order::PROJECT_TYPES` = `Maintenance`, `Project`, `Asset Kantor`, `RND`. Plus opsi `Order::PROJECT_TYPE_OTHER` (`Lainnya`).
- `Lainnya`: user mengetik jenis baru di field `project_type_other` (wajib diisi saat `project_type = Lainnya`); controller menyimpan nilai ketikan itu ke kolom `project_type` (`resolveProjectType()`), jadi jenis bebas menjadi tab baru di `/order`. Saat edit, jenis bebas ditampilkan kembali sebagai pilihan `Lainnya` + input terisi nilai tersimpan.
- `Maintenance`: field "Nama Project" **select-only** dari daftar nama project bertipe `Project` (`OrderController::projectNameOptions()`, dikirim sebagai `$projectNames`). Jenis lain: input teks manual.
- Item `supplier` = input teks manual (tom-select supplier sudah dihapus dari modal item). Master data Supplier + auto-create `resolveSupplier()` masih ada tapi tidak dipakai di UI item.

## Menu Project
- Routes: `GET /project` (`project.index`), `GET /project/{name}` (`project.show`) → `ProjectController`.
- Bukan CRUD/master data: daftar project terbentuk otomatis dari `distinct project_name` order dengan `project_type = 'Project'`; detail menampilkan order-order project tsb.
- Sidebar "Supplier" diganti menu "Project" (`resources/views/partials/sidebar.blade.php`). Route Supplier lama tetap ada.

## Master data & permissions
- `manage-master-data` (admin): user, satuan, barang.
- `manage-supplier`: supplier CRUD.

## Integrasi stok aplikasi inventory (read-only)
- Aplikasi ini (purchasing) hanya **membaca** stok barang dari DB aplikasi inventory terpisah (artimuco, tabel `inv_consumables`). Tidak ada operasi tulis.
- Koneksi DB kedua: `inventory` di `config/database.php`; pengaturan di `config/inventory.php` + env `INVENTORY_ENABLED`, `DB_INVENTORY_*`.
- Service: `App\Services\InventoryStockService` (`findByName`, `all`). Nama dinormalisasi (lowercase, trim, spasi dirapikan) dan katalog di-cache (`INVENTORY_CACHE_TTL`, default 60 detik).
- Endpoint AJAX: `GET /inventory/stock?name=...&fresh=1` (`inventory.stock`) → JSON `{enabled, found, item}`.
- Dipakai di modal approval & edit item gudang (`parts/scripts.blade.php`): `stok_gudang` terisi otomatis dari stok inventory bila masih 0; tombol "Ambil ulang" menimpa nilai. Tetap bisa diedit manual.
- Semua kegagalan koneksi ditelan (log warning) → stok manual tetap jalan. Matikan dengan `INVENTORY_ENABLED=false`.
- **Docker**: app berjalan di container, jadi `DB_INVENTORY_HOST` jangan diisi `127.0.0.1` (itu container itu sendiri, bukan MySQL). Biarkan kosong agar mengikuti `DB_HOST` (`db` di Docker). Endpoint membalas `unreachable: true` kalau koneksi DB inventory gagal.


## Conventions
- Workflow controller methods MUST validate the order's current `status` before transitioning (defense-in-depth; views already gate buttons).
- Item `section` is always `'A'` from the frontend.
- `/order` index groups by `project_type` into tabs; active tab = project type with the newest order (`$defaultTab` from controller).
- Tab `/order` selalu menampilkan semua jenis tetap (`Order::PROJECT_TYPES` + `Lainnya`) walau belum ada order-nya (badge `0`), lalu ditambah jenis bebas yang sudah dipakai sebagai tab sendiri.

## Tests
- Feature tests in `tests/Feature/`: `AuthenticationTest`, `OrderCrudTest`, `OrderWorkflowTest`, `CekBarangTest`, `SerahTerimaTest`, `ProjectTypeTest`, `SupplierTest`, `UserTest`.
- Run everything: `php artisan test`
- CI: `.github/workflows/tests.yml` (PHP 8.3 + SQLite + Vite build).
- `UserFactory` matches the `ar_employee` schema (`is_exit = 1`, mengikuti konvensi data aktual).
