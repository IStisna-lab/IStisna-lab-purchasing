<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index('tanggal_order', 'orders_tanggal_order_idx');
            $table->index(['project_type', 'project_name'], 'orders_project_type_name_idx');
            $table->index(['status', 'arrival_checked_at'], 'orders_status_arrival_checked_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_tanggal_order_idx');
            $table->dropIndex('orders_project_type_name_idx');
            $table->dropIndex('orders_status_arrival_checked_idx');
        });
    }
};
