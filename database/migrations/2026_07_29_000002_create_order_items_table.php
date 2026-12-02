<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('section')->default('A');
            $table->string('item_name');
            $table->string('supplier')->nullable();
            $table->text('description')->nullable();
            $table->string('version')->nullable();
            $table->decimal('price', 15, 2)->default(0);
            $table->integer('qty')->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->boolean('is_gudang_approved')->default(false);
            $table->text('gudang_approval_note')->nullable();
            $table->string('gudang_approved_by')->nullable();
            $table->datetime('gudang_approved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
