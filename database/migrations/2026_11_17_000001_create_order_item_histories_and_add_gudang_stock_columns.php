<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->integer('original_qty')->nullable()->after('qty');
            $table->integer('stok_gudang')->default(0)->after('original_qty');
        });

        Schema::create('order_item_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $table->string('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('ar_employee')->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('item_name');
            $table->string('action')->default('penyesuaian_gudang');
            $table->integer('old_qty')->nullable();
            $table->integer('new_qty')->nullable();
            $table->integer('stok_gudang')->default(0);
            $table->decimal('old_price', 15, 2)->nullable();
            $table->decimal('new_price', 15, 2)->nullable();
            $table->decimal('old_total', 15, 2)->nullable();
            $table->decimal('new_total', 15, 2)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_histories');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['original_qty', 'stok_gudang']);
        });
    }
};
