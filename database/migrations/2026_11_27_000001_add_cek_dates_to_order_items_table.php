<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->date('tanggal_pembelian')->nullable()->after('supplier_id');
            $table->date('tanggal_datang')->nullable()->after('tanggal_pembelian');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['tanggal_pembelian', 'tanggal_datang']);
        });
    }
};
