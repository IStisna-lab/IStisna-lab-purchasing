<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectTypeTest extends TestCase
{
    use RefreshDatabase;

    private function makeRole(string $role): User
    {
        return User::factory()->role($role)->create();
    }

    private function orderPayload(array $overrides = []): array
    {
        $pic = User::factory()->role('pic')->create();

        return array_merge([
            'project_type' => 'RND',
            'project_name' => 'Riset AI',
            'request_date' => now()->format('Y-m-d'),
            'deliver_date' => now()->addDays(4)->format('Y-m-d'),
            'deliver_to' => 'Bandung',
            'address' => 'Jl. Contoh No. 1',
            'pic_approved' => $pic->id,
            'items_data' => json_encode([
                ['item_name' => 'GPU', 'supplier' => 'PT Manual', 'spesifikasi' => 'RTX 4090', 'price' => 5000000, 'qty' => 1],
            ]),
            'action' => 'submit',
        ], $overrides);
    }

    public function test_rnd_is_a_valid_project_type(): void
    {
        $pic = $this->makeRole('pic');

        $this->actingAs($pic)->post('/order', $this->orderPayload())->assertRedirect('/order');

        $this->assertDatabaseHas('orders', [
            'project_type' => 'RND',
            'project_name' => 'Riset AI',
        ]);
    }

    public function test_lainnya_stores_the_typed_value_as_project_type(): void
    {
        $pic = $this->makeRole('pic');

        $this->actingAs($pic)->post('/order', $this->orderPayload([
            'project_type' => 'Lainnya',
            'project_type_other' => 'Renovasi Pabrik',
        ]))->assertRedirect('/order');

        $this->assertDatabaseHas('orders', ['project_type' => 'Renovasi Pabrik']);
        $this->assertDatabaseMissing('orders', ['project_type' => 'Lainnya']);
    }

    public function test_lainnya_can_be_submitted_without_project_type_other(): void
    {
        $pic = $this->makeRole('pic');

        $this->actingAs($pic)
            ->post('/order', $this->orderPayload([
                'project_type' => 'Lainnya',
                'project_name' => 'Kebutuhan Khusus Lab',
            ]))
            ->assertRedirect('/order');

        $this->assertDatabaseHas('orders', [
            'project_type' => 'Lainnya',
            'project_name' => 'Kebutuhan Khusus Lab',
        ]);
    }

    public function test_create_form_does_not_show_extra_input_for_lainnya(): void
    {
        $pic = $this->makeRole('pic');

        $this->actingAs($pic)
            ->get('/order/create')
            ->assertStatus(200)
            ->assertSee('Lainnya')
            ->assertSee('id="projectNameInput"', false)
            ->assertDontSee('projectTypeOtherInput', false)
            ->assertDontSee('project_type_other', false);
    }

    public function test_edit_form_prefills_custom_project_type_as_lainnya(): void
    {
        $pic = $this->makeRole('pic');

        $order = Order::create([
            'no_order' => 'ORD-CUSTOM-1',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Renovasi Pabrik',
            'project_name' => 'Renovasi Pabrik Blok A',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => 'Draft',
        ]);

        $content = $this->actingAs($pic)
            ->get("/order/{$order->id}/edit")
            ->assertStatus(200)
            ->assertSee('<option value="Lainnya" selected>', false)
            ->assertSee('Renovasi Pabrik Blok A')
            ->assertDontSee('projectTypeOtherInput', false)
            ->getContent();
    }

    public function test_maintenance_form_offers_existing_project_names_as_dropdown(): void
    {
        $pic = $this->makeRole('pic');
        $admin = $this->makeRole('admin');

        Order::create([
            'no_order' => 'ORD-PRJ-1',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Project',
            'project_name' => 'Data Center',
            'request_date' => '2026-08-01',
            'ordered_by' => $admin->id,
            'status' => 'Draft',
        ]);

        $response = $this->actingAs($pic)->get('/order/create');

        $response = $this->actingAs($pic)->get('/order/create');

        $response->assertStatus(200);
        // Nama project bertipe "Project" muncul sebagai opsi dropdown pencarian (TomSelect).
        $response->assertSee('Data Center');
        $response->assertSee('id="projectNameSelectWrap"', false);
        $response->assertSee('id="projectNameSelect"', false);
        $response->assertSee('searchable-select', false);
        // Opsi jenis project baru tersedia.
        $response->assertSee('RND');
        $response->assertSee('Lainnya');
    }

    public function test_project_index_lists_projects_derived_from_project_orders(): void
    {
        $admin = $this->makeRole('admin');
        $pic = $this->makeRole('pic');

        Order::create([
            'no_order' => 'ORD-PRJ-2',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Project',
            'project_name' => 'Data Center',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => 'Draft',
            'grand_total' => 100000,
        ]);

        // Order bertipe lain tidak boleh muncul sebagai project.
        Order::create([
            'no_order' => 'ORD-PRJ-3',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Bukan Project',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => 'Draft',
        ]);

        $response = $this->actingAs($admin)->get('/project');

        $response->assertStatus(200);
        $response->assertSee('Data Center');
        $response->assertDontSee('Bukan Project');
    }

    public function test_project_detail_lists_orders_of_that_project(): void
    {
        $admin = $this->makeRole('admin');
        $pic = $this->makeRole('pic');

        Order::create([
            'no_order' => 'ORD-PRJ-4',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Project',
            'project_name' => 'Data Center',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => 'Draft',
        ]);

        Order::create([
            'no_order' => 'ORD-PRJ-5',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Project',
            'project_name' => 'Server AI',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => 'Draft',
        ]);

        $response = $this->actingAs($admin)->get('/project/Data Center');

        $response->assertStatus(200);
        $response->assertSee('ORD-PRJ-4');
        $response->assertDontSee('ORD-PRJ-5');
    }

    public function test_gudang_cannot_see_draft_project_orders(): void
    {
        $pic = $this->makeRole('pic');
        $gudang = $this->makeRole('gudang');

        Order::create([
            'no_order' => 'ORD-PRJ-DRAFT',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Project',
            'project_name' => 'Project Rahasia',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DRAFT,
        ]);

        $this->actingAs($gudang)->get('/project')
            ->assertOk()
            ->assertDontSee('Project Rahasia');

        $this->actingAs($gudang)->get('/project/Project Rahasia')->assertNotFound();
    }

    public function test_pic_only_sees_own_project_orders(): void
    {
        $owner = $this->makeRole('pic');
        $other = $this->makeRole('pic');

        Order::create([
            'no_order' => 'ORD-PRJ-OWN',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Project',
            'project_name' => 'Project Sendiri',
            'request_date' => '2026-08-01',
            'ordered_by' => $owner->id,
            'status' => Order::STATUS_DRAFT,
        ]);

        Order::create([
            'no_order' => 'ORD-PRJ-OTHER',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Project',
            'project_name' => 'Project Orang Lain',
            'request_date' => '2026-08-01',
            'ordered_by' => $other->id,
            'status' => Order::STATUS_DRAFT,
        ]);

        $this->actingAs($other)->get('/project')
            ->assertOk()
            ->assertDontSee('Project Sendiri');

        $this->actingAs($other)->get('/project/Project Sendiri')->assertNotFound();

        $this->actingAs($owner)->get('/project')
            ->assertOk()
            ->assertSee('Project Sendiri');
    }

    public function test_item_supplier_is_stored_from_manual_text_input(): void
    {
        $pic = $this->makeRole('pic');

        $this->actingAs($pic)->post('/order', $this->orderPayload([
            'items_data' => json_encode([
                ['item_name' => 'Monitor', 'supplier' => 'Toko Bebas', 'spesifikasi' => '24 inch', 'price' => 2000000, 'qty' => 2],
            ]),
        ]))->assertRedirect('/order');

        $order = Order::where('project_name', 'Riset AI')->firstOrFail();
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'supplier' => 'Toko Bebas',
        ]);
    }

    public function test_order_index_always_shows_all_fixed_project_type_tabs(): void
    {
        $admin = $this->makeRole('admin');
        $pic = $this->makeRole('pic');

        // Data hanya berisi 3 jenis tetap: tab RND dan Lainnya tetap harus tampil.
        foreach (['Maintenance', 'Project', 'Asset Kantor'] as $index => $type) {
            Order::create([
                'no_order' => 'ORD-TAB-'.$index,
                'tanggal_order' => '2026-08-01',
                'project_type' => $type,
                'project_name' => 'Tab '.$type,
                'request_date' => '2026-08-01',
                'ordered_by' => $pic->id,
                'status' => Order::STATUS_DRAFT,
            ]);
        }

        // Jenis bebas tetap mendapat tab sendiri.
        Order::create([
            'no_order' => 'ORD-TAB-CUSTOM',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Renovasi Pabrik',
            'project_name' => 'Renovasi Pabrik Blok A',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DRAFT,
        ]);

        $response = $this->actingAs($admin)->get('/order');

        $response->assertOk()
            ->assertSee('tab=RND', false)
            ->assertSee('tab=Lainnya', false)
            ->assertSee('tab=Maintenance', false)
            ->assertSee('tab=Project', false)
            ->assertSee('tab=Asset%20Kantor', false)
            ->assertSee('Renovasi Pabrik');
    }

    public function test_project_grand_total_prefers_harga_real_and_print_order_shows_pemesan_and_harga_real(): void
    {
        $keuangan = $this->makeRole('keuangan');
        $pic = $this->makeRole('pic');

        $order = Order::create([
            'no_order' => 'ORD-PRJ-REAL-1',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Project',
            'project_name' => 'Proyek Gedung C',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_WAITING_FINANCE,
            'is_purchasing_approved' => 1,
            'grand_total' => 5000000,
            'grand_total_deal' => 4250000,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Panel Listrik 3 Phase',
            'supplier' => 'Toko Listrik',
            'spesifikasi' => 'Schneider 100A',
            'price' => 2500000,
            'harga_deal' => 2125000,
            'qty' => 2,
            'total' => 5000000,
            'total_deal' => 4250000,
        ]);

        $this->actingAs($keuangan)
            ->get('/project')
            ->assertOk()
            ->assertSee('Proyek Gedung C')
            ->assertSee('1 order')
            ->assertSee('Total Real')
            ->assertSee('Rp 4.250.000')
            ->assertDontSee('Total Est.')
            ->assertDontSee('Selisih');

        $this->actingAs($keuangan)
            ->get('/project/Proyek%20Gedung%20C')
            ->assertOk()
            ->assertSee('Grand Total: Rp 4.250.000')
            ->assertDontSee('Total Est.')
            ->assertDontSee('Harga Est.')
            ->assertDontSee('Selisih')
            ->assertSee('Harga Real')
            ->assertSee('Rp 4.250.000')
            ->assertSee("toggleProjectOrderItems({$order->id})", false)
            ->assertSee('Panel Listrik 3 Phase');

        $this->actingAs($pic)
            ->get("/order/{$order->id}/print")
            ->assertOk()
            ->assertSee('PIC')
            ->assertSee('Harga Real')
            ->assertSee('Grand Total Harga Real');
    }

    public function test_project_detail_displays_linked_maintenance_orders_section_below_project_orders(): void
    {
        $pic = $this->makeRole('pic');
        $admin = $this->makeRole('admin');

        $projectOrder = Order::create([
            'no_order' => 'ORD-PRJ-MNT-1',
            'tanggal_order' => '2026-12-01',
            'project_type' => 'Project',
            'project_name' => 'Proyek Gedung D',
            'request_date' => '2026-12-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DONE,
            'grand_total' => 2000000,
            'grand_total_deal' => 1900000,
        ]);

        $maintenanceOrder = Order::create([
            'no_order' => 'ORD-MNT-LINKED-1',
            'tanggal_order' => '2026-12-02',
            'project_type' => 'Maintenance',
            'project_name' => 'Proyek Gedung D',
            'request_date' => '2026-12-02',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
            'grand_total' => 500000,
            'grand_total_deal' => 450000,
        ]);

        OrderItem::create([
            'order_id' => $maintenanceOrder->id,
            'section' => 'A',
            'item_name' => 'Kabel Patchcord Maintenance',
            'supplier' => 'Toko Kabel',
            'price' => 250000,
            'harga_deal' => 225000,
            'qty' => 2,
            'total' => 500000,
            'total_deal' => 450000,
        ]);

        // Order Maintenance untuk project lain tidak ikut muncul
        Order::create([
            'no_order' => 'ORD-MNT-OTHER-1',
            'tanggal_order' => '2026-12-02',
            'project_type' => 'Maintenance',
            'project_name' => 'Proyek Lain',
            'request_date' => '2026-12-02',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DONE,
            'grand_total' => 300000,
        ]);

        $this->actingAs($admin)
            ->get('/project')
            ->assertOk()
            ->assertSee('Proyek Gedung D')
            ->assertSee('2 order')
            ->assertSee('Rp 2.350.000');

        $this->actingAs($admin)
            ->get('/project/' . rawurlencode('Proyek Gedung D'))
            ->assertOk()
            ->assertSeeInOrder(['Order Project', 'ORD-PRJ-MNT-1', 'Order Maintenance', 'ORD-MNT-LINKED-1'])
            ->assertSee('Kabel Patchcord Maintenance')
            ->assertSee('Buat Order Maintenance')
            ->assertDontSee('ORD-MNT-OTHER-1');
    }
}
