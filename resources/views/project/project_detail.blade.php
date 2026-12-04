@extends('layouts.app')

@section('title', 'Project · '.$name)

@section('content')
    @include('partials.page_header', [
        'icon' => 'folder_special',
        'title' => $name,
        'subtitle' => 'Daftar order project dan order maintenance terkait.',
    ])

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('project.index') }}"
            class="inline-flex items-center gap-1.5 text-sm font-medium text-[#5482B4] hover:text-[#052659] transition-colors">
            <span class="material-symbols-outlined text-base">arrow_back</span>
            Kembali ke daftar project
        </a>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('project.print', ['name' => $name]) }}" target="_blank"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white hover:bg-slate-50 text-[#052659] border border-slate-200 text-xs font-semibold rounded-lg transition-colors shadow-xs">
                <span class="material-symbols-outlined text-base">print</span>
                Cetak Project
            </a>
            @can('create', \App\Models\Order::class)
                <a href="{{ route('order.create', ['project_type' => \App\Models\Order::PROJECT_TYPE_LINKED, 'project_name' => $name]) }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-[#052659] hover:bg-[#5482B4] text-white text-xs font-semibold rounded-lg transition-colors shadow-xs">
                    <span class="material-symbols-outlined text-base">add_circle</span>
                    Buat Order Maintenance
                </a>
            @endcan
        </div>
    </div>

    {{-- CARD 1: ORDER PROJECT --}}
    <div class="bg-white p-6 rounded-xl border border-gray-200 shadow-sm mb-6">
        @include('partials.flash')

        <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
            <h2 class="text-xl font-semibold text-gray-700 flex items-center gap-2">
                Order Project
                <span class="px-2.5 py-1 text-xs font-bold bg-blue-100 text-[#052659] rounded-full">{{ $orders->total() }} Order</span>
            </h2>
            <div class="flex flex-wrap items-center gap-2">
                <div class="px-3.5 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-xs font-bold text-emerald-800 tabular-nums">
                    Grand Total: Rp {{ number_format((float) ($projectGrandTotal ?? 0), 0, ',', '.') }}
                </div>
            </div>
        </div>

        @include('project.parts.order_table', [
            'tableOrders' => $orders,
            'changeNotices' => $changeNotices,
            'emptyMessage' => 'Belum ada order untuk project ini.',
        ])

        @include('partials.pagination', ['paginator' => $orders])
    </div>

    {{-- CARD 2: ORDER MAINTENANCE UNTUK PROJECT INI --}}
    <div class="bg-white p-6 rounded-xl border border-gray-200 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
            <h2 class="text-xl font-semibold text-gray-700 flex items-center gap-2">
                Order Maintenance
                <span class="px-2.5 py-1 text-xs font-bold bg-indigo-100 text-indigo-800 rounded-full">{{ $maintenanceOrders->total() }} Order</span>
            </h2>
            <div class="flex flex-wrap items-center gap-2">
                <div class="px-3.5 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-xs font-bold text-emerald-800 tabular-nums">
                    Grand Total: Rp {{ number_format((float) ($maintenanceGrandTotal ?? 0), 0, ',', '.') }}
                </div>
            </div>
        </div>

        @include('project.parts.order_table', [
            'tableOrders' => $maintenanceOrders,
            'changeNotices' => $changeNotices,
            'emptyMessage' => 'Belum ada order maintenance untuk project ini.',
        ])

        @include('partials.pagination', ['paginator' => $maintenanceOrders])
    </div>

    <script>
        function toggleProjectOrderItems(orderId) {
            const row = document.getElementById('project-order-items-' + orderId);
            const btn = document.getElementById('btn-toggle-items-' + orderId);
            const icon = document.getElementById('icon-toggle-items-' + orderId);
            if (!row) return;

            const isHidden = row.classList.toggle('hidden');
            if (btn) btn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
            if (icon) icon.classList.toggle('rotate-180', !isHidden);
        }
    </script>
@endsection
