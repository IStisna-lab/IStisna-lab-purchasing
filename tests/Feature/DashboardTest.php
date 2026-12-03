<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function makeRole(string $role): User
    {
        return User::factory()->role($role)->create();
    }

    public function test_dashboard_renders_all_sections_and_respects_role_visibility(): void
    {
        $admin = $this->makeRole('admin');
        $picA = $this->makeRole('pic');
        $picB = $this->makeRole('pic');

        Supplier::create(['nama_supplier' => 'Supplier Test']);

        $orderA = Order::create([
            'no_order' => 'ORD-DASH-A',
            'tanggal_order' => date('Y-m-d'),
            'project_type' => 'Project',
            'project_name' => 'Proyek Dashboard A',
            'request_date' => date('Y-m-d'),
            'ordered_by' => $picA->id,
            'status' => Order::STATUS_DONE,
            'grand_total' => 1500000,
        ]);

        OrderStatusHistory::create([
            'order_id' => $orderA->id,
            'status' => Order::STATUS_DONE,
            'changed_by' => $admin->id,
            'note' => 'Order selesai diproses',
        ]);

        Order::create([
            'no_order' => 'ORD-DASH-B',
            'tanggal_order' => date('Y-m-d'),
            'project_type' => 'Maintenance',
            'project_name' => 'Proyek Dashboard B',
            'request_date' => date('Y-m-d'),
            'ordered_by' => $picB->id,
            'status' => Order::STATUS_WAITING_PURCHASING,
            'grand_total' => 500000,
        ]);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Tren Order Bulanan')
            ->assertSee('Aktivitas Terbaru')
            ->assertSee('Riwayat Pesanan Terbaru')
            ->assertSee('Status Order')
            ->assertSee('ORD-DASH-A')
            ->assertSee('ORD-DASH-B')
            ->assertSee('Order selesai diproses');

        // PIC A hanya melihat order miliknya sendiri
        $this->actingAs($picA)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('ORD-DASH-A')
            ->assertDontSee('ORD-DASH-B');
    }

    public function test_dashboard_date_and_preset_filters_filter_orders(): void
    {
        $admin = $this->makeRole('admin');
        $pic = $this->makeRole('pic');

        $today = date('Y-m-d');
        $lastYear = date('Y-m-d', strtotime('-1 year'));

        Order::create([
            'no_order' => 'ORD-NOW-1',
            'tanggal_order' => $today,
            'project_type' => 'Project',
            'project_name' => 'Proyek Sekarang',
            'request_date' => $today,
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DONE,
            'grand_total' => 2000000,
        ]);

        Order::create([
            'no_order' => 'ORD-OLD-1',
            'tanggal_order' => $lastYear,
            'project_type' => 'Project',
            'project_name' => 'Proyek Lama',
            'request_date' => $lastYear,
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_REJECTED,
            'grand_total' => 1000000,
        ]);

        $this->actingAs($admin)
            ->get('/dashboard?preset=today')
            ->assertOk()
            ->assertSee('ORD-NOW-1')
            ->assertDontSee('ORD-OLD-1');

        $this->actingAs($admin)
            ->get("/dashboard?from={$lastYear}&to={$lastYear}")
            ->assertOk()
            ->assertSee('ORD-OLD-1')
            ->assertDontSee('ORD-NOW-1');
    }

    public function test_dashboard_monthly_trend_aggregates_counts_per_month(): void
    {
        $admin = $this->makeRole('admin');
        $pic = $this->makeRole('pic');
        $year = date('Y');

        Order::create([
            'no_order' => 'ORD-TREND-1',
            'tanggal_order' => "{$year}-01-10",
            'project_type' => 'Project',
            'project_name' => 'Proyek Jan 1',
            'request_date' => "{$year}-01-10",
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DONE,
            'grand_total' => 100000,
        ]);

        Order::create([
            'no_order' => 'ORD-TREND-2',
            'tanggal_order' => "{$year}-01-20",
            'project_type' => 'Project',
            'project_name' => 'Proyek Jan 2',
            'request_date' => "{$year}-01-20",
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DONE,
            'grand_total' => 250000,
        ]);

        Order::create([
            'no_order' => 'ORD-TREND-3',
            'tanggal_order' => "{$year}-03-15",
            'project_type' => 'Project',
            'project_name' => 'Proyek Mar 1',
            'request_date' => "{$year}-03-15",
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DRAFT,
            'grand_total' => 50000,
        ]);

        $response = $this->actingAs($admin)->get('/dashboard')->assertOk();
        $trend = collect($response->viewData('monthlyTrend'))->keyBy('month');

        $this->assertSame(2, $trend->get(1)['count']);
        $this->assertEquals(350000.0, $trend->get(1)['total']);
        $this->assertSame(0, $trend->get(2)['count']);
        $this->assertSame(1, $trend->get(3)['count']);
        $this->assertEquals(50000.0, $trend->get(3)['total']);
    }

    public function test_dashboard_project_filter_filters_kpi_and_orders(): void
    {
        $admin = $this->makeRole('admin');
        $pic = $this->makeRole('pic');
        $today = date('Y-m-d');

        Order::create([
            'no_order' => 'ORD-PRJ-A',
            'tanggal_order' => $today,
            'project_type' => 'Project',
            'project_name' => 'Proyek Alpha',
            'request_date' => $today,
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DONE,
            'grand_total' => 1500000,
        ]);

        // Order Maintenance yang tertaut ke Proyek Alpha ikut muncul saat Proyek Alpha dipilih
        Order::create([
            'no_order' => 'ORD-MNT-A',
            'tanggal_order' => $today,
            'project_type' => 'Maintenance',
            'project_name' => 'Proyek Alpha',
            'request_date' => $today,
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DONE,
            'grand_total' => 250000,
        ]);

        Order::create([
            'no_order' => 'ORD-PRJ-B',
            'tanggal_order' => $today,
            'project_type' => 'Project',
            'project_name' => 'Proyek Beta',
            'request_date' => $today,
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_REJECTED,
            'grand_total' => 500000,
        ]);

        Order::create([
            'no_order' => 'ORD-AST-1',
            'tanggal_order' => $today,
            'project_type' => 'Asset Kantor',
            'project_name' => 'Pengadaan Laptop',
            'request_date' => $today,
            'ordered_by' => $pic->id,
            'status' => Order::STATUS_DONE,
            'grand_total' => 1000000,
        ]);

        $response = $this->actingAs($admin)
            ->get('/dashboard?project=' . urlencode('Proyek Alpha'))
            ->assertOk()
            ->assertSee('ORD-PRJ-A')
            ->assertSee('ORD-MNT-A')
            ->assertDontSee('ORD-PRJ-B')
            ->assertDontSee('ORD-AST-1');

        // Dropdown hanya berisi daftar project dari sidebar Project (project_type = 'Project')
        $options = $response->viewData('projectOptions')->all();
        $this->assertSame(['Proyek Alpha', 'Proyek Beta'], $options);

        $this->assertSame(2, $response->viewData('totalOrders'));
        $this->assertSame(2, $response->viewData('doneCount'));
        $this->assertSame(0, $response->viewData('rejectedCount'));
        $this->assertEquals(1750000.0, $response->viewData('totalValue'));
    }
}
