@extends('layouts.app')

@section('title', 'Order Barang')

@section('content')
    {{-- HERO HEADER --}}
    @include('partials.hero_header', [
        'icon' => 'edit_document',
        'title' => 'Order Barang',
        'subtitle' => 'Kelola seluruh pesanan barang project',
        'action' => '<div class="flex flex-wrap items-center gap-2 self-start">'
            . '<a href="' . route('order.printRekap', request()->only(['q', 'status', 'filter', 'tab'])) . '" target="_blank" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white/15 text-white border border-white/25 rounded-lg text-sm font-semibold hover:bg-white/25 transition-all duration-200 backdrop-blur-sm">'
            . '<span class="material-symbols-outlined text-lg">print</span>'
            . 'Cetak Rekap</a>'
            . '<a href="' . route('order.export', request()->only(['q', 'status', 'filter', 'tab'])) . '" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white/15 text-white border border-white/25 rounded-lg text-sm font-semibold hover:bg-white/25 transition-all duration-200 backdrop-blur-sm">'
            . '<span class="material-symbols-outlined text-lg">download</span>'
            . 'Export CSV</a>'
            . (auth()->user()?->hasAnyRole(['admin', 'pic'])
                ? '<a href="/order/create" class="inline-flex items-center gap-2 px-5 py-2.5 bg-white text-[#052659] rounded-lg text-sm font-semibold hover:bg-blue-50 transition-all duration-200 shadow-lg hover:shadow-xl">'
                    . '<span class="material-symbols-outlined text-lg">add_circle</span>'
                    . 'Tambah Order</a>'
                : '')
            . '</div>',
    ])

    {{-- SEARCH --}}
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm mb-6">
        @include('partials.search_filter', [
            'placeholder' => 'Cari no. order, project, status...',
            'filters' => [
                [
                    'name' => 'status',
                    'options' => [
                        ['value' => '', 'label' => 'Semua Status', 'selected' => !request('status')],
                        ['value' => 'Draft', 'label' => 'Draft', 'selected' => request('status') == 'Draft'],
                        ['value' => 'Menunggu Purchasing', 'label' => 'Menunggu Purchasing', 'selected' => request('status') == 'Menunggu Purchasing'],
                        ['value' => 'Menunggu Keuangan', 'label' => 'Menunggu Keuangan', 'selected' => request('status') == 'Menunggu Keuangan'],
                        ['value' => 'Selesai', 'label' => 'Selesai', 'selected' => request('status') == 'Selesai'],
                        ['value' => 'Barang Sampai', 'label' => 'Barang Sampai', 'selected' => request('status') == 'Barang Sampai'],
                        ['value' => 'Ditolak', 'label' => 'Ditolak', 'selected' => request('status') == 'Ditolak'],
                    ],
                ],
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

    @if($projectTypes->isNotEmpty())
    {{-- Tab Bar --}}
        <div class="flex gap-2 mb-5 overflow-x-auto pb-1" role="tablist">
            @foreach($projectTypes as $index => $type)
                @php
                    $isActive = $type === $currentType;
                    $tabStyle = match($type) {
                        'Maintenance' => $isActive ? 'bg-blue-600 text-white shadow-md shadow-blue-200' : 'bg-blue-50 text-blue-700 hover:bg-blue-100 border border-blue-200',
                        'Asset Kantor' => $isActive ? 'bg-emerald-600 text-white shadow-md shadow-emerald-200' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200',
                        'Project' => $isActive ? 'bg-purple-600 text-white shadow-md shadow-purple-200' : 'bg-purple-50 text-purple-700 hover:bg-purple-100 border border-purple-200',
                        'RND' => $isActive ? 'bg-amber-600 text-white shadow-md shadow-amber-200' : 'bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200',
                        default => $isActive ? 'bg-gray-600 text-white shadow-md shadow-gray-200' : 'bg-gray-50 text-gray-700 hover:bg-gray-100 border border-gray-200',
                    };
                @endphp
                <a href="{{ request()->fullUrlWithQuery(['tab' => $type]) }}" role="tab" aria-selected="{{ $isActive ? 'true' : 'false' }}"
                    class="tab-button inline-flex items-center gap-2 px-4 py-2.5 rounded-lg text-sm font-semibold transition-all whitespace-nowrap {{ $tabStyle }}">
                    {{ $type }}
                    <span class="px-2 py-0.5 rounded-full text-xs font-bold
                        {{ $isActive ? 'bg-white/25 text-white' : 'bg-white text-gray-600 border border-gray-200' }}">
                        {{ $tabCounts[$type] ?? 0 }}
                    </span>
                </a>
            @endforeach
        </div>

        {{-- Tab Content --}}
        @foreach($projectTypes as $index => $type)
            @if ($type !== $currentType) @continue @endif
            @php
                $orders = $groupedOrders[$type] ?? null;
            @endphp
            <div id="tab-{{ $index }}" class="tab-content" role="tabpanel">
                @if ($orders === null || $orders->total() === 0)
                    <div class="bg-white rounded-xl border border-gray-200 p-16 text-center">
                        <span class="material-symbols-outlined text-5xl text-gray-300 mb-3 block">inbox</span>
                        <p class="text-sm text-gray-400">Tidak ada order di kategori ini.</p>
                    </div>
                @else
                    <div class="space-y-2">
                        @foreach ($orders as $key => $item)
                            @php
                                $statusConfig = match($item->status) {
                                    'Draft' => [
                                        'bg' => 'bg-gray-100', 'text' => 'text-gray-600', 'border' => 'border-gray-200',
                                        'icon' => 'edit_note', 'accent' => 'border-l-gray-400',
                                    ],
                                    'Menunggu Gudang' => [
                                        'bg' => 'bg-indigo-100', 'text' => 'text-indigo-600', 'border' => 'border-indigo-200',
                                        'icon' => 'warehouse', 'accent' => 'border-l-indigo-400',
                                    ],
                                    'Menunggu Purchasing' => [
                                        'bg' => 'bg-blue-100', 'text' => 'text-blue-600', 'border' => 'border-blue-200',
                                        'icon' => 'shopping_cart', 'accent' => 'border-l-blue-400',
                                    ],
                                    'Menunggu Keuangan' => [
                                        'bg' => 'bg-purple-100', 'text' => 'text-purple-600', 'border' => 'border-purple-200',
                                        'icon' => 'account_balance', 'accent' => 'border-l-purple-400',
                                    ],
                                    'Menunggu Purchasing (Final)' => [
                                        'bg' => 'bg-orange-100', 'text' => 'text-orange-600', 'border' => 'border-orange-200',
                                        'icon' => 'pending_actions', 'accent' => 'border-l-orange-400',
                                    ],
                                    'Selesai' => [
                                        'bg' => 'bg-emerald-100', 'text' => 'text-emerald-600', 'border' => 'border-emerald-200',
                                        'icon' => 'task_alt',
                                        'accent' => $item->handed_over_at ? 'border-l-emerald-400' : ($item->arrival_checked_at ? 'border-l-amber-400' : 'border-l-sky-400'),
                                    ],
                                    'Barang Sampai' => [
                                        'bg' => 'bg-sky-100', 'text' => 'text-sky-600', 'border' => 'border-sky-200',
                                        'icon' => 'inventory_2', 'accent' => 'border-l-sky-500',
                                    ],
                                    'Ditolak' => [
                                        'bg' => 'bg-red-100', 'text' => 'text-red-600', 'border' => 'border-red-200',
                                        'icon' => 'cancel', 'accent' => 'border-l-red-400',
                                    ],
                                    default => [
                                        'bg' => 'bg-yellow-100', 'text' => 'text-yellow-600', 'border' => 'border-yellow-200',
                                        'icon' => 'help', 'accent' => 'border-l-yellow-400',
                                    ],
                                };
                                $typeColor = match($type) {
                                    'Maintenance' => 'text-blue-600 bg-blue-50 border-blue-200',
                                    'Asset Kantor' => 'text-emerald-600 bg-emerald-50 border-emerald-200',
                                    'Project' => 'text-purple-600 bg-purple-50 border-purple-200',
                                    'RND' => 'text-amber-600 bg-amber-50 border-amber-200',
                                    default => 'text-gray-600 bg-gray-50 border-gray-200',
                                };
                                $gStatus = $item->is_gudang_approved == 1 ? 'approved' : ($item->is_gudang_approved == 2 ? 'rejected' : 'pending');
                                $pStatus = $item->is_purchasing_approved == 1 ? 'approved' : ($item->is_purchasing_approved == 2 ? 'rejected' : 'pending');
                                $kStatus = $item->is_finance_approved == 1 ? 'approved' : ($item->is_finance_approved == 2 ? 'rejected' : 'pending');
                            @endphp
                            <div class="bg-white rounded-xl border border-gray-200 shadow-sm hover:shadow-md transition-shadow duration-200 overflow-hidden border-l-4 {{ $statusConfig['accent'] }}">
                                {{-- Row 1: no_order + status badge (kiri) | grand total + actions (kanan) --}}
                                <div class="flex items-center justify-between gap-3 px-4 pt-3 pb-2.5">
                                    <div class="flex items-center gap-2 flex-wrap min-w-0">
                                        <a href="/order/{{ $item->id }}/show" class="text-[#5482B4] hover:text-[#052659] font-bold text-sm hover:underline whitespace-nowrap">
                                            {{ $item->no_order }}
                                        </a>
                                        @php
                                            $showStatusBadge = $item->status !== 'Selesai' || $item->handed_over_at !== null;
                                        @endphp
                                        @if ($showStatusBadge)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-semibold rounded-full {{ $statusConfig['bg'] }} {{ $statusConfig['text'] }}">
                                                <span class="material-symbols-outlined text-sm leading-none">{{ $statusConfig['icon'] }}</span>
                                                {{ $item->status }}
                                            </span>
                                        @endif
                                        @if (in_array($item->status, ['Selesai', 'Barang Sampai'], true))
                                            @php
                                                $orderListUser = auth()->user();
                                                $canOpenOrderCek = $orderListUser && ($orderListUser->hasAnyRole(['admin', 'purchase']) || ($orderListUser->hasRole('pic') && $item->ordered_by === $orderListUser->id));
                                                $canOpenOrderSerahTerima = $canOpenOrderCek;
                                            @endphp
                                            @if (! $item->arrival_checked_at)
                                                @if ($canOpenOrderCek)
                                                    <a href="/cek-barang/{{ $item->id }}"
                                                        class="inline-flex items-center gap-1 px-2.5 py-0.5 text-[11px] font-bold rounded-full bg-sky-100 text-sky-800 border border-sky-300 animate-pulse hover:animate-none hover:bg-sky-200 transition-colors">
                                                        <span class="material-symbols-outlined text-xs leading-none">fact_check</span>
                                                        <span>Siap Cek Kondisi →</span>
                                                    </a>
                                                @else
                                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 text-[11px] font-bold rounded-full bg-sky-100 text-sky-800 border border-sky-300 animate-pulse">
                                                        <span class="material-symbols-outlined text-xs leading-none">fact_check</span>
                                                        <span>Siap Cek Kondisi</span>
                                                    </span>
                                                @endif
                                            @elseif (! $item->handed_over_at)
                                                @if ($canOpenOrderSerahTerima)
                                                    <a href="/serah-terima/{{ $item->id }}"
                                                        class="inline-flex items-center gap-1 px-2.5 py-0.5 text-[11px] font-bold rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300 hover:bg-emerald-200 transition-colors">
                                                        <span class="material-symbols-outlined text-xs leading-none">inventory</span>
                                                        <span>Siap Serah Terima →</span>
                                                    </a>
                                                @else
                                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 text-[11px] font-bold rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300">
                                                        <span class="material-symbols-outlined text-xs leading-none">inventory</span>
                                                        <span>Siap Serah Terima</span>
                                                    </span>
                                                @endif
                                            @else
                                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 text-[11px] font-semibold rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                    <span class="material-symbols-outlined text-xs leading-none">verified</span>
                                                    <span>Sudah Serah Terima</span>
                                                </span>
                                            @endif
                                        @endif
                                        @php $notice = $changeNotices[$item->id] ?? null; @endphp
                                        @if ($notice)
                                            <a href="/order/{{ $item->id }}/show"
                                                class="inline-flex items-center gap-1 px-2.5 py-0.5 text-[11px] font-bold rounded-full bg-amber-100 text-amber-900 border border-amber-300 {{ ($notice['is_unread'] ?? false) ? 'animate-pulse hover:animate-none ring-2 ring-amber-300/60' : '' }}"
                                                title="{{ $notice['count'] }} perubahan oleh {{ implode(' & ', $notice['roles']) }}{{ $notice['last_by'] ? ' (terakhir: '.$notice['last_by'].')' : '' }}{{ $notice['last_at'] ? ', '.\Carbon\Carbon::parse($notice['last_at'])->format('d/m/Y H:i') : '' }}{{ !empty($notice['last_note']) ? ' — '.$notice['last_note'] : '' }}">
                                                <span class="material-symbols-outlined text-sm leading-none text-amber-700">notifications_active</span>
                                                <span>Diubah {{ implode(' & ', $notice['roles']) }}</span>
                                                <span class="px-1.5 rounded-full bg-amber-500 text-white tabular-nums">{{ $notice['count'] }}</span>
                                            </a>
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-3 flex-shrink-0">
                                        @php
                                            $showRealOnList = $item->grand_total_deal !== null && (
                                                (auth()->user()?->hasRole('keuangan') && ! auth()->user()?->hasAnyRole(['admin', 'purchase']))
                                                || (int) $item->is_purchasing_approved === 1
                                                || in_array($item->status, [\App\Models\Order::STATUS_WAITING_FINANCE, \App\Models\Order::STATUS_WAITING_PURCHASING_FINAL, \App\Models\Order::STATUS_DONE, \App\Models\Order::STATUS_ARRIVED], true)
                                            );
                                            $displayGrandTotal = $showRealOnList ? (float) $item->grand_total_deal : (float) $item->grand_total;
                                        @endphp
                                        <p class="text-xs font-bold whitespace-nowrap {{ $showRealOnList ? 'text-emerald-700' : 'text-gray-800' }}">Rp {{ number_format($displayGrandTotal, 0, ',', '.') }}</p>
                                        <div class="flex items-center gap-1">
                                            <a href="/order/{{ $item->id }}/show"
                                                class="inline-flex items-center justify-center w-7 h-7 rounded-md bg-[#052659]/5 text-[#5482B4] hover:bg-[#052659]/10 transition-colors"
                                                title="Lihat Detail">
                                                <span class="material-symbols-outlined text-base">visibility</span>
                                            </a>
                                            @can('delete', $item)
                                                <button type="button"
                                                    onclick="openDeleteOrderModal({{ $item->id }}, @js($item->no_order))"
                                                    class="inline-flex items-center justify-center w-7 h-7 rounded-md bg-red-50 text-red-500 hover:bg-red-100 hover:text-red-600 transition-colors cursor-pointer"
                                                    title="Hapus Order">
                                                    <span class="material-symbols-outlined text-base">delete</span>
                                                </button>
                                            @endcan
                                        </div>
                                    </div>
                                </div>

                                {{-- Row 2: meta info (kiri) + workflow status (kanan) --}}
                                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2 px-4 pb-3 pt-2 border-t border-gray-100">
                                    <div class="flex items-center gap-x-2 gap-y-1 text-xs text-gray-500 flex-wrap min-w-0">
                                        <span class="material-symbols-outlined text-sm text-gray-400">apartment</span>
                                        <span class="text-gray-700 font-medium">{{ $item->project_name ?? '-' }}</span>
                                        <span class="text-xs font-medium px-2 py-0.5 rounded-full border {{ $typeColor }}">{{ $type }}</span>
                                        <span class="text-gray-300">&middot;</span>
                                        <span class="material-symbols-outlined text-sm text-gray-400">person</span>
                                        <span>{{ $item->orderer->full_name ?? $item->ordered_by }}</span>
                                        <span class="text-gray-300">&middot;</span>
                                        <span class="material-symbols-outlined text-sm text-gray-400">calendar_today</span>
                                        <span>{{ \Carbon\Carbon::parse($item->tanggal_order)->format('d/m/Y') }}</span>
                                    </div>

                                    {{-- Workflow progress --}}
                                    <div class="flex items-center gap-1.5 flex-shrink-0">
                                        @php
                                            $steps = [
                                                ['label' => 'Purchasing', 'icon' => 'shopping_cart', 'status' => $pStatus, 'approvedColor' => 'bg-blue-500 text-white border-blue-500', 'rejectedColor' => 'bg-red-100 text-red-600 border-red-200', 'pendingColor' => 'bg-gray-100 text-gray-400 border-gray-200'],
                                                ['label' => 'Keuangan', 'icon' => 'payments', 'status' => $kStatus, 'approvedColor' => 'bg-amber-500 text-white border-amber-500', 'rejectedColor' => 'bg-red-100 text-red-600 border-red-200', 'pendingColor' => 'bg-gray-100 text-gray-400 border-gray-200'],
                                            ];
                                        @endphp
                                        @foreach($steps as $step)
                                            <div class="flex items-center gap-1 px-2 py-1 rounded-md text-[10px] font-medium border {{ $step['status'] == 'approved' ? $step['approvedColor'] : ($step['status'] == 'rejected' ? $step['rejectedColor'] : $step['pendingColor']) }}">
                                                <span class="material-symbols-outlined text-xs leading-none">{{ $step['icon'] }}</span>
                                                <span>{{ $step['label'] }}</span>
                                                @if($step['status'] == 'approved')
                                                    <span class="material-symbols-outlined text-xs leading-none">check_circle</span>
                                                @elseif($step['status'] == 'rejected')
                                                    <span class="material-symbols-outlined text-xs leading-none">cancel</span>
                                                @else
                                                    <span class="material-symbols-outlined text-xs leading-none">more_horiz</span>
                                                @endif
                                            </div>
                                        @endforeach
                                        @if($item->item_rejections_count > 0)
                                            <span class="inline-flex items-center gap-0.5 px-2 py-1 text-[10px] rounded-md bg-red-100 text-red-600 font-semibold">
                                                <span class="material-symbols-outlined text-xs leading-none">block</span>
                                                {{ $item->item_rejections_count }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if ($orders->hasPages())
                        <div class="mt-6">
                            {{ $orders->links() }}
                        </div>
                    @endif
                @endif
            </div>
        @endforeach
    @else
        <div class="bg-white p-16 rounded-xl border border-gray-200 shadow-sm text-center">
            <span class="material-symbols-outlined text-5xl text-gray-300 mb-3 block">folder_open</span>
            <h3 class="text-lg font-semibold text-gray-700 mb-1">Belum Ada Data</h3>
            <p class="text-gray-500 mb-5 text-sm">Mulai buat order pertama Anda.</p>
            @if(auth()->user()?->hasAnyRole(['admin', 'pic']))
                <a href="/order/create"
                    class="inline-flex items-center gap-2 bg-[#5482B4] hover:bg-[#052659] text-white px-6 py-2.5 rounded-lg text-sm font-semibold transition-all shadow-sm">
                    <span class="material-symbols-outlined text-lg">add_circle</span>
                    Tambah Order
                </a>
            @endif
        </div>
    @endif

    {{-- Modal Konfirmasi Hapus Order --}}
    <div id="confirmDeleteOrderModal" class="hidden fixed inset-0 z-50 bg-black/50 backdrop-blur-sm flex items-center justify-center p-4"
        onclick="if (event.target === this) closeDeleteOrderModal()">
        <div class="bg-white w-full max-w-md rounded-2xl shadow-xl overflow-hidden border border-gray-100">
            <div class="bg-gradient-to-r from-red-600 to-rose-600 text-white px-6 py-4 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-[20px]">delete_forever</span>
                    <h3 class="font-semibold text-sm uppercase tracking-wider">Konfirmasi Hapus Order</h3>
                </div>
                <button type="button" onclick="closeDeleteOrderModal()" class="text-white/80 hover:text-white cursor-pointer">
                    <span class="material-symbols-outlined text-[20px]">close</span>
                </button>
            </div>
            <div class="p-6 space-y-2.5 text-sm text-gray-700">
                <p>Yakin ingin menghapus order <strong id="deleteOrderNumber" class="font-mono text-[#052659]"></strong>?</p>
                <p class="text-xs text-red-700 bg-red-50 border border-red-200 rounded-lg px-3 py-2">
                    Data order, item, dan lampiran terkait akan dihapus permanen dan tidak bisa dikembalikan.
                </p>
            </div>
            <form id="deleteOrderForm" method="POST" action=""
                onsubmit="const btn = document.getElementById('btnConfirmDeleteOrder'); if (btn) btn.disabled = true;"
                class="flex items-center justify-end gap-2.5 px-6 py-4 bg-gray-50 border-t border-gray-100">
                @csrf
                <button type="button" onclick="closeDeleteOrderModal()"
                    class="px-4 py-2 border border-gray-300 text-gray-700 font-medium rounded-lg text-xs bg-white hover:bg-gray-50 cursor-pointer">
                    Batal
                </button>
                <button type="submit" id="btnConfirmDeleteOrder"
                    class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white font-semibold rounded-lg text-xs shadow-sm cursor-pointer">
                    Hapus Order
                </button>
            </form>
        </div>
    </div>

    <script>
        function openDeleteOrderModal(orderId, noOrder) {
            const form = document.getElementById('deleteOrderForm');
            const label = document.getElementById('deleteOrderNumber');
            const btn = document.getElementById('btnConfirmDeleteOrder');
            const modal = document.getElementById('confirmDeleteOrderModal');
            if (!form || !modal) return;
            form.action = '/order/' + orderId + '/delete';
            if (label) label.textContent = noOrder || ('#' + orderId);
            if (btn) btn.disabled = false;
            modal.classList.remove('hidden');
        }

        function closeDeleteOrderModal() {
            const modal = document.getElementById('confirmDeleteOrderModal');
            if (modal) modal.classList.add('hidden');
        }
    </script>
@endsection
