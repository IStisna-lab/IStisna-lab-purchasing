<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ar_employee', function (Blueprint $table) {
            if (! Schema::hasColumn('ar_employee', 'position_name')) {
                $table->string('position_name')->nullable()->after('position_id');
            }

            if (! Schema::hasColumn('ar_employee', 'ttd')) {
                $table->text('ttd')->nullable()->after('role');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ar_employee', function (Blueprint $table) {
            foreach (['ttd', 'position_name'] as $col) {
                if (Schema::hasColumn('ar_employee', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
