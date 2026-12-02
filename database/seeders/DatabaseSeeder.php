<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // ==========================================
        // 1. ar_employee (User authentication)
        // ==========================================
        DB::table('ar_employee')->insert([
            [
                'id' => 'EMP001',
                'company_id' => 'CM001',
                'position_id' => 'PO001',
                'full_name' => 'Administrator',
                'id_number' => '123456789',
                'email' => 'admin@artimu.co.id',
                'no_tlpn' => '081234567890',
                'is_claim' => 1,
                'is_exit' => 1,
                'role' => 'admin',
            ],
            [
                'id' => 'EMP002',
                'company_id' => 'CM001',
                'position_id' => 'PO002',
                'full_name' => 'PIC Staff',
                'id_number' => '987654321',
                'email' => 'pic@artimu.co.id',
                'no_tlpn' => '081234567891',
                'is_claim' => 1,
                'is_exit' => 1,
                'role' => 'pic',
            ],
            [
                'id' => 'EMP003',
                'company_id' => 'CM001',
                'position_id' => 'PO003',
                'full_name' => 'Purchasing Staff',
                'id_number' => '111222333',
                'email' => 'purchasing@artimu.co.id',
                'no_tlpn' => '081234567892',
                'is_claim' => 1,
                'is_exit' => 1,
                'role' => 'purchase',
            ],
            [
                'id' => 'EMP004',
                'company_id' => 'CM001',
                'position_id' => 'PO004',
                'full_name' => 'Keuangan Staff',
                'id_number' => '222333444',
                'email' => 'keuangan@artimu.co.id',
                'no_tlpn' => '081234567893',
                'is_claim' => 1,
                'is_exit' => 1,
                'role' => 'keuangan',
            ],
            [
                'id' => 'EMP005',
                'company_id' => 'CM001',
                'position_id' => 'PO005',
                'full_name' => 'Gudang Staff',
                'id_number' => '333444555',
                'email' => 'gudang@artimu.co.id',
                'no_tlpn' => '081234567894',
                'is_claim' => 1,
                'is_exit' => 1,
                'role' => 'gudang',
            ],
        ]);

        // ==========================================
        // 2. Suppliers
        // ==========================================
        DB::table('suppliers')->insert([
            [
                'nama_supplier' => 'PT. Teknologi Maju',
                'contact_person' => 'Andi',
                'telepon' => '081234567890',
                'alamat' => 'Jl. Jendral Sudirman No. 1, Jakarta',
            ],
            [
                'nama_supplier' => 'CV. Bangunan Kuat',
                'contact_person' => 'Joko',
                'telepon' => '089876543210',
                'alamat' => 'Jl. Gatot Subroto No. 2, Bandung',
            ],
            [
                'nama_supplier' => 'Toko Elektronik Makmur',
                'contact_person' => 'Rina',
                'telepon' => '085612349876',
                'alamat' => 'Jl. Pahlawan No. 3, Semarang',
            ],
        ]);

        // ==========================================
        // 3. Orders
        // ==========================================
        $orderId1 = DB::table('orders')->insertGetId([
            'no_order' => 'ORD-'.date('Y').'-0001',
            'tanggal_order' => Carbon::now()->toDateString(),
            'project_type' => 'Maintenance',
            'project_name' => 'Maintenance AC Tahunan',
            'request_date' => Carbon::now()->addDays(2)->toDateString(),
            'deliver_date' => Carbon::now()->addDays(5)->toDateString(),
            'deliver_to' => 'Bandung',
            'address' => 'Jl. Asia Afrika No. 10',
            'ordered_by' => 'EMP002',
            'pic_approved' => 'EMP001',
            'status' => 'Menunggu Gudang',
            'grand_total' => 1550000,
            'is_gudang_approved' => 0,
            'is_purchasing_approved' => 0,
            'is_finance_approved' => 0,
        ]);

        $orderId2 = DB::table('orders')->insertGetId([
            'no_order' => 'ORD-'.date('Y').'-0002',
            'tanggal_order' => Carbon::now()->toDateString(),
            'project_type' => 'Project',
            'project_name' => 'Instalasi Jaringan IT - Blok C',
            'request_date' => Carbon::now()->addDays(3)->toDateString(),
            'deliver_date' => Carbon::now()->addDays(6)->toDateString(),
            'deliver_to' => 'Jakarta',
            'address' => 'Jl. Sudirman No. 45',
            'ordered_by' => 'EMP001',
            'pic_approved' => 'EMP001',
            'status' => 'Draft',
            'grand_total' => 3000000,
            'is_gudang_approved' => 0,
            'is_purchasing_approved' => 0,
            'is_finance_approved' => 0,
        ]);

        // ==========================================
        // 4. Order Items
        // ==========================================
        DB::table('order_items')->insert([
            [
                'order_id' => $orderId1,
                'section' => 'A',
                'item_name' => 'Kabel LAN Cat 6 (Roll)',
                'supplier' => 'PT. Teknologi Maju',
                'price' => 1500000,
                'qty' => 1,
                'total' => 1500000,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
            [
                'order_id' => $orderId1,
                'section' => 'A',
                'item_name' => 'Isolasi Listrik',
                'supplier' => '-',
                'price' => 10000,
                'qty' => 5,
                'total' => 50000,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
        ]);

        DB::table('order_items')->insert([
            [
                'order_id' => $orderId2,
                'section' => 'A',
                'item_name' => 'Semen Tiga Roda (Sak)',
                'supplier' => 'CV. Bangunan Kuat',
                'price' => 60000,
                'qty' => 50,
                'total' => 3000000,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
        ]);

        // ==========================================
        // 5. Order Status Histories
        // ==========================================
        DB::table('order_status_histories')->insert([
            [
                'order_id' => $orderId1,
                'status' => 'Draft',
                'changed_by' => 'EMP002',
                'note' => 'Order dibuat',
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
            [
                'order_id' => $orderId1,
                'status' => 'Menunggu Gudang',
                'changed_by' => 'EMP002',
                'note' => 'Order dikirim ke Gudang',
                'created_at' => Carbon::now()->addMinute(),
                'updated_at' => Carbon::now()->addMinute(),
            ],
            [
                'order_id' => $orderId2,
                'status' => 'Draft',
                'changed_by' => 'EMP001',
                'note' => 'Order dibuat',
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
        ]);
    }
}
