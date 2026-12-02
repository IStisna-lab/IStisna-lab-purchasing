<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Database\Seeders\UserRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    private function makeRole(string $role): User
    {
        return User::factory()->role($role)->create();
    }

    public function test_admin_can_update_role_and_clears_pic_dropdown_cache(): void
    {
        $admin = $this->makeRole('admin');
        $target = $this->makeRole('pic');

        Cache::put(User::PIC_DROPDOWN_CACHE_KEY, 'cached', 3600);

        $this->actingAs($admin)
            ->post("/user/{$target->id}/update", ['role' => 'keuangan'])
            ->assertRedirect();

        $this->assertDatabaseHas('user_roles', ['user_id' => $target->id, 'role' => 'keuangan']);
        $this->assertDatabaseMissing('user_roles', ['user_id' => $target->id, 'role' => 'pic']);
        $this->assertNull(Cache::get(User::PIC_DROPDOWN_CACHE_KEY), 'Update role harus mengosongkan cache dropdown PIC.');
    }

    public function test_role_update_clears_signatory_dropdown_cache(): void
    {
        $admin = $this->makeRole('admin');
        $target = $this->makeRole('pic');

        Cache::put(User::SIGNATORY_CACHE_KEY, 'cached', 3600);

        $this->actingAs($admin)
            ->post("/user/{$target->id}/update", ['role' => 'gudang'])
            ->assertRedirect();

        $this->assertNull(Cache::get(User::SIGNATORY_CACHE_KEY), 'Update role harus mengosongkan cache dropdown penandatangan.');
    }

    public function test_only_admin_can_update_a_user_role(): void
    {
        $pic = $this->makeRole('pic');
        $target = $this->makeRole('pic');

        $this->actingAs($pic)
            ->post("/user/{$target->id}/update", ['role' => 'admin'])
            ->assertStatus(403);

        $this->assertDatabaseHas('user_roles', ['user_id' => $target->id, 'role' => 'pic']);
    }

    public function test_admin_can_add_user_manually_and_clears_caches(): void
    {
        $admin = $this->makeRole('admin');
        Cache::put(User::PIC_DROPDOWN_CACHE_KEY, 'cached', 3600);
        Cache::put(User::SIGNATORY_CACHE_KEY, 'cached', 3600);

        $this->actingAs($admin)
            ->get('/user')
            ->assertOk()
            ->assertSee('Tambah User')
            ->assertDontSee('Tambah User (Dinonaktifkan)');

        $this->actingAs($admin)
            ->from('/user')
            ->post('/user', [
                'id_number' => '888.1.0001.25',
                'full_name' => 'Budi Santoso',
                'position_name' => 'Staff Finance',
                'roles' => ['keuangan', 'purchase'],
            ])
            ->assertRedirect('/user')
            ->assertSessionHas('success');

        $created = User::where('id_number', '888.1.0001.25')->firstOrFail();
        $this->assertDatabaseHas('ar_employee', [
            'id' => $created->id,
            'full_name' => 'Budi Santoso',
            'position_name' => 'Staff Finance',
            'role' => null,
            'is_exit' => 1,
        ]);
        $this->assertDatabaseHas('user_roles', ['user_id' => $created->id, 'role' => 'keuangan']);
        $this->assertDatabaseHas('user_roles', ['user_id' => $created->id, 'role' => 'purchase']);
        $this->assertSame(['purchase', 'keuangan'], $created->roleList());
        $this->assertNull(Cache::get(User::PIC_DROPDOWN_CACHE_KEY));
        $this->assertNull(Cache::get(User::SIGNATORY_CACHE_KEY));
    }

    public function test_admin_can_add_user_from_api_nik_with_selected_roles(): void
    {
        config()->set('employee_api.enabled', true);
        config()->set('employee_api.login_url', 'https://api-checkin.artimu.co.id/login-order-form');
        config()->set('employee_api.api_key', 'test-key');

        Http::fake([
            'https://api-checkin.artimu.co.id/login-order-form' => Http::response([
                'status' => true,
                'data' => [
                    'employee' => [
                        'id' => 'EMP777',
                        'id_number' => '777.1.0007.25',
                        'full_name' => 'Siti Rahma API',
                        'position_id' => 'P000777',
                        'position_name' => 'Procurement Lead',
                    ],
                ],
            ], 200),
        ]);

        $admin = $this->makeRole('admin');

        $this->actingAs($admin)
            ->from('/user')
            ->post('/user', [
                'id_number' => '777.1.0007.25',
                'roles' => ['purchase', 'gudang'],
            ])
            ->assertRedirect('/user')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('ar_employee', [
            'id' => 'EMP777',
            'id_number' => '777.1.0007.25',
            'full_name' => 'Siti Rahma API',
            'position_name' => 'Procurement Lead',
            'role' => null,
        ]);
        $this->assertDatabaseHas('user_roles', ['user_id' => 'EMP777', 'role' => 'purchase']);
        $this->assertDatabaseHas('user_roles', ['user_id' => 'EMP777', 'role' => 'gudang']);
    }

    public function test_admin_can_edit_user_name_nik_position_and_multiple_roles(): void
    {
        $admin = $this->makeRole('admin');
        $target = $this->makeRole('pic');

        $this->actingAs($admin)
            ->from('/user')
            ->post("/user/{$target->id}/update", [
                'full_name' => 'Nama Baru Edit',
                'id_number' => '999.2.0002.25',
                'position_name' => 'Manager Operasional',
                'roles' => ['purchase', 'keuangan'],
            ])
            ->assertRedirect('/user')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('ar_employee', [
            'id' => $target->id,
            'full_name' => 'Nama Baru Edit',
            'id_number' => '999.2.0002.25',
            'position_name' => 'Manager Operasional',
            'role' => null,
        ]);
        $this->assertDatabaseHas('user_roles', ['user_id' => $target->id, 'role' => 'purchase']);
        $this->assertDatabaseHas('user_roles', ['user_id' => $target->id, 'role' => 'keuangan']);
        $this->assertDatabaseMissing('user_roles', ['user_id' => $target->id, 'role' => 'pic']);
    }

    public function test_non_admin_cannot_create_user(): void
    {
        $pic = $this->makeRole('pic');

        $this->actingAs($pic)
            ->post('/user', [
                'id_number' => '888.1.0001.25',
                'full_name' => 'Tidak Boleh',
                'roles' => ['admin'],
            ])
            ->assertStatus(403);
    }

    public function test_multi_role_user_can_act_across_both_assigned_roles(): void
    {
        $dualUser = User::factory()->roles(['purchase', 'keuangan'])->create([
            'full_name' => 'Endang Multi Role',
        ]);
        $pic = $this->makeRole('pic');

        $order = Order::create([
            'no_order' => 'ORD-DUAL-001',
            'tanggal_order' => now()->format('Y-m-d'),
            'project_type' => 'Project',
            'project_name' => 'Multi Role Test',
            'request_date' => now()->format('Y-m-d'),
            'ordered_by' => $pic->id,
            'pic_approved' => $pic->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
            'grand_total' => 100000,
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'section' => 'A',
            'item_name' => 'Switch Dual',
            'price' => 100000,
            'harga_deal' => 95000,
            'qty' => 1,
            'total' => 100000,
            'total_deal' => 95000,
            'is_gudang_approved' => 1,
        ]);

        // Navbar displays both role labels
        $this->actingAs($dualUser)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Purchasing · Keuangan');

        // Can approve as Purchasing
        $this->actingAs($dualUser)
            ->post("/order/{$order->id}/approve-purchasing")
            ->assertRedirect();

        $this->assertSame(Order::STATUS_WAITING_FINANCE, $order->fresh()->status);

        // And can approve as Keuangan
        $this->actingAs($dualUser)
            ->post("/order/{$order->id}/approve-finance")
            ->assertRedirect();

        $this->assertSame(Order::STATUS_DONE, $order->fresh()->status);
    }

    public function test_user_role_seeder_assigns_multi_roles_without_ar_employee_role(): void
    {
        $endang = User::factory()->create(['full_name' => 'Endang Sulistiani', 'role' => 'pic']);
        $calvin = User::factory()->create(['full_name' => 'Calvin Salindeho', 'role' => 'pic']);
        $hengkie = User::factory()->create(['full_name' => 'Hengkie Gozali', 'role' => 'pic']);
        $other = User::factory()->create(['full_name' => 'Karyawan Biasa', 'role' => 'admin']);

        $this->seed(UserRoleSeeder::class);

        $this->assertSame(['purchase', 'keuangan'], $endang->fresh()->roleList());
        $this->assertSame(['purchase', 'gudang'], $calvin->fresh()->roleList());
        $this->assertSame(['admin'], $hengkie->fresh()->roleList());
        $this->assertSame(['pic'], $other->fresh()->roleList());
        $this->assertNull($endang->fresh()->getRawOriginal('role'));
        $this->assertDatabaseMissing('ar_employee', ['id' => 'ADMIN001']);
    }
}
