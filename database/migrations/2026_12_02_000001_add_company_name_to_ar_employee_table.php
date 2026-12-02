<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ar_employee') || Schema::hasColumn('ar_employee', 'company_name')) {
            return;
        }

        Schema::table('ar_employee', function (Blueprint $table) {
            $table->string('company_name')->nullable()->after('company_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ar_employee') || ! Schema::hasColumn('ar_employee', 'company_name')) {
            return;
        }

        Schema::table('ar_employee', function (Blueprint $table) {
            $table->dropColumn('company_name');
        });
    }
};
