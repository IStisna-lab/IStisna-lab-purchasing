<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Integrasi Stok Aplikasi Inventory (artimuco)
    |--------------------------------------------------------------------------
    |
    | Aplikasi ini (purchasing) membaca stok & daftar gudang dari database
    | aplikasi inventory yang terpisah, serta menambahkan stok masuk ke
    | inv_consumables saat Serah Terima barang dikonfirmasi.
    | Matikan lewat INVENTORY_ENABLED=false bila integrasi belum siap;
    | aplikasi tetap berjalan normal dengan pengisian stok manual.
    |
    */

    'enabled' => (bool) env('INVENTORY_ENABLED', false),

    // Nama koneksi yang didefinisikan pada config/database.php.
    'connection' => env('INVENTORY_CONNECTION', 'inventory'),

    // Lama cache katalog stok (detik) agar DB inventory tidak di-query terus.
    'cache_ttl' => (int) env('INVENTORY_CACHE_TTL', 60),

    // Default gudang tujuan, kategori, dan satuan saat item baru masuk ke inv_consumables.
    'default_warehouse' => env('INVENTORY_DEFAULT_WAREHOUSE', 'bandung'),
    'default_category_id' => env('INVENTORY_DEFAULT_CATEGORY_ID', 'CAT-03'),
    'default_unit' => env('INVENTORY_DEFAULT_UNIT', 'pcs'),

];
