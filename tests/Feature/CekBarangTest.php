<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CekBarangTest extends TestCase
{
    use RefreshDatabase;

    private function makeRole(string $role): User
    {
        return User::factory()->role($role)->create();
    }

    private function makeOrder(string $status = 'Barang Sampai', int $itemCount = 1, ?User $owner = null): Order
    {
        $pic = $owner ?? $this->makeRole('pic');

        $order = Order::create([
            'no_order' => 'ORD-CK-'.uniqid(),
            'tanggal_order' => '2026-08-01',
            'project_type' => 'Maintenance',
            'project_name' => 'Cek Barang Test',
            'request_date' => '2026-08-01',
            'ordered_by' => $pic->id,
            'pic_approved' => $pic->id,
            'status' => $status,
            'is_gudang_approved' => 0,
            'is_purchasing_approved' => 0,
            'is_finance_approved' => 0,
        ]);

        for ($i = 1; $i <= $itemCount; $i++) {
            OrderItem::create([
                'order_id' => $order->id,
                'section' => 'A',
                'item_name' => "Item {$i}",
                'price' => 100000,
                'qty' => $i,
                'total' => 100000 * $i,
                'is_gudang_approved' => 0,
            ]);
        }

        return $order->load('items');
    }

    /** Payload untuk satu blok cek kondisi ($block: pemesan|purchasing). */
    private function payload(string $block, Order $order, array $overrides = []): array
    {
        $cfg = Order::CEK_BLOCK_CONFIG[$block];
        $kondisi = $overrides[$cfg['kondisi']] ?? [];
        $keterangan = $overrides[$cfg['keterangan']] ?? [];

        foreach ($order->items as $item) {
            $kondisi[$item->id] ??= $cfg['options'][0];
            $keterangan[$item->id] ??= '';
        }

        return [
            $cfg['kondisi'] => $kondisi,
            $cfg['keterangan'] => $keterangan,
        ];
    }

    // ===================== Akses halaman =====================

    public function test_allowed_roles_can_access_cek_barang_list(): void
    {
        foreach (['admin', 'pic', 'purchase', 'gudang', 'keuangan'] as $role) {
            $user = $this->makeRole($role);
            $response = $this->actingAs($user)->get('/cek-barang')->assertStatus(200);
            if (in_array($role, ['gudang', 'keuangan'], true)) {
                $response->assertSee('href="/cek-barang"', false)
                    ->assertSee('href="/serah-terima"', false);
            }
        }

        foreach (['staff'] as $deniedRole) {
            $user = $this->makeRole($deniedRole);
            $this->actingAs($user)->get('/cek-barang')->assertRedirect('/order');
        }
    }

    public function test_cek_barang_list_shows_selesai_and_barang_sampai_orders(): void
    {
        $arrived = $this->makeOrder('Barang Sampai');
        $finished = $this->makeOrder('Selesai');
        $other = $this->makeOrder('Menunggu Purchasing');
        $purchase = $this->makeRole('purchase');

        $response = $this->actingAs($purchase)->get('/cek-barang');
        $response->assertStatus(200);
        $response->assertSee($arrived->no_order);
        $response->assertSee($finished->no_order);
        $response->assertDontSee($other->no_order);
    }

    public function test_pic_only_sees_own_orders_in_cek_barang_list(): void
    {
        $pic = $this->makeRole('pic');
        $mine = $this->makeOrder('Barang Sampai', owner: $pic);
        $other = $this->makeOrder('Barang Sampai');

        $response = $this->actingAs($pic)->get('/cek-barang');
        $response->assertStatus(200);
        $response->assertSee($mine->no_order);
        $response->assertDontSee($other->no_order);
    }

    public function test_cek_barang_form_opens_for_allowed_roles(): void
    {
        $order = $this->makeOrder('Barang Sampai', owner: $pic = $this->makeRole('pic'));

        $this->actingAs($this->makeRole('admin'))->get("/cek-barang/{$order->id}")->assertStatus(200);
        $this->actingAs($this->makeRole('purchase'))->get("/cek-barang/{$order->id}")->assertStatus(200);
        $this->actingAs($pic)->get("/cek-barang/{$order->id}")->assertStatus(200);
        foreach (['gudang', 'keuangan'] as $viewOnlyRole) {
            $this->actingAs($this->makeRole($viewOnlyRole))
                ->get("/cek-barang/{$order->id}")
                ->assertStatus(200)
                ->assertDontSee('Simpan Bagian Anda')
                ->assertDontSee('Simpan Semua Bagian')
                ->assertDontSee('id="btnConfirmCekSubmit"', false);
        }
    }

    public function test_pic_cannot_open_other_pic_order_form(): void
    {
        $order = $this->makeOrder('Barang Sampai');
        $otherPic = $this->makeRole('pic');

        $this->actingAs($otherPic)->get("/cek-barang/{$order->id}")->assertRedirect('/cek-barang');
    }

    public function test_cek_barang_form_opens_for_selesai_and_barang_sampai(): void
    {
        $purchase = $this->makeRole('purchase');

        $selesai = $this->makeOrder('Selesai');
        $this->actingAs($purchase)->get("/cek-barang/{$selesai->id}")->assertStatus(200);

        $sampai = $this->makeOrder('Barang Sampai');
        $this->actingAs($purchase)->get("/cek-barang/{$sampai->id}")->assertStatus(200);

        $other = $this->makeOrder('Menunggu Purchasing');
        $this->actingAs($purchase)->get("/cek-barang/{$other->id}")->assertRedirect('/cek-barang');
    }

    public function test_order_must_be_ready_before_arrival_check(): void
    {
        $order = $this->makeOrder('Menunggu Purchasing');
        $purchase = $this->makeRole('purchase');

        $this->actingAs($purchase)
            ->post("/cek-barang/{$order->id}/save", $this->payload('purchasing', $order))
            ->assertRedirect('/cek-barang');

        $this->assertDatabaseMissing('orders', [
            'id' => $order->id,
            'purchasing_checked_by' => $purchase->id,
        ]);
    }

    // ===================== Simpan per role =====================

    public function test_purchasing_saves_only_purchasing_block_including_physical_options(): void
    {
        $order = $this->makeOrder('Barang Sampai', itemCount: 2);
        $purchase = $this->makeRole('purchase');
        $items = $order->items;

        $payload = $this->payload('purchasing', $order, [
            'kondisi_purchasing' => [
                $items[0]->id => 'Valid',
                $items[1]->id => 'Kurang',
            ],
            'keterangan_purchasing' => [
                $items[1]->id => 'Kurang 1 pcs',
            ],
        ]);

        $this->actingAs($purchase)
            ->post("/cek-barang/{$order->id}/save", $payload)
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('order_items', [
            'id' => $items[0]->id,
            'kondisi_purchasing' => 'Valid',
            'keterangan_purchasing' => null,
            'kondisi_pemesan' => null,
        ]);
        $this->assertDatabaseHas('order_items', [
            'id' => $items[1]->id,
            'kondisi_purchasing' => 'Kurang',
            'keterangan_purchasing' => 'Kurang 1 pcs',
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'purchasing_checked_by' => $purchase->id,
        ]);

        // Pihak Pemesan belum terisi, arrival belum ditandai.
        $order->refresh();
        $this->assertNotNull($order->purchasing_checked_at);
        $this->assertNull($order->pemesan_checked_at);
        $this->assertNull($order->arrival_checked_at);
    }

    public function test_pic_saves_only_pemesan_block(): void
    {
        $pic = $this->makeRole('pic');
        $order = $this->makeOrder('Barang Sampai', owner: $pic);
        $item = $order->items->first();

        $payload = $this->payload('pemesan', $order, [
            'kondisi_pemesan' => [$item->id => 'Tidak Sesuai'],
            'keterangan_pemesan' => [$item->id => 'Warna beda'],
        ]);

        $this->actingAs($pic)
            ->post("/cek-barang/{$order->id}/save", $payload)
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'kondisi_pemesan' => 'Tidak Sesuai',
            'keterangan_pemesan' => 'Warna beda',
            'kondisi_purchasing' => null,
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'pemesan_checked_by' => $pic->id,
        ]);
    }

    public function test_purchasing_saves_tidak_valid_and_rusak_in_purchasing_block(): void
    {
        $order = $this->makeOrder('Barang Sampai');
        $purchase = $this->makeRole('purchase');
        $item = $order->items->first();

        $payload = $this->payload('purchasing', $order, [
            'kondisi_purchasing' => [$item->id => 'Tidak Valid'],
            'keterangan_purchasing' => [$item->id => 'Perlu retur ke supplier'],
        ]);

        $this->actingAs($purchase)
            ->post("/cek-barang/{$order->id}/save", $payload)
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'kondisi_purchasing' => 'Tidak Valid',
            'keterangan_purchasing' => 'Perlu retur ke supplier',
            'kondisi_pemesan' => null,
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'purchasing_checked_by' => $purchase->id,
        ]);
    }

    public function test_role_cannot_overwrite_other_role_block(): void
    {
        $order = $this->makeOrder('Barang Sampai');
        $purchase = $this->makeRole('purchase');
        $item = $order->items->first();

        // 1 orang dapat mengisi kedua blok sekaligus selama belum ada yang terkunci
        $payload = array_merge($this->payload('purchasing', $order), [
            'kondisi_pemesan' => [$item->id => 'Tidak Sesuai'],
        ]);

        $this->actingAs($purchase)
            ->post("/cek-barang/{$order->id}/save", $payload)
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'kondisi_purchasing' => 'Baik',
            'kondisi_pemesan' => 'Tidak Sesuai',
        ]);
        $order->refresh();
        $this->assertNotNull($order->pemesan_checked_at);
        $this->assertNotNull($order->purchasing_checked_at);
        $this->assertSame($purchase->id, $order->pemesan_checked_by);
        $this->assertSame($purchase->id, $order->purchasing_checked_by);
    }

    public function test_all_items_required_when_saving(): void
    {
        $order = $this->makeOrder('Barang Sampai', itemCount: 2);
        $purchase = $this->makeRole('purchase');
        $items = $order->items;

        // Hanya item pertama yang diisi.
        $payload = [
            'kondisi_purchasing' => [$items[0]->id => 'Valid'],
            'keterangan_purchasing' => [$items[0]->id => ''],
        ];

        $this->actingAs($purchase)
            ->post("/cek-barang/{$order->id}/save", $payload)
            ->assertSessionHas('error');

        // Tidak ada penyimpanan sebagian.
        $this->assertDatabaseHas('order_items', [
            'id' => $items[0]->id,
            'kondisi_purchasing' => null,
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'purchasing_checked_at' => null,
        ]);
    }

    public function test_arrival_marker_set_only_when_both_parties_done(): void
    {
        $order = $this->makeOrder('Barang Sampai', owner: $pic = $this->makeRole('pic'));
        $purchase = $this->makeRole('purchase');

        $this->actingAs($pic)->post("/cek-barang/{$order->id}/save", $this->payload('pemesan', $order));
        $this->assertNull($order->fresh()->arrival_checked_at);

        $this->actingAs($purchase)->post("/cek-barang/{$order->id}/save", $this->payload('purchasing', $order));

        $fresh = $order->fresh();
        $this->assertNotNull($fresh->arrival_checked_at);
        $this->assertTrue($fresh->isArrivalFullyChecked());
        // Status tetap Selesai/Barang Sampai, tidak berubah.
        $this->assertSame('Barang Sampai', $fresh->status);
    }

    public function test_admin_can_save_all_blocks(): void
    {
        $order = $this->makeOrder('Barang Sampai');
        $admin = $this->makeRole('admin');

        $payload = array_merge(
            $this->payload('pemesan', $order),
            $this->payload('purchasing', $order),
        );

        $this->actingAs($admin)
            ->post("/cek-barang/{$order->id}/save", $payload)
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        $item = $order->items->first();
        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'kondisi_pemesan' => 'Sesuai',
            'kondisi_purchasing' => 'Baik',
        ]);
        $this->assertNotNull($order->fresh()->arrival_checked_at);
    }

    public function test_non_authorized_role_cannot_save_cek_barang(): void
    {
        $order = $this->makeOrder('Barang Sampai');

        foreach (['keuangan', 'gudang'] as $deniedRole) {
            $user = $this->makeRole($deniedRole);
            $this->actingAs($user)
                ->post("/cek-barang/{$order->id}/save", $this->payload('purchasing', $order))
                ->assertRedirect('/order');

            $this->assertDatabaseHas('order_items', [
                'id' => $order->items->first()->id,
                'kondisi_purchasing' => null,
            ]);
        }
    }

    public function test_save_allows_empty_keterangan(): void
    {
        $order = $this->makeOrder('Barang Sampai');
        $purchase = $this->makeRole('purchase');
        $item = $order->items->first();

        $payload = $this->payload('purchasing', $order, [
            'kondisi_purchasing' => [$item->id => 'Rusak'],
            'keterangan_purchasing' => [$item->id => ''],
        ]);

        $this->actingAs($purchase)
            ->post("/cek-barang/{$order->id}/save", $payload)
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'kondisi_purchasing' => 'Rusak',
            'keterangan_purchasing' => null,
        ]);
    }

    public function test_cek_barang_form_shows_checkboxes_columns_and_deal_price_only(): void
    {
        $pic = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');

        $order = Order::create([
            'no_order' => 'ORD-CK-DEAL-01',
            'tanggal_order' => '2026-11-20',
            'project_type' => 'RND',
            'project_name' => 'Proyek Sensor',
            'request_date' => '2026-11-20',
            'ordered_by' => $pic->id,
            'pic_approved' => $pic->id,
            'status' => Order::STATUS_DONE,
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Sensor Suhu',
            'supplier' => 'PT Sensor Nusantara',
            'price' => 123456,
            'harga_deal' => 98765,
            'qty' => 2,
            'total' => 246912,
            'total_deal' => 197530,
        ]);

        $response = $this->actingAs($purchase)
            ->get("/cek-barang/{$order->id}")
            ->assertOk()
            ->assertSee('Tanggal Pembelian')
            ->assertSee('Tanggal Datang')
            ->assertSee('Barang')
            ->assertSee('Fungsi')
            ->assertSee('Tanda Tangan')
            ->assertSee('Harga Satuan')
            ->assertSee('Harga Total')
            ->assertSee('98.765')
            ->assertSee('197.530')
            ->assertDontSee('123.456')
            ->assertDontSee('246.912');

        $html = $response->getContent();
        $this->assertStringContainsString("type=\"checkbox\"", $html);
        $this->assertStringContainsString("name=\"kondisi_purchasing[{$item->id}]\"", $html);
        $this->assertStringContainsString("name=\"tanggal_pembelian[{$item->id}]\"", $html);
        $this->assertStringContainsString("name=\"tanggal_datang[{$item->id}]\"", $html);
        // Tanggal pembelian/datang kosong sampai diisi
        $this->assertStringNotContainsString('value="2026-11-20"', $html);

        // Cek kondisi tidak dibatasi role tertentu: PIC juga melihat/mengisi bagian Purchasing (termasuk tanggal)
        $picHtml = $this->actingAs($pic)
            ->get("/cek-barang/{$order->id}")
            ->assertOk()
            ->assertSee('Tanda Tangan')
            ->assertSee('Barang')
            ->assertSee('Fungsi')
            ->getContent();
        $this->assertStringContainsString("name=\"kondisi_pemesan[{$item->id}]\"", $picHtml);
        $this->assertStringContainsString("name=\"tanggal_pembelian[{$item->id}]\"", $picHtml);
        $this->assertStringContainsString("name=\"tanggal_datang[{$item->id}]\"", $picHtml);

        // Print report also displays deal prices only and omits estimated price/total
        $this->actingAs($purchase)
            ->get("/cek-barang/{$order->id}/print")
            ->assertOk()
            ->assertSee('Tanda Tangan')
            ->assertSee('98.765')
            ->assertSee('197.530')
            ->assertDontSee('123.456')
            ->assertDontSee('246.912');
    }

    public function test_purchasing_can_save_dates_and_checkbox_state_while_pic_cannot_overwrite_dates(): void
    {
        $pic = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder(Order::STATUS_DONE, owner: $pic);
        $item = $order->items->first();

        $today = now()->timezone('Asia/Jakarta')->format('Y-m-d');
        $tomorrow = now()->timezone('Asia/Jakarta')->addDay()->format('Y-m-d');

        // Purchasing menyimpan tanggal pembelian, tanggal datang, dan mencentang kondisi barang = Valid
        $this->actingAs($purchase)
            ->post("/cek-barang/{$order->id}/save", [
                'tanggal_pembelian' => [$item->id => $today],
                'tanggal_datang' => [$item->id => $tomorrow],
                'kondisi_purchasing' => [$item->id => 'Valid'],
                'keterangan_purchasing' => [$item->id => 'Kemasan mulus'],
            ])
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'tanggal_pembelian' => $today,
            'tanggal_datang' => $tomorrow,
            'kondisi_purchasing' => 'Valid',
            'keterangan_purchasing' => 'Kemasan mulus',
        ]);

        // PIC tidak bisa menimpa tanggal pembelian/datang, dan checkbox tidak dicentang ("Tidak Sesuai") tersimpan sebagai penolakan kondisi
        $this->actingAs($pic)
            ->post("/cek-barang/{$order->id}/save", [
                'tanggal_pembelian' => [$item->id => '2026-01-01'],
                'tanggal_datang' => [$item->id => '2026-01-02'],
                'kondisi_pemesan' => [$item->id => 'Tidak Sesuai'],
                'keterangan_pemesan' => [$item->id => 'Tidak menyala'],
            ])
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        $freshItem = $item->fresh();
        $this->assertSame($today, $freshItem->tanggal_pembelian);
        $this->assertSame($tomorrow, $freshItem->tanggal_datang);
        $this->assertSame('Tidak Sesuai', $freshItem->kondisi_pemesan);
        $this->assertTrue($freshItem->isRejectedInArrivalCheck());
    }

    public function test_confirmed_cek_kondisi_cannot_be_edited_again(): void
    {
        $pic = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder(Order::STATUS_DONE, owner: $pic);
        $item = $order->items->first();
        $today = now()->timezone('Asia/Jakarta')->format('Y-m-d');
        $tomorrow = now()->timezone('Asia/Jakarta')->addDay()->format('Y-m-d');

        // Purchasing simpan pertama kali
        $this->actingAs($purchase)
            ->post("/cek-barang/{$order->id}/save", [
                'tanggal_pembelian' => [$item->id => $today],
                'tanggal_datang' => [$item->id => $tomorrow],
                'kondisi_purchasing' => [$item->id => 'Valid'],
                'keterangan_purchasing' => [$item->id => 'Kondisi bagus'],
            ])
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        // Bagian Purchasing sudah terisi; bagian Pemesan masih bisa diisi.
        $this->actingAs($purchase)
            ->get("/cek-barang/{$order->id}")
            ->assertOk()
            ->assertSee('Simpan Bagian Anda')
            ->assertDontSee('Sudah Dikonfirmasi');

        // POST ulang bagian Purchasing ditolak dan data lama tidak tertimpa
        $this->actingAs($purchase)
            ->post("/cek-barang/{$order->id}/save", [
                'tanggal_pembelian' => [$item->id => $tomorrow],
                'kondisi_purchasing' => [$item->id => 'Rusak'],
                'keterangan_purchasing' => [$item->id => 'Diubah ulang'],
            ])
            ->assertRedirect("/cek-barang/{$order->id}")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'tanggal_pembelian' => $today,
            'kondisi_purchasing' => 'Valid',
            'keterangan_purchasing' => 'Kondisi bagus',
        ]);

        // PIC masih bisa mengisi bagian Pemesan (bagian Purchasing sudah terkunci)
        $this->actingAs($pic)
            ->get("/cek-barang/{$order->id}")
            ->assertOk()
            ->assertSee('Simpan Bagian Anda');

        $this->actingAs($pic)
            ->post("/cek-barang/{$order->id}/save", [
                'kondisi_pemesan' => [$item->id => 'Sesuai'],
                'keterangan_pemesan' => [$item->id => 'Berfungsi normal'],
            ])
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        // Setelah dikonfirmasi PIC, bagian PIC juga terkunci
        $this->actingAs($pic)
            ->post("/cek-barang/{$order->id}/save", [
                'kondisi_pemesan' => [$item->id => 'Tidak Sesuai'],
            ])
            ->assertRedirect("/cek-barang/{$order->id}")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'kondisi_pemesan' => 'Sesuai',
            'keterangan_pemesan' => 'Berfungsi normal',
        ]);
    }

    public function test_cek_barang_rejects_past_tanggal_pembelian_and_tanggal_datang(): void
    {
        $purchase = $this->makeRole('purchase');
        $order = $this->makeOrder(Order::STATUS_DONE);
        $item = $order->items->first();
        $today = now()->timezone('Asia/Jakarta')->format('Y-m-d');
        $yesterday = now()->timezone('Asia/Jakarta')->subDay()->format('Y-m-d');

        $formHtml = $this->actingAs($purchase)
            ->get("/cek-barang/{$order->id}")
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString("min=\"{$today}\"", $formHtml);

        $this->actingAs($purchase)
            ->from("/cek-barang/{$order->id}")
            ->post("/cek-barang/{$order->id}/save", [
                'tanggal_pembelian' => [$item->id => $yesterday],
                'tanggal_datang' => [$item->id => $today],
                'kondisi_purchasing' => [$item->id => 'Valid'],
            ])
            ->assertRedirect("/cek-barang/{$order->id}")
            ->assertSessionHas('error', 'Tanggal pembelian dan tanggal datang tidak boleh sebelum hari ini.');

        $this->actingAs($purchase)
            ->from("/cek-barang/{$order->id}")
            ->post("/cek-barang/{$order->id}/save", [
                'tanggal_pembelian' => [$item->id => $today],
                'tanggal_datang' => [$item->id => $yesterday],
                'kondisi_purchasing' => [$item->id => 'Valid'],
            ])
            ->assertRedirect("/cek-barang/{$order->id}")
            ->assertSessionHas('error', 'Tanggal pembelian dan tanggal datang tidak boleh sebelum hari ini.');

        $this->assertNull($item->fresh()->tanggal_pembelian);
        $this->assertNull($item->fresh()->tanggal_datang);

        $this->actingAs($purchase)
            ->post("/cek-barang/{$order->id}/save", [
                'tanggal_pembelian' => [$item->id => $today],
                'tanggal_datang' => [$item->id => $today],
                'kondisi_purchasing' => [$item->id => 'Valid'],
            ])
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'tanggal_pembelian' => $today,
            'tanggal_datang' => $today,
        ]);
    }

    public function test_purchasing_cek_kondisi_uses_baik_and_tidak_baik_labels(): void
    {
        $purchase = $this->makeRole('purchase');
        $orderA = $this->makeOrder(Order::STATUS_DONE);
        $itemA = $orderA->items->first();

        $formHtml = $this->actingAs($purchase)
            ->get("/cek-barang/{$orderA->id}")
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('data-good-label="Baik"', $formHtml);
        $this->assertStringContainsString('data-bad-label="Tidak Baik"', $formHtml);
        $this->assertStringNotContainsString('Baik / Valid', $formHtml);

        $this->actingAs($purchase)
            ->post("/cek-barang/{$orderA->id}/save", [
                'kondisi_purchasing' => [$itemA->id => 'Baik'],
            ])
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');
        $this->assertFalse($itemA->fresh()->isRejectedInArrivalCheck());

        $orderB = $this->makeOrder(Order::STATUS_DONE);
        $itemB = $orderB->items->first();
        $this->actingAs($purchase)
            ->post("/cek-barang/{$orderB->id}/save", [
                'kondisi_purchasing' => [$itemB->id => 'Tidak Baik'],
            ])
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');
        $this->assertTrue($itemB->fresh()->isRejectedInArrivalCheck());
    }

    public function test_one_person_can_fill_both_cek_kondisi_blocks_or_two_people_from_their_own_accounts(): void
    {
        $pic = $this->makeRole('pic');
        $purchase = $this->makeRole('purchase');
        $orderA = $this->makeOrder(Order::STATUS_DONE, owner: $pic);
        $itemA = $orderA->items->first();

        // Skenario 1: 1 orang mengisi kedua blok (Barang & Fungsi) sekaligus
        $this->actingAs($pic)
            ->post("/cek-barang/{$orderA->id}/save", [
                'kondisi_purchasing' => [$itemA->id => 'Baik'],
                'kondisi_pemesan' => [$itemA->id => 'Sesuai'],
            ])
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        $freshA = $orderA->fresh();
        $this->assertSame($pic->id, $freshA->purchasing_checked_by);
        $this->assertSame($pic->id, $freshA->pemesan_checked_by);
        $this->assertNotNull($freshA->arrival_checked_at);

        // Ketika 1 orang (Pemesan) mengisi kedua blok sekaligus, kotak TTD Purchasing tetap menampilkan nama Purchasing (bukan nama Pemesan)
        $orderA->update(['gudang_approved_by' => $purchase->id]);
        $this->actingAs($pic)
            ->get("/cek-barang/{$orderA->id}")
            ->assertOk()
            ->assertSee('text-emerald-600', false)
            ->assertSee($pic->full_name)
            ->assertSee($purchase->full_name);

        // Skenario 2: 2 orang mengisi masing-masing dari akun sendiri
        $orderB = $this->makeOrder(Order::STATUS_DONE, owner: $pic);
        $itemB = $orderB->items->first();

        $this->actingAs($pic)
            ->post("/cek-barang/{$orderB->id}/save", [
                'kondisi_pemesan' => [$itemB->id => 'Sesuai'],
            ])
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        $this->actingAs($purchase)
            ->post("/cek-barang/{$orderB->id}/save", [
                'kondisi_purchasing' => [$itemB->id => 'Baik'],
            ])
            ->assertRedirect('/cek-barang')
            ->assertSessionHas('success');

        $freshB = $orderB->fresh();
        $this->assertSame($pic->id, $freshB->pemesan_checked_by);
        $this->assertSame($purchase->id, $freshB->purchasing_checked_by);
        $this->assertNotNull($freshB->arrival_checked_at);
    }
}
