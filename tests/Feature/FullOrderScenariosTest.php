<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian end-to-end pembuatan dan alur hidup order penuh untuk seluruh situasi:
 * 1. Happy path penuh: Draft -> Kirim Gudang -> Approve -> Purchasing + Harga Deal
 *    -> Keuangan -> Purchasing Final -> Selesai -> Cek Kondisi 3 role -> Serah Terima -> Cetak & Export
 * 2. Gudang parsial (pakai stok gudang) + campuran penolakan item
 * 3. Semua item ditolak Gudang (auto-finalisasi Ditolak) -> Edit & kirim ulang
 * 4. Ditolak Purchasing -> Edit & kirim ulang
 * 5. Ditolak Keuangan -> Tetap terlihat di daftar/detail Keuangan
 * 6. Purchasing mengedit order saat tahap Purchasing (status tetap & harga deal terjaga)
 * 7. Jenis project "Project", "Maintenance" (tertaut ke Project), dan "Lainnya" (custom tab)
 */
class FullOrderScenariosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inventory.enabled' => false]);
    }

    private function makeActors(): array
    {
        return [
            'admin' => User::factory()->role('admin')->create(),
            'pic' => User::factory()->role('pic')->create(),
            'picApprover' => User::factory()->role('pic')->create(),
            'gudang' => User::factory()->role('gudang')->create(),
            'purchase' => User::factory()->role('purchase')->create(),
            'keuangan' => User::factory()->role('keuangan')->create(),
            'staff' => User::factory()->role('staff')->create(),
        ];
    }

    private function baseOrderPayload(User $picApprover, array $items, array $overrides = []): array
    {
        return array_merge([
            'project_type' => 'Project',
            'project_name' => 'Proyek Sistem Baru',
            'request_date' => now()->format('Y-m-d'),
            'deliver_date' => now()->addDays(4)->format('Y-m-d'),
            'deliver_to' => 'Bandung',
            'address' => 'Jl. Moh. Toha No. 43, Bandung',
            'pic_approved' => $picApprover->id,
            'items_data' => json_encode($items),
            'action' => 'submit',
        ], $overrides);
    }

    private function advanceToWaitingPurchasing(array $actors, array $items): Order
    {
        $this->actingAs($actors['pic'])
            ->post('/order', $this->baseOrderPayload($actors['picApprover'], $items, ['action' => 'submit']))
            ->assertRedirect('/order');

        $order = Order::latest('id')->firstOrFail()->fresh(['items']);

        $this->actingAs($actors['picApprover'])
            ->post("/order/{$order->id}/pic-approve")
            ->assertRedirect('/order');

        $order->refresh();

        foreach ($order->items as $item) {
            $this->actingAs($actors['purchase'])
                ->postJson("/order/{$order->id}/items/{$item->id}/gudang-approve")
                ->assertOk()
                ->assertJson(['success' => true]);
        }

        return $order->fresh(['items']);
    }

    public function test_scenario_1_full_happy_path_draft_to_serah_terima_and_print(): void
    {
        $actors = $this->makeActors();

        // 1. Buat order sebagai Draft (dengan item link supplier & item manual)
        $this->actingAs($actors['pic'])
            ->post('/order', $this->baseOrderPayload($actors['picApprover'], [
                [
                    'item_name' => 'Router Mikrotik RB4011',
                    'supplier' => 'https://tokopedia.com/toko-jaringan/rb4011',
                    'spesifikasi' => '10x Gigabit Ethernet',
                    'price' => 3000000,
                    'qty' => 2,
                ],
                [
                    'item_name' => 'Kabel UTP Cat6 Belden',
                    'supplier' => 'PT Sinar Kabel',
                    'spesifikasi' => '1 Roll 305m',
                    'price' => 1500000,
                    'qty' => 1,
                ],
            ], ['action' => 'draft']))
            ->assertRedirect('/order');

        $order = Order::with('items')->latest('id')->firstOrFail();
        $this->assertSame(Order::STATUS_DRAFT, $order->status);
        $this->assertEquals(7500000.0, (float) $order->grand_total);
        $this->assertDatabaseHas('custom_items', ['normalized_name' => 'router mikrotik rb4011']);
        $this->assertDatabaseHas('custom_items', ['normalized_name' => 'kabel utp cat6 belden']);

        // 2. PIC kirim ke PIC Approval
        $this->actingAs($actors['pic'])
            ->post("/order/{$order->id}/submit-to-gudang")
            ->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_WAITING_PIC_APPROVAL]);

        // 3. PIC Approved menyetujui, lalu lanjut ke Purchasing
        $this->actingAs($actors['picApprover'])
            ->post("/order/{$order->id}/pic-approve")
            ->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_WAITING_PURCHASING]);

        // 4. Purchasing cek stok, setujui semua item, isi harga deal, lalu kirim ke Keuangan
        foreach ($order->items as $item) {
            $this->actingAs($actors['purchase'])
                ->postJson("/order/{$order->id}/items/{$item->id}/gudang-approve")
                ->assertOk()
                ->assertJson(['success' => true]);
        }

        $items = $order->fresh('items')->items;
        $this->actingAs($actors['purchase'])
            ->postJson("/order/{$order->id}/items/{$items[0]->id}/harga-deal", ['harga_deal' => 2850000])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->actingAs($actors['purchase'])
            ->postJson("/order/{$order->id}/items/{$items[1]->id}/harga-deal", ['harga_deal' => 1400000])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertEquals(7100000.0, (float) $order->fresh()->grand_total_deal);

        $this->actingAs($actors['purchase'])->post("/order/{$order->id}/approve-purchasing")->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_WAITING_FINANCE]);

        // 4. Keuangan approve -> langsung Selesai & siap Cek Kondisi Barang
        $this->actingAs($actors['keuangan'])->post("/order/{$order->id}/approve-finance")->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_DONE]);

        // 6. Cek Kondisi paralel oleh 2 role (PIC, Purchasing)
        $kondisiPemesan = [];
        $kondisiPurchasing = [];
        foreach ($items as $item) {
            $kondisiPemesan[$item->id] = 'Sesuai';
            $kondisiPurchasing[$item->id] = 'Valid';
        }

        $this->actingAs($actors['pic'])
            ->post("/cek-barang/{$order->id}/save", ['kondisi_pemesan' => $kondisiPemesan])
            ->assertRedirect('/cek-barang');
        $this->assertNull($order->fresh()->arrival_checked_at);

        $this->actingAs($actors['purchase'])
            ->post("/cek-barang/{$order->id}/save", ['kondisi_purchasing' => $kondisiPurchasing])
            ->assertRedirect('/cek-barang');
        $this->assertNotNull($order->fresh()->arrival_checked_at);

        // 7. Serah Terima oleh Purchasing (dengan penandatangan staff)
        $this->actingAs($actors['purchase'])
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $actors['purchase']->id,
                'received_by' => $actors['staff']->id,
            ])
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('success');

        $finalOrder = $order->fresh();
        $this->assertSame(Order::STATUS_DONE, $finalOrder->status);
        $this->assertNotNull($finalOrder->handed_over_at);
        $this->assertSame($actors['staff']->id, $finalOrder->received_by);

        // 9. Semua halaman cetak & ekspor berjalan normal
        $this->actingAs($actors['admin'])->get("/order/{$order->id}/print")->assertOk()->assertSee($order->no_order);
        $this->actingAs($actors['admin'])->get("/cek-barang/{$order->id}/print")->assertOk()->assertSee($order->no_order);
        $this->actingAs($actors['admin'])->get("/serah-terima/{$order->id}/print")->assertOk()->assertSee($order->no_order);
        $this->actingAs($actors['admin'])->get('/order/print-rekap')->assertOk()->assertSee($order->no_order);
        $this->actingAs($actors['admin'])->get('/order/export')->assertOk();
    }

    public function test_scenario_2_partial_gudang_stock_edit_and_mixed_rejection(): void
    {
        $actors = $this->makeActors();

        $this->actingAs($actors['pic'])
            ->post('/order', $this->baseOrderPayload($actors['picApprover'], [
                ['item_name' => 'Switch 8 Port', 'supplier' => 'Toko A', 'spesifikasi' => 'Gigabit', 'price' => 500000, 'qty' => 2],
                ['item_name' => 'Patchcord LC-LC', 'supplier' => 'Toko B', 'spesifikasi' => '3 Meter', 'price' => 100000, 'qty' => 5],
                ['item_name' => 'Bracket Rack', 'supplier' => 'Toko C', 'spesifikasi' => '1U', 'price' => 200000, 'qty' => 1],
            ], ['action' => 'submit']))
            ->assertRedirect('/order');

        $order = Order::with('items')->latest('id')->firstOrFail();
        $this->actingAs($actors['picApprover'])
            ->post("/order/{$order->id}/pic-approve")
            ->assertRedirect('/order');
        $order->refresh()->load('items');
        $items = $order->items;

        // Item 1: Approve penuh oleh Purchasing
        $this->actingAs($actors['purchase'])
            ->postJson("/order/{$order->id}/items/{$items[0]->id}/gudang-approve")
            ->assertOk()
            ->assertJson(['success' => true]);

        // Item 2: Approve parsial oleh Purchasing (order 5, stok gudang 2 -> beli 3)
        $this->actingAs($actors['purchase'])
            ->postJson("/order/{$order->id}/items/{$items[1]->id}/gudang-approve", [
                'qty' => 3,
                'stok_gudang' => 2,
                'note' => 'Ada stok 2 di gudang',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        // Item 3: Tolak item dengan alasan oleh Purchasing
        $this->actingAs($actors['purchase'])
            ->postJson("/order/{$order->id}/items/{$items[2]->id}/gudang-reject", [
                'alasan' => 'Tidak diperlukan lagi',
            ])
            ->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonMissingPath('order_rejected');

        // Isi harga deal untuk item disetujui lalu Setuju & Kirim ke Keuangan
        $this->actingAs($actors['purchase'])
            ->postJson("/order/{$order->id}/items/{$items[0]->id}/harga-deal", ['harga_deal' => 500000])
            ->assertOk();
        $this->actingAs($actors['purchase'])
            ->postJson("/order/{$order->id}/items/{$items[1]->id}/harga-deal", ['harga_deal' => 100000])
            ->assertOk();

        $this->actingAs($actors['purchase'])
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect();

        $order->refresh();
        $this->assertSame(Order::STATUS_WAITING_FINANCE, $order->status);
        $this->assertEquals(1300000.0, (float) $order->grand_total); // (2*500k) + (3*100k)

        $this->assertDatabaseHas('order_items', [
            'id' => $items[1]->id,
            'original_qty' => 5,
            'stok_gudang' => 2,
            'qty' => 3,
        ]);
        $this->assertDatabaseHas('order_item_histories', [
            'order_id' => $order->id,
            'order_item_id' => $items[1]->id,
            'old_qty' => 5,
            'new_qty' => 3,
            'stok_gudang' => 2,
        ]);
        $this->assertDatabaseHas('order_item_rejections', [
            'order_id' => $order->id,
            'item_name' => 'Bracket Rack',
            'alasan' => 'Tidak diperlukan lagi',
        ]);
        $this->assertDatabaseMissing('order_items', ['id' => $items[2]->id]);

        $this->actingAs($actors['gudang'])
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('Switch 8 Port')
            ->assertSee('Patchcord LC-LC')
            ->assertSee('Bracket Rack')
            ->assertSee('Tidak diperlukan lagi');
    }

    public function test_scenario_3_all_items_rejected_by_gudang_then_resubmitted(): void
    {
        $actors = $this->makeActors();

        $this->actingAs($actors['pic'])
            ->post('/order', $this->baseOrderPayload($actors['picApprover'], [
                ['item_name' => 'Item Tolak 1', 'supplier' => 'Toko X', 'spesifikasi' => 'Spec 1', 'price' => 100000, 'qty' => 1],
                ['item_name' => 'Item Tolak 2', 'supplier' => 'Toko Y', 'spesifikasi' => 'Spec 2', 'price' => 200000, 'qty' => 2],
            ], ['action' => 'submit']))
            ->assertRedirect('/order');

        $order = Order::with('items')->latest('id')->firstOrFail();
        $this->actingAs($actors['picApprover'])
            ->post("/order/{$order->id}/pic-approve")
            ->assertRedirect('/order');
        $order->refresh()->load('items');
        $items = $order->items;

        $this->actingAs($actors['purchase'])
            ->postJson("/order/{$order->id}/items/{$items[0]->id}/gudang-reject", ['alasan' => 'Stok gudang masih banyak'])
            ->assertOk()
            ->assertJsonMissingPath('order_rejected');

        // Tolak item terakhir otomatis memfinalisasi order menjadi Ditolak
        $this->actingAs($actors['purchase'])
            ->postJson("/order/{$order->id}/items/{$items[1]->id}/gudang-reject", ['alasan' => 'Salah spesifikasi'])
            ->assertOk()
            ->assertJson(['success' => true, 'order_rejected' => true]);

        $order->refresh();
        $this->assertSame(Order::STATUS_REJECTED, $order->status);
        $this->assertSame(2, (int) $order->is_purchasing_approved);
        $this->assertEquals(0.0, (float) $order->grand_total);
        $this->assertSame(2, $order->itemRejections()->count());

        // PIC edit & kirim ulang ke Purchasing
        $this->actingAs($actors['pic'])
            ->post("/order/{$order->id}/update", $this->baseOrderPayload($actors['picApprover'], [
                ['item_name' => 'Item Pengganti', 'supplier' => 'Toko Z', 'spesifikasi' => 'Spec Baru', 'price' => 450000, 'qty' => 2],
            ], ['action' => 'submit']))
            ->assertRedirect("/order/{$order->id}/show");

        $order->refresh();
        $this->assertSame(Order::STATUS_WAITING_PIC_APPROVAL, $order->status);
        $this->assertSame(0, (int) $order->is_purchasing_approved);
        $this->assertEquals(900000.0, (float) $order->grand_total);
    }

    public function test_scenario_4_rejected_by_purchasing_and_resubmitted(): void
    {
        $actors = $this->makeActors();
        $order = $this->advanceToWaitingPurchasing($actors, [
            ['item_name' => 'Monitor 24 Inch', 'supplier' => 'Toko Monitor', 'spesifikasi' => 'IPS', 'price' => 2000000, 'qty' => 1],
        ]);

        $this->actingAs($actors['purchase'])
            ->post("/order/{$order->id}/reject-purchasing", ['alasan' => 'Harga melebihi pagu'])
            ->assertRedirect();

        $order->refresh();
        $this->assertSame(Order::STATUS_REJECTED, $order->status);
        $this->assertSame(2, (int) $order->is_purchasing_approved);

        $item = $order->items->first();
        $this->actingAs($actors['pic'])
            ->post("/order/{$order->id}/update", $this->baseOrderPayload($actors['picApprover'], [
                ['id' => $item->id, 'item_name' => 'Monitor 24 Inch', 'supplier' => 'Toko Monitor', 'spesifikasi' => 'IPS Eco', 'price' => 1500000, 'qty' => 1],
            ], ['action' => 'submit']))
            ->assertRedirect("/order/{$order->id}/show");

        $order->refresh();
        $this->assertSame(Order::STATUS_WAITING_PIC_APPROVAL, $order->status);
        $this->assertSame(0, (int) $order->is_purchasing_approved);
        $this->assertEquals(1500000.0, (float) $order->grand_total);
    }

    public function test_scenario_5_rejected_by_finance_and_visible_to_finance(): void
    {
        $actors = $this->makeActors();
        $order = $this->advanceToWaitingPurchasing($actors, [
            ['item_name' => 'Server Rack 42U', 'supplier' => 'PT Rackindo', 'spesifikasi' => 'Standing', 'price' => 8000000, 'qty' => 1],
        ]);

        $item = $order->items->first();
        $this->actingAs($actors['purchase'])
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", ['harga_deal' => 7800000])
            ->assertOk();
        $this->actingAs($actors['purchase'])->post("/order/{$order->id}/approve-purchasing")->assertRedirect();

        $this->actingAs($actors['keuangan'])
            ->post("/order/{$order->id}/reject-finance", ['alasan' => 'Anggaran kuartal ini sudah penuh'])
            ->assertRedirect();

        $order->refresh();
        $this->assertSame(Order::STATUS_WAITING_PURCHASING, $order->status);
        $this->assertSame(0, (int) $order->is_purchasing_approved);
        $this->assertSame(2, (int) $order->is_finance_approved);

        // Keuangan tetap bisa membuka detail & melihat di daftar order untuk alasan revisi
        $this->actingAs($actors['keuangan'])
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('Anggaran kuartal ini sudah penuh');

        $this->actingAs($actors['keuangan'])
            ->get('/order')
            ->assertOk()
            ->assertSee($order->no_order);

        // Purchasing dapat mengedit ulang Harga Real lalu mengirim kembali ke Keuangan, lalu Keuangan menyetujui
        $this->actingAs($actors['purchase'])
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", ['harga_deal' => 7200000])
            ->assertOk();
        $this->actingAs($actors['purchase'])
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect();

        $order->refresh();
        $this->assertSame(Order::STATUS_WAITING_FINANCE, $order->status);
        $this->assertSame(0, (int) $order->is_finance_approved);

        $this->actingAs($actors['keuangan'])
            ->post("/order/{$order->id}/approve-finance")
            ->assertRedirect();

        $order->refresh();
        $this->assertSame(Order::STATUS_DONE, $order->status);
        $this->assertSame(1, (int) $order->is_finance_approved);
    }

    public function test_scenario_6_purchasing_edits_during_purchasing_stage_keeps_stage_and_deal_price(): void
    {
        $actors = $this->makeActors();
        $order = $this->advanceToWaitingPurchasing($actors, [
            ['item_name' => 'UPS 2000VA', 'supplier' => 'Toko UPS', 'spesifikasi' => 'Sinewave', 'price' => 2500000, 'qty' => 2],
        ]);

        $item = $order->items->first();
        $this->actingAs($actors['purchase'])
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", ['harga_deal' => 2300000])
            ->assertOk();

        // Purchasing dapat mengedit penuh isi order saat Menunggu Purchasing tanpa mereset tahap atau harga deal.
        $this->actingAs($actors['purchase'])
            ->post("/order/{$order->id}/update", $this->baseOrderPayload($actors['picApprover'], [
                ['id' => $item->id, 'item_name' => 'UPS 2000VA', 'supplier' => 'Toko UPS', 'spesifikasi' => 'Diubah', 'price' => 2500000, 'qty' => 3],
            ], ['action' => 'submit']))
            ->assertRedirect("/order/{$order->id}/show");

        // Purchasing edit supplier per item: tahap tetap Menunggu Purchasing dan total deal mengikuti qty baru (3 * 2.3jt).
        $this->actingAs($actors['purchase'])
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", [
                'supplier' => 'Toko UPS Resmi',
                'harga_deal' => 2300000,
            ])
            ->assertOk();

        $order->refresh();
        $item->refresh();

        $this->assertSame(Order::STATUS_WAITING_PURCHASING, $order->status);
        $this->assertSame('Toko UPS Resmi', $item->supplier);
        $this->assertSame('Diubah', $item->spesifikasi);
        $this->assertEquals(3, (int) $item->qty);
        $this->assertEquals(2300000.0, (float) $item->harga_deal);
        $this->assertEquals(6900000.0, (float) $item->total_deal);
        $this->assertEquals(6900000.0, (float) $order->grand_total_deal);
        $this->assertDatabaseHas('order_item_histories', [
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'action' => 'harga_deal_purchasing',
        ]);
    }

    public function test_scenario_7_custom_project_type_lainnya_and_maintenance_linked_to_project(): void
    {
        $actors = $this->makeActors();

        // 1. Order bertipe "Project" membentuk daftar project di menu /project
        $this->actingAs($actors['pic'])
            ->post('/order', $this->baseOrderPayload($actors['picApprover'], [
                ['item_name' => 'Akses Poin WiFi', 'supplier' => 'Toko Net', 'spesifikasi' => 'WiFi 6', 'price' => 1200000, 'qty' => 1],
            ], [
                'project_type' => 'Project',
                'project_name' => 'Proyek Gedung A',
                'action' => 'draft',
            ]))
            ->assertRedirect('/order');

        $this->actingAs($actors['pic'])
            ->get('/project')
            ->assertOk()
            ->assertSee('Proyek Gedung A');

        $this->actingAs($actors['pic'])
            ->get('/project/'.rawurlencode('Proyek Gedung A'))
            ->assertOk()
            ->assertSee('Proyek Gedung A');

        // 2. Order "Maintenance" tertaut ke nama project bertipe "Project"
        $this->actingAs($actors['pic'])
            ->post('/order', $this->baseOrderPayload($actors['picApprover'], [
                ['item_name' => 'Konektor RJ45', 'supplier' => 'Toko Net', 'spesifikasi' => '1 Pack', 'price' => 85000, 'qty' => 2],
            ], [
                'project_type' => 'Maintenance',
                'project_name' => 'Proyek Gedung A',
                'action' => 'draft',
            ]))
            ->assertRedirect('/order');

        $this->assertDatabaseHas('orders', [
            'project_type' => 'Maintenance',
            'project_name' => 'Proyek Gedung A',
        ]);

        // 3. Order "Lainnya" menyimpan nilai bebas sebagai project_type & muncul tab sendiri
        $this->actingAs($actors['pic'])
            ->post('/order', $this->baseOrderPayload($actors['picApprover'], [
                ['item_name' => 'Cat Tembok 20L', 'supplier' => 'TB Jaya', 'spesifikasi' => 'Putih', 'price' => 750000, 'qty' => 2],
            ], [
                'project_type' => Order::PROJECT_TYPE_OTHER,
                'project_type_other' => 'Renovasi Pabrik',
                'project_name' => 'Pengecatan Ruang Server',
                'action' => 'draft',
            ]))
            ->assertRedirect('/order');

        $this->assertDatabaseHas('orders', [
            'project_type' => 'Renovasi Pabrik',
            'project_name' => 'Pengecatan Ruang Server',
        ]);

        $this->actingAs($actors['pic'])
            ->get('/order?tab='.urlencode('Renovasi Pabrik'))
            ->assertOk()
            ->assertSee('Renovasi Pabrik')
            ->assertSee('Pengecatan Ruang Server');
    }
}
