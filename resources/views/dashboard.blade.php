@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
    @include('partials.flash')

    {{-- HEADER --}}
    <div class="mb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="flex items-start gap-3">
            <span class="inline-flex items-center justify-center w-11 h-11 rounded-xl bg-[#052659] text-white shadow-sm flex-shrink-0">
                <span class="material-symbols-outlined text-[22px]">analytics</span>
            </span>
            <div>
                <h1 class="text-2xl font-extrabold text-[#052659] tracking-tight leading-tight">Dashboard</h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                    Selamat datang, <span class="font-semibold text-slate-700">{{ auth()->user()->full_name ?? 'User' }}</span>! Berikut ringkasan aktivitas order barang.
                </p>
            </div>
        </div>
        <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-2xs text-xs font-semibold text-slate-600 self-start sm:self-auto">
            <span class="material-symbols-outlined text-[17px] text-[#5482B4]">calendar_today</span>
            <span>{{ \Carbon\Carbon::now()->locale('id')->translatedFormat('l, d F Y') }}</span>
        </div>
    </div>

    {{-- FILTER PERIODE BAR --}}
    <form action="{{ route('dashboard') }}" method="GET"
        class="bg-white rounded-xl border border-slate-200 shadow-2xs px-4 py-3 mb-5 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2.5">
            <span class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-600">
                <span class="material-symbols-outlined text-[17px] text-rose-500">date_range</span>
                Periode:
            </span>
            <input type="date" name="from" value="{{ $from ?? '' }}" aria-label="Tanggal mulai"
                class="px-3 py-1.5 text-xs border border-slate-200 rounded-lg text-slate-700 bg-slate-50 focus:bg-white">
            <span class="text-xs text-slate-400 font-medium">s/d</span>
            <input type="date" name="to" value="{{ $to ?? '' }}" aria-label="Tanggal akhir"
                class="px-3 py-1.5 text-xs border border-slate-200 rounded-lg text-slate-700 bg-slate-50 focus:bg-white">

            <div class="flex items-center gap-1.5 flex-wrap pl-1">
                @php
                    $presets = [
                        'today' => 'Hari Ini',
                        'week' => 'Minggu Ini',
                        'month' => 'Bulan Ini',
                        'year' => 'Tahun Ini',
                    ];
                @endphp
                @foreach ($presets as $key => $label)
                    <a href="{{ route('dashboard', array_filter(['preset' => $key, 'project' => ($selectedProject ?? '') !== '' ? $selectedProject : null])) }}"
                        class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border transition-colors {{ ($activePreset ?? null) === $key ? 'bg-[#052659] text-white border-[#052659]' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>

            <div class="flex items-center gap-2 pl-1">
                <span class="inline-flex items-center gap-1 text-xs font-bold text-slate-600">
                    <span class="material-symbols-outlined text-[16px] text-teal-600">workspaces</span>
                    Project:
                </span>
                <select name="project" aria-label="Filter Project" onchange="this.form.submit()"
                    class="px-3 py-1.5 text-xs border border-slate-200 rounded-lg text-slate-700 bg-slate-50 focus:bg-white max-w-[220px]">
                    <option value="">Semua Project</option>
                    @foreach ($projectOptions ?? [] as $projName)
                        <option value="{{ $projName }}" @selected(($selectedProject ?? '') === $projName)>{{ $projName }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <button type="submit"
                class="px-4 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-lg shadow-2xs cursor-pointer">
                Terapkan
            </button>
            <a href="{{ route('dashboard') }}"
                class="px-3.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-semibold rounded-lg">
                Reset
            </a>
        </div>
    </form>

    {{-- 6 KPI CARDS --}}
    @php
        $kpiCards = [
            [
                'label' => 'Total Order',
                'value' => number_format($totalOrders, 0, ',', '.'),
                'sub' => ($from || $to || ($selectedProject ?? '') !== '') ? 'Sesuai filter' : 'Seluruh order',
                'icon' => 'inventory_2',
                'card' => 'bg-gradient-to-br from-[#0f294d] to-[#173b6c] text-white border-[#1b467e]',
                'iconBg' => 'bg-white/15 text-blue-200',
                'labelCls' => 'text-blue-200',
                'subCls' => 'text-blue-200/80',
                'title' => null,
            ],
            [
                'label' => 'Selesai',
                'value' => number_format($doneCount, 0, ',', '.'),
                'sub' => $totalOrders > 0 ? round(($doneCount / $totalOrders) * 100) . '% dari total' : '0% dari total',
                'icon' => 'task_alt',
                'card' => 'bg-gradient-to-br from-emerald-800 to-emerald-950 text-white border-emerald-700/60',
                'iconBg' => 'bg-white/15 text-emerald-200',
                'labelCls' => 'text-emerald-200',
                'subCls' => 'text-emerald-300/90',
                'title' => null,
            ],
            [
                'label' => 'Dalam Proses',
                'value' => number_format($inProgressCount, 0, ',', '.'),
                'sub' => 'Gudang / Purc / Keu',
                'icon' => 'hourglass_top',
                'card' => 'bg-gradient-to-br from-amber-800 to-amber-950 text-white border-amber-700/60',
                'iconBg' => 'bg-white/15 text-amber-200',
                'labelCls' => 'text-amber-200',
                'subCls' => 'text-amber-200/85',
                'title' => null,
            ],
            [
                'label' => 'Ditolak',
                'value' => number_format($rejectedCount, 0, ',', '.'),
                'sub' => $totalOrders > 0 ? round(($rejectedCount / $totalOrders) * 100) . '% dari total' : '0% dari total',
                'icon' => 'warning',
                'card' => 'bg-gradient-to-br from-rose-900 to-red-950 text-white border-rose-700/60',
                'iconBg' => 'bg-white/15 text-rose-200',
                'labelCls' => 'text-rose-200',
                'subCls' => 'text-rose-200/85',
                'title' => null,
            ],
            [
                'label' => 'Total Supplier',
                'value' => number_format($totalSuppliers, 0, ',', '.'),
                'sub' => 'Terdaftar di sistem',
                'icon' => 'storefront',
                'card' => 'bg-gradient-to-br from-indigo-900 to-slate-900 text-white border-indigo-700/60',
                'iconBg' => 'bg-white/15 text-indigo-200',
                'labelCls' => 'text-indigo-200',
                'subCls' => 'text-indigo-200/85',
                'title' => null,
            ],
            [
                'label' => 'Total Nilai',
                'value' => $totalValueCompact,
                'sub' => 'Rp ' . number_format($totalValue, 0, ',', '.'),
                'icon' => 'payments',
                'card' => 'bg-gradient-to-br from-violet-900 to-purple-950 text-white border-violet-700/60',
                'iconBg' => 'bg-white/15 text-violet-200',
                'labelCls' => 'text-violet-200',
                'subCls' => 'text-violet-200/85 truncate',
                'title' => 'Rp ' . number_format($totalValue, 0, ',', '.'),
            ],
        ];
    @endphp

    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3.5 mb-6">
        @foreach ($kpiCards as $kpi)
            <div class="rounded-2xl border p-4 shadow-sm {{ $kpi['card'] }}" @if($kpi['title']) title="{{ $kpi['title'] }}" @endif>
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold uppercase tracking-wider {{ $kpi['labelCls'] }}">{{ $kpi['label'] }}</p>
                        <p class="text-2xl font-extrabold mt-1 leading-tight tabular-nums">{{ $kpi['value'] }}</p>
                    </div>
                    <span class="w-9 h-9 rounded-xl {{ $kpi['iconBg'] }} flex items-center justify-center flex-shrink-0">
                        <span class="material-symbols-outlined text-[20px]">{{ $kpi['icon'] }}</span>
                    </span>
                </div>
                <p class="text-[11px] mt-2.5 {{ $kpi['subCls'] }}">{{ $kpi['sub'] }}</p>
            </div>
        @endforeach
    </div>

    @if (($staleOrdersCount ?? 0) > 0)
        <div class="mb-6 rounded-2xl border border-amber-200 bg-amber-50/80 p-4 shadow-2xs">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center">
                        <span class="material-symbols-outlined text-[19px]">schedule</span>
                    </span>
                    <div>
                        <h2 class="text-sm font-bold text-amber-950">Order Tertahan &ge; {{ $staleDays }} Hari ({{ $staleOrdersCount }})</h2>
                        <p class="text-[11px] text-amber-800">Order yang belum bergerak di tahap persetujuan dan perlu tindak lanjut.</p>
                    </div>
                </div>
                <a href="/order" class="text-xs font-semibold text-amber-900 hover:underline">Lihat daftar order &rarr;</a>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2.5">
                @foreach ($staleOrders as $stale)
                    @php $staleOrder = $stale['order']; @endphp
                    <a href="/order/{{ $staleOrder->id }}/show"
                        class="flex items-center justify-between gap-3 rounded-xl bg-white border border-amber-200/80 px-3.5 py-2.5 hover:border-amber-400 transition-colors">
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-[#052659] truncate">{{ $staleOrder->no_order }} · {{ $staleOrder->project_name ?: '-' }}</p>
                            <p class="text-[11px] text-slate-500 truncate mt-0.5">{{ $staleOrder->status }} · {{ $staleOrder->orderer->full_name ?? $staleOrder->ordered_by }}</p>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700 whitespace-nowrap shrink-0">
                            {{ $stale['days'] }} hari
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    {{-- MIDDLE ROW: TREN ORDER BULANAN + AKTIVITAS TERBARU --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 mb-6">
        {{-- Tren Order Bulanan --}}
        <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col">
            <div class="flex items-center justify-between gap-3 mb-5">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-lg bg-blue-50 text-[#052659] flex items-center justify-center">
                        <span class="material-symbols-outlined text-[19px]">bar_chart</span>
                    </span>
                    <div>
                        <h2 class="text-sm font-bold text-slate-800">Tren Order Bulanan</h2>
                        <p class="text-[11px] text-slate-400">Jumlah order per bulan tahun {{ $trendYear }}</p>
                    </div>
                </div>
                <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 text-[11px] font-bold tabular-nums">{{ $trendYear }}</span>
            </div>

            <div class="flex-1 flex items-end justify-between gap-1.5 sm:gap-2.5 pt-6 pb-2 min-h-[210px] border-b border-slate-100">
                @foreach ($monthlyTrend as $bar)
                    @php
                        $heightPct = $bar['count'] > 0 ? max(10, (int) round(($bar['count'] / $maxMonthlyCount) * 100)) : 4;
                    @endphp
                    <div class="flex-1 flex flex-col items-center justify-end h-44 group"
                        title="{{ $bar['label'] }} {{ $trendYear }}: {{ $bar['count'] }} order (Rp {{ number_format($bar['total'], 0, ',', '.') }})">
                        <span class="text-[10px] font-bold tabular-nums mb-1 {{ $bar['is_current'] ? 'text-blue-600' : 'text-slate-500' }}">
                            {{ $bar['count'] > 0 ? $bar['count'] : '' }}
                        </span>
                        <div class="w-full max-w-[30px] rounded-t-lg transition-all duration-300 {{ $bar['is_current'] ? 'bg-gradient-to-t from-[#052659] to-blue-500 shadow-sm' : ($bar['count'] > 0 ? 'bg-gradient-to-t from-slate-300 to-blue-300 group-hover:from-blue-600 group-hover:to-blue-400' : 'bg-slate-100') }}"
                            style="height: {{ $heightPct }}%"></div>
                    </div>
                @endforeach
            </div>
            <div class="flex items-center justify-between gap-1.5 sm:gap-2.5 pt-2">
                @foreach ($monthlyTrend as $bar)
                    <span class="flex-1 text-center text-[11px] font-semibold {{ $bar['is_current'] ? 'text-blue-600' : 'text-slate-400' }}">
                        {{ $bar['label'] }}
                    </span>
                @endforeach
            </div>
        </div>

        {{-- Aktivitas Terbaru --}}
        <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col">
            <div class="flex items-center justify-between gap-3 mb-4">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center">
                        <span class="material-symbols-outlined text-[19px]">campaign</span>
                    </span>
                    <h2 class="text-sm font-bold text-slate-800">Aktivitas Terbaru</h2>
                </div>
                <span class="px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[10px] font-bold uppercase tracking-wider">Baru</span>
            </div>

            @if ($recentActivities->isEmpty())
                <div class="flex-1 flex flex-col items-center justify-center py-10 text-center">
                    <span class="material-symbols-outlined text-4xl text-slate-300 mb-2">history</span>
                    <p class="text-xs text-slate-400">Belum ada aktivitas order.</p>
                </div>
            @else
                <div class="divide-y divide-slate-100 flex-1">
                    @foreach ($recentActivities as $act)
                        @php
                            $dotClass = match ($act->status) {
                                \App\Models\Order::STATUS_DONE, \App\Models\Order::STATUS_ARRIVED => 'bg-emerald-500',
                                \App\Models\Order::STATUS_REJECTED => 'bg-rose-500',
                                \App\Models\Order::STATUS_WAITING_GUDANG => 'bg-indigo-500',
                                \App\Models\Order::STATUS_WAITING_FINANCE => 'bg-purple-500',
                                \App\Models\Order::STATUS_WAITING_PURCHASING, \App\Models\Order::STATUS_WAITING_PURCHASING_FINAL => 'bg-blue-500',
                                default => 'bg-amber-400',
                            };
                        @endphp
                        <a href="{{ $act->order ? '/order/' . $act->order->id . '/show' : '/order' }}"
                            class="py-2.5 flex items-start justify-between gap-3 hover:bg-slate-50 -mx-2 px-2 rounded-lg transition-colors">
                            <div class="flex items-start gap-2.5 min-w-0">
                                <span class="w-2 h-2 rounded-full {{ $dotClass }} mt-1.5 flex-shrink-0"></span>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-slate-800 truncate">
                                        @if ($act->order)
                                            <span class="text-[#5482B4]">#{{ $act->order->no_order }}</span> ·
                                        @endif
                                        {{ $act->note ?: $act->status }}
                                    </p>
                                    <p class="text-[11px] text-slate-400 mt-0.5">{{ $act->status }}</p>
                                </div>
                            </div>
                            <div class="text-right flex-shrink-0">
                                <p class="text-[10px] font-medium text-slate-400 whitespace-nowrap">
                                    {{ $act->created_at ? $act->created_at->locale('id')->diffForHumans() : '-' }}
                                </p>
                                <p class="text-[11px] font-semibold text-slate-600 truncate max-w-[110px]">
                                    {{ $act->changer->full_name ?? 'Sistem' }}
                                </p>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif

            <div class="pt-3 mt-2 border-t border-slate-100 text-right">
                <a href="/order" class="text-xs font-semibold text-[#5482B4] hover:text-[#052659]">
                    Lihat semua aktivitas &rarr;
                </a>
            </div>
        </div>
    </div>

    {{-- BOTTOM ROW: RIWAYAT PESANAN TERBARU + STATUS ORDER --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- Riwayat Pesanan Terbaru --}}
        <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col">
            <div class="flex items-center justify-between gap-3 mb-4">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-lg bg-slate-100 text-[#052659] flex items-center justify-center">
                        <span class="material-symbols-outlined text-[19px]">receipt_long</span>
                    </span>
                    <h2 class="text-sm font-bold text-slate-800">Riwayat Pesanan Terbaru</h2>
                </div>
                <span class="text-xs font-semibold text-slate-400">Total: {{ number_format($totalOrders, 0, ',', '.') }} pesanan</span>
            </div>

            @if ($recentOrders->isEmpty())
                <div class="py-12 text-center">
                    <span class="material-symbols-outlined text-4xl text-slate-300 mb-2 block">inbox</span>
                    <p class="text-xs text-slate-400">Belum ada order pada periode ini.</p>
                </div>
            @else
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="text-white">
                                <th class="px-3.5 py-2.5 font-semibold">No. Order</th>
                                <th class="px-3.5 py-2.5 font-semibold">Project</th>
                                <th class="px-3.5 py-2.5 font-semibold whitespace-nowrap">Tanggal</th>
                                <th class="px-3.5 py-2.5 font-semibold">Status</th>
                                <th class="px-3.5 py-2.5 font-semibold text-right whitespace-nowrap">Total</th>
                                <th class="px-3 py-2.5 font-semibold text-center w-12"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($recentOrders as $order)
                                @php
                                    $pillCls = match ($order->status) {
                                        \App\Models\Order::STATUS_DONE, \App\Models\Order::STATUS_ARRIVED => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        \App\Models\Order::STATUS_REJECTED => 'bg-rose-50 text-rose-700 border-rose-200',
                                        \App\Models\Order::STATUS_WAITING_GUDANG => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                        \App\Models\Order::STATUS_WAITING_FINANCE => 'bg-purple-50 text-purple-700 border-purple-200',
                                        \App\Models\Order::STATUS_WAITING_PURCHASING, \App\Models\Order::STATUS_WAITING_PURCHASING_FINAL => 'bg-blue-50 text-blue-700 border-blue-200',
                                        default => 'bg-amber-50 text-amber-700 border-amber-200',
                                    };
                                    $notice = ($changeNotices ?? collect())[$order->id] ?? null;
                                @endphp
                                <tr class="transition-colors">
                                    <td class="px-3.5 py-2.5 font-mono font-bold text-[#052659] whitespace-nowrap">
                                        <a href="/order/{{ $order->id }}/show" class="hover:underline">{{ $order->no_order }}</a>
                                        @if ($notice)
                                            <span class="ml-1 inline-flex items-center px-1.5 py-0.5 text-[9px] font-bold rounded-full bg-amber-100 text-amber-900 border border-amber-300" title="Diubah {{ implode(' & ', $notice['roles']) }}">!</span>
                                        @endif
                                    </td>
                                    <td class="px-3.5 py-2.5 text-slate-700 font-medium max-w-[180px] truncate">{{ $order->project_name ?? '-' }}</td>
                                    <td class="px-3.5 py-2.5 text-slate-500 whitespace-nowrap">
                                        {{ $order->tanggal_order ? \Carbon\Carbon::parse($order->tanggal_order)->format('d/m/Y') : '-' }}
                                    </td>
                                    <td class="px-3.5 py-2.5 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $pillCls }}">
                                            {{ $order->status }}
                                        </span>
                                    </td>
                                    <td class="px-3.5 py-2.5 text-right font-bold text-slate-800 tabular-nums whitespace-nowrap">
                                        Rp {{ number_format((float) $order->grand_total, 0, ',', '.') }}
                                    </td>
                                    <td class="px-3.5 py-2.5 text-center">
                                        <a href="/order/{{ $order->id }}/show" title="Lihat Detail"
                                            class="inline-flex items-center justify-center w-7 h-7 rounded-lg text-[#5482B4] hover:bg-blue-50 hover:text-[#052659]">
                                            <span class="material-symbols-outlined text-[17px]">search</span>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap items-center gap-2.5">
                <a href="/order"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold">
                    <span>Lihat Semua Pesanan</span>
                    <span>&rarr;</span>
                </a>
                @if (auth()->user()?->hasAnyRole(['admin', 'pic']))
                    <a href="/order/create"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shadow-2xs">
                        <span class="material-symbols-outlined text-[16px]">add</span>
                        <span>Buat Order Baru</span>
                    </a>
                @endif
            </div>
        </div>

        {{-- Status Order --}}
        <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col justify-between">
            <div>
                <div class="flex items-center gap-2 mb-5">
                    <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center">
                        <span class="material-symbols-outlined text-[19px]">donut_small</span>
                    </span>
                    <h2 class="text-sm font-bold text-slate-800">Status Order</h2>
                </div>

                <div class="space-y-4">
                    @foreach ($statusBreakdown as $row)
                        <div>
                            <div class="flex items-center justify-between text-xs mb-1.5">
                                <div class="flex items-center gap-2 font-semibold text-slate-700">
                                    <span class="w-2.5 h-2.5 rounded-full {{ $row['dotColor'] }}"></span>
                                    <span>{{ $row['label'] }}</span>
                                </div>
                                <div class="flex items-center gap-2 tabular-nums">
                                    <span class="text-[11px] text-slate-400 font-medium">{{ $row['percent'] }}%</span>
                                    <span class="font-extrabold text-slate-800">{{ $row['count'] }}</span>
                                </div>
                            </div>
                            <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full rounded-full {{ $row['barColor'] }} transition-all duration-300"
                                    style="width: {{ $row['percent'] }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">Total Order</span>
                <span class="text-lg font-extrabold text-[#052659] tabular-nums">{{ number_format($totalOrders, 0, ',', '.') }}</span>
            </div>
        </div>
    </div>
@endsection
