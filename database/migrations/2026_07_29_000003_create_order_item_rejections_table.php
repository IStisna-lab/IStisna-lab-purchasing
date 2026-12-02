<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_item_rejections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('item_name');
            $table->string('supplier')->nullable();
            $table->text('description')->nullable();
            $table->decimal('price', 15, 2)->default(0);
            $table->integer('qty')->default(0);
            $table->text('alasan')->nullable();
            $table->string('rejected_by')->nullable();
            $table->datetime('rejected_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_rejections');
    }
};
