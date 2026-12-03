<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inventory.enabled' => false]);
    }

    public function test_user_branch_is_bandung_for_techno_multi_utama_and_jakarta_otherwise(): void
    {
        $bandungByName = User::factory()->create([
            'company_id' => 'CM999',
            'company_name' => 'PT. Techno Multi Utama',
        ]);
        $bandungById = User::factory()->create([
            'company_id' => 'CM003',
            'company_name' => null,
        ]);
        $jakartaByName = User::factory()->create([
            'company_id' => 'CM001',
            'company_name' => 'PT. Aman Rejeki Indonesia',
        ]);

        $this->assertSame('bandung', $bandungByName->branch());
        $this->assertSame('bandung', $bandungById->branch());
        $this->assertSame('jakarta', $jakartaByName->branch());
    }

    public function test_order_branch_routes_bandung_and_jakarta_while_others_are_open_to_all_branches(): void
    {
        $pic = User::factory()->role('pic')->create();

        $ordBandung = Order::create([
            'no_order' => 'ORD-BR-BDG',
            'tanggal_order' => '2026-12-02',
            'project_type' => 'Project',
            'project_name' => 'Bandung Project',
            'request_date' => '2026-12-02',
            'deliver_to' => 'Bandung',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
        ]);
        $ordJakarta = Order::create([
            'no_order' => 'ORD-BR-JKT',
            'tanggal_order' => '2026-12-02',
            'project_type' => 'Project',
            'project_name' => 'Jakarta Project',
            'request_date' => '2026-12-02',
            'deliver_to' => 'Jakarta',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
        ]);
        $ordSemarang = Order::create([
            'no_order' => 'ORD-BR-SMG',
            'tanggal_order' => '2026-12-02',
            'project_type' => 'Project',
            'project_name' => 'Semarang Project',
            'request_date' => '2026-12-02',
            'deliver_to' => 'Semarang',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
        ]);
        $ordLainnya = Order::create([
            'no_order' => 'ORD-BR-LNY',
            'tanggal_order' => '2026-12-02',
            'project_type' => 'Project',
            'project_name' => 'Lainnya Project',
            'request_date' => '2026-12-02',
            'deliver_to' => 'Lainnya',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
        ]);

        $this->assertSame('bandung', $ordBandung->branch());
        $this->assertSame('jakarta', $ordJakarta->branch());
        $this->assertNull($ordSemarang->branch());
        $this->assertNull($ordLainnya->branch());
        $this->assertSame('Bebas (Semua Cabang)', $ordLainnya->branchLabel());

        $purBandung = User::factory()->role('purchase')->branch('bandung')->create();
        $purJakarta = User::factory()->role('purchase')->branch('jakarta')->create();
        $this->assertTrue($purBandung->matchesBranch($ordLainnya->branch()));
        $this->assertTrue($purJakarta->matchesBranch($ordLainnya->branch()));
    }

    public function test_jakarta_order_locks_actions_notifications_and_signatories_to_jakarta_team(): void
    {
        $pemesan = User::factory()->role('pic')->branch('bandung')->create([
            'full_name' => 'Kartika Pemesan',
            'ttd' => 'https://cdn.example.com/ttd-pemesan.png',
        ]);
        $picApprove = User::factory()->role('pic')->branch('bandung')->create([
            'full_name' => 'Elvin Approve',
            'ttd' => 'https://cdn.example.com/ttd-pic-app.png',
        ]);

        // Tim Bandung
        $purBandung = User::factory()->role('purchase')->branch('bandung')->create(['full_name' => 'Yudha Wangsamenggalla']);
        $finBandung = User::factory()->role('keuangan')->branch('bandung')->create(['full_name' => 'Nanang Somantri']);
        $gudBandung = User::factory()->role('gudang')->branch('bandung')->create(['full_name' => 'Zaenal Aripin']);

        // Tim Jakarta
        $purJakarta = User::factory()->roles(['purchase', 'gudang'])->branch('jakarta')->create([
            'full_name' => 'Calvin Salindeho',
            'position_name' => 'Purchasing',
            'ttd' => 'https://cdn.example.com/ttd-calvin.png',
        ]);

        // Navbar tidak menduplikasi teks "Purchasing" jika position_name == "Purchasing"
        $dashHtml = $this->actingAs($purJakarta)->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('Purchasing · Gudang', $dashHtml);
        $this->assertStringNotContainsString('Purchasing · Gudang · Purchasing', $dashHtml);
        $finJakarta = User::factory()->role('keuangan')->branch('jakarta')->create([
            'full_name' => 'Felicia Eve Laurens',
            'ttd' => 'https://cdn.example.com/ttd-felicia.png',
        ]);

        // 1. Pemesan buat order dengan Deliver To = Jakarta
        $this->actingAs($pemesan)->post('/order', [
            'project_type' => 'Project',
            'project_name' => 'Instalasi Jakarta',
            'request_date' => now()->format('Y-m-d'),
            'deliver_date' => now()->addDays(3)->format('Y-m-d'),
            'deliver_to' => 'Jakarta',
            'address' => 'Jl. Sudirman Jakarta',
            'pic_approved' => $picApprove->id,
            'items_data' => json_encode([[
                'item_name' => 'Switch Gigabit',
                'supplier' => 'Toko JKT',
                'spesifikasi' => '24 Port',
                'price' => 1500000,
                'qty' => 2,
            ]]),
            'action' => 'submit',
        ])->assertRedirect('/order');

        $order = Order::where('project_name', 'Instalasi Jakarta')->firstOrFail();
        $item = $order->items()->firstOrFail();

        // Notifikasi PIC Approval masuk ke PIC Approve, dan PIC Approve bisa melihat detail + klik Setuju/Tolak
        $this->assertDatabaseHas('order_notifications', ['order_id' => $order->id, 'user_id' => $picApprove->id, 'type' => 'waiting_pic_approval']);
        $this->actingAs($picApprove)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('Setuju &amp; Kirim ke Purchasing', false)
            ->assertSee('approvePicForm', false);

        $this->actingAs($picApprove)
            ->post("/order/{$order->id}/pic-approve")
            ->assertRedirect('/order');

        // Notifikasi hanya masuk ke Purchasing Jakarta, bukan Purchasing Bandung
        $this->assertDatabaseHas('order_notifications', ['order_id' => $order->id, 'user_id' => $purJakarta->id]);
        $this->assertDatabaseMissing('order_notifications', ['order_id' => $order->id, 'user_id' => $purBandung->id]);

        // Tim Bandung tetap bisa MELIHAT daftar & detail order (read-only), canInputDeal = false (tidak render tombol mati)
        $this->actingAs($purBandung)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('diproses oleh tim cabang')
            ->assertSee('Jakarta')
            ->assertSee('var canInputDeal = false;', false)
            ->assertDontSee('id="purchasingHargaDealModal"', false);

        // Sedangkan Purchasing Jakarta melihat modal & canInputDeal = true sehingga tombol Edit/Set Harga berfungsi penuh
        $this->actingAs($purJakarta)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('var gudangMode = true;', false)
            ->assertSee('var canInputDeal = true;', false)
            ->assertSee('id="purchasingHargaDealModal"', false);

        $this->actingAs($purBandung)
            ->postJson("/order/{$order->id}/items/{$item->id}/gudang-approve")
            ->assertStatus(403);

        // Purchasing Jakarta BISA approve item, set harga deal, dan kirim ke Keuangan Jakarta
        $this->actingAs($purJakarta)
            ->postJson("/order/{$order->id}/items/{$item->id}/gudang-approve")
            ->assertOk();

        $this->actingAs($purJakarta)
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", [
                'harga_deal' => 1400000,
                'supplier' => 'Toko JKT',
            ])
            ->assertOk();

        $this->actingAs($purJakarta)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect();

        $this->assertSame(Order::STATUS_WAITING_FINANCE, $order->fresh()->status);

        // Notifikasi Keuangan masuk ke Keuangan Jakarta, bukan Keuangan Bandung
        $this->assertDatabaseHas('order_notifications', ['order_id' => $order->id, 'user_id' => $finJakarta->id, 'type' => 'waiting_finance']);
        $this->assertDatabaseMissing('order_notifications', ['order_id' => $order->id, 'user_id' => $finBandung->id, 'type' => 'waiting_finance']);

        // Keuangan Bandung ditolak saat mencoba approve; Keuangan Jakarta berhasil approve
        $this->actingAs($finBandung)
            ->post("/order/{$order->id}/approve-finance")
            ->assertRedirect('/order')
            ->assertSessionHas('error');
        $this->assertSame(Order::STATUS_WAITING_FINANCE, $order->fresh()->status);

        $this->actingAs($finJakarta)
            ->post("/order/{$order->id}/approve-finance")
            ->assertRedirect();
        $this->assertSame(Order::STATUS_DONE, $order->fresh()->status);

        // Cetak Order menampilkan ke-4 penandatangan & TTD sesuai orang cabang Jakarta
        $this->actingAs($purJakarta)
            ->get("/order/{$order->id}/print")
            ->assertOk()
            ->assertSeeInOrder([
                'Pemesan', 'Kartika Pemesan',
                'PIC Approve', 'Elvin Approve',
                'Purchasing', 'Calvin Salindeho',
                'Keuangan', 'Felicia Eve Laurens',
            ])
            ->assertSee('https://cdn.example.com/ttd-calvin.png', false)
            ->assertSee('https://cdn.example.com/ttd-felicia.png', false);

        // Cek Kondisi: tidak dibatasi role/cabang tertentu — Purchasing Bandung BISA mengisi
        // bagian Barang order Jakarta (belum terisi), lalu Pemesan mengisi bagian Pemesan.
        $this->actingAs($purBandung)
            ->post("/cek-barang/{$order->id}/save", [
                'kondisi_purchasing' => [$item->id => 'Baik'],
            ])
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        // Bagian Barang sudah terisi, Purchasing Jakarta tidak bisa mengisinya lagi.
        $this->actingAs($purJakarta)
            ->post("/cek-barang/{$order->id}/save", [
                'kondisi_purchasing' => [$item->id => 'Baik'],
            ])
            ->assertRedirect("/cek-barang/{$order->id}")
            ->assertSessionHas('error');

        $this->actingAs($pemesan)
            ->post("/cek-barang/{$order->id}/save", [
                'kondisi_pemesan' => [$item->id => 'Sesuai'],
            ])
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        $this->assertNotNull($order->fresh()->arrival_checked_at);

        // Serah Terima: default Penyerah = Purchasing yang mengisi cek kondisi (PurBandung di sini
        // karena cek kondisi kini tidak dibatasi cabang), Penerima otomatis gudang tujuan (Calvin Jakarta).
        $stForm = $this->actingAs($purJakarta)->get("/serah-terima/{$order->id}");
        $stForm->assertOk();
        $this->assertSame($purBandung->id, $stForm->viewData('defaultPenyerah'));
        $this->assertSame($purJakarta->id, $stForm->viewData('defaultPenerima'));
        $this->assertNotSame($gudBandung->id, $stForm->viewData('defaultPenerima'));
        $this->assertSame('jakarta', $stForm->viewData('defaultWarehouse'));

        // Purchasing Bandung tidak boleh konfirmasi Serah Terima order Jakarta
        $this->actingAs($purBandung)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $purJakarta->id,
                'received_by' => $purJakarta->id,
            ])
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('error');

        // Purchasing Jakarta berhasil konfirmasi Serah Terima
        $this->actingAs($purJakarta)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $purJakarta->id,
                'received_by' => $purJakarta->id,
            ])
            ->assertRedirect('/serah-terima');

        $this->assertNotNull($order->fresh()->handed_over_at);
    }
}
