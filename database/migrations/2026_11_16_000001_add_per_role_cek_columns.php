<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cek kondisi per item kini diisi 3 role terpisah:
        // Gudang, PIC Pemesan, dan Purchasing (validasi barang).
        Schema::table('order_items', function (Blueprint $table) {
            $table->renameColumn('cek_keterangan', 'keterangan_gudang');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('kondisi_purchasing')->nullable()->after('kondisi_pemesan'); // Valid | Tidak Valid
            $table->text('keterangan_pemesan')->nullable()->after('keterangan_gudang');
            $table->text('keterangan_purchasing')->nullable()->after('keterangan_pemesan');
        });

        // Penanda siapa & kapan tiap role menyelesaikan pengecekan (tingkat order).
        Schema::table('orders', function (Blueprint $table) {
            $table->string('gudang_checked_by')->nullable()->after('arrival_checked_at');
            $table->foreign('gudang_checked_by')->references('id')->on('ar_employee')->nullOnDelete();
            $table->datetime('gudang_checked_at')->nullable()->after('gudang_checked_by');

            $table->string('pemesan_checked_by')->nullable()->after('gudang_checked_at');
            $table->foreign('pemesan_checked_by')->references('id')->on('ar_employee')->nullOnDelete();
            $table->datetime('pemesan_checked_at')->nullable()->after('pemesan_checked_by');

            $table->string('purchasing_checked_by')->nullable()->after('pemesan_checked_at');
            $table->foreign('purchasing_checked_by')->references('id')->on('ar_employee')->nullOnDelete();
            $table->datetime('purchasing_checked_at')->nullable()->after('purchasing_checked_by');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['gudang_checked_by']);
            $table->dropForeign(['pemesan_checked_by']);
            $table->dropForeign(['purchasing_checked_by']);
            $table->dropColumn([
                'gudang_checked_by',
                'gudang_checked_at',
                'pemesan_checked_by',
                'pemesan_checked_at',
                'purchasing_checked_by',
                'purchasing_checked_at',
            ]);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['kondisi_purchasing', 'keterangan_pemesan', 'keterangan_purchasing']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->renameColumn('keterangan_gudang', 'cek_keterangan');
        });
    }
};
