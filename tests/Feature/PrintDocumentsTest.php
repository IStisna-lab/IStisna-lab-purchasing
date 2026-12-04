<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrintDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private function createOrderWithItem(User $owner, string $status = Order::STATUS_DONE, bool $checked = true): Order
    {
        $gudang = User::factory()->role('gudang')->create();

        $order = Order::create([
            'no_order' => 'ORD-PRT-'.uniqid(),
            'tanggal_order' => '2026-11-26',
            'project_type' => 'Project',
            'project_name' => 'Panel Utama',
            'request_date' => '2026-11-26',
            'deliver_to' => 'Gudang Bandung',
            'address' => 'Jl. Industri No. 1',
            'ordered_by' => $owner->id,
            'pic_approved' => $owner->id,
            'status' => $status,
            'is_gudang_approved' => 1,
            'is_purchasing_approved' => 1,
            'is_finance_approved' => 1,
            'grand_total' => 250000,
            'grand_total_deal' => 240000,
            'arrival_checked_by' => $checked ? $gudang->id : null,
            'arrival_checked_at' => $checked ? now()->subHour() : null,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Kabel NYAF 2.5mm',
            'supplier' => 'Toko Kabel',
            'spesifikasi' => 'Merah 100m',
            'price' => 125000,
            'harga_deal' => 120000,
            'qty' => 2,
            'total' => 250000,
            'total_deal' => 240000,
            'is_gudang_approved' => 1,
            'kondisi_gudang' => 'Baik',
            'kondisi_pemesan' => 'Sesuai',
            'kondisi_purchasing' => 'Valid',
        ]);

        return $order;
    }

    public function test_authorized_user_can_print_order_and_invisible_orders_are_blocked(): void
    {
        $picA = User::factory()->role('pic')->create();
        $picB = User::factory()->role('pic')->create();
        $gudang = User::factory()->role('gudang')->create();

        $draftOrder = $this->createOrderWithItem($picA, Order::STATUS_DRAFT, false);
        $doneOrder = $this->createOrderWithItem($picA, Order::STATUS_DONE, true);

        $this->actingAs($picA)
            ->get("/order/{$doneOrder->id}/print")
            ->assertOk()
            ->assertSee('Form Order / Purchase Order')
            ->assertSee($doneOrder->no_order)
            ->assertSee('Kabel NYAF 2.5mm')
            ->assertSee('240.000')
            ->assertSee('signatures-4', false)
            ->assertSeeInOrder(['Pemesan', 'PIC Approve', 'Purchasing', 'Keuangan'])
            ->assertSee('Tim Purchasing')
            ->assertSee('Tim Keuangan');

        // PIC lain tidak boleh membuka print order milik PIC A
        $this->actingAs($picB)
            ->get("/order/{$doneOrder->id}/print")
            ->assertRedirect('/order')
            ->assertSessionHas('error');

        // Gudang tidak boleh membuka print order berstatus Draft
        $this->actingAs($gudang)
            ->get("/order/{$draftOrder->id}/print")
            ->assertRedirect('/order')
            ->assertSessionHas('error');
    }

    public function test_print_rekap_filters_orders_and_enforces_visibility(): void
    {
        $picA = User::factory()->role('pic')->create();
        $picB = User::factory()->role('pic')->create();

        $orderA = $this->createOrderWithItem($picA, Order::STATUS_DONE, true);
        $orderB = $this->createOrderWithItem($picB, Order::STATUS_DONE, true);

        $this->actingAs($picA)
            ->get('/order/print-rekap?status=Selesai')
            ->assertOk()
            ->assertSee('Laporan Rekap Order Barang')
            ->assertSee($orderA->no_order)
            ->assertDontSee($orderB->no_order);
    }

    public function test_print_serah_terima_renders_for_allowed_roles_and_blocks_others(): void
    {
        $picA = User::factory()->role('pic')->create();
        $purchase = User::factory()->role('purchase')->create();
        $keuangan = User::factory()->role('keuangan')->create();
        $gudang = User::factory()->role('gudang')->create();

        $readyOrder = $this->createOrderWithItem($picA, Order::STATUS_DONE, true);
        $uncheckedOrder = $this->createOrderWithItem($picA, Order::STATUS_DONE, false);

        $this->actingAs($purchase)
            ->get("/serah-terima/{$readyOrder->id}/print")
            ->assertOk()
            ->assertSee('Berita Acara Serah Terima Barang')
            ->assertSee($readyOrder->no_order)
            ->assertSee('Kabel NYAF 2.5mm')
            ->assertDontSee('Tim Keuangan');

        foreach ([$gudang, $keuangan] as $viewOnlyUser) {
            $this->actingAs($viewOnlyUser)
                ->get("/serah-terima/{$readyOrder->id}/print")
                ->assertOk()
                ->assertSee('Berita Acara Serah Terima Barang');
        }

        $staff = User::factory()->role('staff')->create();
        $this->actingAs($staff)
            ->get("/serah-terima/{$readyOrder->id}/print")
            ->assertRedirect('/order')
            ->assertSessionHas('error');

        $this->actingAs($purchase)
            ->get("/serah-terima/{$uncheckedOrder->id}/print")
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('error');
    }

    public function test_print_cek_barang_renders_for_allowed_roles_and_blocks_others(): void
    {
        $picA = User::factory()->role('pic')->create();
        $purchase = User::factory()->role('purchase')->create();
        $keuangan = User::factory()->role('keuangan')->create();

        $doneOrder = $this->createOrderWithItem($picA, Order::STATUS_DONE, true);
        $draftOrder = $this->createOrderWithItem($picA, Order::STATUS_DRAFT, false);

        $this->actingAs($purchase)
            ->get("/cek-barang/{$doneOrder->id}/print")
            ->assertOk()
            ->assertSee('Laporan Pemeriksaan Kondisi Barang')
            ->assertSee($doneOrder->no_order)
            ->assertSee('Baik')
            ->assertDontSee('Tim Keuangan');

        $this->actingAs($keuangan)
            ->get("/cek-barang/{$doneOrder->id}/print")
            ->assertOk()
            ->assertSee('Laporan Pemeriksaan Kondisi Barang');

        $staff = User::factory()->role('staff')->create();
        $this->actingAs($staff)
            ->get("/cek-barang/{$doneOrder->id}/print")
            ->assertRedirect('/order')
            ->assertSessionHas('error');

        $this->actingAs($purchase)
            ->get("/cek-barang/{$draftOrder->id}/print")
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('error');
    }

    public function test_print_views_render_ttd_image_only_after_confirmation(): void
    {
        $pic = User::factory()->role('pic')->create(['ttd' => 'https://cdn.example.com/ttd-pic.png']);
        $purchase = User::factory()->role('purchase')->create(['ttd' => 'https://cdn.example.com/ttd-pur.png']);

        $order = $this->createOrderWithItem($pic, Order::STATUS_DONE, true);

        // Sebelum Cek Kondisi per role dikonfirmasi: gambar TTD tidak muncul di print Cek Kondisi
        $this->actingAs($purchase)
            ->get("/cek-barang/{$order->id}/print")
            ->assertOk()
            ->assertDontSee('https://cdn.example.com/ttd-pic.png', false)
            ->assertDontSee('https://cdn.example.com/ttd-pur.png', false);

        // Setelah Purchasing mengonfirmasi Cek Kondisi: gambar TTD Purchasing muncul, TTD PIC belum
        $order->update([
            'purchasing_checked_by' => $purchase->id,
            'purchasing_checked_at' => now(),
        ]);

        $this->actingAs($purchase)
            ->get("/cek-barang/{$order->id}/print")
            ->assertOk()
            ->assertSee('https://cdn.example.com/ttd-pur.png', false)
            ->assertDontSee('https://cdn.example.com/ttd-pic.png', false);

        // Setelah Serah Terima dikonfirmasi: gambar TTD di print Serah Terima muncul
        $order->update([
            'handed_over_by' => $purchase->id,
            'received_by' => $pic->id,
            'handed_over_at' => now(),
        ]);

        $this->actingAs($purchase)
            ->get("/serah-terima/{$order->id}/print")
            ->assertOk()
            ->assertSee('https://cdn.example.com/ttd-pur.png', false)
            ->assertSee('https://cdn.example.com/ttd-pic.png', false);
    }

    public function test_print_order_shows_pemesan_and_pic_approve_ttd_after_submission(): void
    {
        $pemesan = User::factory()->role('pic')->create([
            'full_name' => 'Kartika Rahna',
            'ttd' => 'https://cdn.example.com/ttd-pemesan.png',
        ]);
        $picApprove = User::factory()->role('pic')->create([
            'full_name' => 'Elvin Mudhita',
            'position_name' => 'Software Engineering',
            'id_number' => '016.4.0882.21',
            'ttd' => 'https://cdn.example.com/ttd-pic-approve.png',
        ]);

        $order = $this->createOrderWithItem($pemesan, Order::STATUS_DRAFT, false);
        $order->update(['pic_approved' => $picApprove->id]);

        // Saat masih Draft, TTD Pemesan & PIC Approve belum tampil
        $this->actingAs($pemesan)
            ->get("/order/{$order->id}/print")
            ->assertOk()
            ->assertSeeInOrder(['Pemesan', 'PIC Approve', 'Purchasing', 'Keuangan'])
            ->assertDontSee('https://cdn.example.com/ttd-pemesan.png', false)
            ->assertDontSee('https://cdn.example.com/ttd-pic-approve.png', false);

        // Saat Menunggu PIC Approval (sudah dikirim Pemesan, tapi belum disetujui PIC Approved):
        // TTD Pemesan tampil, TTD PIC Approve BELUM tampil
        $order->update(['status' => Order::STATUS_WAITING_PIC_APPROVAL]);

        $this->actingAs($pemesan)
            ->get("/order/{$order->id}/print")
            ->assertOk()
            ->assertSee('Kartika Rahna')
            ->assertSee('Elvin Mudhita')
            ->assertSee('https://cdn.example.com/ttd-pemesan.png', false)
            ->assertDontSee('https://cdn.example.com/ttd-pic-approve.png', false)
            ->assertDontSee('016.4.0882.21');

        // Tanpa konfirmasi PIC Approval (walau status sudah Menunggu Purchasing), TTD & tanggal PIC Approve tetap belum tampil
        $order->update(['status' => Order::STATUS_WAITING_PURCHASING]);

        $this->actingAs($pemesan)
            ->get("/order/{$order->id}/print")
            ->assertOk()
            ->assertSee('https://cdn.example.com/ttd-pemesan.png', false)
            ->assertDontSee('https://cdn.example.com/ttd-pic-approve.png', false);

        // Setelah PIC Approved benar-benar mengonfirmasi (pic-approve), TTD & tanggal PIC Approve baru tampil
        $order->update(['status' => Order::STATUS_WAITING_PIC_APPROVAL]);
        $this->actingAs($picApprove)
            ->post("/order/{$order->id}/pic-approve")
            ->assertRedirect('/order');

        $this->actingAs($pemesan)
            ->get("/order/{$order->id}/print")
            ->assertOk()
            ->assertSee('https://cdn.example.com/ttd-pemesan.png', false)
            ->assertSee('https://cdn.example.com/ttd-pic-approve.png', false)
            ->assertSee('WIB');

        // Detail Order menampilkan "1. Pemesan" dan label "Pemesan" (bukan "Ordered By")
        $this->actingAs($pemesan)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('1. Pemesan')
            ->assertSee('Pemesan')
            ->assertDontSee('Ordered By');
    }

    public function test_print_views_display_item_unit_alongside_qty(): void
    {
        $pic = User::factory()->role('pic')->create();
        $order = $this->createOrderWithItem($pic, Order::STATUS_DONE, true);
        $order->items()->first()->update([
            'qty' => 15,
            'unit' => 'meter',
        ]);

        $this->actingAs($pic)
            ->get("/order/{$order->id}/print")
            ->assertOk()
            ->assertSee('Satuan')
            ->assertSee('>15<', false)
            ->assertSee('>meter<', false);

        $this->actingAs($pic)
            ->get("/cek-barang/{$order->id}/print")
            ->assertOk()
            ->assertSee('Satuan')
            ->assertSee('>15<', false)
            ->assertSee('>meter<', false);

        $this->actingAs($pic)
            ->get("/serah-terima/{$order->id}/print")
            ->assertOk()
            ->assertSee('SATUAN')
            ->assertSee('>15<', false)
            ->assertSee('>meter<', false);
    }

    public function test_project_detail_and_print_project_page_work(): void
    {
        $purchase = User::factory()->role('purchase')->create();
        $order = $this->createOrderWithItem($purchase, Order::STATUS_DONE, true);
        $order->update([
            'project_type' => 'Project',
            'project_name' => 'Proyek Alpha',
        ]);

        $this->actingAs($purchase)
            ->get('/project/Proyek%20Alpha')
            ->assertOk()
            ->assertSee('Cetak Project')
            ->assertSee('href="/supplier"', false);

        $this->actingAs($purchase)
            ->get('/project/Proyek%20Alpha/print')
            ->assertOk()
            ->assertSee('Laporan Order Project')
            ->assertSee('Proyek Alpha')
            ->assertSee($order->no_order);
    }
}
