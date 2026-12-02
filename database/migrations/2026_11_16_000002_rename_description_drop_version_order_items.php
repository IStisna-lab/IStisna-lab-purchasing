<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Description" diganti menjadi "Spesifikasi" (label + kolom DB).
        Schema::table('order_items', function (Blueprint $table) {
            $table->renameColumn('description', 'spesifikasi');
        });

        // Kolom "Versi" dihapus total.
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('version');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('version')->nullable()->after('spesifikasi');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->renameColumn('spesifikasi', 'description');
        });
    }
};
