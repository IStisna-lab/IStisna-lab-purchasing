<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_loads_when_unauthenticated(): void
    {
        $this->get('/')->assertStatus(200)->assertSee('Nomor Induk Karyawan');
    }

    public function test_authenticated_user_is_redirected_away_from_login_page(): void
    {
        $user = User::factory()->role('admin')->create();

        $this->actingAs($user)->get('/')->assertRedirect('/dashboard');
    }

    public function test_lookup_by_nik_only_no_password_required(): void
    {
        $user = User::factory()->role('pic')->create(['id_number' => '123456789']);

        $this->post('/login', ['username' => '123456789'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_fails_for_unknown_nik(): void
    {
        $this->post('/login', ['username' => '999999999'])
            ->assertRedirect('/')
            ->assertSessionHas('error', 'NIK yang Anda masukkan tidak terdaftar!');

        $this->assertGuest();
    }

    public function test_employee_with_is_exit_one_can_still_login(): void
    {
        // Di data ar_employee, is_exit = 1 dipakai akun aktif (semua user ber-role),
        // jadi kolom itu tidak boleh dijadikan gate login.
        $user = User::factory()->role('pic')->create([
            'id_number' => '555555555',
            'is_exit' => 1,
        ]);

        $this->post('/login', ['username' => '555555555'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_requires_username_field(): void
    {
        $this->from('/')->post('/login', [])
            ->assertRedirect('/')
            ->assertSessionHasErrors('username');
    }

    public function test_logout_logs_user_out(): void
    {
        $user = User::factory()->role('admin')->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_dashboard_requires_authentication(): void
    {
        $this->get('/dashboard')->assertRedirect('/');
    }

    public function test_authenticated_user_can_access_dashboard(): void
    {
        $user = User::factory()->role('pic')->create();

        $this->actingAs($user)->get('/dashboard')->assertStatus(200);
    }

    public function test_api_login_syncs_new_employee_and_authenticates(): void
    {
        config()->set('employee_api.enabled', true);
        config()->set('employee_api.login_url', 'https://api-checkin.artimu.co.id/login-order-form');
        config()->set('employee_api.api_key', 'test-api-key');
        config()->set('employee_api.api_key_header', 'X-API-KEY');
        config()->set('employee_api.default_role', 'pic');

        Http::fake([
            'https://api-checkin.artimu.co.id/login-order-form' => Http::response([
                'status' => true,
                'data' => [
                    'employee' => [
                        'id' => 'EMP026',
                        'id_number' => '026.4.0197.22',
                        'full_name' => 'Dhira Ramadhan Ristiadi',
                        'company_id' => 'CM003',
                        'position_id' => 'P000015',
                        'position_name' => 'Software Engineering',
                        'no_tlpn' => '081389029354',
                        'email' => 'dhirraramadhan@gmail.com',
                        'ttd' => 'uploads/ttd/EMP026.png',
                    ],
                ],
            ], 200),
        ]);

        $this->post('/login', ['username' => '026.4.0197.22'])
            ->assertRedirect(route('dashboard'));

        Http::assertSent(function (HttpClientRequest $req) {
            return $req->url() === 'https://api-checkin.artimu.co.id/login-order-form'
                && $req->hasHeader('X-API-KEY', 'test-api-key')
                && $req['id_number'] === '026.4.0197.22';
        });

        $this->assertDatabaseHas('ar_employee', [
            'id' => 'EMP026',
            'id_number' => '026.4.0197.22',
            'full_name' => 'Dhira Ramadhan Ristiadi',
            'company_id' => 'CM003',
            'position_id' => 'P000015',
            'position_name' => 'Software Engineering',
            'no_tlpn' => '081389029354',
            'email' => 'dhirraramadhan@gmail.com',
            'ttd' => 'uploads/ttd/EMP026.png',
        ]);
        $this->assertDatabaseHas('user_roles', [
            'user_id' => 'EMP026',
            'role' => 'pic',
        ]);

        $syncedUser = User::findOrFail('EMP026');
        $this->assertSame('https://api-checkin.artimu.co.id/uploads/ttd/EMP026.png', $syncedUser->ttdUrl());

        $syncedUser->ttd = 'https://cdn.example.com/sig/emp026.png';
        $this->assertSame('https://cdn.example.com/sig/emp026.png', $syncedUser->ttdUrl());

        $syncedUser->ttd = 'data:image/png;base64,iVBORw0KGgo=';
        $this->assertSame('data:image/png;base64,iVBORw0KGgo=', $syncedUser->ttdUrl());

        $this->assertAuthenticated();
        $this->assertSame('EMP026', auth()->id());
    }

    public function test_api_login_updates_existing_profile_and_preserves_local_role(): void
    {
        config()->set('employee_api.enabled', true);
        config()->set('employee_api.login_url', 'https://api-checkin.artimu.co.id/login-order-form');
        config()->set('employee_api.api_key', 'test-api-key');

        $existing = User::factory()->role('purchase')->create([
            'id' => 'EMP026',
            'id_number' => '026.4.0197.22',
            'full_name' => 'Nama Lama',
        ]);

        Http::fake([
            'https://api-checkin.artimu.co.id/login-order-form' => Http::response([
                'status' => true,
                'data' => [
                    'employee' => [
                        'id' => 'EMP026',
                        'id_number' => '026.4.0197.22',
                        'full_name' => 'Dhira Ramadhan Baru',
                        'position_id' => 'P000015',
                    ],
                ],
            ], 200),
        ]);

        $this->post('/login', ['username' => '026.4.0197.22'])
            ->assertRedirect(route('dashboard'));

        $existing->refresh();
        $this->assertSame('Dhira Ramadhan Baru', $existing->full_name);
        $this->assertSame('purchase', $existing->role);
        $this->assertAuthenticatedAs($existing);
    }

    public function test_api_rejection_blocks_login_even_if_local_record_exists(): void
    {
        config()->set('employee_api.enabled', true);
        config()->set('employee_api.login_url', 'https://api-checkin.artimu.co.id/login-order-form');
        config()->set('employee_api.fallback_local', true);

        User::factory()->role('pic')->create(['id_number' => '026.4.0197.22']);

        Http::fake([
            'https://api-checkin.artimu.co.id/login-order-form' => Http::response([
                'status' => false,
                'message' => 'Not found',
            ], 200),
        ]);

        $this->post('/login', ['username' => '026.4.0197.22'])
            ->assertRedirect('/')
            ->assertSessionHas('error', 'NIK yang Anda masukkan tidak terdaftar!');

        $this->assertGuest();
    }

    public function test_api_unreachable_falls_back_to_local_when_enabled(): void
    {
        config()->set('employee_api.enabled', true);
        config()->set('employee_api.login_url', 'https://api-checkin.artimu.co.id/login-order-form');
        config()->set('employee_api.fallback_local', true);

        $localUser = User::factory()->role('pic')->create(['id_number' => '026.4.0197.22']);

        Http::fake([
            'https://api-checkin.artimu.co.id/login-order-form' => Http::response('Server Error', 500),
        ]);

        $this->post('/login', ['username' => '026.4.0197.22'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($localUser);
    }

    public function test_api_login_records_login_timestamp_and_renders_position_in_navbar(): void
    {
        config()->set('employee_api.enabled', true);
        config()->set('employee_api.login_url', 'https://api-checkin.artimu.co.id/login-order-form');
        config()->set('employee_api.api_key', 'test-api-key');

        Http::fake([
            'https://api-checkin.artimu.co.id/login-order-form' => Http::response([
                'status' => true,
                'data' => [
                    'employee' => [
                        'id' => 'EMP026',
                        'id_number' => '026.4.0197.22',
                        'full_name' => 'Dhira Ramadhan Ristiadi',
                        'position_id' => 'P000015',
                        'position_name' => 'Software Engineering',
                    ],
                ],
            ], 200),
        ]);

        $response = $this->followingRedirects()
            ->post('/login', ['username' => '026.4.0197.22'])
            ->assertStatus(200);

        $this->assertNotEmpty(session('logged_in_at'));
        $this->assertTrue(session('login_via_api'));

        $response->assertSee('Dhira Ramadhan Ristiadi');
        $response->assertSee('Software Engineering');
        $response->assertSee('WIB');
    }

    public function test_employees_sync_command_syncs_by_nik_and_preserves_role(): void
    {
        config()->set('employee_api.enabled', true);
        config()->set('employee_api.login_url', 'https://api-checkin.artimu.co.id/login-order-form');
        config()->set('employee_api.list_url', '');
        config()->set('employee_api.api_key', 'test-api-key');

        $existing = User::factory()->role('purchase')->create([
            'id' => 'EMP010',
            'id_number' => '010.1.0101.20',
            'full_name' => 'Nama Lama',
            'position_name' => null,
        ]);

        Http::fake([
            'https://api-checkin.artimu.co.id/login-order-form' => Http::response([
                'status' => true,
                'data' => [
                    'employee' => [
                        'id' => 'EMP010',
                        'id_number' => '010.1.0101.20',
                        'full_name' => 'Nama Baru API',
                        'position_id' => 'P000010',
                        'position_name' => 'Purchasing Staff',
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('employees:sync')
            ->assertExitCode(0);

        $existing->refresh();
        $this->assertSame('Nama Baru API', $existing->full_name);
        $this->assertSame('Purchasing Staff', $existing->position_name);
        $this->assertSame('purchase', $existing->role);
    }

    public function test_employees_sync_command_uses_list_url_when_configured(): void
    {
        config()->set('employee_api.enabled', true);
        config()->set('employee_api.login_url', 'https://api-checkin.artimu.co.id/login-order-form');
        config()->set('employee_api.list_url', 'https://api-checkin.artimu.co.id/employees-order-form');
        config()->set('employee_api.api_key', 'test-api-key');

        Http::fake([
            'https://api-checkin.artimu.co.id/employees-order-form*' => Http::response([
                'status' => true,
                'data' => [
                    'employees' => [
                        [
                            'id' => 'EMP099',
                            'id_number' => '099.1.0999.25',
                            'full_name' => 'Karyawan Baru API',
                            'position_id' => 'P000099',
                            'position_name' => 'QA Engineer',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('employees:sync')
            ->assertExitCode(0);

        $this->assertDatabaseHas('ar_employee', [
            'id' => 'EMP099',
            'id_number' => '099.1.0999.25',
            'full_name' => 'Karyawan Baru API',
            'position_name' => 'QA Engineer',
        ]);
    }

    public function test_local_admin_can_login_even_when_employee_api_rejects_nik(): void
    {
        $admin = User::factory()->role('admin')->create([
            'id' => 'LOCALADM1',
            'id_number' => '999.9.9999.99',
            'full_name' => 'Admin Lokal',
        ]);

        config()->set('employee_api.enabled', true);
        config()->set('employee_api.login_url', 'https://api-checkin.artimu.co.id/login-order-form');
        config()->set('employee_api.fallback_local', true);

        Http::fake([
            'https://api-checkin.artimu.co.id/login-order-form' => Http::response([
                'status' => false,
                'message' => 'Not found',
            ], 200),
        ]);

        $this->post('/login', ['username' => $admin->id_number])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_api_login_succeeds_even_when_response_has_leading_php_warning_html(): void
    {
        config()->set('employee_api.enabled', true);
        config()->set('employee_api.login_url', 'https://api-checkin.artimu.co.id/login-order-form');

        $payload = json_encode([
            'status' => true,
            'data' => [
                'employee' => [
                    'id' => 'EMP006',
                    'id_number' => '006.2.0578.13',
                    'full_name' => 'Endang Sulistiani',
                    'company_id' => 'CM001',
                    'company_name' => 'PT. Aman Rejeki Indonesia',
                    'position_id' => 'PO00004',
                    'position_name' => 'Head Finance & Accounting Dept',
                    'no_tlpn' => '8128482512',
                    'email' => 'endang@artimu.co.id',
                    'ttd' => null,
                ],
            ],
        ]);

        Http::fake([
            'https://api-checkin.artimu.co.id/login-order-form' => Http::response(
                "<br />\n<b>Warning</b>: session_start(): Disk quota exceeded (122)<br />\n".$payload,
                200,
                ['Content-Type' => 'application/json']
            ),
        ]);

        $this->post('/login', ['username' => '006.2.0578.13'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('ar_employee', [
            'id' => 'EMP006',
            'id_number' => '006.2.0578.13',
            'full_name' => 'Endang Sulistiani',
        ]);
    }

    public function test_get_login_route_renders_login_page(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Masuk ke sistem');
    }
}
