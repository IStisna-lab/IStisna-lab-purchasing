<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Menu "Project": daftar project yang terbentuk otomatis dari order
 * yang jenis project-nya "Project" (bukan master data / CRUD).
 */
class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $user = $this->currentUser();
        $projectNamesQuery = Order::query()
            ->visibleTo($user)
            ->where('project_type', 'Project')
            ->whereNotNull('project_name')
            ->where('project_name', '!=', '');

        if ($request->filled('q')) {
            $searchTerm = $this->escapeLikeWildcard($request->q);
            $projectNamesQuery->where('project_name', 'like', '%'.$searchTerm.'%');
        }

        $projectNames = $projectNamesQuery
            ->distinct()
            ->orderBy('project_name')
            ->pluck('project_name');

        if ($projectNames->isEmpty()) {
            $projects = collect();

            return view('project.project', compact('projects'));
        }

        // Hitung total order & total real dari order Project maupun Maintenance terkait.
        $projects = Order::query()
            ->visibleTo($user)
            ->whereIn('project_type', ['Project', Order::PROJECT_TYPE_LINKED])
            ->whereIn('project_name', $projectNames)
            ->selectRaw('project_name')
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('COALESCE(SUM(COALESCE(grand_total_deal, grand_total, 0)), 0) as total_value')
            ->selectRaw('MAX(id) as last_order_id')
            ->groupBy('project_name')
            ->orderBy('project_name')
            ->get();

        return view('project.project', compact('projects'));
    }

    public function show(Request $request, $name)
    {
        $name = urldecode((string) $name);

        $baseQuery = Order::query()
            ->visibleTo($this->currentUser())
            ->where('project_type', 'Project')
            ->where('project_name', $name);

        $totals = (clone $baseQuery)
            ->selectRaw('COALESCE(SUM(COALESCE(grand_total, 0)), 0) as est_total')
            ->selectRaw('COALESCE(SUM(COALESCE(grand_total_deal, grand_total, 0)), 0) as real_total')
            ->first();

        $projectEstTotal = (float) ($totals->est_total ?? 0);
        $projectGrandTotal = (float) ($totals->real_total ?? 0);
        $projectSelisih = $projectGrandTotal - $projectEstTotal;

        $orders = (clone $baseQuery)
            ->with(['orderer', 'picApproved', 'items'])
            ->orderByDesc('id')
            ->paginate(10)
            ->appends($request->all());

        if ($orders->total() === 0) {
            abort(404);
        }

        $maintenanceBase = Order::query()
            ->visibleTo($this->currentUser())
            ->where('project_type', Order::PROJECT_TYPE_LINKED)
            ->where('project_name', $name);

        $maintenanceTotals = (clone $maintenanceBase)
            ->selectRaw('COALESCE(SUM(COALESCE(grand_total, 0)), 0) as est_total')
            ->selectRaw('COALESCE(SUM(COALESCE(grand_total_deal, grand_total, 0)), 0) as real_total')
            ->first();

        $maintenanceEstTotal = (float) ($maintenanceTotals->est_total ?? 0);
        $maintenanceGrandTotal = (float) ($maintenanceTotals->real_total ?? 0);
        $maintenanceSelisih = $maintenanceGrandTotal - $maintenanceEstTotal;

        $maintenanceOrders = (clone $maintenanceBase)
            ->with(['orderer', 'picApproved', 'items'])
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'maintenance_page')
            ->appends($request->all());

        $allOrdersForNotices = $orders->getCollection()->concat($maintenanceOrders->getCollection());
        $changeNotices = Order::changeNoticesFor($allOrdersForNotices, Auth::id());

        return view('project.project_detail', compact(
            'orders',
            'maintenanceOrders',
            'name',
            'changeNotices',
            'projectEstTotal',
            'projectGrandTotal',
            'projectSelisih',
            'maintenanceEstTotal',
            'maintenanceGrandTotal',
            'maintenanceSelisih',
        ));
    }

    public function print($name)
    {
        $name = urldecode((string) $name);
        $user = $this->currentUser();

        $orders = Order::query()
            ->visibleTo($user)
            ->where('project_type', 'Project')
            ->where('project_name', $name)
            ->with(['orderer', 'picApproved', 'items'])
            ->orderByDesc('id')
            ->get();

        if ($orders->isEmpty()) {
            abort(404);
        }

        $maintenanceOrders = Order::query()
            ->visibleTo($user)
            ->where('project_type', Order::PROJECT_TYPE_LINKED)
            ->where('project_name', $name)
            ->with(['orderer', 'picApproved', 'items'])
            ->orderByDesc('id')
            ->get();

        $projectGrandTotal = (float) $orders->sum(fn ($o) => (float) ($o->grand_total_deal ?? $o->grand_total ?? 0));
        $maintenanceGrandTotal = (float) $maintenanceOrders->sum(fn ($o) => (float) ($o->grand_total_deal ?? $o->grand_total ?? 0));

        return view('print.project', compact(
            'name',
            'orders',
            'maintenanceOrders',
            'projectGrandTotal',
            'maintenanceGrandTotal',
        ));
    }
}
