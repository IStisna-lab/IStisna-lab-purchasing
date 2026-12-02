<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kolom token "Ingat Saya" (remember login). Tidak ada di tabel pusat ar_employee.
        Schema::table('ar_employee', function (Blueprint $table) {
            $table->string('remember_token', 100)->nullable()->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('ar_employee', function (Blueprint $table) {
            $table->dropColumn('remember_token');
        });
    }
};
