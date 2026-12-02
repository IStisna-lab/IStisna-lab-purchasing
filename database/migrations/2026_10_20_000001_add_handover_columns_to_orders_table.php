<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('handed_over_by')->nullable()->after('arrival_checked_at');
            $table->foreign('handed_over_by')->references('id')->on('ar_employee')->nullOnDelete();
            $table->datetime('handed_over_at')->nullable()->after('handed_over_by');
            $table->string('received_by')->nullable()->after('handed_over_at');
            $table->foreign('received_by')->references('id')->on('ar_employee')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['handed_over_by']);
            $table->dropForeign(['received_by']);
            $table->dropColumn(['handed_over_by', 'handed_over_at', 'received_by']);
        });
    }
};
