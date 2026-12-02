<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('no_order')->unique();
            $table->date('tanggal_order');
            $table->string('project_type')->nullable();
            $table->string('project_name')->nullable();
            $table->date('request_date')->nullable();
            $table->date('deliver_date')->nullable();
            $table->string('deliver_to')->nullable();
            $table->text('address')->nullable();
            $table->string('ordered_by')->nullable();
            $table->foreign('ordered_by')->references('id')->on('ar_employee')->nullOnDelete();
            $table->string('pic_approved')->nullable();
            $table->foreign('pic_approved')->references('id')->on('ar_employee')->nullOnDelete();
            $table->string('status')->default('Draft');
            $table->text('attachments')->nullable();
            $table->boolean('is_gudang_approved')->default(false);
            $table->text('gudang_approval_note')->nullable();
            $table->string('gudang_approved_by')->nullable();
            $table->datetime('gudang_approved_at')->nullable();
            $table->boolean('is_purchasing_approved')->default(false);
            $table->text('purchasing_note')->nullable();
            $table->boolean('is_finance_approved')->default(false);
            $table->text('finance_note')->nullable();
            $table->decimal('grand_total', 15, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
