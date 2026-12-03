@extends('layouts.app')

@section('title', 'Cek Kondisi')

@section('content')
    {{-- =====================================================================
         HALAMAN LIST "CEK BARANG" — tema sesuai form order (light theme).
         Menampilkan order berstatus "Barang Sampai". Klik baris untuk masuk
         ke halaman cek per-order.
         ===================================================================== --}}
    {{-- HERO HEADER --}}
    @include('partials.hero_header', [
        'icon' => 'search',
        'title' => 'Cek Kondisi',
        'subtitle' => 'Pilih order barang yang sudah sampai untuk dicek',
    ])

    @include('partials.flash')

    {{-- SEARCH / FILTER --}}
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

    {{-- DAFTAR ORDER BARANG SAMPAI --}}
    @if ($orders->isEmpty())
        <div class="bg-white rounded-xl border border-gray-200 p-16 text-center">
            <span class="material-symbols-outlined text-5xl text-gray-300 mb-3 block">inventory_2</span>
            <p class="text-sm text-gray-400">Tidak ada order Selesai / Barang Sampai yang perlu dicek.</p>
        </div>
    @else
        <div class="space-y-3">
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
                <a href="/cek-barang/{{ $order->id }}" class="block bg-white rounded-xl border border-gray-200 shadow-sm hover:shadow-md transition-shadow duration-200 overflow-hidden border-l-4 {{ $statusAccent }} group">
                    <div class="flex items-center justify-between gap-3 px-4 pt-3 pb-2.5">
                        <div class="flex items-center gap-2 flex-wrap min-w-0">
                            <span class="text-[#5482B4] group-hover:text-[#052659] font-bold text-sm whitespace-nowrap">
                                {{ $order->no_order }}
                            </span>
                            @if (! $isSelesai || $isFullyDone)
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-semibold rounded-full border {{ $statusBadge }}">
                                    <span class="material-symbols-outlined text-sm leading-none">inventory_2</span>
                                    {{ $order->status }}
                                </span>
                            @endif
                        </div>
                        <div class="flex items-center gap-1 flex-shrink-0">
                            <span class="inline-flex items-center justify-center w-7 h-7 rounded-md bg-sky-50 text-sky-500 group-hover:bg-sky-100 transition-colors">
                                <span class="material-symbols-outlined text-base">arrow_forward</span>
                            </span>
                        </div>
                    </div>
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2 px-4 pb-3 pt-2 border-t border-gray-100">
                        <div class="flex items-center gap-x-2 gap-y-1 text-xs text-gray-500 flex-wrap min-w-0">
                            <span class="text-gray-700 font-medium">{{ $order->project_name ?? '-' }}</span>
                            <span class="text-xs font-medium px-2 py-0.5 rounded-full border {{ $typeColor }}">{{ $order->project_type ?? '-' }}</span>
                            <span class="text-gray-300">&middot;</span>
                            <span class="material-symbols-outlined text-sm text-gray-400">person</span>
                            <span>{{ $pemesan }}</span>
                            <span class="text-gray-300">&middot;</span>
                            <span class="material-symbols-outlined text-sm text-gray-400">verified_user</span>
                            <span>PIC: {{ $picName }}</span>
                            <span class="text-gray-300">&middot;</span>
                            <span class="inline-flex items-center gap-1">
                                <span class="material-symbols-outlined text-sm text-gray-400">location_city</span>
                                <span class="text-gray-700 font-medium">{{ $order->branchLabel() }}</span>
                            </span>
                        </div>
                        <div class="text-xs text-gray-400 flex-shrink-0">
                            {{ $order->items_count }} item
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 flex-wrap px-4 pb-3">
                        @foreach (\App\Models\Order::CEK_BLOCK_CONFIG as $blockKey => $cfg)
                            @php $done = $order->hasChecked($blockKey); @endphp
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-semibold rounded-full border {{ $done ? 'bg-emerald-50 text-emerald-600 border-emerald-200' : 'bg-gray-50 text-gray-400 border-gray-200' }}">
                                <span class="material-symbols-outlined text-sm leading-none">{{ $done ? 'check_circle' : 'radio_button_unchecked' }}</span>
                                {{ $cfg['label'] }}
                            </span>
                        @endforeach
                        @if ($order->isArrivalFullyChecked())
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-bold rounded-full bg-emerald-600 text-white">
                                <span class="material-symbols-outlined text-sm leading-none">verified</span>
                                Cek Selesai
                            </span>
                        @endif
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