@extends('layouts.app')

@section('title', 'Serah Terima Barang')

@section('content')
    @include('partials.hero_header', [
        'icon' => 'assignment',
        'title' => 'Serah Terima Barang',
        'subtitle' => 'Daftar order yang siap untuk dilakukan serah terima',
    ])

    @include('partials.flash')

    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm mb-6">
        @include('partials.search_filter', [
            'placeholder' => 'Cari no. order / nama project...',
            'filters' => [
                [
                    'name' => 'filter',
                    'options' => [
                        ['value' => 'terbaru', 'label' => 'Terbaru', 'selected' => request('filter') != 'terlama'],
                        ['value' => 'terlama', 'label' => 'Terlama', 'selected' => request('filter') == 'terlama'],
                    ],
                ],
            ],
        ])
    </div>

    @if ($orders->isEmpty())
        <div class="bg-white rounded-xl border border-gray-200 p-16 text-center">
            <span class="material-symbols-outlined text-5xl text-gray-300 mb-3 block">assignment</span>
            <p class="text-sm text-gray-400">Tidak ada order yang siap untuk serah terima.</p>
        </div>
    @else
        <div class="space-y-4">
            @foreach ($orders as $order)
                @php
                    $typeColor = match($order->project_type) {
                        'Maintenance' => 'text-blue-600 bg-blue-50 border-blue-200',
                        'Asset Kantor' => 'text-emerald-600 bg-emerald-50 border-emerald-200',
                        'Project' => 'text-purple-600 bg-purple-50 border-purple-200',
                        'RND' => 'text-amber-600 bg-amber-50 border-amber-200',
                        default => 'text-gray-600 bg-gray-50 border-gray-200',
                    };
                    $picName = $order->picApproved->full_name ?? '-';
                    $pemesan = $order->orderer->full_name ?? $order->ordered_by;
                    $isSelesai = $order->status === \App\Models\Order::STATUS_DONE;
                    $isFullyDone = $isSelesai && $order->isHandedOver();
                    $statusBadge = $isFullyDone
                        ? 'bg-emerald-100 text-emerald-600 border-emerald-200'
                        : 'bg-sky-100 text-sky-600 border-sky-200';
                    $statusAccent = $isFullyDone ? 'border-l-emerald-500' : 'border-l-sky-500';
                @endphp
                <a href="{{ route('order.serahterima.form', $order->id) }}" class="block bg-white rounded-xl border border-gray-200 shadow-sm hover:shadow-md transition-shadow duration-200 overflow-hidden border-l-4 {{ $statusAccent }} group">
                    <div class="flex items-center justify-between gap-3 px-5 pt-4 pb-3">
                        <div class="flex items-center gap-2.5 flex-wrap min-w-0">
                            <span class="text-[#5482B4] group-hover:text-[#052659] font-bold text-sm whitespace-nowrap">
                                {{ $order->no_order }}
                            </span>
                            @if (! $isSelesai || $isFullyDone)
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-full border {{ $statusBadge }}">
                                    <span class="material-symbols-outlined text-sm leading-none">assignment</span>
                                    {{ $order->status }}
                                </span>
                            @endif
                            @if ($order->isHandedOver())
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-full border border-emerald-200 bg-emerald-50 text-emerald-600">
                                    <span class="material-symbols-outlined text-sm leading-none">task_alt</span>
                                    Sudah Diserahterimakan
                                </span>
                                @if ($order->isInventorySynced())
                                    @php
                                        $syncedWh = $warehouses[$order->inventory_warehouse_id] ?? ($order->inventory_warehouse_id ? 'Gudang ' . ucfirst($order->inventory_warehouse_id) : 'Inventory');
                                    @endphp
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-full border border-blue-200 bg-blue-50 text-blue-700">
                                        <span class="material-symbols-outlined text-sm leading-none">inventory_2</span>
                                        Masuk {{ $syncedWh }}
                                    </span>
                                @elseif ($inventoryEnabled)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-full border border-amber-200 bg-amber-50 text-amber-700">
                                        <span class="material-symbols-outlined text-sm leading-none">sync_problem</span>
                                        Belum Masuk Inventory
                                    </span>
                                @endif
                            @endif
                        </div>
                        <div class="flex items-center gap-1 flex-shrink-0">
                            <span class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-amber-50 text-amber-600 group-hover:bg-amber-100 transition-colors">
                                <span class="material-symbols-outlined text-base">arrow_forward</span>
                            </span>
                        </div>
                    </div>
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 px-5 pb-4 pt-3 border-t border-gray-100">
                        <div class="flex items-center gap-x-3 gap-y-2 text-xs text-gray-500 flex-wrap min-w-0">
                            <span class="text-gray-700 font-semibold">{{ $order->project_name ?? '-' }}</span>
                            <span class="text-xs font-medium px-2.5 py-0.5 rounded-full border {{ $typeColor }}">{{ $order->project_type ?? '-' }}</span>
                            <span class="text-gray-300">&middot;</span>
                            <span class="inline-flex items-center gap-1">
                                <span class="material-symbols-outlined text-sm text-gray-400">person</span>
                                <span>{{ $pemesan }}</span>
                            </span>
                            <span class="text-gray-300">&middot;</span>
                            <span class="inline-flex items-center gap-1">
                                <span class="material-symbols-outlined text-sm text-gray-400">verified_user</span>
                                <span>PIC: {{ $picName }}</span>
                            <span class="text-gray-300">&middot;</span>
                            <span class="inline-flex items-center gap-1">
                                <span class="material-symbols-outlined text-sm text-gray-400">location_city</span>
                                <span class="text-gray-700 font-medium">{{ $order->branchLabel() }}</span>
                            </span>
                            </span>
                        </div>
                        <div class="text-xs text-gray-500 flex items-center gap-2 flex-shrink-0">
                            <span>{{ $order->items_count }} item</span>
                            @if ($order->isHandedOver())
                                <span class="text-gray-300">&middot;</span>
                                <span class="text-emerald-600 font-medium">Diterima oleh {{ $order->receivedBy->full_name ?? '-' }}</span>
                            @endif
                        </div>
                    </div>
                </a>
            @endforeach
        </div>

        @if ($orders->hasPages())
            <div class="mt-6">
                {{ $orders->links() }}
            </div>
        @endif
    @endif
@endsection