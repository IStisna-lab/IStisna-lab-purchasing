<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ar_employee', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('company_id')->nullable();
            $table->string('position_id')->nullable();
            $table->string('full_name');
            $table->string('id_number')->unique();
            $table->string('email')->nullable();
            $table->string('no_tlpn')->nullable();
            $table->string('photo')->nullable();
            $table->string('player_id')->nullable();
            $table->string('qr_contact')->nullable();
            $table->boolean('is_claim')->default(false);
            $table->boolean('is_exit')->default(false);
            $table->string('role')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ar_employee');
    }
};
