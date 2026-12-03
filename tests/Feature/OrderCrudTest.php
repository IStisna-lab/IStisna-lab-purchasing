<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderCrudTest extends TestCase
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
            'project_type' => 'Maintenance',
            'project_name' => 'Maintenance AC',
            'request_date' => now()->format('Y-m-d'),
            'deliver_date' => now()->addDays(4)->format('Y-m-d'),
            'deliver_to' => 'Bandung',
            'address' => 'Jl. Contoh No. 1',
            'pic_approved' => $pic->id,
            'items_data' => json_encode([
                ['item_name' => 'Kabel LAN', 'supplier' => 'PT Maju', 'spesifikasi' => 'Cat 6 UTP', 'price' => 100000, 'qty' => 2],
            ]),
            'action' => 'submit',
        ], $overrides);
    }

    public function test_only_admin_and_pic_can_access_create_form(): void
    {
        // Non-authorized role cannot create
        $gudang = $this->makeRole('gudang');
        $this->actingAs($gudang)->get('/order/create')->assertRedirect('/order');

        $keuangan = $this->makeRole('keuangan');
        $this->actingAs($keuangan)->get('/order/create')->assertRedirect('/order');

        $pic = $this->makeRole('pic');
        $this->actingAs($pic)->get('/order/create')->assertStatus(200);

        $admin = $this->makeRole('admin');
        $this->actingAs($admin)->get('/order/create')->assertStatus(200);
    }

    public function test_pic_can_store_a_new_submitted_order(): void
    {
        $pic = $this->makeRole('pic');
        Storage::fake('public');

        $this->actingAs($pic)
            ->post('/order', $this->orderPayload())
            ->assertRedirect('/order');

        $this->assertDatabaseHas('orders', [
            'status' => Order::STATUS_WAITING_PIC_APPROVAL,
            'project_name' => 'Maintenance AC',
        ]);

        $order = Order::where('project_name', 'Maintenance AC')->firstOrFail();
        $this->assertEquals(1, $order->items->count());
        $this->assertEquals(200000, $order->items->first()->total);
        $this->assertEquals(200000, $order->grand_total);
        $this->assertEquals($pic->id, $order->ordered_by);
    }

    public function test_order_item_stores_spesifikasi(): void
    {
        $pic = $this->makeRole('pic');

        $this->actingAs($pic)->post('/order', $this->orderPayload())->assertRedirect('/order');

        $order = Order::where('project_name', 'Maintenance AC')->firstOrFail();
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'spesifikasi' => 'Cat 6 UTP',
        ]);
    }

    public function test_create_form_shows_disabled_save_and_send_to_gudang_button(): void
    {
        $pic = $this->makeRole('pic');

        $response = $this->actingAs($pic)
            ->get('/order/create')
            ->assertStatus(200)
            ->assertSee('Simpan & Kirim ke PIC Approval', false)
            ->assertSee('id="btnSaveAndSendGudang" disabled', false);

        // Tombol pengiriman ke Purchasing memakai action submit (bukan draft),
        // sehingga order langsung masuk antrian Purchasing.
        $this->assertStringContainsString('name="action" value="submit"', $response->getContent());
    }

    public function test_save_and_send_to_gudang_button_sends_order_to_gudang(): void
    {
        $pic = $this->makeRole('pic');

        $this->actingAs($pic)
            ->post('/order', $this->orderPayload(['action' => 'submit']))
            ->assertRedirect('/order');

        $order = Order::where('project_name', 'Maintenance AC')->firstOrFail();

        $this->assertSame(Order::STATUS_WAITING_PIC_APPROVAL, $order->status);
        $this->assertSame(0, (int) $order->is_purchasing_approved);
        $this->assertSame(0, (int) $order->items->first()->is_gudang_approved);
    }

    public function test_server_generates_no_order_and_ignores_client_supplied_value(): void
    {
        $pic = $this->makeRole('pic');

        $this->actingAs($pic)
            ->post('/order', $this->orderPayload(['no_order' => 'HACKED-0001']))
            ->assertRedirect('/order');

        $this->assertDatabaseMissing('orders', ['no_order' => 'HACKED-0001']);
        $this->assertDatabaseCount('orders', 1);
        $this->assertMatchesRegularExpression('/^ORD-MNT-\d{4}-\d{4}$/', Order::firstOrFail()->no_order);
    }

    public function test_order_number_includes_project_type_code(): void
    {
        $pic = $this->makeRole('pic');
        $year = date('Y');

        $expectedPrefixes = [
            'Maintenance' => "ORD-MNT-{$year}-0001",
            'Project' => "ORD-PRJ-{$year}-0001",
            'Asset Kantor' => "ORD-AST-{$year}-0001",
            'RND' => "ORD-RND-{$year}-0001",
            'Lainnya' => "ORD-LNY-{$year}-0001",
        ];

        foreach ($expectedPrefixes as $type => $expectedNo) {
            $this->actingAs($pic)
                ->post('/order', $this->orderPayload([
                    'project_type' => $type,
                    'project_name' => "Order {$type}",
                ]))
                ->assertRedirect('/order');

            $this->assertDatabaseHas('orders', [
                'project_type' => $type,
                'no_order' => $expectedNo,
            ]);
        }

        // Order kedua untuk Maintenance bertambah urutannya sendiri
        $this->actingAs($pic)
            ->post('/order', $this->orderPayload([
                'project_type' => 'Maintenance',
                'project_name' => 'Maintenance 2',
            ]))
            ->assertRedirect('/order');

        $this->assertDatabaseHas('orders', [
            'project_name' => 'Maintenance 2',
            'no_order' => "ORD-MNT-{$year}-0002",
        ]);
    }

    public function test_invalid_item_row_is_rejected_instead_of_silently_dropped(): void
    {
        $pic = $this->makeRole('pic');

        $payload = $this->orderPayload();
        $items = json_decode($payload['items_data'], true);
        $items[0]['price'] = -1;
        $payload['items_data'] = json_encode($items);

        $this->actingAs($pic)
            ->from('/order/create')
            ->post('/order', $payload)
            ->assertRedirect('/order/create')
            ->assertSessionHasErrors('items_data.0.price');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_update_can_remove_existing_attachment(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('attachments/lama.pdf', 'dummy');

        $pic = $this->makeRole('pic');

        $order = Order::create([
            'no_order' => 'ORD-ATT-1',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Order Lampiran',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => 'Draft',
            'attachments' => ['attachments/lama.pdf'],
        ]);

        $this->actingAs($pic)
            ->post("/order/{$order->id}/update", $this->orderPayload([
                'remove_attachments' => ['attachments/lama.pdf'],
            ]))
            ->assertRedirect("/order/{$order->id}/show");

        $this->assertSame([], $order->fresh()->attachments);
        Storage::disk('public')->assertMissing('attachments/lama.pdf');
    }

    public function test_editing_mid_workflow_as_draft_resets_status_and_approvals(): void
    {
        $pic = $this->makeRole('pic');
        $admin = $this->makeRole('admin');

        $order = Order::create([
            'no_order' => 'ORD-RESET-1',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Order Berjalan',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => 'Menunggu Keuangan',
            'is_gudang_approved' => 1,
            'is_purchasing_approved' => 1,
            'is_finance_approved' => 1,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Item Lama',
            'price' => 100000,
            'qty' => 1,
            'total' => 100000,
            'is_gudang_approved' => 1,
        ]);

        // PIC tidak bisa mengedit order yang sudah diproses role lain.
        $this->actingAs($pic)
            ->post("/order/{$order->id}/update", $this->orderPayload(['action' => 'draft']))
            ->assertRedirect('/order')
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->post("/order/{$order->id}/update", $this->orderPayload(['action' => 'draft']))
            ->assertRedirect("/order/{$order->id}/show");

        $order->refresh();

        // Item dibuat ulang, jadi status & semua approval harus ikut direset.
        $this->assertSame('Draft', $order->status);
        $this->assertSame(0, (int) $order->is_gudang_approved);
        $this->assertSame(0, (int) $order->is_purchasing_approved);
        $this->assertSame(0, (int) $order->is_finance_approved);
        $this->assertSame(1, $order->items()->count());
    }

    public function test_order_requires_all_order_fields(): void
    {
        $pic = $this->makeRole('pic');

        foreach (['deliver_date', 'deliver_to', 'address', 'pic_approved'] as $field) {
            $this->actingAs($pic)
                ->from('/order/create')
                ->post('/order', $this->orderPayload([$field => '']))
                ->assertRedirect('/order/create')
                ->assertSessionHasErrors($field);
        }
    }

    public function test_order_requires_at_least_one_item(): void
    {
        $pic = $this->makeRole('pic');

        $this->actingAs($pic)
            ->from('/order/create')
            ->post('/order', $this->orderPayload(['items_data' => '[]']))
            ->assertRedirect('/order/create')
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('orders', ['project_name' => 'Maintenance AC']);
    }

    public function test_pic_can_store_a_draft_closed_order(): void
    {
        $pic = $this->makeRole('pic');

        $this->actingAs($pic)
            ->post('/order', $this->orderPayload(['action' => 'draft']))
            ->assertRedirect('/order');

        $this->assertDatabaseHas('orders', ['status' => 'Draft']);
    }

    public function test_store_recomputes_total_server_side_ignoring_client_value(): void
    {
        $pic = $this->makeRole('pic');

        $payload = $this->orderPayload();
        // client tampering: total 1, but price 100000 * qty 2 should be 200000
        $items = json_decode($payload['items_data'], true);
        $items[0]['total'] = 1;
        $payload['items_data'] = json_encode($items);

        $this->actingAs($pic)->post('/order', $payload)->assertRedirect('/order');

        $order = Order::where('project_name', 'Maintenance AC')->firstOrFail();
        $this->assertEquals(200000, $order->items->first()->total);
        $this->assertEquals(200000, $order->grand_total);
    }

    public function test_store_requires_valid_project_type(): void
    {
        $pic = $this->makeRole('pic');

        $this->actingAs($pic)
            ->from('/order/create')
            ->post('/order', $this->orderPayload(['project_type' => 'Invalid']))
            ->assertRedirect('/order/create')
            ->assertSessionHasErrors('project_type');
    }

    public function test_pic_dropdown_exposes_name_nik_and_initials_for_search(): void
    {
        $pic = User::factory()->role('pic')->create([
            'full_name' => 'Achmad Syarif Hidayat',
            'id_number' => '041.6.0484.23',
            'position_name' => 'Software Engineering',
        ]);

        $this->actingAs($pic)
            ->get('/order/create')
            ->assertOk()
            ->assertSee('data-search="Achmad Syarif Hidayat 041.6.0484.23 ASH"', false)
            ->assertSee("Achmad Syarif Hidayat (Software Engineering · {$pic->id_number})");
    }

    public function test_order_update_policy_encodes_edit_asymmetry(): void
    {
        $pic = $this->makeRole('pic');
        $otherPic = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $admin = $this->makeRole('admin');
        $gudang = $this->makeRole('gudang');

        $draft = Order::create([
            'no_order' => 'ORD-POLICY-DRAFT',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Policy Draft',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DRAFT,
        ]);
        $rejected = Order::create([
            'no_order' => 'ORD-POLICY-REJ',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Policy Rejected',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_REJECTED,
        ]);

        $this->assertTrue($pic->can('update', $draft));
        $this->assertTrue($pic->can('update', $rejected));

        $waitingPurchasing = Order::create([
            'no_order' => 'ORD-POLICY-PUR-OPEN',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Policy Purchasing Editable',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
            'is_purchasing_approved' => 0,
        ]);

        $this->assertFalse($pic->can('update', $waitingPurchasing));
        $this->assertTrue($purchase->can('update', $waitingPurchasing));
        $this->assertTrue($admin->can('update', $waitingPurchasing));
        $this->assertFalse($otherPic->can('update', $waitingPurchasing));
        $this->assertFalse($gudang->can('update', $waitingPurchasing));

        foreach ([
            Order::STATUS_WAITING_GUDANG,
            Order::STATUS_WAITING_FINANCE,
            Order::STATUS_WAITING_PURCHASING_FINAL,
        ] as $lockedStatus) {
            $lockedOrder = Order::create([
                'no_order' => 'ORD-POLICY-'.$lockedStatus,
                'tanggal_order' => '2026-08-01',
                'project_type' => 'Maintenance',
                'project_name' => 'Policy Locked',
                'request_date' => '2026-08-01',
                'ordered_by' => $pic->id,
                'status' => $lockedStatus,
            ]);

            $this->assertFalse($pic->can('update', $lockedOrder));
            $this->assertFalse($purchase->can('update', $lockedOrder));
            $this->assertTrue($admin->can('update', $lockedOrder));
            $this->assertFalse($otherPic->can('update', $lockedOrder));
            $this->assertFalse($gudang->can('update', $lockedOrder));
        }
    }

    public function test_pic_cannot_edit_another_users_order(): void
    {
        $owner = $this->makeRole('pic');
        $other = $this->makeRole('pic');

        $order = Order::create([
            'no_order' => 'ORD-TEST-1',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Punya Owner',
            'request_date' => '2026-08-01',
            'ordered_by' => $owner->id,
            'status' => 'Draft',
        ]);

        $this->actingAs($other)
            ->get("/order/{$order->id}/edit")
            ->assertRedirect('/order');

        // update also blocked
        $this->actingAs($other)
            ->post("/order/{$order->id}/update", $this->orderPayload())
            ->assertRedirect('/order');
    }

    public function test_admin_can_edit_any_order(): void
    {
        $owner = $this->makeRole('pic');
        $admin = $this->makeRole('admin');

        $order = Order::create([
            'no_order' => 'ORD-TEST-2',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Order Lama',
            'request_date' => '2026-08-01',
            'ordered_by' => $owner->id,
            'status' => 'Menunggu Gudang',
        ]);

        $this->actingAs($admin)
            ->get("/order/{$order->id}/edit")
            ->assertStatus(200);
    }

    public function test_purchase_can_full_edit_order_and_harga_deal_while_gudang_is_read_only(): void
    {
        $owner = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $gudang = $this->makeRole('gudang');

        $order = Order::create([
            'no_order' => 'ORD-TEST-PUR',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Order Purchasing',
            'request_date' => '2026-08-01',
            'ordered_by' => $owner->id,
            'status' => 'Menunggu Purchasing',
            'is_gudang_approved' => 1,
            'is_purchasing_approved' => 0,
            'is_finance_approved' => 0,
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Kabel LAN',
            'supplier' => 'PT Awal',
            'spesifikasi' => 'Cat 6',
            'price' => 100000,
            'qty' => 2,
            'total' => 200000,
            'is_gudang_approved' => 1,
        ]);

        // Gudang hanya read-only: bisa lihat detail, ditolak saat buka edit atau update.
        $this->actingAs($gudang)->get("/order/{$order->id}/show")->assertOk();
        $this->actingAs($gudang)->get("/order/{$order->id}/edit")->assertRedirect('/order');
        $this->actingAs($gudang)
            ->post("/order/{$order->id}/update", $this->orderPayload(['project_name' => 'Blocked Gudang Edit']))
            ->assertRedirect('/order');
        $this->assertSame('Order Purchasing', $order->fresh()->project_name);

        // Purchasing tidak melihat tombol Edit Order di bar atas pada halaman detail, langsung punya Tambah Item & edit per item.
        $this->actingAs($purchase)
            ->get("/order/{$order->id}/show")
            ->assertStatus(200)
            ->assertDontSee("/order/{$order->id}/edit")
            ->assertSee("openModal('A')", false)
            ->assertSee('openHargaDealModal', false)
            ->assertSee('dealInputSupplier', false);

        $this->actingAs($purchase)
            ->get("/order/{$order->id}/edit")
            ->assertOk()
            ->assertSee("openModal('A')", false);

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/update", $this->orderPayload([
                'project_name' => 'Order Purchasing Edit',
                'action' => 'draft',
            ]))
            ->assertRedirect("/order/{$order->id}/show");

        $this->assertSame('Order Purchasing Edit', $order->fresh()->project_name);
        $this->assertSame(Order::STATUS_WAITING_PURCHASING, $order->fresh()->status);

        // Purchasing mengedit supplier dan harga deal per item di halaman detail.
        $updatedItem = $order->fresh()->items->first();
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$updatedItem->id}/harga-deal", [
                'supplier' => 'PT Supplier Baru',
                'harga_deal' => 95000,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $freshItem = $updatedItem->fresh();
        $this->assertSame('PT Supplier Baru', $freshItem->supplier);
        $this->assertEquals(95000.0, (float) $freshItem->harga_deal);
        $this->assertEquals(190000.0, (float) $freshItem->total_deal);
        $this->assertSame('Menunggu Purchasing', $order->fresh()->status);
        $this->assertTrue(Order::query()->visibleTo($purchase)->whereKey($order->id)->exists());
    }

    public function test_order_show_restricted_to_owner_or_elevated_roles(): void
    {
        $owner = $this->makeRole('pic');
        $outsider = $this->makeRole('pic');

        $order = Order::create([
            'no_order' => 'ORD-TEST-3',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Order Rahasia',
            'request_date' => '2026-08-01',
            'ordered_by' => $owner->id,
            'status' => 'Draft',
        ]);

        $this->actingAs($outsider)->get("/order/{$order->id}/show")->assertRedirect('/order');
        $this->actingAs($owner)->get("/order/{$order->id}/show")->assertStatus(200);
        $this->actingAs($this->makeRole('admin'))->get("/order/{$order->id}/show")->assertStatus(200);
    }

    public function test_hidden_roles_cannot_open_draft_order_detail(): void
    {
        $pic = $this->makeRole('pic');

        $order = Order::create([
            'no_order' => 'ORD-TEST-HIDDEN',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Order Draft Rahasia',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DRAFT,
        ]);

        foreach (['gudang', 'purchase', 'keuangan'] as $role) {
            $this->actingAs($this->makeRole($role))
                ->get("/order/{$order->id}/show")
                ->assertRedirect('/order');
        }

        $this->actingAs($pic)->get("/order/{$order->id}/show")->assertOk();
    }

    public function test_admin_and_owner_pic_for_draft_or_rejected_can_delete_order(): void
    {
        $pic = $this->makeRole('pic');
        $otherPic = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $keuangan = $this->makeRole('keuangan');
        $admin = $this->makeRole('admin');

        $draftOrder = Order::create([
            'no_order' => 'ORD-TEST-DRAFT',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Order Draft',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DRAFT,
        ]);

        $rejectedOrder = Order::create([
            'no_order' => 'ORD-TEST-REJECTED',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Order Ditolak',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_REJECTED,
        ]);

        $submittedOrder = Order::create([
            'no_order' => 'ORD-TEST-SUBMITTED',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Order Proses',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
        ]);

        // List order menampilkan tombol hapus untuk PIC pada Draft/Ditolak milik sendiri
        $picListHtml = $this->actingAs($pic)->get('/order')->assertOk()->getContent();
        $this->assertStringContainsString("openDeleteOrderModal({$draftOrder->id}", $picListHtml);
        $this->assertStringContainsString("openDeleteOrderModal({$rejectedOrder->id}", $picListHtml);
        $this->assertStringNotContainsString("openDeleteOrderModal({$submittedOrder->id}", $picListHtml);

        // PIC lain, Purchase, dan Keuangan ditolak (403)
        $this->actingAs($otherPic)->post("/order/{$draftOrder->id}/delete")->assertStatus(403);
        $this->actingAs($purchase)->post("/order/{$draftOrder->id}/delete")->assertStatus(403);
        $this->actingAs($keuangan)->post("/order/{$draftOrder->id}/delete")->assertStatus(403);

        // PIC pembuat tidak boleh menghapus order yang sudah berjalan
        $this->actingAs($pic)->post("/order/{$submittedOrder->id}/delete")->assertStatus(403);

        // PIC pembuat boleh menghapus order Draft & Ditolak miliknya sendiri
        $this->actingAs($pic)->post("/order/{$draftOrder->id}/delete")->assertRedirect('/order');
        $this->assertDatabaseMissing('orders', ['id' => $draftOrder->id]);

        $this->actingAs($pic)->post("/order/{$rejectedOrder->id}/delete")->assertRedirect('/order');
        $this->assertDatabaseMissing('orders', ['id' => $rejectedOrder->id]);

        // Admin boleh menghapus order pada status apa pun
        $this->actingAs($admin)->post("/order/{$submittedOrder->id}/delete")->assertRedirect('/order');
        $this->assertDatabaseMissing('orders', ['id' => $submittedOrder->id]);
    }

    public function test_status_history_is_created_on_store(): void
    {
        $pic = $this->makeRole('pic');
        $this->actingAs($pic)->post('/order', $this->orderPayload())->assertRedirect('/order');

        $order = Order::where('project_name', 'Maintenance AC')->firstOrFail();
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'status' => Order::STATUS_WAITING_PIC_APPROVAL,
        ]);
    }

    public function test_purchasing_sees_pending_orders_in_cek_barang_and_gudang_sees_order_list(): void
    {
        $gudang = $this->makeRole('gudang');
        $purchase = $this->makeRole('purchase');

        $pic = $this->makeRole('pic');
        $order = Order::create([
            'no_order' => 'ORD-CEK-1',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Asset Kantor',
            'project_name' => 'Server',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => 'Barang Sampai',
        ]);
        OrderItem::create([
            'order_id' => $order->id, 'section' => 'A', 'item_name' => 'Server',
            'price' => 10000, 'qty' => 1, 'total' => 10000, 'is_gudang_approved' => 0,
        ]);

        // Purchasing dan gudang sama-sama melihat order di /cek-barang (gudang hanya view-only) dan di /order.
        $this->actingAs($purchase)->get('/cek-barang')->assertOk()->assertSee('ORD-CEK-1');
        $this->actingAs($gudang)->get('/cek-barang')->assertOk()->assertSee('ORD-CEK-1');
        $this->actingAs($gudang)->get('/order')->assertSee('ORD-CEK-1');
    }

    public function test_default_tab_follows_newest_order_even_when_filter_is_terlama(): void
    {
        $admin = $this->makeRole('admin');
        $pic = $this->makeRole('pic');

        $lama = Order::create([
            'no_order' => 'ORD-TAB-1',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Order Lama',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => 'Draft',
        ]);

        $baru = Order::create([
            'no_order' => 'ORD-TAB-2',
            'tanggal_order' => '2026-08-02',
            'project_type' => 'Project',
            'project_name' => 'Order Baru',
            'request_date' => '2026-08-02',
            'ordered_by' => $pic->id,
            'status' => 'Draft',
        ]);

        // Meski diurutkan "terlama", tab aktif tetap mengikuti order terbaru.
        $response = $this->actingAs($admin)->get('/order?filter=terlama');

        $response->assertStatus(200);
        $response->assertSee($baru->no_order);
        $response->assertDontSee($lama->no_order);
    }

    public function test_gudang_read_only_view_uses_full_colspan_for_empty_items(): void
    {
        $pic = $this->makeRole('pic');
        $gudang = $this->makeRole('gudang');

        $order = Order::create([
            'no_order' => 'ORD-KOSONG-1',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Order Tanpa Item',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => 'Menunggu Gudang',
        ]);

        // Tabel item selalu memiliki 9 kolom, jadi baris kosong harus colspan 9.
        $this->actingAs($gudang)
            ->get("/order/{$order->id}/show")
            ->assertStatus(200)
            ->assertSee('colspan="9"', false);
    }

    public function test_selesai_order_cannot_be_edited_or_updated(): void
    {
        $admin = $this->makeRole('admin');
        $pic = $this->makeRole('pic');

        $order = Order::create([
            'no_order' => 'ORD-SELESAI-1',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Order Selesai',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => 'Selesai',
        ]);

        $this->actingAs($admin)
            ->get("/order/{$order->id}/edit")
            ->assertRedirect('/order')
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->post("/order/{$order->id}/update", $this->orderPayload())
            ->assertRedirect('/order')
            ->assertSessionHas('error');

        $this->assertSame('Selesai', $order->fresh()->status);
        $this->assertSame('Order Selesai', $order->fresh()->project_name);
    }

    public function test_supplier_textbox_supports_mixed_text_and_clickable_links(): void
    {
        $pic = $this->makeRole('pic');
        $mixedSupplier = "Toko Sinar Jaya\nhttps://www.tokopedia.com/sinar-jaya/pc-dell";

        $payload = $this->orderPayload([
            'items_data' => json_encode([
                [
                    'section' => 'A',
                    'item_name' => 'PC Dell OptiPlex',
                    'supplier' => $mixedSupplier,
                    'spesifikasi' => 'Intel Core i5, RAM 16GB',
                    'price' => 8500000,
                    'qty' => 1,
                    'total' => 8500000,
                ],
            ]),
        ]);

        $this->actingAs($pic)->post('/order', $payload)->assertRedirect('/order');

        $this->assertDatabaseHas('order_items', [
            'item_name' => 'PC Dell OptiPlex',
            'supplier' => $mixedSupplier,
            'supplier_id' => null,
        ]);

        $html = (string) OrderItem::supplierHtml($mixedSupplier);
        $this->assertStringContainsString('Toko Sinar Jaya', $html);
        $this->assertStringContainsString('href="https://www.tokopedia.com/sinar-jaya/pc-dell"', $html);
        $this->assertStringContainsString('target="_blank"', $html);
    }

    public function test_purchase_edit_mode_shows_tambah_item_button_while_gudang_cannot_edit(): void
    {
        $pic = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $gudang = $this->makeRole('gudang');

        $order = Order::create([
            'no_order' => 'ORD-PUR-EDIT-BTN',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Test Edit Purchase',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
        ]);

        // Purchasing dapat mengakses halaman edit penuh & melihat tombol "+ Tambah Item"
        $this->actingAs($purchase)
            ->get("/order/{$order->id}/edit")
            ->assertOk()
            ->assertSee("openModal('A')", false);

        // Gudang hanya view-only dan ditolak saat membuka halaman edit
        $this->actingAs($gudang)
            ->get("/order/{$order->id}/edit")
            ->assertRedirect('/order');

        // PIC pembuat order tetap melihat tombol "+ Tambah Item" pada order Draft
        $draftOrder = Order::create([
            'no_order' => 'ORD-PIC-EDIT-BTN',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Test Edit PIC Draft',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DRAFT,
        ]);
        $this->actingAs($pic)
            ->get("/order/{$draftOrder->id}/edit")
            ->assertOk()
            ->assertSee("openModal('A')", false);
    }

    public function test_purchase_edit_records_purchasing_history_separate_from_gudang_history(): void
    {
        $pic = $this->makeRole('pic');
        $gudang = $this->makeRole('gudang');
        $purchase = $this->makeRole('purchase');

        $order = Order::create([
            'no_order' => 'ORD-HIST-SEP',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Test History Role',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Monitor LG',
            'supplier' => 'Toko Monitor',
            'spesifikasi' => '24 inch IPS',
            'price' => 2000000,
            'qty' => 3,
            'original_qty' => 5,
            'stok_gudang' => 2,
            'total' => 6000000,
            'is_gudang_approved' => 1,
        ]);

        OrderItemHistory::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'user_id' => $gudang->id,
            'user_name' => $gudang->full_name,
            'item_name' => 'Monitor LG',
            'action' => 'penyesuaian_gudang',
            'old_qty' => 5,
            'new_qty' => 3,
            'stok_gudang' => 2,
            'old_price' => 2000000,
            'new_price' => 2000000,
            'old_total' => 10000000,
            'new_total' => 6000000,
            'note' => 'Stok di gudang ada 2 unit, disetujui beli 3 unit.',
        ]);

        // Purchasing mengedit supplier dan harga deal per item melalui endpoint item
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", [
                'supplier' => 'Toko Monitor Resmi',
                'harga_deal' => 1850000,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        // Pastikan riwayat Gudang tetap ada dan terhubung ke item yang sama
        $this->assertDatabaseHas('order_item_histories', [
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'action' => 'penyesuaian_gudang',
            'user_id' => $gudang->id,
        ]);

        // Pastikan riwayat Purchasing tercatat terpisah dengan action harga_deal_purchasing dan user Purchasing
        $this->assertDatabaseHas('order_item_histories', [
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'action' => 'harga_deal_purchasing',
            'user_id' => $purchase->id,
            'user_name' => $purchase->full_name,
            'new_price' => 1850000,
        ]);

        // Halaman detail menampilkan kedua kartu riwayat secara terpisah
        $this->actingAs($purchase)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('Riwayat Penyesuaian Stok', false)
            ->assertSee('Riwayat Perubahan &amp; Harga Real Purchasing', false)
            ->assertSee($gudang->full_name)
            ->assertSee($purchase->full_name);
    }

    public function test_order_list_notifies_changes_by_gudang_and_purchasing_until_seen(): void
    {
        $pic = $this->makeRole('pic');
        $gudang = $this->makeRole('gudang');

        $order = Order::create([
            'no_order' => 'ORD-NOTIF-1',
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Test Notif',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
        ]);

        // Belum ada perubahan: tidak ada notifikasi
        $this->actingAs($pic)->get('/order')->assertOk()->assertDontSee('notifications_active');

        OrderItemHistory::create([
            'order_id' => $order->id,
            'user_id' => $gudang->id,
            'user_name' => $gudang->full_name,
            'item_name' => 'Item X',
            'action' => 'penyesuaian_gudang',
            'old_qty' => 5,
            'new_qty' => 3,
            'stok_gudang' => 2,
        ]);

        // PIC melihat notifikasi perubahan oleh Purchasing (berdenyut saat belum dibuka)
        $this->actingAs($pic)->get('/order')->assertOk()
            ->assertSee('notifications_active')
            ->assertSee('Diubah Purchasing')
            ->assertSee('animate-pulse');

        // Semua role (termasuk Gudang view-only) tetap melihat penanda bahwa order memiliki perubahan
        $this->actingAs($gudang)->get('/order')->assertOk()
            ->assertSee('Diubah Purchasing');

        // Setelah PIC membuka detail order, badge "Diubah Purchasing" tetap tampil namun tidak lagi berdenyut (animate-pulse hilang)
        $this->actingAs($pic)->get("/order/{$order->id}/show")->assertOk();
        $this->actingAs($pic)->get('/order')->assertOk()
            ->assertSee('Diubah Purchasing')
            ->assertDontSee('animate-pulse');
    }

    public function test_pic_can_store_and_edit_order_with_custom_deliver_to_lainnya(): void
    {
        $pic = $this->makeRole('pic');

        $this->actingAs($pic)
            ->get('/order/create')
            ->assertOk()
            ->assertSee('Lainnya')
            ->assertDontSee('deliverToOtherInput', false);

        $this->actingAs($pic)
            ->post('/order', $this->orderPayload([
                'deliver_to' => 'Lainnya',
                'action' => 'draft',
            ]))
            ->assertRedirect('/order');

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('Lainnya', $order->deliver_to);

        $this->actingAs($pic)
            ->get("/order/{$order->id}/edit")
            ->assertOk()
            ->assertSee('value="Lainnya"', false);
    }

    public function test_uploaded_attachment_displays_original_name_while_stored_as_hash(): void
    {
        Storage::fake('public');
        $pic = $this->makeRole('pic');
        $file = UploadedFile::fake()->create('Penawaran_Harga_Nov.pdf', 100, 'application/pdf');

        $this->actingAs($pic)
            ->post('/order', $this->orderPayload([
                'action' => 'draft',
                'attachment' => [$file],
            ]))
            ->assertRedirect('/order');

        $order = Order::latest('id')->firstOrFail();
        $this->assertCount(1, $order->attachments);

        $entry = $order->attachments[0];
        $path = Order::attachmentPath($entry);
        $this->assertStringStartsWith('attachments/', $path);
        $this->assertStringEndsWith('.pdf', $path);
        $this->assertStringNotContainsString('Penawaran_Harga_Nov', $path);
        $this->assertSame('Penawaran_Harga_Nov.pdf', Order::attachmentName($entry));
        Storage::disk('public')->assertExists($path);

        $this->actingAs($pic)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('Penawaran_Harga_Nov.pdf');

        // Hapus lampiran via checkbox remove_attachments menggunakan path hash
        $this->actingAs($pic)
            ->post("/order/{$order->id}/update", $this->orderPayload([
                'action' => 'draft',
                'remove_attachments' => [$path],
            ]))
            ->assertRedirect("/order/{$order->id}/show");

        $this->assertSame([], $order->fresh()->attachments);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_deliver_date_cannot_be_in_the_past(): void
    {
        $pic = $this->makeRole('pic');
        $today = now()->format('Y-m-d');
        $yesterday = now()->subDay()->format('Y-m-d');
        $twoDaysAgo = now()->subDays(2)->format('Y-m-d');

        // Form create membatasi datepicker minimal hari ini.
        $this->actingAs($pic)
            ->get('/order/create')
            ->assertOk()
            ->assertSee('id="deliverDateInput"', false)
            ->assertSee('min="'.$today.'"', false);

        // Deliver date kemarin ditolak meski >= request_date.
        $this->actingAs($pic)
            ->from('/order/create')
            ->post('/order', $this->orderPayload([
                'request_date' => $twoDaysAgo,
                'deliver_date' => $yesterday,
            ]))
            ->assertRedirect('/order/create')
            ->assertSessionHasErrors('deliver_date');

        $this->assertDatabaseCount('orders', 0);

        // Deliver date hari ini atau yang akan datang diterima.
        $this->actingAs($pic)
            ->post('/order', $this->orderPayload([
                'request_date' => $today,
                'deliver_date' => $today,
            ]))
            ->assertRedirect('/order');

        $this->assertDatabaseHas('orders', [
            'deliver_date' => $today,
        ]);
    }

    public function test_create_order_rejects_past_request_date(): void
    {
        $pic = $this->makeRole('pic');
        $today = now()->timezone('Asia/Jakarta')->format('Y-m-d');
        $yesterday = now()->timezone('Asia/Jakarta')->subDay()->format('Y-m-d');

        $this->actingAs($pic)
            ->get('/order/create')
            ->assertOk()
            ->assertSee('id="requestDateInput"', false)
            ->assertSee('min="'.$today.'"', false);

        $this->actingAs($pic)
            ->from('/order/create')
            ->post('/order', $this->orderPayload([
                'request_date' => $yesterday,
                'deliver_date' => $today,
            ]))
            ->assertRedirect('/order/create')
            ->assertSessionHasErrors('request_date');

        $this->assertDatabaseCount('orders', 0);
    }
}
