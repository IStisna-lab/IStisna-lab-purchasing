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
        $query = Order::query()
            ->visibleTo(Auth::user())
            ->where('project_type', 'Project')
            ->whereNotNull('project_name')
            ->where('project_name', '!=', '');

        if ($request->filled('q')) {
            $searchTerm = $this->escapeLikeWildcard($request->q);
            $query->where('project_name', 'like', '%'.$searchTerm.'%');
        }

        $projects = $query
            ->selectRaw('project_name')
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('COALESCE(SUM(COALESCE(grand_total, 0)), 0) as total_est')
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
            ->visibleTo(Auth::user())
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

        $changeNotices = Order::changeNoticesFor($orders->getCollection(), Auth::id());

        return view('project.project_detail', compact(
            'orders',
            'name',
            'changeNotices',
            'projectEstTotal',
            'projectGrandTotal',
            'projectSelisih',
        ));
    }
}
