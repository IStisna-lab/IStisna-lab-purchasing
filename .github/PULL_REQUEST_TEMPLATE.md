## Ringkasan

<!-- Jelaskan singkat apa yang diubah dan alasannya. -->

## Jenis perubahan

- [ ] Perbaikan bug
- [ ] Fitur baru
- [ ] Refactor / perbaikan kode (tanpa perubahan perilaku)
- [ ] Perubahan tampilan (Blade/Tailwind)
- [ ] Migrasi database
- [ ] Dokumentasi / konfigurasi

## Area yang tersentuh

<!-- Centang yang relevan. -->
- [ ] Workflow order (`OrderWorkflowController`)
- [ ] Cek Barang (`/cek-barang`)
- [ ] Serah Terima (`/serah-terima`)
- [ ] Master data / user
- [ ] Integrasi inventory / API karyawan
- [ ] Layout & partial Blade
- [ ] Lainnya:

## Cara menguji

<!-- Langkah reproduksi untuk memverifikasi perubahan ini. -->
1.
2.

## Checklist

- [ ] `php artisan test` lulus di lokal
- [ ] Migrasi baru (bila ada) sudah diuji `php artisan migrate:fresh --seed`
- [ ] Tidak menambah kredensial/secret ke repo (`.env` tetap tidak di-commit)
- [ ] Status workflow divalidasi di controller, bukan hanya disembunyikan di view
- [ ] Perubahan UI sudah dicek di layar kecil (mobile)
