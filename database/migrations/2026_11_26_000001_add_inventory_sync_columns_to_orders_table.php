<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('inventory_warehouse_id', 20)->nullable()->after('received_by');
            $table->timestamp('inventory_synced_at')->nullable()->after('inventory_warehouse_id');
            $table->string('inventory_synced_by')->nullable()->after('inventory_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'inventory_warehouse_id',
                'inventory_synced_at',
                'inventory_synced_by',
            ]);
        });
    }
};
