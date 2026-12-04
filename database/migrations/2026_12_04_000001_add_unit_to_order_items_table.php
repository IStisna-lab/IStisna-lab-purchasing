<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('order_items', 'unit')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->string('unit', 50)->nullable()->after('qty');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('order_items', 'unit')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->dropColumn('unit');
            });
        }
    }
};
