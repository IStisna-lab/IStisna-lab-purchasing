<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mencatat kapan terakhir tiap user melihat detail order, dipakai untuk
        // notifikasi "ada perubahan oleh Gudang/Purchasing" di daftar order.
        Schema::create('order_change_seens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('user_id');
            $table->foreign('user_id')->references('id')->on('ar_employee')->cascadeOnDelete();
            $table->dateTime('seen_at');
            $table->unique(['order_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_change_seens');
    }
};
