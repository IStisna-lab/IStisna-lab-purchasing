<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Supplier boleh berupa tautan (link Tokopedia/Shopee, dsb.) yang
        // panjangnya bisa melebihi varchar(255).
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('supplier', 1000)->nullable()->change();
        });

        Schema::table('order_item_rejections', function (Blueprint $table) {
            $table->string('supplier', 1000)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('supplier')->nullable()->change();
        });

        Schema::table('order_item_rejections', function (Blueprint $table) {
            $table->string('supplier')->nullable()->change();
        });
    }
};
