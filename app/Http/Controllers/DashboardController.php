<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $this->currentUser();
        [$from, $to, $activePreset] = $this->resolveDateRange($request);
        $selectedProject = trim((string) $request->input('project', ''));

        $visibleBase = Order::query()->visibleTo($user);
        // Ambil daftar project dari order bertipe "Project" (sama seperti menu Project di sidebar).
        $projectOptions = (clone $visibleBase)
            ->where('project_type', 'Project')
            ->whereNotNull('project_name')
            ->where('project_name', '!=', '')
            ->where('project_name', '!=', '-')
            ->distinct()
            ->orderBy('project_name')
            ->pluck('project_name');

        $projectBase = clone $visibleBase;
        if ($selectedProject !== '') {
            $projectBase->where('project_name', $selectedProject);
        }

        $base = clone $projectBase;

        if ($from !== null) {
            $base->where('tanggal_order', '>=', $from);
        }
        if ($to !== null) {
            $base->where('tanggal_order', '<=', $to);
        }

        $statusAgg = (clone $base)
            ->selectRaw('status, COUNT(*) as total, COALESCE(SUM(grand_total), 0) as total_value')
            ->groupBy('status')
            ->get();

        $counts = $statusAgg->pluck('total', 'status');
        $totalOrders = (int) $counts->sum();
        $doneCount = (int) ($counts[Order::STATUS_DONE] ?? 0) + (int) ($counts[Order::STATUS_ARRIVED] ?? 0);
        $inProgressCount = (int) ($counts[Order::STATUS_WAITING_GUDANG] ?? 0)
            + (int) ($counts[Order::STATUS_WAITING_PURCHASING] ?? 0)
            + (int) ($counts[Order::STATUS_WAITING_FINANCE] ?? 0)
            + (int) ($counts[Order::STATUS_WAITING_PURCHASING_FINAL] ?? 0);
        $rejectedCount = (int) ($counts[Order::STATUS_REJECTED] ?? 0);
        $draftCount = (int) ($counts[Order::STATUS_DRAFT] ?? 0);

        $totalSuppliers = Supplier::count();
        $totalValue = (float) $statusAgg->sum('total_value');
        $totalValueCompact = $this->formatCompactRupiah($totalValue);

        $trendYear = $to !== null ? (int) substr($to, 0, 4) : (int) date('Y');
        $monthlyTrend = $this->buildMonthlyTrend($projectBase, $trendYear);
        $maxMonthlyCount = max(1, max(array_column($monthlyTrend, 'count')));

        $recentActivities = OrderStatusHistory::query()
            ->with(['order', 'changer'])
            ->whereIn('order_id', (clone $projectBase)->select('id'))
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $recentOrders = (clone $base)
            ->with('orderer')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $myDraftCount = (clone $base)
            ->where('ordered_by', $user->id)
            ->where('status', Order::STATUS_DRAFT)
            ->count();

        $changeNotices = Order::changeNoticesFor($recentOrders, $user->id);

        $statusBreakdown = $this->buildStatusBreakdown($counts, $totalOrders);

        $staleDays = 3;
        $waitingStatuses = [
            Order::STATUS_WAITING_GUDANG,
            Order::STATUS_WAITING_PURCHASING,
            Order::STATUS_WAITING_FINANCE,
            Order::STATUS_WAITING_PURCHASING_FINAL,
        ];

        $waitingOrders = (clone $projectBase)
            ->whereIn('status', $waitingStatuses)
            ->get(['id', 'tanggal_order']);

        $lastHistoryDates = $waitingOrders->isNotEmpty()
            ? OrderStatusHistory::query()
                ->whereIn('order_id', $waitingOrders->pluck('id'))
                ->selectRaw('order_id, MAX(created_at) as last_changed_at')
                ->groupBy('order_id')
                ->pluck('last_changed_at', 'order_id')
            : collect();

        $now = Carbon::now();
        $allStale = $waitingOrders->map(function (Order $order) use ($lastHistoryDates, $now) {
            $rawDate = $lastHistoryDates[$order->id] ?? $order->tanggal_order;
            try {
                $since = Carbon::parse($rawDate);
            } catch (\Throwable) {
                $since = $now;
            }

            return [
                'id' => $order->id,
                'days' => (int) $since->diffInDays($now),
            ];
        })->filter(fn (array $row) => $row['days'] >= $staleDays)
            ->sortByDesc('days')
            ->values();

        $staleOrdersCount = $allStale->count();
        $topStale = $allStale->take(5);
        $topOrdersById = $topStale->isNotEmpty()
            ? Order::with('orderer')->whereIn('id', $topStale->pluck('id'))->get()->keyBy('id')
            : collect();

        $staleOrders = $topStale->map(function (array $row) use ($topOrdersById) {
            $order = $topOrdersById->get($row['id']);

            return $order ? ['order' => $order, 'days' => $row['days']] : null;
        })->filter()->values();

        return view('dashboard', compact(
            'counts',
            'totalOrders',
            'doneCount',
            'inProgressCount',
            'rejectedCount',
            'draftCount',
            'totalSuppliers',
            'totalValue',
            'totalValueCompact',
            'trendYear',
            'monthlyTrend',
            'maxMonthlyCount',
            'recentActivities',
            'recentOrders',
            'myDraftCount',
            'changeNotices',
            'statusBreakdown',
            'from',
            'to',
            'activePreset',
            'selectedProject',
            'projectOptions',
            'staleOrders',
            'staleOrdersCount',
            'staleDays',
        ));
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    private function resolveDateRange(Request $request): array
    {
        $preset = $request->input('preset');
        $now = Carbon::now();

        if (in_array($preset, ['today', 'week', 'month', 'year'], true)) {
            return match ($preset) {
                'today' => [$now->copy()->toDateString(), $now->copy()->toDateString(), 'today'],
                'week' => [$now->copy()->startOfWeek()->toDateString(), $now->copy()->endOfWeek()->toDateString(), 'week'],
                'month' => [$now->copy()->startOfMonth()->toDateString(), $now->copy()->endOfMonth()->toDateString(), 'month'],
                'year' => [$now->copy()->startOfYear()->toDateString(), $now->copy()->endOfYear()->toDateString(), 'year'],
            };
        }

        $from = $this->parseDateOrNull($request->input('from'));
        $to = $this->parseDateOrNull($request->input('to'));

        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to, null];
    }

    private function parseDateOrNull(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatCompactRupiah(float $value): string
    {
        if ($value >= 1_000_000_000) {
            return 'Rp '.rtrim(rtrim(number_format($value / 1_000_000_000, 1, ',', '.'), '0'), ',').' M';
        }
        if ($value >= 1_000_000) {
            return 'Rp '.rtrim(rtrim(number_format($value / 1_000_000, 1, ',', '.'), '0'), ',').' Jt';
        }
        if ($value >= 1_000) {
            return 'Rp '.number_format($value / 1_000, 0, ',', '.').' Rb';
        }

        return 'Rp '.number_format($value, 0, ',', '.');
    }

    /**
     * @return array<int, array{label: string, month: int, count: int, total: float, is_current: bool}>
     */
    private function buildMonthlyTrend($visibleBase, int $year): array
    {
        $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $currentYear = (int) date('Y');
        $currentMonth = (int) date('n');

        $buckets = [];
        for ($m = 1; $m <= 12; $m++) {
            $buckets[$m] = [
                'label' => $labels[$m - 1],
                'month' => $m,
                'count' => 0,
                'total' => 0.0,
                'is_current' => $year === $currentYear && $m === $currentMonth,
            ];
        }

        $rows = (clone $visibleBase)
            ->where('tanggal_order', '>=', "{$year}-01-01")
            ->where('tanggal_order', '<=', "{$year}-12-31")
            ->selectRaw('SUBSTR(tanggal_order, 6, 2) as month_num, COUNT(*) as total_count, COALESCE(SUM(grand_total), 0) as total_sum')
            ->groupBy('month_num')
            ->get();

        foreach ($rows as $row) {
            $month = (int) $row->month_num;
            if ($month >= 1 && $month <= 12) {
                $buckets[$month]['count'] = (int) $row->total_count;
                $buckets[$month]['total'] = (float) $row->total_sum;
            }
        }

        return array_values($buckets);
    }

    /**
     * @return array<int, array{label: string, count: int, percent: int, barColor: string, dotColor: string}>
     */
    private function buildStatusBreakdown($counts, int $totalOrders): array
    {
        $rows = [
            [
                'label' => 'Selesai',
                'count' => (int) ($counts[Order::STATUS_DONE] ?? 0) + (int) ($counts[Order::STATUS_ARRIVED] ?? 0),
                'barColor' => 'bg-emerald-500',
                'dotColor' => 'bg-emerald-500',
            ],
            [
                'label' => 'Menunggu Purchasing',
                'count' => (int) ($counts[Order::STATUS_WAITING_PURCHASING] ?? 0)
                    + (int) ($counts[Order::STATUS_WAITING_PURCHASING_FINAL] ?? 0)
                    + (int) ($counts[Order::STATUS_WAITING_GUDANG] ?? 0),
                'barColor' => 'bg-blue-500',
                'dotColor' => 'bg-blue-500',
            ],
            [
                'label' => 'Menunggu Keuangan',
                'count' => (int) ($counts[Order::STATUS_WAITING_FINANCE] ?? 0),
                'barColor' => 'bg-purple-500',
                'dotColor' => 'bg-purple-500',
            ],
            [
                'label' => 'Draft',
                'count' => (int) ($counts[Order::STATUS_DRAFT] ?? 0),
                'barColor' => 'bg-amber-400',
                'dotColor' => 'bg-amber-400',
            ],
            [
                'label' => 'Ditolak',
                'count' => (int) ($counts[Order::STATUS_REJECTED] ?? 0),
                'barColor' => 'bg-rose-500',
                'dotColor' => 'bg-rose-500',
            ],
        ];

        return array_map(function (array $row) use ($totalOrders) {
            $row['percent'] = $totalOrders > 0 ? (int) round(($row['count'] / $totalOrders) * 100) : 0;

            return $row;
        }, $rows);
    }
}
