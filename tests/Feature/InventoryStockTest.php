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

class InventoryStockTest extends TestCase
{
    use RefreshDatabase;

    private string $inventoryDbPath = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->inventoryDbPath = tempnam(sys_get_temp_dir(), 'inventory_test_');

        config([
            'inventory.enabled' => true,
            'inventory.connection' => 'inventory_test',
            'inventory.cache_ttl' => 60,
            'database.connections.inventory_test' => [
                'driver' => 'sqlite',
                'database' => $this->inventoryDbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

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
            ['id' => 'CAT-03', 'category_name' => 'Sparepart'],
            ['id' => 'CAT-04', 'category_name' => 'Kabel'],
        ]);

        DB::connection('inventory_test')->table('inv_consumables')->insert([
            ['name' => 'Kabel NYAF', 'category_id' => 'CAT-04', 'stock' => 2, 'minimum_stock' => 10, 'unit' => 'meter', 'price' => 20000, 'warehouse_id' => 'bandung'],
            ['name' => 'Kabel VGA', 'category_id' => 'CAT-04', 'stock' => 28, 'minimum_stock' => 5, 'unit' => 'pcs', 'price' => null, 'warehouse_id' => 'bandung'],
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->inventoryDbPath !== '' && file_exists($this->inventoryDbPath)) {
            @unlink($this->inventoryDbPath);
        }

        parent::tearDown();
    }

    public function test_route_requires_authentication(): void
    {
        $this->getJson('/inventory/stock?name=Kabel%20NYAF')->assertRedirect('/');
        $this->getJson('/inventory/catalog?q=kabel')->assertRedirect('/');
    }

    public function test_service_matches_name_case_and_whitespace_insensitively_with_category_and_low_stock(): void
    {
        $service = app(InventoryStockService::class);

        $item = $service->findByName('  kabel   nyaf  ');

        $this->assertNotNull($item);
        $this->assertSame('Kabel NYAF', $item['name']);
        $this->assertSame(2, $item['stock']);
        $this->assertSame(10, $item['minimum_stock']);
        $this->assertTrue($item['is_low_stock']);
        $this->assertSame('meter', $item['unit']);
        $this->assertSame(20000.0, $item['price']);
        $this->assertSame('Kabel', $item['category_name']);
    }

    public function test_endpoint_returns_stock_for_authenticated_user(): void
    {
        $user = User::factory()->role('purchase')->create();

        $this->actingAs($user)
            ->getJson('/inventory/stock?name='.urlencode('Kabel VGA'))
            ->assertOk()
            ->assertJson([
                'enabled' => true,
                'found' => true,
                'unreachable' => false,
                'item' => [
                    'name' => 'Kabel VGA',
                    'stock' => 28,
                    'minimum_stock' => 5,
                    'is_low_stock' => false,
                    'unit' => 'pcs',
                    'category_name' => 'Kabel',
                ],
            ]);
    }

    public function test_endpoint_reports_item_not_found_and_suggests_similar_items_for_typos(): void
    {
        $user = User::factory()->role('purchase')->create();

        $this->actingAs($user)
            ->getJson('/inventory/stock?name='.urlencode('Barang Yang Tidak Ada'))
            ->assertOk()
            ->assertJson(['found' => false, 'unreachable' => false, 'item' => null, 'suggestions' => []]);

        // Typo "kabel nyf" tetap menyarankan "Kabel NYAF"
        $this->actingAs($user)
            ->getJson('/inventory/stock?name='.urlencode('kabel nyf'))
            ->assertOk()
            ->assertJson(['found' => false, 'unreachable' => false])
            ->assertJsonPath('suggestions.0.name', 'Kabel NYAF');
    }

    public function test_catalog_endpoint_supports_autocomplete_and_role_access(): void
    {
        $pic = User::factory()->role('pic')->create();
        $keuangan = User::factory()->role('keuangan')->create();

        $this->actingAs($keuangan)
            ->getJson('/inventory/catalog?q=kabel')
            ->assertStatus(403);

        $this->actingAs($pic)
            ->getJson('/inventory/catalog?q=kabel')
            ->assertOk()
            ->assertJson(['enabled' => true, 'unreachable' => false])
            ->assertJsonCount(2, 'items');
    }

    public function test_endpoint_forbids_non_purchasing_and_non_admin_roles(): void
    {
        $pic = User::factory()->role('pic')->create();
        $gudang = User::factory()->role('gudang')->create();
        $purchase = User::factory()->role('purchase')->create();
        $admin = User::factory()->role('admin')->create();

        $this->actingAs($pic)
            ->getJson('/inventory/stock?name='.urlencode('Kabel NYAF'))
            ->assertStatus(403);

        $this->actingAs($gudang)
            ->getJson('/inventory/stock?name='.urlencode('Kabel NYAF'))
            ->assertStatus(403);

        $this->actingAs($purchase)
            ->getJson('/inventory/stock?name='.urlencode('Kabel NYAF'))
            ->assertOk()
            ->assertJson(['found' => true]);

        $this->actingAs($admin)
            ->getJson('/inventory/stock?name='.urlencode('Kabel NYAF'))
            ->assertOk()
            ->assertJson(['found' => true]);
    }

    public function test_integration_can_be_disabled_without_touching_inventory_db(): void
    {
        config(['inventory.enabled' => false]);

        $service = app(InventoryStockService::class);

        $this->assertFalse($service->enabled());
        $this->assertNull($service->findByName('Kabel NYAF'));
    }

    public function test_unreachable_inventory_db_does_not_break_the_endpoint(): void
    {
        config([
            'database.connections.inventory_test.database' => '/path/yang/tidak/ada/inventory.sqlite',
        ]);
        DB::purge('inventory_test');

        $user = User::factory()->role('purchase')->create();

        $this->actingAs($user)
            ->getJson('/inventory/stock?name='.urlencode('Kabel NYAF'))
            ->assertOk()
            ->assertJson(['enabled' => true, 'found' => false, 'unreachable' => true]);
    }

    public function test_manual_items_not_in_inventory_are_saved_to_custom_items_and_searchable(): void
    {
        $pic = User::factory()->role('pic')->create();
        $approver = User::factory()->role('pic')->create();

        $payload = [
            'project_type' => 'Project',
            'project_name' => 'Setup Jaringan',
            'request_date' => now()->format('Y-m-d'),
            'deliver_date' => now()->addDay()->format('Y-m-d'),
            'deliver_to' => 'Bandung',
            'address' => 'Jl. Contoh 10',
            'pic_approved' => $approver->id,
            'items_data' => json_encode([
                [
                    'item_name' => 'Kabel NYAF',
                    'supplier' => 'Toko Kabel',
                    'spesifikasi' => '1.5mm',
                    'price' => 20000,
                    'qty' => 2,
                ],
                [
                    'item_name' => 'Switch Cisco 24 Port',
                    'supplier' => 'Toko Network',
                    'spesifikasi' => 'Gigabit Managed',
                    'price' => 1500000,
                    'qty' => 1,
                ],
            ]),
            'action' => 'draft',
        ];

        $this->actingAs($pic)
            ->post('/order', $payload)
            ->assertRedirect('/order');

        // Barang yang ada di inventory tidak masuk custom_items; barang manual masuk
        $this->assertDatabaseMissing('custom_items', ['normalized_name' => 'kabel nyaf']);
        $this->assertDatabaseHas('custom_items', [
            'name' => 'Switch Cisco 24 Port',
            'normalized_name' => 'switch cisco 24 port',
            'usage_count' => 1,
            'last_price' => 1500000,
        ]);

        // Order ulang dengan penulisan spasi/huruf berbeda menaikkan usage_count tanpa duplikat
        $payload['items_data'] = json_encode([
            [
                'item_name' => '  switch   cisco 24 port ',
                'supplier' => 'Toko Baru',
                'spesifikasi' => 'Gigabit',
                'price' => 1600000,
                'qty' => 1,
            ],
        ]);
        $this->actingAs($pic)->post('/order', $payload)->assertRedirect('/order');

        $this->assertSame(1, CustomItem::where('normalized_name', 'switch cisco 24 port')->count());
        $custom = CustomItem::where('normalized_name', 'switch cisco 24 port')->first();
        $this->assertSame(2, $custom->usage_count);
        $this->assertEquals(1600000.0, $custom->last_price);

        // Tetap muncul di autocomplete /inventory/catalog meski inventory dinonaktifkan
        config(['inventory.enabled' => false]);
        $this->actingAs($pic)
            ->getJson('/inventory/catalog?q=switch')
            ->assertOk()
            ->assertJsonPath('items.0.name', 'Switch Cisco 24 Port')
            ->assertJsonPath('items.0.source', 'custom');
    }

    public function test_multi_warehouse_catalog_returns_both_warehouses_and_stock_aggregates_breakdown(): void
    {
        DB::connection('inventory_test')->table('inv_consumables')->insert([
            'name' => 'Kabel NYAF',
            'category_id' => 'CAT-04',
            'stock' => 50,
            'minimum_stock' => 10,
            'unit' => 'meter',
            'price' => 2000,
            'warehouse_id' => 'jakarta',
        ]);

        $user = User::factory()->create(['role' => 'pic']);
        $purchase = User::factory()->create(['role' => 'purchase']);

        $catalogRes = $this->actingAs($user)
            ->getJson('/inventory/catalog?q=kabel%20nyaf')
            ->assertOk();

        $nyafItems = collect($catalogRes->json('items'))
            ->where('name', 'Kabel NYAF')
            ->values();
        $this->assertCount(2, $nyafItems);

        $warehouses = $nyafItems->pluck('warehouse_name')->all();
        $this->assertEqualsCanonicalizing(['Gudang Bandung', 'Gudang Jakarta'], $warehouses);

        $bandung = $nyafItems->firstWhere('warehouse_id', 'bandung');
        $jakarta = $nyafItems->firstWhere('warehouse_id', 'jakarta');
        $this->assertSame(2, $bandung['stock']);
        $this->assertEquals(20000, $bandung['price']);
        $this->assertSame(50, $jakarta['stock']);
        $this->assertEquals(2000, $jakarta['price']);

        $stockRes = $this->actingAs($purchase)
            ->getJson('/inventory/stock?name=Kabel%20NYAF&fresh=1')
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('item.stock', 52)
            ->assertJsonPath('item.is_low_stock', false)
            ->assertJsonCount(2, 'item.warehouses');

        $breakdown = collect($stockRes->json('item.warehouses'))->pluck('stock', 'warehouse_id')->all();
        $this->assertSame(['bandung' => 2, 'jakarta' => 50], $breakdown);
    }

    public function test_catalog_search_supports_warehouse_keywords(): void
    {
        DB::connection('inventory_test')->table('inv_consumables')->insert([
            'name' => 'Kabel NYAF',
            'category_id' => 'CAT-04',
            'stock' => 50,
            'minimum_stock' => 10,
            'unit' => 'meter',
            'price' => 2000,
            'warehouse_id' => 'jakarta',
        ]);

        $user = User::factory()->create(['role' => 'pic']);

        $this->actingAs($user)
            ->getJson('/inventory/catalog?q=jakarta')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.name', 'Kabel NYAF')
            ->assertJsonPath('items.0.warehouse_id', 'jakarta')
            ->assertJsonPath('items.0.warehouse_name', 'Gudang Jakarta');

        $this->actingAs($user)
            ->getJson('/inventory/catalog?q=kabel%20nyaf%20jakarta')
            ->assertOk()
            ->assertJsonPath('items.0.name', 'Kabel NYAF')
            ->assertJsonPath('items.0.warehouse_id', 'jakarta');
    }

    public function test_legacy_inventory_schema_without_warehouses_still_works(): void
    {
        Schema::connection('inventory_test')->dropIfExists('inv_warehouses');

        $pic = User::factory()->create(['role' => 'pic']);
        $purchase = User::factory()->create(['role' => 'purchase']);

        $this->actingAs($pic)
            ->getJson('/inventory/catalog?q=kabel')
            ->assertOk()
            ->assertJsonPath('unreachable', false)
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.warehouse_id', null)
            ->assertJsonPath('items.0.warehouse_name', null);

        $this->actingAs($purchase)
            ->getJson('/inventory/stock?name=Kabel%20NYAF&fresh=1')
            ->assertOk()
            ->assertJsonPath('unreachable', false)
            ->assertJsonPath('found', true)
            ->assertJsonPath('item.stock', 2)
            ->assertJsonPath('item.warehouse_name', null);
    }

    private function makeCompletedOrderForHandover(?User $owner = null): Order
    {
        $pic = $owner ?? User::factory()->create(['role' => 'pic']);
        $purchase = User::factory()->create(['role' => 'purchase']);

        return Order::create([
            'no_order' => 'ORD-INV-'.uniqid(),
            'tanggal_order' => '2026-11-26',
            'project_type' => 'Maintenance',
            'project_name' => 'Test Sync Inventory',
            'request_date' => '2026-11-26',
            'ordered_by' => $pic->id,
            'pic_approved' => $pic->id,
            'status' => Order::STATUS_DONE,
            'is_gudang_approved' => 1,
            'is_purchasing_approved' => 1,
            'is_finance_approved' => 1,
            'arrival_checked_by' => $purchase->id,
            'arrival_checked_at' => now()->subHour(),
        ]);
    }

    public function test_serah_terima_syncs_order_items_into_selected_inventory_warehouse(): void
    {
        DB::connection('inventory_test')->table('inv_consumables')->insert([
            'name' => 'Kabel NYAF',
            'category_id' => 'CAT-04',
            'stock' => 50,
            'minimum_stock' => 10,
            'unit' => 'meter',
            'price' => 2000,
            'warehouse_id' => 'jakarta',
        ]);

        $purchase = User::factory()->create(['role' => 'purchase']);
        $penyerah = User::factory()->create(['role' => 'purchase']);
        $order = $this->makeCompletedOrderForHandover();

        OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Kabel NYAF',
            'price' => 2500,
            'harga_deal' => 2200,
            'qty' => 7,
            'original_qty' => 10,
            'stok_gudang' => 3,
            'total' => 17500,
            'is_gudang_approved' => 1,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Switch Mikrotik 8 Port',
            'price' => 450000,
            'qty' => 2,
            'total' => 900000,
            'is_gudang_approved' => 1,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Item Nol Qty',
            'price' => 10000,
            'qty' => 0,
            'total' => 0,
            'is_gudang_approved' => 1,
        ]);

        $this->actingAs($purchase)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $order->ordered_by,
                'inventory_warehouse_id' => 'jakarta',
            ])
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('jakarta', $order->inventory_warehouse_id);
        $this->assertNotNull($order->inventory_synced_at);
        $this->assertSame($purchase->id, $order->inventory_synced_by);

        // Bandung tetap 2, Jakarta bertambah 7 -> 57 (pakai qty final, bukan original_qty 10).
        $bandungRow = DB::connection('inventory_test')->table('inv_consumables')
            ->where('name', 'Kabel NYAF')
            ->where('warehouse_id', 'bandung')
            ->first();
        $jakartaRow = DB::connection('inventory_test')->table('inv_consumables')
            ->where('name', 'Kabel NYAF')
            ->where('warehouse_id', 'jakarta')
            ->first();
        $this->assertSame(2, (int) $bandungRow->stock);
        $this->assertSame(57, (int) $jakartaRow->stock);

        // Barang baru terbuat otomatis di gudang jakarta dengan kategori & unit default.
        $newRow = DB::connection('inventory_test')->table('inv_consumables')
            ->where('name', 'Switch Mikrotik 8 Port')
            ->where('warehouse_id', 'jakarta')
            ->first();
        $this->assertNotNull($newRow);
        $this->assertSame(2, (int) $newRow->stock);
        $this->assertSame('CAT-03', $newRow->category_id);
        $this->assertSame('pcs', $newRow->unit);
        $this->assertSame(450000, (int) $newRow->price);

        // Item dengan qty = 0 diabaikan.
        $this->assertNull(
            DB::connection('inventory_test')->table('inv_consumables')->where('name', 'Item Nol Qty')->first()
        );
    }

    public function test_serah_terima_skips_items_rejected_in_cek_kondisi_when_syncing_inventory(): void
    {
        $purchaseActor = User::factory()->create(['role' => 'purchase']);
        $penyerah = User::factory()->create(['role' => 'purchase']);

        // 1. Order campuran: 1 item layak + 3 item ditolak di Cek Kondisi
        $order = $this->makeCompletedOrderForHandover();

        OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Kabel NYAF',
            'price' => 20000,
            'qty' => 5,
            'total' => 100000,
            'is_gudang_approved' => 1,
            'kondisi_pemesan' => 'Sesuai',
            'kondisi_purchasing' => 'Valid',
        ]);

        $rejectedByRusak = OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Barang Rusak Purchasing',
            'price' => 50000,
            'qty' => 3,
            'total' => 150000,
            'is_gudang_approved' => 1,
            'kondisi_pemesan' => 'Sesuai',
            'kondisi_purchasing' => 'Rusak',
        ]);

        $rejectedByPic = OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Barang Tidak Sesuai PIC',
            'price' => 75000,
            'qty' => 2,
            'total' => 150000,
            'is_gudang_approved' => 1,
            'kondisi_pemesan' => 'Tidak Sesuai',
            'kondisi_purchasing' => 'Valid',
        ]);

        $rejectedByPurchase = OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Barang Tidak Valid Purchasing',
            'price' => 100000,
            'qty' => 1,
            'total' => 100000,
            'is_gudang_approved' => 1,
            'kondisi_pemesan' => 'Sesuai',
            'kondisi_purchasing' => 'Tidak Valid',
        ]);

        // Form Serah Terima tetap menampilkan item yang ditolak beserta tandanya, namun tidak menanyakan kategori/satuan untuk inventory.
        $this->actingAs($purchaseActor)
            ->get("/serah-terima/{$order->id}")
            ->assertOk()
            ->assertSee('Barang Rusak Purchasing')
            ->assertSee('Ditolak di Cek Kondisi — Tidak masuk gudang')
            ->assertSee('3 item yang ditolak/bermasalah di Cek Kondisi tidak akan dimasukkan ke gudang inventory')
            ->assertDontSee("item_meta[{$rejectedByRusak->id}]", false)
            ->assertDontSee("item_meta[{$rejectedByPic->id}]", false)
            ->assertDontSee("item_meta[{$rejectedByPurchase->id}]", false);

        $this->actingAs($purchaseActor)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $order->ordered_by,
                'inventory_warehouse_id' => 'bandung',
            ])
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('success');

        // Hanya item layak ("Kabel NYAF": 2 + 5 = 7) yang masuk inventory; item ditolak tidak dibuat.
        $bandungKabel = DB::connection('inventory_test')->table('inv_consumables')
            ->where('name', 'Kabel NYAF')
            ->where('warehouse_id', 'bandung')
            ->first();
        $this->assertSame(7, (int) $bandungKabel->stock);

        foreach (['Barang Rusak Purchasing', 'Barang Tidak Sesuai PIC', 'Barang Tidak Valid Purchasing'] as $rejectedName) {
            $this->assertNull(
                DB::connection('inventory_test')->table('inv_consumables')->where('name', $rejectedName)->first()
            );
        }

        // 2. Kasus semua item ditolak di Cek Kondisi: tidak ada barang masuk ke inventory.
        $allRejectedOrder = $this->makeCompletedOrderForHandover();
        OrderItem::create([
            'order_id' => $allRejectedOrder->id,
            'section' => 'A',
            'item_name' => 'Kabel NYAF',
            'price' => 20000,
            'qty' => 4,
            'total' => 80000,
            'is_gudang_approved' => 1,
            'kondisi_pemesan' => 'Tidak Sesuai',
            'kondisi_purchasing' => 'Kurang',
        ]);
        OrderItem::create([
            'order_id' => $allRejectedOrder->id,
            'section' => 'A',
            'item_name' => 'Router Gagal Semua',
            'price' => 500000,
            'qty' => 2,
            'total' => 1000000,
            'is_gudang_approved' => 1,
            'kondisi_pemesan' => 'Sesuai',
            'kondisi_purchasing' => 'Rusak',
        ]);

        $this->actingAs($purchaseActor)
            ->get("/serah-terima/{$allRejectedOrder->id}")
            ->assertOk()
            ->assertSee('Seluruh 2 item ditolak/bermasalah di Cek Kondisi');

        $this->actingAs($purchaseActor)
            ->post("/serah-terima/{$allRejectedOrder->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $allRejectedOrder->ordered_by,
                'inventory_warehouse_id' => 'bandung',
            ])
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('success');

        // Stok Kabel NYAF tetap 7 (tidak bertambah 4), Router Gagal Semua tidak dibuat.
        $this->assertSame(
            7,
            (int) DB::connection('inventory_test')->table('inv_consumables')
                ->where('name', 'Kabel NYAF')
                ->where('warehouse_id', 'bandung')
                ->value('stock')
        );
        $this->assertNull(
            DB::connection('inventory_test')->table('inv_consumables')->where('name', 'Router Gagal Semua')->first()
        );
    }

    public function test_serah_terima_sync_inherits_category_and_unit_from_other_warehouse(): void
    {
        $purchaseActor = User::factory()->create(['role' => 'purchase']);
        $penyerah = User::factory()->create(['role' => 'purchase']);
        $order = $this->makeCompletedOrderForHandover();

        OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Kabel VGA',
            'price' => 35000,
            'qty' => 4,
            'total' => 140000,
            'is_gudang_approved' => 1,
        ]);

        $this->actingAs($purchaseActor)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $order->ordered_by,
                'inventory_warehouse_id' => 'jakarta',
            ])
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('success');

        $jakartaVga = DB::connection('inventory_test')->table('inv_consumables')
            ->where('name', 'Kabel VGA')
            ->where('warehouse_id', 'jakarta')
            ->first();

        $this->assertNotNull($jakartaVga);
        $this->assertSame(4, (int) $jakartaVga->stock);
        $this->assertSame('CAT-04', $jakartaVga->category_id);
        $this->assertSame('pcs', $jakartaVga->unit);
        $this->assertSame(35000, (int) $jakartaVga->price);
    }

    public function test_serah_terima_inventory_sync_is_idempotent(): void
    {
        $purchaseActor = User::factory()->create(['role' => 'purchase']);
        $penyerah = User::factory()->create(['role' => 'purchase']);
        $order = $this->makeCompletedOrderForHandover();

        OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Kabel NYAF',
            'price' => 20000,
            'qty' => 5,
            'total' => 100000,
            'is_gudang_approved' => 1,
        ]);

        $this->actingAs($purchaseActor)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $order->ordered_by,
                'inventory_warehouse_id' => 'bandung',
            ])
            ->assertRedirect('/serah-terima');

        $this->actingAs($purchaseActor)
            ->post("/serah-terima/{$order->id}/sync-inventory", [
                'inventory_warehouse_id' => 'bandung',
            ])
            ->assertRedirect("/serah-terima/{$order->id}")
            ->assertSessionHas('error');

        $bandungRow = DB::connection('inventory_test')->table('inv_consumables')
            ->where('name', 'Kabel NYAF')
            ->where('warehouse_id', 'bandung')
            ->first();
        $this->assertSame(7, (int) $bandungRow->stock);
    }

    public function test_serah_terima_succeeds_when_inventory_db_fails_and_can_retry_later(): void
    {
        $purchaseActor = User::factory()->create(['role' => 'purchase']);
        $penyerah = User::factory()->create(['role' => 'purchase']);
        $order = $this->makeCompletedOrderForHandover();

        OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Kabel NYAF',
            'price' => 20000,
            'qty' => 6,
            'total' => 120000,
            'is_gudang_approved' => 1,
        ]);

        // Paksa koneksi inventory gagal saat konfirmasi serah terima pertama kali.
        config(['database.connections.inventory_test.database' => '/path/yang/tidak/ada/inventory.sqlite']);
        DB::purge('inventory_test');

        $this->actingAs($purchaseActor)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $order->ordered_by,
                'inventory_warehouse_id' => 'bandung',
            ])
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertNotNull($order->handed_over_at);
        $this->assertNull($order->inventory_synced_at);

        // Pulihkan koneksi DB inventory, tombol retry "Kirim ke Inventory" muncul dan berhasil sync.
        config(['database.connections.inventory_test.database' => $this->inventoryDbPath]);
        DB::purge('inventory_test');

        $this->actingAs($purchaseActor)
            ->get("/serah-terima/{$order->id}")
            ->assertOk()
            ->assertSee('Kirim ke Inventory');

        $this->actingAs($purchaseActor)
            ->post("/serah-terima/{$order->id}/sync-inventory", [
                'inventory_warehouse_id' => 'bandung',
            ])
            ->assertRedirect("/serah-terima/{$order->id}")
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertNotNull($order->inventory_synced_at);

        $bandungRow = DB::connection('inventory_test')->table('inv_consumables')
            ->where('name', 'Kabel NYAF')
            ->where('warehouse_id', 'bandung')
            ->first();
        $this->assertSame(8, (int) $bandungRow->stock);
    }

    public function test_record_many_batches_duplicate_and_distinct_custom_items(): void
    {
        $pic = User::factory()->create(['role' => 'pic']);

        CustomItem::recordManyIfNotInInventory([
            ['item_name' => 'Kabel NYAF', 'price' => 20000, 'supplier' => 'Toko A', 'spesifikasi' => '1.5mm'],
            ['item_name' => 'Switch Unmanaged', 'price' => 300000, 'supplier' => 'Toko B', 'spesifikasi' => '8 port'],
            ['item_name' => '  switch   unmanaged ', 'price' => 320000, 'supplier' => 'Toko C', 'spesifikasi' => '8 port gigabit'],
            ['item_name' => 'Konektor RJ45', 'price' => 50000, 'supplier' => '', 'spesifikasi' => 'Cat6'],
        ], $pic->id);

        $this->assertDatabaseMissing('custom_items', ['normalized_name' => 'kabel nyaf']);
        $this->assertSame(1, CustomItem::where('normalized_name', 'switch unmanaged')->count());
        $this->assertDatabaseHas('custom_items', [
            'normalized_name' => 'switch unmanaged',
            'usage_count' => 2,
            'last_price' => 320000,
            'last_supplier' => 'Toko C',
            'last_spesifikasi' => '8 port gigabit',
        ]);
        $this->assertDatabaseHas('custom_items', [
            'normalized_name' => 'konektor rj45',
            'usage_count' => 1,
            'last_price' => 50000,
        ]);
    }

    public function test_stock_endpoint_filters_by_warehouse_and_returns_other_warehouses(): void
    {
        DB::connection('inventory_test')->table('inv_consumables')->insert([
            'name' => 'Kabel NYAF',
            'category_id' => 'CAT-04',
            'stock' => 50,
            'minimum_stock' => 10,
            'unit' => 'meter',
            'price' => 2000,
            'warehouse_id' => 'jakarta',
        ]);

        $purchase = User::factory()->create(['role' => 'purchase']);

        // Tujuan Bandung -> hanya stok Bandung (2), Jakarta (50) masuk other_warehouses
        $this->actingAs($purchase)
            ->getJson('/inventory/stock?name=Kabel%20NYAF&warehouse=Bandung&fresh=1')
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('item.stock', 2)
            ->assertJsonPath('item.warehouse_id', 'bandung')
            ->assertJsonPath('item.other_warehouses.0.warehouse_id', 'jakarta')
            ->assertJsonPath('item.other_warehouses.0.stock', 50);

        // Tujuan Jakarta -> hanya stok Jakarta (50), Bandung (2) masuk other_warehouses
        $this->actingAs($purchase)
            ->getJson('/inventory/stock?name=Kabel%20NYAF&warehouse=Jakarta&fresh=1')
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('item.stock', 50)
            ->assertJsonPath('item.warehouse_id', 'jakarta')
            ->assertJsonPath('item.other_warehouses.0.warehouse_id', 'bandung')
            ->assertJsonPath('item.other_warehouses.0.stock', 2);

        // Tujuan Semarang (belum punya stok item tsb) -> stock 0 + kedua gudang lain tampil di other_warehouses
        $this->actingAs($purchase)
            ->getJson('/inventory/stock?name=Kabel%20NYAF&warehouse=Semarang&fresh=1')
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('item.stock', 0)
            ->assertJsonPath('item.warehouse_id', 'semarang')
            ->assertJsonCount(2, 'item.other_warehouses');
    }

    public function test_order_persists_selected_inventory_warehouse_per_item(): void
    {
        $pic = User::factory()->create(['role' => 'pic']);
        $approver = User::factory()->create(['role' => 'pic']);

        $this->actingAs($pic)->post('/order', [
            'project_type' => 'Project',
            'project_name' => 'Proyek Multi Gudang',
            'request_date' => now()->format('Y-m-d'),
            'deliver_date' => now()->addDays(4)->format('Y-m-d'),
            'deliver_to' => 'Bandung',
            'address' => 'Jl. Test',
            'pic_approved' => $approver->id,
            'action' => 'draft',
            'items_data' => json_encode([
                [
                    'item_name' => 'Kabel NYAF',
                    'supplier' => 'Toko Kabel',
                    'spesifikasi' => 'Bandung',
                    'price' => 20000,
                    'qty' => 5,
                    'inventory_warehouse_id' => 'bandung',
                ],
                [
                    'item_name' => 'Kabel NYAF',
                    'supplier' => 'Toko Kabel',
                    'spesifikasi' => 'Jakarta',
                    'price' => 2000,
                    'qty' => 10,
                    'inventory_warehouse_id' => 'jakarta',
                ],
            ]),
        ])->assertRedirect('/order');

        $order = Order::with('items')->latest('id')->firstOrFail();
        $this->assertCount(2, $order->items);
        $this->assertSame('bandung', $order->items[0]->inventory_warehouse_id);
        $this->assertSame('jakarta', $order->items[1]->inventory_warehouse_id);

        // Mengubah item pertama menjadi barang ketikan manual (inventory_warehouse_id: null) harus mengosongkan gudangnya
        $this->actingAs($pic)->post("/order/{$order->id}/update", [
            'project_type' => 'Project',
            'project_name' => 'Proyek Multi Gudang',
            'request_date' => now()->format('Y-m-d'),
            'deliver_date' => now()->addDays(4)->format('Y-m-d'),
            'deliver_to' => 'Bandung',
            'address' => 'Jl. Test',
            'pic_approved' => $approver->id,
            'action' => 'draft',
            'items_data' => json_encode([
                [
                    'id' => $order->items[0]->id,
                    'item_name' => 'Kabel Custom Manual',
                    'supplier' => 'Toko Kabel',
                    'spesifikasi' => 'Manual',
                    'price' => 15000,
                    'qty' => 5,
                    'inventory_warehouse_id' => null,
                ],
                [
                    'id' => $order->items[1]->id,
                    'item_name' => 'Kabel NYAF',
                    'supplier' => 'Toko Kabel',
                    'spesifikasi' => 'Jakarta',
                    'price' => 2000,
                    'qty' => 10,
                    'inventory_warehouse_id' => 'jakarta',
                ],
            ]),
        ])->assertRedirect("/order/{$order->id}/show");

        $order->refresh();
        $this->assertNull($order->items[0]->inventory_warehouse_id);
        $this->assertSame('jakarta', $order->items[1]->inventory_warehouse_id);
    }

    public function test_custom_item_records_category_and_warehouse_after_serah_terima(): void
    {
        $pic = User::factory()->role('pic')->create();
        $purchase = User::factory()->role('purchase')->branch('jakarta')->create();
        $gudang = User::factory()->role('gudang')->branch('jakarta')->create();

        $custom = CustomItem::create([
            'name' => 'Mikrotik RB4011',
            'normalized_name' => 'mikrotik rb4011',
            'last_price' => 3500000,
            'usage_count' => 1,
            'created_by' => $pic->id,
        ]);

        // Sebelum serah terima: catalog mengembalikan custom item tanpa label 'Barang Manual'
        config(['inventory.enabled' => false]);
        $this->actingAs($pic)
            ->getJson('/inventory/catalog?q=mikrotik')
            ->assertOk()
            ->assertJsonPath('items.0.name', 'Mikrotik RB4011')
            ->assertJsonPath('items.0.category_name', null)
            ->assertJsonPath('items.0.warehouse_name', null);

        // Aktifkan inventory_test dan konfirmasi serah terima ke Gudang Jakarta
        config([
            'inventory.enabled' => true,
            'inventory.connection' => 'inventory_test',
        ]);

        $order = Order::create([
            'no_order' => 'ORD-ST-CUSTOM-1',
            'tanggal_order' => now()->format('Y-m-d'),
            'project_type' => 'Project',
            'project_name' => 'Upgrade Jaringan',
            'request_date' => now()->format('Y-m-d'),
            'deliver_date' => now()->addDays(2)->format('Y-m-d'),
            'deliver_to' => 'Jakarta',
            'address' => 'Jl. Test',
            'ordered_by' => $pic->id,
            'pic_approved' => $purchase->id,
            'status' => Order::STATUS_DONE,
            'arrival_checked_by' => $purchase->id,
            'arrival_checked_at' => now(),
            'grand_total' => 3500000,
            'grand_total_deal' => 3500000,
        ]);

        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Mikrotik RB4011',
            'supplier' => 'Toko Jaringan',
            'price' => 3500000,
            'harga_deal' => 3500000,
            'qty' => 1,
            'total' => 3500000,
            'total_deal' => 3500000,
            'kondisi_purchasing' => 'Valid',
            'kondisi_pemesan' => 'Sesuai',
        ]);

        $this->actingAs($purchase)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $purchase->id,
                'received_by' => $gudang->id,
                'inventory_warehouse_id' => 'jakarta',
                'item_meta' => [
                    $orderItem->id => [
                        'category_id' => 'CAT-04',
                        'unit' => 'unit',
                    ],
                ],
            ])
            ->assertRedirect('/serah-terima');

        $custom->refresh();
        $this->assertSame('Kabel', $custom->category_name);
        $this->assertSame('jakarta', $custom->warehouse_id);
        $this->assertSame('Gudang Jakarta', $custom->warehouse_name);

        config(['inventory.enabled' => false]);
        $this->actingAs($pic)
            ->getJson('/inventory/catalog?q=mikrotik')
            ->assertOk()
            ->assertJsonPath('items.0.category_name', 'Kabel')
            ->assertJsonPath('items.0.warehouse_id', 'jakarta')
            ->assertJsonPath('items.0.warehouse_name', 'Gudang Jakarta');
    }

    public function test_serah_terima_uses_order_item_unit_when_syncing_new_item_to_inventory(): void
    {
        $purchase = User::factory()->role('purchase')->create();
        $gudang = User::factory()->role('gudang')->create();
        $pic = User::factory()->role('pic')->create();
        $order = Order::create([
            'no_order' => 'ORD-UNIT-SYNC-1',
            'tanggal_order' => now()->format('Y-m-d'),
            'project_type' => 'Project',
            'project_name' => 'Fiber Sync',
            'request_date' => now()->format('Y-m-d'),
            'deliver_date' => now()->addDays(2)->format('Y-m-d'),
            'deliver_to' => 'Bandung',
            'address' => 'Jl. Test',
            'ordered_by' => $pic->id,
            'pic_approved' => $purchase->id,
            'status' => Order::STATUS_DONE,
            'arrival_checked_by' => $purchase->id,
            'arrival_checked_at' => now(),
            'grand_total' => 375000,
            'grand_total_deal' => 375000,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Kabel Fiber Optic',
            'price' => 15000,
            'harga_deal' => 15000,
            'qty' => 25,
            'unit' => 'meter',
            'total' => 375000,
            'total_deal' => 375000,
            'kondisi_purchasing' => 'Baik',
            'kondisi_pemesan' => 'Sesuai',
        ]);

        // Form serah terima otomatis prefill satuan 'meter' dari order_items.unit
        $this->actingAs($purchase)
            ->get("/serah-terima/{$order->id}")
            ->assertOk()
            ->assertSee('value="meter"', false);

        // Walau item_meta.unit tidak dikirim manual, sync tetap memakai order_items.unit ('meter')
        $this->actingAs($purchase)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $purchase->id,
                'received_by' => $gudang->id,
                'inventory_warehouse_id' => 'bandung',
            ])
            ->assertRedirect('/serah-terima');

        $row = DB::connection('inventory_test')
            ->table('inv_consumables')
            ->where('name', 'Kabel Fiber Optic')
            ->where('warehouse_id', 'bandung')
            ->first();

        $this->assertNotNull($row);
        $this->assertSame(25, (int) $row->stock);
        $this->assertSame('meter', $row->unit);
    }
}
