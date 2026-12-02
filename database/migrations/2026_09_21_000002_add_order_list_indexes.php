<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['status', 'ordered_by'], 'orders_status_ordered_idx');
            $table->index(['project_type', 'id'], 'orders_project_id_idx');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->index('is_gudang_approved', 'order_items_gudang_approved_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_status_ordered_idx');
            $table->dropIndex('orders_project_id_idx');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex('order_items_gudang_approved_idx');
        });
    }
};
