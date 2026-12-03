<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SerahTerimaTest extends TestCase
{
    use RefreshDatabase;

    private function makeRole(string $role): User
    {
        return User::factory()->role($role)->create();
    }

    private function makeOrder(
        string $status = 'Selesai',
        int $itemCount = 1,
        ?User $owner = null,
        bool $sudahCek = true
    ): Order {
        $pic = $owner ?? $this->makeRole('pic');

        $order = Order::create([
            'no_order' => 'ORD-ST-'.uniqid(),
            'tanggal_order' => '2026-10-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Serah Terima Test',
            'request_date' => '2026-10-01',
            'ordered_by' => $pic->id,
            'pic_approved' => $pic->id,
            'status' => $status,
            'is_gudang_approved' => 1,
            'is_purchasing_approved' => 1,
            'is_finance_approved' => 1,
        ]);

        for ($i = 1; $i <= $itemCount; $i++) {
            OrderItem::create([
                'order_id' => $order->id,
                'section' => 'A',
                'item_name' => "Item {$i}",
                'price' => 100000,
                'qty' => $i,
                'total' => 100000 * $i,
                'is_gudang_approved' => 1,
                'kondisi_gudang' => 'Baik',
                'kondisi_pemesan' => 'Sesuai',
            ]);
        }

        if ($sudahCek) {
            $order->update([
                'arrival_checked_by' => $this->makeRole('purchase')->id,
                'arrival_checked_at' => now()->subDay(),
            ]);
        }

        return $order;
    }

    // ===================== Akses halaman =====================

    public function test_purchasing_pic_and_admin_can_access_serah_terima_list(): void
    {
        $this->actingAs($this->makeRole('admin'))
            ->get('/serah-terima')
            ->assertStatus(200);

        $this->actingAs($this->makeRole('purchase'))
            ->get('/serah-terima')
            ->assertStatus(200);

        $this->actingAs($this->makeRole('pic'))
            ->get('/serah-terima')
            ->assertStatus(200);

        foreach (['gudang', 'keuangan'] as $viewOnlyRole) {
            $this->actingAs($this->makeRole($viewOnlyRole))
                ->get('/serah-terima')
                ->assertStatus(200)
                ->assertSee('href="/cek-barang"', false)
                ->assertSee('href="/serah-terima"', false);
        }

        foreach (['staff'] as $deniedRole) {
            $this->actingAs($this->makeRole($deniedRole))
                ->get('/serah-terima')
                ->assertRedirect('/order')
                ->assertSessionHas('error');
        }
    }

    public function test_serah_terima_list_only_shows_selesai_orders(): void
    {
        $selesai = $this->makeOrder('Selesai');
        $draft = $this->makeOrder('Draft');
        $menunggu = $this->makeOrder('Menunggu Purchasing');

        $response = $this->actingAs($this->makeRole('purchase'))->get('/serah-terima');

        $response->assertStatus(200);
        $response->assertSee($selesai->no_order);
        $response->assertDontSee($draft->no_order);
        $response->assertDontSee($menunggu->no_order);
    }

    public function test_serah_terima_list_hides_orders_not_checked_yet(): void
    {
        $siap = $this->makeOrder('Selesai', sudahCek: true);
        $belumDicek = $this->makeOrder('Selesai', sudahCek: false);

        $response = $this->actingAs($this->makeRole('purchase'))->get('/serah-terima');

        $response->assertStatus(200);
        $response->assertSee($siap->no_order);
        $response->assertDontSee($belumDicek->no_order);
    }

    public function test_pic_only_sees_own_orders_in_serah_terima_list(): void
    {
        $pic = $this->makeRole('pic');
        $milikSendiri = $this->makeOrder('Selesai', 1, $pic);
        $milikOrangLain = $this->makeOrder('Selesai', 1, $this->makeRole('pic'));

        $response = $this->actingAs($pic)->get('/serah-terima');

        $response->assertStatus(200);
        $response->assertSee($milikSendiri->no_order);
        $response->assertDontSee($milikOrangLain->no_order);
    }

    public function test_purchasing_sees_all_serah_terima_orders(): void
    {
        $picA = $this->makeRole('pic');
        $picB = $this->makeRole('pic');
        $orderA = $this->makeOrder('Selesai', 1, $picA);
        $orderB = $this->makeOrder('Selesai', 1, $picB);

        $response = $this->actingAs($this->makeRole('purchase'))->get('/serah-terima');

        $response->assertStatus(200);
        $response->assertSee($orderA->no_order);
        $response->assertSee($orderB->no_order);
    }

    public function test_serah_terima_list_can_be_searched(): void
    {
        $order = $this->makeOrder('Selesai');
        $lain = $this->makeOrder('Selesai');

        $response = $this->actingAs($this->makeRole('purchase'))
            ->get('/serah-terima?q='.$order->no_order);

        $response->assertStatus(200);
        $response->assertSee($order->no_order);
        $response->assertDontSee($lain->no_order);
    }

    // ===================== Form Berita Acara =====================

    public function test_purchasing_pic_and_admin_can_open_serah_terima_form(): void
    {
        $order = $this->makeOrder();

        foreach (['gudang', 'keuangan'] as $viewOnlyRole) {
            $this->actingAs($this->makeRole($viewOnlyRole))
                ->get("/serah-terima/{$order->id}")
                ->assertStatus(200)
                ->assertDontSee('id="btnConfirmSerahTerimaSubmit"', false)
                ->assertDontSee('Konfirmasi Serah Terima');
        }

        $this->actingAs($this->makeRole('admin'))
            ->get("/serah-terima/{$order->id}")
            ->assertStatus(200);

        $this->actingAs($this->makeRole('purchase'))
            ->get("/serah-terima/{$order->id}")
            ->assertStatus(200)
            ->assertDontSee('<select name="handed_over_by"', false)
            ->assertSee('<input type="hidden" name="handed_over_by"', false)
            ->assertSee('<select name="received_by"', false);
    }

    public function test_serah_terima_form_blocked_for_order_not_selesai(): void
    {
        $order = $this->makeOrder('Draft');

        $this->actingAs($this->makeRole('purchase'))
            ->get("/serah-terima/{$order->id}")
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('error');
    }

    public function test_serah_terima_form_blocked_when_barang_not_checked_yet(): void
    {
        $order = $this->makeOrder('Selesai', 1, null, false);

        $this->actingAs($this->makeRole('purchase'))
            ->get("/serah-terima/{$order->id}")
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('error');
    }

    public function test_pic_can_view_own_serah_terima_form_read_only_but_not_others(): void
    {
        $pic = $this->makeRole('pic');
        $ownOrder = $this->makeOrder('Selesai', 1, $pic);
        $otherOrder = $this->makeOrder('Selesai', 1, $this->makeRole('pic'));

        $this->actingAs($pic)
            ->get("/serah-terima/{$ownOrder->id}")
            ->assertStatus(200)
            ->assertSee('Cetak Berita Acara')
            ->assertSee('Menunggu Konfirmasi Purchasing')
            ->assertDontSee('Konfirmasi Serah Terima');

        $this->actingAs($pic)
            ->get("/serah-terima/{$otherOrder->id}")
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('error');
    }

    // ===================== Konfirmasi =====================

    public function test_non_authorized_roles_cannot_confirm_serah_terima(): void
    {
        $order = $this->makeOrder();
        $penyerah = $this->makeRole('purchase');
        $penerima = $this->makeRole('gudang');

        foreach (['pic', 'keuangan', 'gudang'] as $deniedRole) {
            $this->actingAs($this->makeRole($deniedRole))
                ->post("/serah-terima/{$order->id}/konfirmasi", [
                    'handed_over_by' => $penyerah->id,
                    'received_by' => $penerima->id,
                ])
                ->assertRedirect('/order')
                ->assertSessionHas('error');
        }

        $this->assertNull($order->fresh()->handed_over_at);
    }

    public function test_purchasing_can_confirm_serah_terima_and_records_signatories(): void
    {
        $order = $this->makeOrder();
        $penyerah = $this->makeRole('purchase');
        $penerima = $this->makeRole('gudang');

        $this->actingAs($penyerah)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $penerima->id,
            ])
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'handed_over_by' => $penyerah->id,
            'received_by' => $penerima->id,
            'status' => 'Selesai',
        ]);

        $this->assertNotNull($order->fresh()->handed_over_at);
        $this->assertTrue($order->fresh()->isHandedOver());
    }

    public function test_pic_cannot_confirm_serah_terima_even_for_own_order(): void
    {
        $pic = $this->makeRole('pic');
        $order = $this->makeOrder('Selesai', 1, $pic);
        $penyerah = $this->makeRole('purchase');

        $this->actingAs($pic)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $pic->id,
            ])
            ->assertRedirect('/order')
            ->assertSessionHas('error');

        $this->assertNull($order->fresh()->handed_over_at);
    }

    public function test_konfirmasi_requires_signatory_fields(): void
    {
        $order = $this->makeOrder();

        $this->actingAs($this->makeRole('purchase'))
            ->post("/serah-terima/{$order->id}/konfirmasi", [])
            ->assertSessionHasErrors(['handed_over_by', 'received_by']);

        $this->assertNull($order->fresh()->handed_over_at);
    }

    public function test_konfirmasi_rejects_unknown_employee(): void
    {
        $order = $this->makeOrder();
        $penerima = $this->makeRole('purchase');

        $this->actingAs($penerima)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => 'EMP-TIDAK-ADA',
                'received_by' => $penerima->id,
            ])
            ->assertSessionHasErrors('handed_over_by');

        $this->assertNull($order->fresh()->handed_over_at);
    }

    public function test_konfirmasi_accepts_employee_with_staff_role_as_signatory(): void
    {
        // Di lapangan penandatangan bisa dari role apa pun (mis. "staff"),
        // jadi role tidak boleh membatasi pemilihan penandatangan.
        $order = $this->makeOrder();
        $penyerah = $this->makeRole('staff');
        $penerima = $this->makeRole('purchase');

        $this->actingAs($penerima)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $penerima->id,
            ])
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'handed_over_by' => $penyerah->id,
            'received_by' => $penerima->id,
        ]);
    }

    public function test_konfirmasi_rejects_unknown_employee_as_receiver(): void
    {
        $order = $this->makeOrder();
        $penyerah = $this->makeRole('purchase');

        $this->actingAs($this->makeRole('purchase'))
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => 'EMP-TIDAK-ADA',
            ])
            ->assertSessionHasErrors('received_by');

        $this->assertNull($order->fresh()->handed_over_at);
    }

    public function test_konfirmasi_blocked_when_order_not_selesai(): void
    {
        $order = $this->makeOrder('Draft');
        $penyerah = $this->makeRole('purchase');
        $penerima = $this->makeRole('pic');

        $this->actingAs($penyerah)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $penerima->id,
            ])
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('error');

        $this->assertNull($order->fresh()->handed_over_at);
    }

    public function test_konfirmasi_blocked_when_barang_not_checked_yet(): void
    {
        $order = $this->makeOrder('Selesai', 1, null, false);
        $penyerah = $this->makeRole('purchase');
        $penerima = $this->makeRole('pic');

        $this->actingAs($penyerah)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $penerima->id,
            ])
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('error');

        $this->assertNull($order->fresh()->handed_over_at);
    }

    public function test_order_cannot_be_confirmed_twice(): void
    {
        $order = $this->makeOrder();
        $penyerah = $this->makeRole('purchase');
        $penerima = $this->makeRole('pic');
        $penyerahLain = $this->makeRole('purchase');

        $this->actingAs($penyerah)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $penerima->id,
            ])
            ->assertRedirect('/serah-terima');

        $this->actingAs($penyerah)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerahLain->id,
                'received_by' => $penerima->id,
            ])
            ->assertRedirect('/serah-terima')
            ->assertSessionHas('error');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'handed_over_by' => $penyerah->id,
        ]);
    }

    public function test_konfirmasi_does_not_change_order_status(): void
    {
        $order = $this->makeOrder('Selesai');
        $penyerah = $this->makeRole('purchase');
        $penerima = $this->makeRole('pic');

        $this->actingAs($penyerah)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $penerima->id,
            ])
            ->assertRedirect('/serah-terima');

        $this->assertSame('Selesai', $order->fresh()->status);
    }

    // ===================== Tampilan =====================

    public function test_confirmed_order_shows_handover_badge_in_list(): void
    {
        $order = $this->makeOrder();
        $penyerah = $this->makeRole('purchase');
        $penerima = $this->makeRole('pic');

        $this->actingAs($penyerah)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $penerima->id,
            ]);

        $this->actingAs($this->makeRole('purchase'))
            ->get('/serah-terima')
            ->assertStatus(200)
            ->assertSee('Sudah Diserahterimakan');
    }

    public function test_form_locks_signatories_to_purchasing_and_gudang(): void
    {
        $checker = $this->makeRole('purchase');
        $gudang = $this->makeRole('gudang');
        $order = $this->makeOrder();
        $order->update(['purchasing_checked_by' => $checker->id]);

        $this->actingAs($checker)
            ->get("/serah-terima/{$order->id}")
            ->assertStatus(200)
            ->assertDontSee('<select name="handed_over_by"', false)
            ->assertSee('name="handed_over_by"', false)
            ->assertSee('<select name="received_by"', false)
            ->assertSee($checker->full_name)
            ->assertSee($gudang->full_name);
    }

    public function test_received_by_dropdown_lists_gudang_users_with_branch_and_defaults_to_deliver_to(): void
    {
        $gudangBdg = User::factory()->role('gudang')->create([
            'full_name' => 'Gudang Bandung Satu',
            'company_id' => 'CM003',
            'company_name' => 'PT. Techno Multi Utama',
        ]);
        $gudangJkt = User::factory()->role('gudang')->create([
            'full_name' => 'Gudang Jakarta Satu',
            'company_id' => 'CM001',
            'company_name' => 'PT. Aman Rejeki Indonesia',
        ]);
        $nonGudang = User::factory()->role('staff')->create([
            'full_name' => 'Staff Bukan Gudang',
            'company_id' => 'CM003',
        ]);

        config(['inventory.enabled' => true]);

        $admin = $this->makeRole('admin');
        $orderJkt = $this->makeOrder();
        $orderJkt->update(['deliver_to' => 'Jakarta']);

        $htmlJkt = $this->actingAs($admin)
            ->get("/serah-terima/{$orderJkt->id}")
            ->assertStatus(200)
            ->getContent();

        $this->assertStringContainsString('<select name="received_by" id="received_by"', $htmlJkt);
        $this->assertStringContainsString('data-branch="bandung"', $htmlJkt);
        $this->assertStringContainsString('data-branch="jakarta"', $htmlJkt);
        $this->assertStringContainsString($gudangBdg->full_name, $htmlJkt);
        $this->assertStringContainsString($gudangJkt->full_name, $htmlJkt);
        $this->assertStringNotContainsString($nonGudang->full_name, $htmlJkt);
        $this->assertMatchesRegularExpression(
            '/<option\s+value="jakarta"[^>]*selected/',
            $htmlJkt
        );
        $this->assertMatchesRegularExpression(
            '/<option\s+value="' . preg_quote((string) $gudangJkt->id, '/') . '"[^>]*selected/',
            $htmlJkt
        );

        $orderBdg = $this->makeOrder();
        $orderBdg->update(['deliver_to' => 'Bandung']);

        $htmlBdg = $this->actingAs($admin)
            ->get("/serah-terima/{$orderBdg->id}")
            ->assertStatus(200)
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/<option\s+value="bandung"[^>]*selected/',
            $htmlBdg
        );
        $this->assertMatchesRegularExpression(
            '/<option\s+value="' . preg_quote((string) $gudangBdg->id, '/') . '"[^>]*selected/',
            $htmlBdg
        );
    }

    public function test_form_shows_recorded_signatories_after_confirmation(): void
    {
        $order = $this->makeOrder();
        $penyerah = $this->makeRole('purchase');
        $penerima = $this->makeRole('pic');

        $this->actingAs($penyerah)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $penyerah->id,
                'received_by' => $penerima->id,
            ]);

        $this->actingAs($this->makeRole('purchase'))
            ->get("/serah-terima/{$order->id}")
            ->assertStatus(200)
            ->assertSee('Sudah Diserahterimakan')
            ->assertSee($penyerah->full_name);
    }

    public function test_order_list_shows_selesai_badge_only_after_serah_terima_confirmed(): void
    {
        $purchase = $this->makeRole('purchase');
        $gudang = $this->makeRole('gudang');
        $order = $this->makeOrder();

        // Sebelum serah terima selesai: tidak boleh ada badge hijau "Selesai" di sebelah nomor order
        $beforeHtml = $this->actingAs($purchase)->get('/order')->assertOk()->getContent();
        $this->assertStringContainsString($order->no_order, $beforeHtml);
        $this->assertStringContainsString('Siap Serah Terima', $beforeHtml);
        $this->assertDoesNotMatchRegularExpression('/<span[^>]*>\s*<span[^>]*>task_alt<\/span>\s*Selesai\s*<\/span>/s', $beforeHtml);

        // Setelah serah terima selesai: badge hijau "Selesai" muncul di sebelah nomor order
        $this->actingAs($purchase)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $purchase->id,
                'received_by' => $gudang->id,
            ])
            ->assertRedirect('/serah-terima');

        $afterHtml = $this->actingAs($purchase)->get('/order')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<span[^>]*>\s*<span[^>]*>task_alt<\/span>\s*Selesai\s*<\/span>/s', $afterHtml);
    }

    public function test_cek_barang_and_serah_terima_lists_show_selesai_badge_only_after_serah_terima_confirmed(): void
    {
        $purchase = $this->makeRole('purchase');
        $gudang = $this->makeRole('gudang');
        $order = $this->makeOrder();

        $cekBefore = $this->actingAs($purchase)->get('/cek-barang')->assertOk()->getContent();
        $this->assertStringContainsString($order->no_order, $cekBefore);
        $this->assertDoesNotMatchRegularExpression('/<span[^>]*>\s*<span[^>]*>inventory_2<\/span>\s*Selesai\s*<\/span>/s', $cekBefore);

        $stBefore = $this->actingAs($purchase)->get('/serah-terima')->assertOk()->getContent();
        $this->assertStringContainsString($order->no_order, $stBefore);
        $this->assertDoesNotMatchRegularExpression('/<span[^>]*>\s*<span[^>]*>assignment<\/span>\s*Selesai\s*<\/span>/s', $stBefore);

        $this->actingAs($purchase)
            ->post("/serah-terima/{$order->id}/konfirmasi", [
                'handed_over_by' => $purchase->id,
                'received_by' => $gudang->id,
            ])
            ->assertRedirect('/serah-terima');

        $cekAfter = $this->actingAs($purchase)->get('/cek-barang')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<span[^>]*>\s*<span[^>]*>inventory_2<\/span>\s*Selesai\s*<\/span>/s', $cekAfter);

        $stAfter = $this->actingAs($purchase)->get('/serah-terima')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<span[^>]*>\s*<span[^>]*>assignment<\/span>\s*Selesai\s*<\/span>/s', $stAfter);
    }
}
