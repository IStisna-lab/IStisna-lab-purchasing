<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kolom tambahan pada suppliers
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('email')->nullable()->after('telepon');
            $table->boolean('is_active')->default(true)->after('alamat');
        });

        // Gabungkan duplikat nama supplier (case-insensitive), pertahankan id terendah
        $seen = [];
        foreach (DB::table('suppliers')->orderBy('id')->get(['id', 'nama_supplier']) as $row) {
            $key = mb_strtolower(trim($row->nama_supplier));
            if (isset($seen[$key])) {
                DB::table('suppliers')->where('id', $row->id)->delete();

                continue;
            }
            $seen[$key] = $row->id;
        }

        // Kolom supplier_id pada relasi order
        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('supplier')
                ->constrained('suppliers')->nullOnDelete();
        });
        Schema::table('order_item_rejections', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('supplier')
                ->constrained('suppliers')->nullOnDelete();
        });

        // Backfill supplier_id pada data lama berdasarkan snapshot nama
        $nameToId = [];
        foreach (DB::table('suppliers')->get(['id', 'nama_supplier']) as $s) {
            $nameToId[mb_strtolower(trim($s->nama_supplier))] = $s->id;
        }
        $mapSupplierId = function (string $table, string $supplierColumn) use ($nameToId) {
            foreach (DB::table($table)->whereNotNull($supplierColumn)->get(['id', $supplierColumn]) as $row) {
                $id = $nameToId[mb_strtolower(trim($row->{$supplierColumn}))] ?? null;
                if ($id) {
                    DB::table($table)->where('id', $row->id)->update(['supplier_id' => $id]);
                }
            }
        };
        $mapSupplierId('order_items', 'supplier');
        $mapSupplierId('order_item_rejections', 'supplier');

        // Cegah nama supplier ganda di level DB
        Schema::table('suppliers', function (Blueprint $table) {
            $table->unique('nama_supplier');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropUnique(['nama_supplier']);
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
        Schema::table('order_item_rejections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn(['email', 'is_active']);
        });
    }
};
