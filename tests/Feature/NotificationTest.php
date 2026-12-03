<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private function makeRole(string $role): User
    {
        return User::factory()->role($role)->create();
    }

    private function makeOrder(string $status = Order::STATUS_DRAFT, ?User $owner = null): Order
    {
        $pic = $owner ?? $this->makeRole('pic');

        $order = Order::create([
            'no_order' => 'ORD-NOTIF-'.uniqid(),
            'tanggal_order' => '2026-11-25',
            'project_type' => 'Project',
            'project_name' => 'Notif Project',
            'request_date' => '2026-11-25',
            'ordered_by' => $pic->id,
            'status' => $status,
            'is_gudang_approved' => 0,
            'is_purchasing_approved' => 0,
            'is_finance_approved' => 0,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Kabel LAN Cat6',
            'price' => 50000,
            'qty' => 5,
            'original_qty' => 5,
            'total' => 250000,
            'is_gudang_approved' => 0,
        ]);

        return $order;
    }

    public function test_submit_to_gudang_notifies_purchasing_and_admin_excluding_submitter(): void
    {
        $pic = $this->makeRole('pic');
        $picApprover = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $gudang = $this->makeRole('gudang');
        $admin = $this->makeRole('admin');
        $order = $this->makeOrder(Order::STATUS_DRAFT, $pic);
        $order->update(['pic_approved' => $picApprover->id]);

        $this->actingAs($pic)
            ->post("/order/{$order->id}/submit-to-gudang")
            ->assertRedirect('/order');

        $this->assertDatabaseHas('order_notifications', [
            'user_id' => $picApprover->id,
            'order_id' => $order->id,
            'type' => 'waiting_pic_approval',
        ]);
        $this->assertDatabaseMissing('order_notifications', [
            'user_id' => $purchase->id,
            'order_id' => $order->id,
        ]);
        $this->assertDatabaseMissing('order_notifications', [
            'user_id' => $gudang->id,
            'order_id' => $order->id,
        ]);
        $this->assertDatabaseMissing('order_notifications', [
            'user_id' => $pic->id,
            'order_id' => $order->id,
        ]);
    }

    public function test_workflow_chain_notifies_relevant_roles_and_owner(): void
    {
        config(['features.gudang_edit_item' => true]);

        $pic = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $keuangan = $this->makeRole('keuangan');

        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, $pic);
        $item = $order->items->first();

        // 1. Purchasing edit stok & approve item -> notif ke PIC
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/gudang-edit", [
                'qty' => 4,
                'stok_gudang' => 1,
                'note' => 'Stok gudang ada 1',
            ])
            ->assertOk();

        $this->assertDatabaseHas('order_notifications', [
            'user_id' => $pic->id,
            'order_id' => $order->id,
            'type' => 'gudang_edited',
        ]);

        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/gudang-approve", ['qty' => 4, 'stok_gudang' => 1])
            ->assertOk();

        // 2. Purchasing harga deal -> notif ke PIC
        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", ['harga_deal' => 45000])
            ->assertOk();

        $this->assertDatabaseHas('order_notifications', [
            'user_id' => $pic->id,
            'order_id' => $order->id,
            'type' => 'harga_deal',
        ]);

        // 3. Purchasing setuju & langsung kirim ke finance -> notif ke PIC & Keuangan
        $this->actingAs($purchase)->post("/order/{$order->id}/approve-purchasing")->assertRedirect();

        $this->assertDatabaseHas('order_notifications', [
            'user_id' => $keuangan->id,
            'order_id' => $order->id,
            'type' => 'waiting_finance',
        ]);
        $this->assertDatabaseHas('order_notifications', [
            'user_id' => $pic->id,
            'order_id' => $order->id,
            'type' => 'purchasing_approved',
        ]);

        // 4. Keuangan approve -> langsung order_done ke Purchasing (url Cek Kondisi) dan finance_approved ke PIC
        $this->actingAs($keuangan)->post("/order/{$order->id}/approve-finance")->assertRedirect();

        $this->assertDatabaseHas('order_notifications', [
            'user_id' => $purchase->id,
            'order_id' => $order->id,
            'type' => 'order_done',
            'url' => "/cek-barang/{$order->id}",
        ]);
        $this->assertDatabaseHas('order_notifications', [
            'user_id' => $pic->id,
            'order_id' => $order->id,
            'type' => 'finance_approved',
            'url' => "/cek-barang/{$order->id}",
        ]);
    }

    public function test_reject_purchasing_and_finance_notify_order_owner(): void
    {
        $pic = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $keuangan = $this->makeRole('keuangan');

        $order1 = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, $pic);
        $this->actingAs($purchase)
            ->post("/order/{$order1->id}/reject-purchasing", ['alasan' => 'Harga terlalu tinggi'])
            ->assertRedirect();

        $this->assertDatabaseHas('order_notifications', [
            'user_id' => $pic->id,
            'order_id' => $order1->id,
            'type' => 'order_rejected',
        ]);

        $order2 = $this->makeOrder(Order::STATUS_WAITING_FINANCE, $pic);
        $this->actingAs($keuangan)
            ->post("/order/{$order2->id}/reject-finance", ['alasan' => 'Budget belum tersedia'])
            ->assertRedirect();

        $this->assertDatabaseHas('order_notifications', [
            'user_id' => $pic->id,
            'order_id' => $order2->id,
            'type' => 'order_rejected',
        ]);
    }

    public function test_notification_endpoints_are_scoped_to_authenticated_user(): void
    {
        $userA = $this->makeRole('pic');
        $userB = $this->makeRole('gudang');

        $notifA1 = OrderNotification::create([
            'user_id' => $userA->id,
            'type' => 'order_submitted',
            'title' => 'Notif A1',
            'message' => 'Pesan A1',
            'url' => '/order',
        ]);
        $notifA2 = OrderNotification::create([
            'user_id' => $userA->id,
            'type' => 'gudang_approved',
            'title' => 'Notif A2',
            'message' => 'Pesan A2',
            'url' => '/order',
        ]);
        $notifB = OrderNotification::create([
            'user_id' => $userB->id,
            'type' => 'order_submitted',
            'title' => 'Notif B',
            'message' => 'Pesan B',
            'url' => '/order',
        ]);

        // GET /notifications hanya mengembalikan milik userA
        $this->actingAs($userA)
            ->getJson('/notifications')
            ->assertOk()
            ->assertJson([
                'unread_count' => 2,
                'latest_id' => $notifA2->id,
            ])
            ->assertJsonCount(2, 'items')
            ->assertJsonMissing(['title' => 'Notif B']);

        // User A tidak bisa menandai baca notifikasi milik User B
        $this->actingAs($userA)
            ->postJson("/notifications/{$notifB->id}/read")
            ->assertOk()
            ->assertJson(['unread_count' => 2]);
        $this->assertNull($notifB->fresh()->read_at);

        // User A menandai satu notifikasinya sendiri sebagai terbaca
        $this->actingAs($userA)
            ->postJson("/notifications/{$notifA1->id}/read")
            ->assertOk()
            ->assertJson([
                'success' => true,
                'unread_count' => 1,
            ]);
        $this->assertNotNull($notifA1->fresh()->read_at);

        // User A menandai semua terbaca (tidak memengaruhi milik User B)
        $this->actingAs($userA)
            ->postJson('/notifications/read-all')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'unread_count' => 0,
            ]);
        $this->assertNotNull($notifA2->fresh()->read_at);
        $this->assertNull($notifB->fresh()->read_at);
    }

    public function test_viewing_order_marks_its_notifications_read_and_deleting_order_cleans_up(): void
    {
        $pic = $this->makeRole('pic');
        $admin = $this->makeRole('admin');
        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, $pic);

        $notif = OrderNotification::create([
            'user_id' => $pic->id,
            'order_id' => $order->id,
            'type' => 'gudang_approved',
            'title' => 'Lolos Gudang',
            'message' => 'Siap diproses',
            'url' => "/order/{$order->id}/show",
        ]);

        // Membuka detail order langsung menandai notifikasi order tsb sebagai terbaca
        $this->actingAs($pic)
            ->get("/order/{$order->id}/show")
            ->assertOk();

        $this->assertNotNull($notif->fresh()->read_at);

        // Menghapus order ikut membersihkan notifikasinya
        $this->actingAs($admin)
            ->post("/order/{$order->id}/delete")
            ->assertRedirect('/order');

        $this->assertDatabaseMissing('order_notifications', ['id' => $notif->id]);
    }

    public function test_admin_owner_does_not_receive_duplicate_notifications_on_approve_purchasing_and_approve_finance(): void
    {
        $admin = $this->makeRole('admin');
        $purchase = $this->makeRole('purchase');
        $keuangan = $this->makeRole('keuangan');

        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, $admin);
        $item = $order->items->first();
        $item->update(['is_gudang_approved' => 1, 'harga_deal' => 50000, 'total_deal' => 250000]);

        $this->actingAs($purchase)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect();

        $this->assertSame(1, OrderNotification::where('user_id', $admin->id)->where('order_id', $order->id)->count());

        $this->actingAs($keuangan)
            ->post("/order/{$order->id}/approve-finance")
            ->assertRedirect();

        $this->assertSame(2, OrderNotification::where('user_id', $admin->id)->where('order_id', $order->id)->count());
    }

    public function test_purchasing_edit_order_notifies_owner(): void
    {
        $pic = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder(Order::STATUS_WAITING_PURCHASING, $pic);
        $item = $order->items->first();

        $this->actingAs($purchase)
            ->postJson("/order/{$order->id}/items/{$item->id}/harga-deal", [
                'supplier' => 'PT Supplier Baru Notif',
                'harga_deal' => 45000,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('order_notifications', [
            'user_id' => $pic->id,
            'order_id' => $order->id,
            'type' => 'harga_deal',
        ]);
    }
}
