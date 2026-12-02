<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Fitur Edit Item oleh Gudang
    |--------------------------------------------------------------------------
    | Ubah ke true (atau set FEATURE_GUDANG_EDIT_ITEM=true di .env) untuk
    | menampilkan kembali tombol Edit Item dan mengaktifkan endpoint gudang-edit.
    */
    'gudang_edit_item' => (bool) env('FEATURE_GUDANG_EDIT_ITEM', false),
];
