<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_items', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->string('normalized_name', 255)->unique();
            $table->decimal('last_price', 15, 2)->nullable();
            $table->text('last_supplier')->nullable();
            $table->text('last_spesifikasi')->nullable();
            $table->unsignedInteger('usage_count')->default(1);
            $table->string('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_items');
    }
};
