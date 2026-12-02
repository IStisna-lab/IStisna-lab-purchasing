<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('custom_items')) {
            return;
        }

        Schema::table('custom_items', function (Blueprint $table) {
            if (! Schema::hasColumn('custom_items', 'category_name')) {
                $table->string('category_name', 100)->nullable()->after('last_spesifikasi');
            }
            if (! Schema::hasColumn('custom_items', 'warehouse_id')) {
                $table->string('warehouse_id', 50)->nullable()->after('category_name');
            }
            if (! Schema::hasColumn('custom_items', 'warehouse_name')) {
                $table->string('warehouse_name', 100)->nullable()->after('warehouse_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('custom_items')) {
            return;
        }

        Schema::table('custom_items', function (Blueprint $table) {
            foreach (['warehouse_name', 'warehouse_id', 'category_name'] as $column) {
                if (Schema::hasColumn('custom_items', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
