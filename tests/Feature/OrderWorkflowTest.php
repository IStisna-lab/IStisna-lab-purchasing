<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemHistory;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function makeRole(string $role): User
    {
        return User::factory()->role($role)->create();
    }

    private function makeOrder(string $status = Order::STATUS_WAITING_PURCHASING, int $itemCount = 1, ?User $owner = null): Order
    {
        $pic = $owner ?? $this->makeRole('pic');

        $order = Order::create([
            'no_order' => 'ORD-WF-'.uniqid(),
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Workflow Test',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'status' => $status,
            'is_gudang_approved' => 0,
            'is_purchasing_approved' => 0,
            'is_finance_approved' => 0,
        ]);

        for ($i = 0; $i < $itemCount; $i++) {
            OrderItem::create([
                'order_id' => $order->id,
                'section' => 'A',
                'item_name' => "Item {$i}",
                'price' => 100000,
                'qty' => 1,
                'total' => 100000,
                'is_gudang_approved' => 0,
            ]);
        }

        return $order;
    }

    private function orderUpdatePayload(OrderItem $item, int $qty, array $overrides = []): array
    {
        return array_merge([
            'project_type' => 'Maintenance',
            'project_name' => 'Workflow Test',
            'request_date' => now()->format('Y-m-d'),
            'deliver_date' => now()->addDays(4)->format('Y-m-d'),
            'deliver_to' => 'Bandung',
            'address' => 'Jl. Contoh No. 1',
            'pic_approved' => $item->order->ordered_by,
            'items_data' => json_encode([[
                'id' => $item->id,
                'item_name' => $item->item_name,
                'supplier' => $item->supplier,
                'spesifikasi' => $item->spesifikasi,
                'price' => (float) $item->price,
                'qty' => $qty,
            ]]),
            'action' => 'draft',
        ], $overrides);
    }

    public function test_only_purchasing_or_admin_can_approve_an_item(): void
    {
        $order = $this->makeOrder();
        $item = $order->items->first();
        $pic = $this->makeRole('pic');
        $gudang = $this->makeRole('gudang');

        $this->actingAs($pic)
            ->post("/order/{$order->id}/items/{$item->id}/gudang-approve")
            ->assertRedirect('/order');

        $this->actingAs($gudang)
            ->post("/order/{$order->id}/items/{$item->id}/gudang-approve")
            ->assertRedirect('/order');

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'is_gudang_approved' => 0,
        ]);
    }

    public function test_purchasing_approves_item_within_correct_status(): void
    {
        $order = $this->makeOrder();
        $item = $order->items->first();
        $purchase = $this->makeRole('purchase');

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$item->id}/gudang-approve", [], ['Accept' => 'application/json'])
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'is_gudang_approved' => 1,
            'gudang_approved_by' => $purchase->id,
        ]);
    }

    public function test_purchasing_can_approve_with_partial_stock_adjustment_and_record_history(): void
    {
        $order = $this->makeOrder();
        $item = $order->items->first();
        $item->update(['qty' => 5, 'total' => 5 * $item->price]);
        $purchase = $this->makeRole('purchase');

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$item->id}/gudang-approve", [
                'qty' => 3,
                'stok_gudang' => 2,
                'note' => 'Stok di gudang ada 2 unit, kebutuhan beli disesuaikan 3 unit.',
            ], ['Accept' => 'application/json'])
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'original_qty' => 5,
            'qty' => 3,
            'stok_gudang' => 2,
            'is_gudang_approved' => 1,
            'gudang_approved_by' => $purchase->id,
        ]);

        $this->assertDatabaseHas('order_item_histories', [
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'old_qty' => 5,
            'new_qty' => 3,
            'stok_gudang' => 2,
            'user_id' => $purchase->id,
        ]);
    }

    public function test_purchasing_can_approve_qty_or_stock_above_original_qty(): void
    {
        $order = $this->makeOrder();
        $item = $order->items->first();
        $item->update(['qty' => 5, 'original_qty' => 5, 'total' => 5 * $item->price]);
        $purchase = $this->makeRole('purchase');

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$item->id}/gudang-approve", [
                'qty' => 7,
                'stok_gudang' => 6,
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'is_gudang_approved' => 1,
            'original_qty' => 5,
            'qty' => 7,
            'stok_gudang' => 6,
        ]);
    }

    public function test_history_edit_stok_is_visible_on_item_detail_after_edit(): void
    {
        config(['features.gudang_edit_item' => true]);

        $order = $this->makeOrder();
        $item = $order->items->first();
        $item->update(['qty' => 5]);
        $purchase = $this->makeRole('purchase');

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$item->id}/gudang-edit", [
                'qty' => 3,
                'stok_gudang' => 2,
                'spesifikasi' => 'Revisi spesifikasi',
                'note' => 'QTY disesuaikan dengan stok gudang',
            ], ['Accept' => 'application/json'])
            ->assertJson(['success' => true]);

        // Riwayat harus ikut terkirim ke JS (item.histories) di halaman detail.
        $this->actingAs($purchase)
            ->get("/order/{$order->id}/show")
            ->assertStatus(200)
            ->assertSee('QTY disesuaikan dengan stok gudang')
            ->assertSee('Edit Item');

        // Halaman edit juga memuat riwayat agar card detail item tetap menampilkannya.
        $admin = $this->makeRole('admin');
        $this->actingAs($admin)
            ->get("/order/{$order->id}/edit")
            ->assertStatus(200)
            ->assertSee('QTY disesuaikan dengan stok gudang');
    }

    public function test_order_level_history_stays_visible_after_item_is_recreated(): void
    {
        $order = $this->makeOrder();
        $purchase = $this->makeRole('purchase');

        // Simulasi item yang sudah dibuat ulang oleh update order:
        // order_item_id menjadi NULL, tetapi riwayat tidak boleh hilang dari UI.
        OrderItemHistory::create([
            'order_id' => $order->id,
            'order_item_id' => null,
            'user_id' => $purchase->id,
            'user_name' => $purchase->full_name,
            'item_name' => 'Item Lama',
            'action' => 'edit_gudang',
            'old_qty' => 3,
            'new_qty' => 1,
            'stok_gudang' => 2,
            'note' => 'Riwayat lama tetap terlihat',
        ]);

        $this->actingAs($purchase)
            ->get("/order/{$order->id}/show")
            ->assertStatus(200)
            ->assertSee('Riwayat Penyesuaian Stok')
            ->assertSee('Item Lama')
            ->assertSee('Riwayat lama tetap terlihat');
    }

    public function test_purchasing_can_edit_item_and_record_history(): void
    {
        config(['features.gudang_edit_item' => true]);

        $order = $this->makeOrder();
        $item = $order->items->first();
        $item->update(['qty' => 5]);
        $purchase = $this->makeRole('purchase');

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$item->id}/gudang-edit", [
                'qty' => 3,
                'stok_gudang' => 2,
                'spesifikasi' => 'Revisi spesifikasi RAM 16GB',
                'note' => 'Spesifikasi disesuaikan dengan stok yang ada',
            ], ['Accept' => 'application/json'])
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'qty' => 3,
            'stok_gudang' => 2,
            'spesifikasi' => 'Revisi spesifikasi RAM 16GB',
        ]);

        $this->assertDatabaseHas('order_item_histories', [
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'action' => 'edit_gudang',
            'old_qty' => 5,
            'new_qty' => 3,
            'stok_gudang' => 2,
            'note' => 'Spesifikasi disesuaikan dengan stok yang ada',
        ]);
    }

    public function test_purchasing_reject_requires_reason(): void
    {
        $order = $this->makeOrder();
        $item = $order->items->first();
        $purchase = $this->makeRole('purchase');

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$item->id}/gudang-reject", [], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_purchasing_cannot_reject_item_directly_without_reason(): void
    {
        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, 2);
        $item = $order->items->first();
        $purchase = $this->makeRole('purchase');

        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/gudang-reject", [
                'reject_type' => 'direct',
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'is_gudang_approved' => 0,
        ]);
    }

    public function test_full_approval_chain_leads_to_selesai(): void
    {
        $pic = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $keuangan = $this->makeRole('keuangan');

        $order = $this->makeOrder(Order::STATUS_DRAFT, 1, $pic);
        $order->update(['pic_approved' => $pic->id]);
        $item = $order->items->first();

        // 1. PIC kirim ke PIC Approval (belum langsung ke Purchasing)
        $this->actingAs($pic)
            ->post("/order/{$order->id}/submit-to-gudang")
            ->assertRedirect('/order');
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_WAITING_PIC_APPROVAL]);

        // 2. PIC Approved menyetujui, lalu lanjut ke Purchasing
        $this->actingAs($pic)
            ->post("/order/{$order->id}/pic-approve")
            ->assertRedirect('/order');
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_WAITING_PURCHASING]);

        // 3. Purchasing cek stok & approve item, isi harga deal, lalu setuju & kirim ke Keuangan
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$item->id}/gudang-approve", [], ['Accept' => 'application/json'])
            ->assertJson(['success' => true]);
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", ['harga_deal' => 95000])
            ->assertOk();
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect();
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'is_purchasing_approved' => 1,
            'status' => Order::STATUS_WAITING_FINANCE,
        ]);

        // 4. Keuangan approve -> langsung Selesai & siap Cek Kondisi Barang (tanpa kembali ke Purchasing Final)
        $this->actingAs($keuangan)
            ->post("/order/{$order->id}/approve-finance")
            ->assertRedirect();
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'is_finance_approved' => 1,
            'status' => Order::STATUS_DONE,
        ]);

        // Tanda & shortcut langsung ke Cek Kondisi muncul di /order dan /order/{id}/show
        $this->actingAs($purchase)
            ->get('/order')
            ->assertOk()
            ->assertSee('Siap Cek Kondisi')
            ->assertSee("/cek-barang/{$order->id}");

        $this->actingAs($purchase)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('Cek Kondisi Barang')
            ->assertSee('Lanjut ke Cek Kondisi')
            ->assertSee("/cek-barang/{$order->id}");
    }

    public function test_approve_purchasing_moves_rejected_items_to_rejection_table(): void
    {
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder(itemCount: 2);
        $items = $order->items;

        // one approved (with harga_deal), one rejected
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$items[0]->id}/gudang-approve", [], ['Accept' => 'application/json'])
            ->assertJson(['success' => true]);
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$items[0]->id}/harga-deal", ['harga_deal' => 90000])
            ->assertOk();

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$items[1]->id}/gudang-reject", ['alasan' => 'Stok kosong'], ['Accept' => 'application/json'])
            ->assertJson(['success' => true]);

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect();

        // rejected item moved to rejections and deleted from items
        $this->assertDatabaseHas('order_item_rejections', [
            'order_id' => $order->id,
            'item_name' => 'Item 1',
            'alasan' => 'Stok kosong',
        ]);
        $this->assertDatabaseMissing('order_items', ['id' => $items[1]->id]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_WAITING_FINANCE]);
    }

    public function test_rejecting_all_items_rejects_order_automatically(): void
    {
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder(itemCount: 2);
        $items = $order->items;

        // Item pertama ditolak: order masih menunggu item lain dicek.
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$items[0]->id}/gudang-reject", ['alasan' => 'Stok kosong'], ['Accept' => 'application/json'])
            ->assertJson(['success' => true])
            ->assertJsonMissingPath('order_rejected');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
            'is_purchasing_approved' => 0,
        ]);

        // Item terakhir ditolak: order langsung ditutup sebagai Ditolak.
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$items[1]->id}/gudang-reject", ['alasan' => 'Stok kosong'], ['Accept' => 'application/json'])
            ->assertJson(['success' => true, 'order_rejected' => true]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => Order::STATUS_REJECTED,
            'is_purchasing_approved' => 2,
            'grand_total' => 0,
        ]);
        $this->assertDatabaseCount('order_item_rejections', 2);
        $this->assertSame(0, OrderItem::where('order_id', $order->id)->count());

        // Daftar order tidak lagi menampilkan centang hijau tahap selesai.
        $this->actingAs($purchase)->get('/order')
            ->assertOk()
            ->assertSee(Order::STATUS_REJECTED)
            ->assertDontSee('check_circle');
    }

    public function test_rejecting_one_of_two_items_keeps_order_in_purchasing(): void
    {
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder(itemCount: 2);
        $items = $order->items;

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$items[0]->id}/gudang-reject", ['alasan' => 'Stok kosong'], ['Accept' => 'application/json'])
            ->assertJson(['success' => true])
            ->assertJsonMissingPath('order_rejected');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
            'is_purchasing_approved' => 0,
        ]);
        // Item yang ditolak belum dipindahkan ke tabel penolakan selama masih ada
        // item lain yang belum diputuskan.
        $this->assertDatabaseHas('order_items', ['id' => $items[0]->id, 'is_gudang_approved' => 2]);
        $this->assertDatabaseCount('order_item_rejections', 0);
    }

    public function test_finance_sees_rejected_item_reason_after_send_to_finance(): void
    {
        $pic = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $keuangan = $this->makeRole('keuangan');

        $order = $this->makeOrder('Draft', itemCount: 2, owner: $pic);
        $order->update(['pic_approved' => $pic->id]);
        $items = $order->items;

        // PIC kirim ke PIC Approval, lalu PIC Approved setuju
        $this->actingAs($pic)->post("/order/{$order->id}/submit-to-gudang")->assertRedirect('/order');
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_WAITING_PIC_APPROVAL]);
        $this->actingAs($pic)->post("/order/{$order->id}/pic-approve")->assertRedirect('/order');
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_WAITING_PURCHASING]);

        // Purchasing setujui item 1 + harga deal, tolak item 2, lalu setujui & kirim ke Keuangan
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$items[0]->id}/gudang-approve", [], ['Accept' => 'application/json'])
            ->assertJson(['success' => true]);
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$items[0]->id}/harga-deal", ['harga_deal' => 90000])
            ->assertOk();
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/items/{$items[1]->id}/gudang-reject", ['alasan' => 'Stok kosong'], ['Accept' => 'application/json'])
            ->assertJson(['success' => true]);
        $this->actingAs($purchase)->post("/order/{$order->id}/approve-purchasing")->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'Menunggu Keuangan']);

        // Keuangan melihat detail order: item ditolak beserta alasannya tampil
        $resp = $this->actingAs($keuangan)->get("/order/{$order->id}/show");
        $resp->assertOk();
        $resp->assertSee('Item Ditolak');
        $resp->assertSee('Stok kosong');
    }

    public function test_only_purchase_can_approve_purchasing(): void
    {
        $order = $this->makeOrder();
        $pic = $this->makeRole('pic');
        $gudang = $this->makeRole('gudang');

        $this->actingAs($pic)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect('/order');

        $this->actingAs($gudang)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect('/order');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_WAITING_PURCHASING]);
    }

    public function test_only_keuangan_can_approve_finance(): void
    {
        $order = $this->makeOrder('Menunggu Keuangan');
        $purchase = $this->makeRole('purchase');

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/approve-finance")
            ->assertRedirect('/order');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'Menunggu Keuangan']);
    }

    public function test_purchasing_cannot_approve_when_items_pending(): void
    {
        $purchase = $this->makeRole('purchase');
        $gudang = $this->makeRole('gudang');
        $order = $this->makeOrder(itemCount: 2);

        $this->actingAs($gudang)
            ->post("/order/{$order->id}/finish-gudang")
            ->assertRedirect('/order');

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_WAITING_PURCHASING]);
    }

    public function test_pic_can_submit_a_draft_order_to_purchasing(): void
    {
        $pic = $this->makeRole('pic');
        $order = $this->makeOrder('Draft', owner: $pic);
        $order->update(['pic_approved' => $pic->id]);

        $this->actingAs($pic)
            ->post("/order/{$order->id}/submit-to-gudang")
            ->assertRedirect('/order');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_WAITING_PIC_APPROVAL]);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'status' => Order::STATUS_WAITING_PIC_APPROVAL,
        ]);
    }

    public function test_only_pic_or_admin_can_submit_to_gudang(): void
    {
        $pic = $this->makeRole('pic');
        $gudang = $this->makeRole('gudang');
        $order = $this->makeOrder('Draft', owner: $pic);

        // gudang denied
        $this->actingAs($gudang)
            ->post("/order/{$order->id}/submit-to-gudang")
            ->assertRedirect('/order');
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'Draft']);
    }

    public function test_pic_cannot_submit_another_users_order_to_gudang(): void
    {
        $owner = $this->makeRole('pic');
        $other = $this->makeRole('pic');
        $order = $this->makeOrder('Draft', owner: $owner);

        $this->actingAs($other)
            ->post("/order/{$order->id}/submit-to-gudang")
            ->assertRedirect('/order');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'Draft']);
    }

    public function test_finance_cannot_approve_an_order_not_awaiting_finance(): void
    {
        $keuangan = $this->makeRole('keuangan');
        $order = $this->makeOrder('Menunggu Purchasing');

        $this->actingAs($keuangan)
            ->post("/order/{$order->id}/approve-finance")
            ->assertRedirect();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'Menunggu Purchasing']);
    }

    public function test_purchase_cannot_finalize_an_order_not_in_purchasing_status(): void
    {
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder('Menunggu Keuangan');

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'Menunggu Keuangan']);
    }

    public function test_purchase_cannot_send_non_purchasing_order_to_finance(): void
    {
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder('Menunggu Gudang');

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/send-to-finance")
            ->assertRedirect();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'Menunggu Gudang']);
    }

    public function test_purchase_cannot_send_to_finance_before_approving(): void
    {
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder('Menunggu Purchasing');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'is_purchasing_approved' => 0]);

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/send-to-finance")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'Menunggu Purchasing']);
    }

    public function test_admin_can_approve_item_in_purchasing(): void
    {
        $admin = $this->makeRole('admin');
        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, 1);
        $item = $order->items->first();

        $this->actingAs($admin)
            ->postJson("/order/{$order->id}/items/{$item->id}/gudang-approve", [
                'qty' => 1,
                'stok_gudang' => 0,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'is_gudang_approved' => 1,
            'gudang_approved_by' => $admin->id,
        ]);
    }

    public function test_purchase_can_edit_in_waiting_purchasing_but_not_draft_or_finance_and_gudang_cannot_edit(): void
    {
        $purchase = $this->makeRole('purchase');
        $gudang = $this->makeRole('gudang');
        $orderPurchasing = $this->makeOrder(Order::STATUS_WAITING_PURCHASING);
        $orderDraft = $this->makeOrder(Order::STATUS_DRAFT);
        $orderFinance = $this->makeOrder(Order::STATUS_WAITING_FINANCE);

        $this->actingAs($purchase)
            ->get("/order/{$orderPurchasing->id}/edit")
            ->assertOk();

        $this->actingAs($gudang)
            ->get("/order/{$orderPurchasing->id}/edit")
            ->assertRedirect('/order')
            ->assertSessionHas('error');

        $this->actingAs($purchase)
            ->get("/order/{$orderDraft->id}/edit")
            ->assertRedirect('/order')
            ->assertSessionHas('error');

        $this->actingAs($purchase)
            ->get("/order/{$orderFinance->id}/edit")
            ->assertRedirect('/order')
            ->assertSessionHas('error');
    }

    public function test_keuangan_can_see_orders_it_rejected_in_scope(): void
    {
        $keuangan = $this->makeRole('keuangan');
        $order = $this->makeOrder(Order::STATUS_REJECTED);
        $order->update([
            'is_finance_approved' => 2,
            'finance_note' => 'Budget tidak cukup',
        ]);

        $visibleOrders = Order::query()->visibleTo($keuangan)->pluck('id');

        $this->assertTrue($visibleOrders->contains($order->id));
    }

    public function test_purchasing_can_update_harga_deal_for_item(): void
    {
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, 1);
        $item = $order->items->first();
        $item->update(['qty' => 3]);

        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", [
                'harga_deal' => 95000,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'grand_total_deal' => 285000,
            ]);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'harga_deal' => 95000,
            'total_deal' => 285000,
            'harga_deal_by' => $purchase->id,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'grand_total_deal' => 285000,
        ]);
    }

    public function test_non_purchasing_cannot_update_harga_deal(): void
    {
        $pic = $this->makeRole('pic');
        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, 1);
        $item = $order->items->first();

        $this->actingAs($pic)
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", [
                'harga_deal' => 95000,
            ])
            ->assertStatus(403);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'harga_deal' => null,
        ]);
    }

    public function test_harga_deal_is_rejected_outside_purchasing_stages(): void
    {
        $purchase = $this->makeRole('purchase');

        foreach ([
            Order::STATUS_DRAFT,
            Order::STATUS_WAITING_GUDANG,
            Order::STATUS_WAITING_FINANCE,
            Order::STATUS_WAITING_PURCHASING_FINAL,
            Order::STATUS_DONE,
            Order::STATUS_REJECTED,
        ] as $status) {
            $order = $this->makeOrder($status);
            $item = $order->items->first();

            if ($status === Order::STATUS_WAITING_PURCHASING_FINAL) {
                $this->actingAs($purchase)
                    ->get("/order/{$order->id}/show")
                    ->assertOk()
                    ->assertSee('var canInputDeal = false;', false);
            }

            $this->actingAs($purchase)
                ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", [
                    'harga_deal' => 95000,
                ])
                ->assertStatus(422)
                ->assertJson(['success' => false]);

            $this->assertDatabaseHas('order_items', [
                'id' => $item->id,
                'harga_deal' => null,
            ]);
        }
    }

    public function test_edit_order_cannot_overwrite_harga_deal_set_by_purchasing(): void
    {
        $purchase = $this->makeRole('purchase');
        $owner = $this->makeRole('pic');
        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, 1, $owner);
        $item = $order->items->first();
        $item->update(['qty' => 2, 'total' => 200000]);

        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", ['harga_deal' => 90000])
            ->assertOk();

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'harga_deal' => 90000,
            'total_deal' => 180000,
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'grand_total_deal' => 180000,
        ]);

        // PIC mencoba menyisipkan harga deal lewat form edit order.
        $itemsData = json_encode([[
            'id' => $item->id,
            'item_name' => $item->item_name,
            'supplier' => $item->supplier,
            'spesifikasi' => $item->spesifikasi,
            'price' => 100000,
            'qty' => 2,
            'harga_deal' => 1,
        ]]);

        $admin = $this->makeRole('admin');
        $this->actingAs($admin)
            ->post("/order/{$order->id}/update", $this->orderUpdatePayload($item, 2, [
                'items_data' => $itemsData,
            ]))
            ->assertRedirect("/order/{$order->id}/show");

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'harga_deal' => 90000,
            'total_deal' => 180000,
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'grand_total_deal' => 180000,
        ]);
    }

    public function test_edit_order_resets_item_stock_check_before_resubmission(): void
    {
        $owner = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, 1, $owner);
        $item = $order->items->first();
        $item->update([
            'qty' => 3,
            'original_qty' => 5,
            'stok_gudang' => 2,
            'total' => 300000,
            'is_gudang_approved' => 1,
            'gudang_approved_by' => $purchase->id,
            'gudang_approved_at' => now(),
            'harga_deal' => 100000,
            'total_deal' => 300000,
        ]);

        $admin = $this->makeRole('admin');
        $this->actingAs($admin)
            ->post("/order/{$order->id}/update", $this->orderUpdatePayload($item, 4, [
                'action' => 'submit',
            ]))
            ->assertRedirect("/order/{$order->id}/show");

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => Order::STATUS_WAITING_PIC_APPROVAL,
        ]);

        // Setelah PIC Approval menyetujui ulang, order kembali ke Menunggu Purchasing namun item harus dicek ulang.
        $this->actingAs($admin)
            ->post("/order/{$order->id}/pic-approve")
            ->assertRedirect('/order');

        $fresh = $item->fresh();
        $this->assertEquals(4, $fresh->qty);
        $this->assertEquals(4, $fresh->original_qty);
        $this->assertEquals(0, $fresh->stok_gudang);
        $this->assertEquals(0, $fresh->is_gudang_approved);
        $this->assertNull($fresh->gudang_approved_by);
        $this->assertNull($fresh->gudang_approved_at);

        // Purchasing tidak boleh melewati pengecekan item setelah order diedit.
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
        ]);
    }

    public function test_submit_to_gudang_rolls_back_when_history_creation_fails(): void
    {
        $pic = $this->makeRole('pic');
        $order = $this->makeOrder(Order::STATUS_DRAFT, 1, $pic);
        $item = $order->items->first();

        $this->withoutExceptionHandling();
        OrderStatusHistory::creating(function () {
            throw new \RuntimeException('Simulasi gagal menyimpan riwayat.');
        });

        try {
            $this->actingAs($pic)->post("/order/{$order->id}/submit-to-gudang");
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulasi gagal menyimpan riwayat.', $e->getMessage());
        }

        // Update order, item, dan riwayat harus ikut dibatalkan bila salah satu gagal.
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => Order::STATUS_DRAFT,
            'is_gudang_approved' => 0,
        ]);
        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'is_gudang_approved' => 0,
        ]);
        $this->assertDatabaseMissing('order_status_histories', ['order_id' => $order->id]);
    }

    public function test_purchasing_can_edit_qty_and_stock_above_original_qty_and_then_approve(): void
    {
        config(['features.gudang_edit_item' => true]);

        $order = $this->makeOrder();
        $item = $order->items->first();
        $item->update(['qty' => 5, 'original_qty' => 5, 'total' => 5 * $item->price]);
        $purchase = $this->makeRole('purchase');

        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/gudang-edit", [
                'qty' => 7,
                'stok_gudang' => 5,
                'note' => 'Kebutuhan lapangan bertambah',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'qty' => 7,
            'original_qty' => 5,
            'stok_gudang' => 5,
        ]);

        $this->assertDatabaseHas('order_item_histories', [
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'action' => 'edit_gudang',
            'old_qty' => 5,
            'new_qty' => 7,
            'stok_gudang' => 5,
        ]);

        // Setelah qty dinaikkan lewat Edit Item, Purchasing harus bisa menyetujui item tsb.
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/gudang-approve", [
                'qty' => 7,
                'stok_gudang' => 5,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'qty' => 7,
            'is_gudang_approved' => 1,
        ]);
    }

    public function test_show_visibility_for_edit_button_and_purchasing_vs_gudang_controls(): void
    {
        $purchase = $this->makeRole('purchase');
        $gudang = $this->makeRole('gudang');
        $admin = $this->makeRole('admin');

        $waitingPurchasing = $this->makeOrder(Order::STATUS_WAITING_PURCHASING);
        $waitingFinance = $this->makeOrder(Order::STATUS_WAITING_FINANCE);

        $this->actingAs($purchase)
            ->get("/order/{$waitingPurchasing->id}/show")
            ->assertOk()
            ->assertDontSee("/order/{$waitingPurchasing->id}/edit")
            ->assertSee("openModal('A')", false)
            ->assertSee('id="purchasingHargaDealModal"', false)
            ->assertSee('id="dealInputItemName"', false)
            ->assertSee('id="dealInputSpesifikasi"', false)
            ->assertSee('id="dealInputSupplier"', false)
            ->assertSee('id="dealInputHarga"', false)
            ->assertSee('id="dealStokGudangInput"', false)
            ->assertSee('id="dealStokGudangInput" min="0" value="0" readonly', false)
            ->assertSee('id="dealBuyQtyInput"', false)
            ->assertDontSee('dealApproveTypeFull', false)
            ->assertDontSee('Stok Gudang Kosong (Beli Penuh)', false)
            ->assertDontSee('openApproveItemModal', false);

        $this->actingAs($purchase)
            ->get("/order/{$waitingFinance->id}/show")
            ->assertOk()
            ->assertDontSee("/order/{$waitingFinance->id}/edit");

        // Gudang view-only: tidak melihat tombol edit maupun modal approval/deal.
        $this->actingAs($gudang)
            ->get("/order/{$waitingPurchasing->id}/show")
            ->assertOk()
            ->assertDontSee("/order/{$waitingPurchasing->id}/edit")
            ->assertDontSee('id="purchasingHargaDealModal"', false)
            ->assertDontSee('openApproveItemModal', false);

        $this->actingAs($admin)
            ->get("/order/{$waitingPurchasing->id}/show")
            ->assertOk()
            ->assertSee('id="purchasingHargaDealModal"', false)
            ->assertDontSee('openApproveItemModal', false);
    }

    public function test_purchasing_harga_deal_approves_item_and_records_stock_adjustment_together(): void
    {
        $pic = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');

        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, 1, $pic);
        $item = $order->items->first();
        $item->update([
            'qty' => 5,
            'original_qty' => 5,
            'price' => 100000,
            'total' => 500000,
            'is_gudang_approved' => 0,
        ]);

        // Satu langkah via /harga-deal: edit nama/spesifikasi/supplier/qty, isi harga deal, dan otomatis setujui item.
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", [
                'item_name' => 'Kabel NYAF 2.5mm Revised',
                'spesifikasi' => 'Roll 100m Merah',
                'supplier' => 'PT Kabel Nusantara',
                'harga_deal' => 85000,
                'qty' => 3,
                'stok_gudang' => 2,
                'note' => 'Stok gudang ada 2 unit, beli 3 unit.',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'grand_total' => 300000,
                'grand_total_deal' => 255000,
            ]);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'item_name' => 'Kabel NYAF 2.5mm Revised',
            'spesifikasi' => 'Roll 100m Merah',
            'supplier' => 'PT Kabel Nusantara',
            'original_qty' => 5,
            'qty' => 3,
            'stok_gudang' => 2,
            'total' => 300000,
            'harga_deal' => 85000,
            'total_deal' => 255000,
            'is_gudang_approved' => 1,
            'gudang_approved_by' => $purchase->id,
        ]);

        $this->assertDatabaseHas('order_item_histories', [
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'action' => 'penyesuaian_gudang',
            'old_qty' => 5,
            'new_qty' => 3,
            'stok_gudang' => 2,
        ]);

        $this->assertDatabaseHas('order_item_histories', [
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'action' => 'harga_deal_purchasing',
            'new_price' => 85000,
        ]);

        // Tanpa panggil gudang-approve terpisah, Setuju & Kirim ke Keuangan langsung berhasil.
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => Order::STATUS_WAITING_FINANCE,
            'is_purchasing_approved' => 1,
        ]);
    }

    public function test_show_renders_reject_order_modal_for_purchasing_and_finance(): void
    {
        $purchase = $this->makeRole('purchase');
        $keuangan = $this->makeRole('keuangan');

        $waitingPurchasing = $this->makeOrder(Order::STATUS_WAITING_PURCHASING);
        $waitingFinance = $this->makeOrder(Order::STATUS_WAITING_FINANCE);

        $this->actingAs($purchase)
            ->get("/order/{$waitingPurchasing->id}/show")
            ->assertOk()
            ->assertSee('rejectOrderModal');

        $this->actingAs($keuangan)
            ->get("/order/{$waitingFinance->id}/show")
            ->assertOk()
            ->assertSee('rejectOrderModal')
            ->assertSee('confirmApproveFinanceModal')
            ->assertSee('openApproveFinanceModal()', false);
    }

    public function test_order_update_preserves_zero_harga_deal(): void
    {
        $purchase = $this->makeRole('purchase');
        $admin = $this->makeRole('admin');
        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING);
        $item = $order->items->first();

        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", [
                'harga_deal' => 0,
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->post("/order/{$order->id}/update", $this->orderUpdatePayload($item, 3))
            ->assertRedirect("/order/{$order->id}/show");

        $freshItem = $item->fresh();
        $freshOrder = $order->fresh();

        $this->assertNotNull($freshItem->harga_deal);
        $this->assertEquals(0.0, (float) $freshItem->harga_deal);
        $this->assertNotNull($freshItem->total_deal);
        $this->assertEquals(0.0, (float) $freshItem->total_deal);
        $this->assertNotNull($freshOrder->grand_total_deal);
        $this->assertEquals(0.0, (float) $freshOrder->grand_total_deal);
    }

    public function test_purchasing_requires_harga_deal_when_editing_item_and_before_approving(): void
    {
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING);
        $item = $order->items->first();
        $item->update(['qty' => 2, 'price' => 100000, 'total' => 200000, 'is_gudang_approved' => 1]);

        // Halaman detail menampilkan tombol edit di kolom Aksi, input supplier di modal Purchasing, serta tombol Setuju & Kirim ke Keuangan + Tolak
        $this->actingAs($purchase)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('openHargaDealModal', false)
            ->assertSee('id="dealInputSupplier"', false)
            ->assertSee('Setuju &amp; Kirim ke Keuangan', false)
            ->assertSee('Tolak');

        // 1. Edit supplier tanpa mengisi harga_deal ditolak validasi (422)
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", [
                'supplier' => 'PT Supplier Khusus',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('harga_deal');

        // 2. Purchasing tidak bisa approve / kirim ke keuangan sebelum harga deal diisi
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertSessionHas('error');
        $this->assertSame(0, (int) $order->fresh()->is_purchasing_approved);

        $order->update(['is_purchasing_approved' => 1]);
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/send-to-finance")
            ->assertSessionHas('error');
        $this->assertSame(Order::STATUS_WAITING_PURCHASING, $order->fresh()->status);

        // Reset flag approval lalu isi supplier (link) + harga_deal sekaligus
        $order->update(['is_purchasing_approved' => 0]);
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", [
                'supplier' => 'https://tokopedia.com/produk-abc',
                'harga_deal' => 85000,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'grand_total_deal' => 170000,
            ]);

        $afterBoth = $item->fresh();
        $this->assertSame('https://tokopedia.com/produk-abc', $afterBoth->supplier);
        $this->assertNull($afterBoth->supplier_id);
        $this->assertEquals(85000.0, (float) $afterBoth->harga_deal);
        $this->assertEquals(170000.0, (float) $afterBoth->total_deal);

        // 3. Setelah harga deal diisi, approve-purchasing langsung menyetujui dan mengirim ke Keuangan
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect();
        $this->assertSame(1, (int) $order->fresh()->is_purchasing_approved);
        $this->assertSame(Order::STATUS_WAITING_FINANCE, $order->fresh()->status);
    }

    public function test_purchasing_final_can_complete_order_without_harga_deal_block(): void
    {
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING_FINAL);

        // Pada tahap Menunggu Purchasing (Final), tombol Selesaikan Order tidak boleh terkunci class purchasing-deal-gate-btn.
        $html = $this->actingAs($purchase)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('Selesaikan Order')
            ->getContent();

        $this->assertStringNotContainsString('class="purchasing-deal-gate-btn', $html);

        // Aksi Selesaikan Order berhasil membawa status menjadi Selesai.
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect();

        $this->assertSame(Order::STATUS_DONE, $order->fresh()->status);
        $this->assertSame(1, (int) $order->fresh()->is_purchasing_approved);
    }

    public function test_purchasing_can_edit_all_item_fields_and_recalculate_order_total(): void
    {
        config(['features.gudang_edit_item' => true]);

        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, 2);
        $items = $order->items;
        $item = $items->first();
        $item->update(['qty' => 5, 'original_qty' => 5, 'price' => 100000, 'total' => 500000]);
        $otherItem = $items->last();
        $otherItem->update(['qty' => 2, 'original_qty' => 2, 'price' => 50000, 'total' => 100000]);
        $order->update(['grand_total' => 600000]);

        $purchase = $this->makeRole('purchase');

        // 1. Edit semua field dengan nama supplier toko (otomatis dibuat/diambil dari master)
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/gudang-edit", [
                'item_name' => 'Monitor LG 27 Inch',
                'supplier' => 'Toko Jaya Komputer',
                'spesifikasi' => 'IPS 144Hz HDMI',
                'price' => 2500000,
                'qty' => 3,
                'stok_gudang' => 2,
                'note' => 'Koreksi nama, supplier, harga, dan stok gudang',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $freshItem = $item->fresh();
        $this->assertSame('Monitor LG 27 Inch', $freshItem->item_name);
        $this->assertSame('Toko Jaya Komputer', $freshItem->supplier);
        $this->assertNotNull($freshItem->supplier_id);
        $this->assertSame('IPS 144Hz HDMI', $freshItem->spesifikasi);
        $this->assertEquals(2500000.0, (float) $freshItem->price);
        $this->assertSame(3, (int) $freshItem->qty);
        $this->assertSame(2, (int) $freshItem->stok_gudang);
        $this->assertEquals(7500000.0, (float) $freshItem->total);

        // grand_total order ikut dihitung ulang (7.500.000 + 100.000)
        $this->assertEquals(7600000.0, (float) $order->fresh()->grand_total);

        $this->assertDatabaseHas('order_item_histories', [
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'item_name' => 'Monitor LG 27 Inch',
            'action' => 'edit_gudang',
            'old_qty' => 5,
            'new_qty' => 3,
            'stok_gudang' => 2,
            'old_price' => 100000,
            'new_price' => 2500000,
            'old_total' => 500000,
            'new_total' => 7500000,
        ]);

        // 2. Edit supplier menjadi link: supplier_id harus null & link tersimpan apa adanya
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/gudang-edit", [
                'item_name' => 'Monitor LG 27 Inch',
                'supplier' => 'https://www.tokopedia.com/lg-official/monitor-27',
                'spesifikasi' => 'IPS 144Hz HDMI',
                'price' => 2400000,
                'qty' => 3,
                'stok_gudang' => 2,
                'note' => 'Ganti ke link official store',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $freshAfterLink = $item->fresh();
        $this->assertSame('https://www.tokopedia.com/lg-official/monitor-27', $freshAfterLink->supplier);
        $this->assertNull($freshAfterLink->supplier_id);
        $this->assertEquals(7300000.0, (float) $order->fresh()->grand_total);
    }

    public function test_gudang_edit_item_is_disabled_by_default_in_ui_and_endpoint(): void
    {
        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING);
        $item = $order->items->first();
        $purchase = $this->makeRole('purchase');

        // UI tidak merender modal Edit Item dan flag JS bernilai false.
        $this->actingAs($purchase)
            ->get("/order/{$order->id}/show")
            ->assertStatus(200)
            ->assertDontSee('id="gudangEditItemModal"', false)
            ->assertSee('var gudangEditItemEnabled = false;', false);

        // Endpoint gudang-edit menolak permintaan saat fitur nonaktif dan item tidak berubah.
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/gudang-edit", [
                'qty' => 9,
                'stok_gudang' => 1,
                'note' => 'Seharusnya ditolak saat nonaktif',
            ])
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'qty' => 1,
            'stok_gudang' => 0,
        ]);
    }

    public function test_purchasing_can_add_item_directly_and_print_order_hides_estimasi_when_confirmed_or_for_finance(): void
    {
        $purchase = $this->makeRole('purchase');
        $keuangan = $this->makeRole('keuangan');
        $pic = $this->makeRole('pic');

        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, 1, $pic);
        $firstItem = $order->items->first();
        $this->assertNotNull($firstItem);

        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/purchasing-add", [
                'item_name' => 'Patch Cord LC-LC',
                'supplier' => 'PT Fiber Nusantara',
                'spesifikasi' => '3 Meter Singlemode',
                'price' => 75000,
                'qty' => 2,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'grand_total' => 250000,
                'grand_total_deal' => 150000,
            ]);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'item_name' => 'Patch Cord LC-LC',
            'harga_deal' => 75000,
            'total_deal' => 150000,
            'is_gudang_approved' => 1,
        ]);

        // Set harga deal item pertama agar bisa dikirim ke Keuangan
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$firstItem->id}/harga-deal", [
                'harga_deal' => 95000,
            ])
            ->assertOk();

        // Sebelum dikirim ke Keuangan: PIC dan Purchasing masih melihat Est. Harga & Sub Total Est.
        $this->actingAs($pic)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('Est. Harga')
            ->assertSee('Sub Total Est.');

        $this->actingAs($purchase)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('Est. Harga')
            ->assertSee('Sub Total Est.');

        // Sebelum maupun sesudah konfirmasi Purchasing: Harga Est. & Grand Total Estimasi tidak ditampilkan saat cetak
        $this->actingAs($purchase)
            ->get("/order/{$order->id}/print")
            ->assertOk()
            ->assertDontSee('Harga Est.')
            ->assertDontSee('Grand Total Estimasi')
            ->assertSee('Harga Real');

        // Setelah Purchasing konfirmasi (dikirim ke Keuangan): Est. Harga & Sub Total Est. hilang di detail & cetak
        $this->actingAs($purchase)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect();

        $this->actingAs($keuangan)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertDontSee('Est. Harga')
            ->assertDontSee('Sub Total Est.')
            ->assertSee('Total Real');

        $this->actingAs($purchase)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertDontSee('Est. Harga')
            ->assertDontSee('Sub Total Est.');

        $this->actingAs($pic)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertDontSee('Est. Harga')
            ->assertDontSee('Sub Total Est.');

        $this->actingAs($purchase)
            ->get("/order/{$order->id}/print")
            ->assertOk()
            ->assertDontSee('Harga Est.')
            ->assertDontSee('Grand Total Estimasi')
            ->assertSee('Grand Total Harga Real');

        // Keuangan: Harga Est. & Grand Total Estimasi disembunyikan, tanda tangan Keuangan tampil
        $this->actingAs($keuangan)
            ->get("/order/{$order->id}/print")
            ->assertOk()
            ->assertDontSee('Harga Est.')
            ->assertDontSee('Grand Total Estimasi')
            ->assertSee('Grand Total Harga Real')
            ->assertSee('Keuangan')
            ->assertSee($keuangan->full_name);
    }

    public function test_purchasing_can_undo_item_approval_while_order_is_editable(): void
    {
        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING);
        $item = $order->items->first();
        $purchase = $this->makeRole('purchase');
        $gudang = $this->makeRole('gudang');

        // Setujui item melalui harga-deal
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", [
                'harga_deal' => 25000,
                'supplier' => 'Toko Jaya',
                'qty' => $item->qty,
                'stok_gudang' => 0,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'is_gudang_approved' => 1,
        ]);

        // Halaman detail menampilkan fungsi undoItemApproval
        $this->actingAs($purchase)
            ->get("/order/{$order->id}/show")
            ->assertOk()
            ->assertSee('undoItemApproval', false);

        // Gudang tidak boleh melakukan undo
        $this->actingAs($gudang)
            ->postJson("/order/{$order->id}/items/{$item->id}/undo-approve")
            ->assertStatus(403);

        // Purchasing dapat membatalkan persetujuan (Undo)
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/undo-approve")
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'is_gudang_approved' => 0,
            'gudang_approved_by' => null,
            'gudang_approved_at' => null,
        ]);

        $this->assertDatabaseHas('order_item_histories', [
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'action' => 'undo_approve',
        ]);

        // Undo ulang saat status item sudah 0 ditolak (422)
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/undo-approve")
            ->assertStatus(422);

        // Jika order sudah disetujui purchasing, undo ditolak (422)
        $item->update(['is_gudang_approved' => 1, 'gudang_approved_by' => $purchase->id]);
        $order->update(['is_purchasing_approved' => 1]);
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/undo-approve")
            ->assertStatus(422);
    }
}
