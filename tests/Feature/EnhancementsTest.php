<?php

namespace Tests\Feature;

use App\Models\CustomItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\InventoryStockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EnhancementsTest extends TestCase
{
    use RefreshDatabase;

    private string $inventoryDbPath = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->inventoryDbPath = tempnam(sys_get_temp_dir(), 'enhancements_inv_');
        config([
            'inventory.enabled' => true,
            'inventory.connection' => 'inventory_test',
            'database.connections.inventory_test' => [
                'driver' => 'sqlite',
                'database' => $this->inventoryDbPath,
                'prefix' => '',
            ],
        ]);
        DB::purge('inventory_test');

        Schema::connection('inventory_test')->create('inv_warehouses', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
        });

        Schema::connection('inventory_test')->create('inv_category', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('category_name');
        });

        Schema::connection('inventory_test')->create('inv_consumables', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category_id')->nullable();
            $table->integer('stock')->default(0);
            $table->integer('minimum_stock')->default(0);
            $table->string('unit')->nullable();
            $table->unsignedBigInteger('price')->nullable();
            $table->string('warehouse_id')->default('bandung');
            $table->timestamps();
        });

        DB::connection('inventory_test')->table('inv_warehouses')->insert([
            ['id' => 'bandung', 'name' => 'Gudang Bandung'],
            ['id' => 'jakarta', 'name' => 'Gudang Jakarta'],
        ]);

        DB::connection('inventory_test')->table('inv_category')->insert([
            ['id' => 'CAT-01', 'category_name' => 'Alat Listrik'],
            ['id' => 'CAT-03', 'category_name' => 'Sparepart'],
        ]);

        app(InventoryStockService::class)->forgetCache();
    }

    protected function tearDown(): void
    {
        DB::disconnect('inventory_test');
        if ($this->inventoryDbPath && file_exists($this->inventoryDbPath)) {
            @unlink($this->inventoryDbPath);
        }

        parent::tearDown();
    }

    public function test_serah_terima_list_displays_inventory_sync_badges(): void
    {
        $purchase = User::factory()->role('purchase')->create();
        $pic = User::factory()->role('pic')->create();

        $syncedOrder = Order::create([
            'no_order' => 'ORD-SYNCED-01',
            'tanggal_order' => '2026-11-26',
            'project_type' => 'Project',
            'project_name' => 'Panel Listrik',
            'request_date' => '2026-11-26',
            'ordered_by' => $pic->id,
            'pic_approved' => $pic->id,
            'status' => Order::STATUS_DONE,
            'arrival_checked_by' => $purchase->id,
            'arrival_checked_at' => now()->subHours(2),
            'handed_over_by' => $purchase->id,
            'handed_over_at' => now()->subHour(),
            'received_by' => $pic->id,
            'inventory_warehouse_id' => 'jakarta',
            'inventory_synced_at' => now()->subHour(),
            'inventory_synced_by' => $purchase->id,
        ]);

        $unsyncedOrder = Order::create([
            'no_order' => 'ORD-UNSYNCED-02',
            'tanggal_order' => '2026-11-26',
            'project_type' => 'Project',
            'project_name' => 'Kabel Gedung',
            'request_date' => '2026-11-26',
            'ordered_by' => $pic->id,
            'pic_approved' => $pic->id,
            'status' => Order::STATUS_DONE,
            'arrival_checked_by' => $purchase->id,
            'arrival_checked_at' => now()->subHours(2),
            'handed_over_by' => $purchase->id,
            'handed_over_at' => now()->subHour(),
            'received_by' => $pic->id,
            'inventory_synced_at' => null,
        ]);

        $response = $this->actingAs($purchase)->get('/serah-terima');

        $response->assertOk()
            ->assertSee($syncedOrder->no_order)
            ->assertSee('Masuk Gudang Jakarta')
            ->assertSee($unsyncedOrder->no_order)
            ->assertSee('Belum Masuk Inventory');
    }

    public function test_order_export_csv_filters_visibility_and_prevents_formula_injection(): void
    {
        $picA = User::factory()->role('pic')->create();
        $picB = User::factory()->role('pic')->create();

        Order::create([
            'no_order' => 'ORD-EXP-A',
            'tanggal_order' => '2026-11-20',
            'project_type' => 'Maintenance',
            'project_name' => '=SUM(1,2)',
            'request_date' => '2026-11-20',
            'ordered_by' => $picA->id,
            'pic_approved' => $picA->id,
            'status' => Order::STATUS_DONE,
            'grand_total' => 500000,
        ]);

        Order::create([
            'no_order' => 'ORD-EXP-B',
            'tanggal_order' => '2026-11-21',
            'project_type' => 'Project',
            'project_name' => 'Proyek Rahasia B',
            'request_date' => '2026-11-21',
            'ordered_by' => $picB->id,
            'pic_approved' => $picB->id,
            'status' => Order::STATUS_DRAFT,
            'grand_total' => 250000,
        ]);

        $response = $this->actingAs($picA)->get('/order/export?status=Selesai');

        $response->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('ORD-EXP-A', $content);
        $this->assertStringContainsString("'=SUM(1,2)", $content);
        $this->assertStringNotContainsString('ORD-EXP-B', $content);
    }

    public function test_serah_terima_sync_applies_chosen_category_and_unit_for_new_items(): void
    {
        $purchase = User::factory()->role('purchase')->create();
        $pic = User::factory()->role('pic')->create();

        $order = Order::create([
            'no_order' => 'ORD-META-01',
            'tanggal_order' => '2026-11-26',
            'project_type' => 'RND',
            'project_name' => 'Sensor Panel',
            'request_date' => '2026-11-26',
            'ordered_by' => $pic->id,
            'pic_approved' => $pic->id,
            'status' => Order::STATUS_DONE,
            'arrival_checked_by' => $purchase->id,
            'arrival_checked_at' => now()->subHour(),
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'MCB 3 Phase 32A',
            'price' => 175000,
            'qty' => 4,
            'total' => 700000,
            'is_gudang_approved' => 1,
        ]);

        $this->actingAs($purchase)
            ->get("/serah-terima/{$order->id}")
            ->assertOk()
            ->assertSee('Kategori & Satuan Barang Baru')
            ->assertSee('MCB 3 Phase 32A');

        $this->actingAs($purchase)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $purchase->id,
                'received_by' => $pic->id,
                'inventory_warehouse_id' => 'bandung',
                'item_meta' => [
                    $item->id => [
                        'category_id' => 'CAT-01',
                        'unit' => 'unit',
                    ],
                ],
            ])
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('success');

        $saved = DB::connection('inventory_test')->table('inv_consumables')
            ->where('name', 'MCB 3 Phase 32A')
            ->first();

        $this->assertNotNull($saved);
        $this->assertSame('CAT-01', $saved->category_id);
        $this->assertSame('unit', $saved->unit);
        $this->assertSame(4, (int) $saved->stock);
    }

    public function test_admin_can_manage_custom_items_and_non_admin_is_forbidden(): void
    {
        $admin = User::factory()->role('admin')->create();
        $pic = User::factory()->role('pic')->create();

        $itemA = CustomItem::create([
            'name' => 'Obeng Tespen',
            'normalized_name' => 'obeng tespen',
            'last_supplier' => 'Toko Listrik',
            'last_spesifikasi' => 'AC 220V',
            'last_price' => 25000,
            'usage_count' => 3,
        ]);
        CustomItem::create([
            'name' => 'Tang Ampere',
            'normalized_name' => 'tang ampere',
            'usage_count' => 1,
        ]);

        $this->actingAs($pic)
            ->get('/custom-items')
            ->assertForbidden();

        $this->actingAs($admin)
            ->get('/custom-items?q=Obeng')
            ->assertOk()
            ->assertSee('Obeng Tespen')
            ->assertDontSee('Tang Ampere');

        // Tolak duplikasi normalized_name milik item lain.
        $this->actingAs($admin)
            ->post("/custom-items/{$itemA->id}/update", [
                'name' => '  tang   ampere ',
            ])
            ->assertSessionHasErrors('name');

        // Berhasil update dengan nama baru unik.
        $this->actingAs($admin)
            ->post("/custom-items/{$itemA->id}/update", [
                'name' => 'Obeng Tespen Digital',
                'last_supplier' => 'Toko Jaya',
                'last_spesifikasi' => 'LCD',
                'last_price' => 45000,
            ])
            ->assertRedirect('/custom-items')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('custom_items', [
            'id' => $itemA->id,
            'name' => 'Obeng Tespen Digital',
            'normalized_name' => 'obeng tespen digital',
            'last_supplier' => 'Toko Jaya',
        ]);

        $this->actingAs($admin)
            ->post("/custom-items/{$itemA->id}/delete")
            ->assertRedirect('/custom-items')
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('custom_items', ['id' => $itemA->id]);
    }

    public function test_dashboard_displays_stale_waiting_orders_and_excludes_fresh_or_done(): void
    {
        $admin = User::factory()->role('admin')->create();
        $pic = User::factory()->role('pic')->create();

        $staleOrder = Order::create([
            'no_order' => 'ORD-STALE-01',
            'tanggal_order' => now()->subDays(6)->toDateString(),
            'project_type' => 'Maintenance',
            'project_name' => 'Ganti Pompa',
            'request_date' => now()->subDays(6)->toDateString(),
            'ordered_by' => $pic->id,
            'pic_approved' => $pic->id,
            'status' => Order::STATUS_WAITING_FINANCE,
        ]);
        DB::table('order_status_histories')->insert([
            'order_id' => $staleOrder->id,
            'status' => Order::STATUS_WAITING_FINANCE,
            'changed_by' => $admin->id,
            'created_at' => now()->subDays(5),
            'updated_at' => now()->subDays(5),
        ]);

        $freshOrder = Order::create([
            'no_order' => 'ORD-FRESH-02',
            'tanggal_order' => now()->toDateString(),
            'project_type' => 'Maintenance',
            'project_name' => 'Servis AC',
            'request_date' => now()->toDateString(),
            'ordered_by' => $pic->id,
            'pic_approved' => $pic->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
        ]);

        $doneOldOrder = Order::create([
            'no_order' => 'ORD-DONE-OLD-03',
            'tanggal_order' => now()->subDays(10)->toDateString(),
            'project_type' => 'Project',
            'project_name' => 'Sudah Beres',
            'request_date' => now()->subDays(10)->toDateString(),
            'ordered_by' => $pic->id,
            'pic_approved' => $pic->id,
            'status' => Order::STATUS_DONE,
        ]);

        $response = $this->actingAs($admin)->get('/dashboard');

        $response->assertOk()
            ->assertSee('Order Tertahan')
            ->assertSee($staleOrder->no_order)
            ->assertSee('5 hari');

        $staleRows = $response->viewData('staleOrders');
        $staleNoOrders = $staleRows->pluck('order.no_order')->all();
        $this->assertSame([$staleOrder->no_order], $staleNoOrders);
        $this->assertNotContains($freshOrder->no_order, $staleNoOrders);
        $this->assertNotContains($doneOldOrder->no_order, $staleNoOrders);
    }
}
