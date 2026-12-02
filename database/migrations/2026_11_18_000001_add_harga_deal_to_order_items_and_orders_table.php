<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('harga_deal', 15, 2)->nullable()->after('price');
            $table->decimal('total_deal', 15, 2)->nullable()->after('total');
            $table->string('harga_deal_by')->nullable()->after('total_deal');
            $table->foreign('harga_deal_by')->references('id')->on('ar_employee')->nullOnDelete();
            $table->datetime('harga_deal_at')->nullable()->after('harga_deal_by');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('grand_total_deal', 15, 2)->nullable()->after('grand_total');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['harga_deal_by']);
            $table->dropColumn(['harga_deal', 'total_deal', 'harga_deal_by', 'harga_deal_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('grand_total_deal');
        });
    }
};
