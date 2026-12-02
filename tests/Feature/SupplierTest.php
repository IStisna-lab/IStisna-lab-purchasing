<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use RefreshDatabase;

    private function makeRole(string $role): User
    {
        return User::factory()->role($role)->create();
    }

    public function test_pic_can_store_a_supplier(): void
    {
        $this->actingAs($this->makeRole('pic'))
            ->post('/supplier', [
                'nama_supplier' => 'PT Maju Jaya',
                'contact_person' => 'Budi',
                'telepon' => '08123456789',
                'email' => 'cs@majujaya.id',
                'alamat' => 'Jl. Sudirman No. 1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('suppliers', [
            'nama_supplier' => 'PT Maju Jaya',
            'email' => 'cs@majujaya.id',
            'is_active' => true,
        ]);
    }

    public function test_duplicate_supplier_name_is_rejected_case_insensitively(): void
    {
        $actor = $this->makeRole('purchase');
        Supplier::create(['nama_supplier' => 'PT Karya Utama']);

        $this->actingAs($actor)
            ->from('/supplier')
            ->post('/supplier', ['nama_supplier' => 'pt karya utama'])
            ->assertRedirect('/supplier')
            ->assertSessionHasErrors('nama_supplier');

        $this->assertEquals(1, Supplier::where('nama_supplier', 'PT Karya Utama')->count());
    }

    public function test_update_allows_unchanged_name_ignoring_self(): void
    {
        $actor = $this->makeRole('admin');
        $supplier = Supplier::create(['nama_supplier' => 'CV Abadi']);

        $this->actingAs($actor)
            ->from('/supplier')
            ->post("/supplier/{$supplier->id}/update", [
                'nama_supplier' => 'CV Abadi',
                'contact_person' => 'Siti',
                'is_active' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'contact_person' => 'Siti']);
    }

    public function test_update_merges_into_existing_supplier_when_renamed(): void
    {
        $actor = $this->makeRole('admin');
        $supplierA = Supplier::create(['nama_supplier' => 'Supplier A']);
        $supplierB = Supplier::create(['nama_supplier' => 'Supplier B']);

        $pic = $this->makeRole('pic');
        $order = Order::create([
            'no_order' => 'ORD-MRG-1',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Project',
            'project_name' => 'Merge Test',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => 'Menunggu Purchasing',
        ]);
        OrderItem::create([
            'order_id' => $order->id, 'section' => 'A', 'item_name' => 'Item',
            'supplier' => 'Supplier A', 'supplier_id' => $supplierA->id,
            'price' => 1000, 'qty' => 1, 'total' => 1000,
        ]);

        // Rename Supplier A -> "Supplier B" (already exists) => merge into B
        $this->actingAs($actor)
            ->post("/supplier/{$supplierA->id}/update", [
                'nama_supplier' => 'Supplier B',
                'is_active' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('suppliers', ['id' => $supplierA->id]);
        $this->assertDatabaseHas('order_items', [
            'id' => $order->items->first()->id,
            'supplier_id' => $supplierB->id,
            'supplier' => 'Supplier B',
        ]);
    }

    public function test_delete_of_used_supplier_deactivates_not_deletes(): void
    {
        $actor = $this->makeRole('admin');
        $supplier = Supplier::create(['nama_supplier' => 'CV Terpakai']);

        $pic = $this->makeRole('pic');
        $order = Order::create([
            'no_order' => 'ORD-DEL-1',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Project',
            'project_name' => 'Delete Test',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => 'Menunggu Purchasing',
        ]);
        OrderItem::create([
            'order_id' => $order->id, 'section' => 'A', 'item_name' => 'Item',
            'supplier' => 'CV Terpakai', 'supplier_id' => $supplier->id,
            'price' => 1000, 'qty' => 1, 'total' => 1000,
        ]);

        $this->actingAs($actor)
            ->post("/supplier/{$supplier->id}/delete")
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'is_active' => false]);
    }

    public function test_delete_of_unused_supplier_is_hard_deleted(): void
    {
        $actor = $this->makeRole('admin');
        $supplier = Supplier::create(['nama_supplier' => 'PT Tidak Terpakai']);

        $this->actingAs($actor)
            ->post("/supplier/{$supplier->id}/delete")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('suppliers', ['id' => $supplier->id]);
    }

    public function test_order_store_auto_creates_and_links_supplier(): void
    {
        $pic = $this->makeRole('pic');
        $other = $this->makeRole('pic');

        $this->actingAs($pic)
            ->post('/order', [
                'project_type' => 'Maintenance',
                'project_name' => 'Auto Supplier',
                'request_date' => now()->format('Y-m-d'),
                'deliver_date' => now()->addDays(4)->format('Y-m-d'),
                'deliver_to' => 'Bandung',
                'address' => 'Jl. Contoh No. 1',
                'pic_approved' => $other->id,
                'items_data' => json_encode([
                    ['item_name' => 'Kabel LAN', 'supplier' => 'PT Baru Saja', 'spesifikasi' => 'Cat 6', 'price' => 100000, 'qty' => 2],
                ]),
                'action' => 'submit',
            ])
            ->assertRedirect('/order');

        $this->assertDatabaseHas('suppliers', ['nama_supplier' => 'PT Baru Saja']);
        $supplier = Supplier::where('nama_supplier', 'PT Baru Saja')->firstOrFail();

        $order = Order::where('project_name', 'Auto Supplier')->firstOrFail();
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'supplier_id' => $supplier->id,
            'supplier' => 'PT Baru Saja',
        ]);
    }

    public function test_order_store_reuses_existing_supplier_case_insensitively(): void
    {
        $pic = $this->makeRole('pic');
        $other = $this->makeRole('pic');
        Supplier::create(['nama_supplier' => 'PT Sudah Ada']);

        $this->actingAs($pic)
            ->post('/order', [
                'project_type' => 'Maintenance',
                'project_name' => 'Reuse Supplier',
                'request_date' => now()->format('Y-m-d'),
                'deliver_date' => now()->addDays(4)->format('Y-m-d'),
                'deliver_to' => 'Bandung',
                'address' => 'Jl. Contoh No. 1',
                'pic_approved' => $other->id,
                'items_data' => json_encode([
                    ['item_name' => 'Kabel', 'supplier' => 'pt sudah ada', 'spesifikasi' => 'Cat 6', 'price' => 10000, 'qty' => 1],
                ]),
                'action' => 'submit',
            ])
            ->assertRedirect('/order');

        $this->assertEquals(1, Supplier::count());
        $order = Order::where('project_name', 'Reuse Supplier')->firstOrFail();
        $this->assertNotNull($order->items->first()->supplier_id);
        $this->assertEquals('PT Sudah Ada', $order->items->first()->supplier);
    }

    public function test_supplier_mutations_clear_dropdown_cache(): void
    {
        $actor = $this->makeRole('admin');
        $supplier = Supplier::create(['nama_supplier' => 'Cache Supplier']);

        Cache::put(Supplier::DROPDOWN_CACHE_KEY, 'cached', 3600);
        $this->actingAs($actor)
            ->post("/supplier/{$supplier->id}/update", [
                'nama_supplier' => 'Cache Supplier Updated',
                'is_active' => 1,
            ])
            ->assertRedirect();
        $this->assertNull(Cache::get(Supplier::DROPDOWN_CACHE_KEY), 'Update harus mengosongkan cache dropdown supplier.');

        Cache::put(Supplier::DROPDOWN_CACHE_KEY, 'cached', 3600);
        $this->actingAs($actor)
            ->post('/supplier', ['nama_supplier' => 'Cache Supplier Baru'])
            ->assertRedirect();
        $this->assertNull(Cache::get(Supplier::DROPDOWN_CACHE_KEY), 'Store harus mengosongkan cache dropdown supplier.');

        Cache::put(Supplier::DROPDOWN_CACHE_KEY, 'cached', 3600);
        $this->actingAs($actor)
            ->post("/supplier/{$supplier->id}/delete")
            ->assertRedirect();
        $this->assertNull(Cache::get(Supplier::DROPDOWN_CACHE_KEY), 'Delete harus mengosongkan cache dropdown supplier.');
    }

    public function test_order_store_auto_create_clears_supplier_dropdown_cache(): void
    {
        $pic = $this->makeRole('pic');
        $other = $this->makeRole('pic');

        Cache::put(Supplier::DROPDOWN_CACHE_KEY, 'cached', 3600);

        $this->actingAs($pic)
            ->post('/order', [
                'project_type' => 'Maintenance',
                'project_name' => 'Auto Supplier Cache',
                'request_date' => now()->format('Y-m-d'),
                'deliver_date' => now()->addDays(4)->format('Y-m-d'),
                'deliver_to' => 'Bandung',
                'address' => 'Jl. Contoh No. 1',
                'pic_approved' => $other->id,
                'items_data' => json_encode([
                    ['item_name' => 'Kabel', 'supplier' => 'PT Cache Baru', 'spesifikasi' => 'Cat 6', 'price' => 1000, 'qty' => 1],
                ]),
                'action' => 'submit',
            ])
            ->assertRedirect('/order');

        $this->assertNull(Cache::get(Supplier::DROPDOWN_CACHE_KEY), 'Auto-create supplier harus mengosongkan cache dropdown.');
    }
}
