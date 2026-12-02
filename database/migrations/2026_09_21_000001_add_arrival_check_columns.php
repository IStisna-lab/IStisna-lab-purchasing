<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kolom hasil cek barang sampai (konfirmasi kedatangan barang) per item
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('kondisi_gudang')->nullable()->after('gudang_approved_at');   // Baik | Rusak | Kurang
            $table->string('kondisi_pemesan')->nullable()->after('kondisi_gudang');       // Sesuai | Tidak Sesuai
            $table->text('cek_keterangan')->nullable()->after('kondisi_pemesan');         // catatan/detail reject
        });

        // Penanda siapa & kapan pengecekan barang sampai dilakukan (tingkat order)
        Schema::table('orders', function (Blueprint $table) {
            $table->string('arrival_checked_by')->nullable()->after('grand_total');
            $table->foreign('arrival_checked_by')->references('id')->on('ar_employee')->nullOnDelete();
            $table->datetime('arrival_checked_at')->nullable()->after('arrival_checked_by');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['kondisi_gudang', 'kondisi_pemesan', 'cek_keterangan']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['arrival_checked_by']);
            $table->dropColumn(['arrival_checked_by', 'arrival_checked_at']);
        });
    }
};
