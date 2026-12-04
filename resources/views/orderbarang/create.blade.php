@extends('layouts.app')

@section('title', 'Form Order Barang')

@push('styles')
    <!-- Tom Select CSS/JS via Vite (bundled) -->
    @vite('resources/js/tom-select.js')
    <style>
        /* Sesuaikan tampilan Tom Select agar mirip dengan input Tailwind asli */
        .ts-control {
            border-radius: 0.5rem;
            padding: 0.625rem 0.875rem;
            border: 1px solid #e2e8f0;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
            font-size: 0.875rem;
            transition: all 0.2s ease;
        }

        .ts-control.focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .ts-dropdown {
            border-radius: 0.5rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            border: 1px solid #e2e8f0;
            z-index: 60;
        }

        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f5f9;
        }

        ::-webkit-scrollbar-thumb {
            background: #94a3b8;
            border-radius: 3px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #64748b;
        }
    </style>
@endpush

@section('content')
    @php
        $isReadOnly = isset($isView) && $isView;
        $authUser = auth()->user();
        $userRole = $authUser ? $authUser->primaryRole() : '';
        $canEdit = !$isReadOnly && (bool) $authUser?->hasAnyRole(['admin', 'pic', 'purchase']);
        $canEditView = $isReadOnly && isset($canEditView) && $canEditView;
        $orderBranch = isset($order) ? $order->branch() : 'bandung';
        $orderBranchLabel = isset($order) ? $order->branchLabel() : 'Bandung';
        $matchesOrderBranch = ! isset($order) || (bool) $authUser?->matchesBranch($orderBranch);
        $gudangMode = $isReadOnly && isset($order) && $order->status === \App\Models\Order::STATUS_WAITING_PURCHASING && (int) $order->is_purchasing_approved === 0 && (bool) $authUser?->hasAnyRole(['purchase', 'admin']) && $matchesOrderBranch;
        $hideEstimasi = $isReadOnly && isset($order) && (
            ($authUser?->hasRole('keuangan') && ! $authUser?->hasAnyRole(['admin', 'purchase']))
            || (int) $order->is_purchasing_approved === 1
            || in_array($order->status, [
                \App\Models\Order::STATUS_WAITING_FINANCE,
                \App\Models\Order::STATUS_WAITING_PURCHASING_FINAL,
                \App\Models\Order::STATUS_DONE,
                \App\Models\Order::STATUS_ARRIVED,
            ], true)
        );

        // Hak aksi workflow (Setuju/Tolak/Kirim): hanya di halaman detail (read-only) dan sesuai cabang order.
        $canActGudang      = false;
        $canActPicApproval = $isReadOnly && isset($order) && $authUser && $authUser->can('picApprove', $order);
        $canActPurchase    = $isReadOnly && isset($order) && (bool) $authUser?->hasRole('purchase') && $matchesOrderBranch && in_array($order->status, [\App\Models\Order::STATUS_WAITING_PURCHASING, \App\Models\Order::STATUS_WAITING_PURCHASING_FINAL], true);
        $canActFinance     = $isReadOnly && isset($order) && (bool) $authUser?->hasRole('keuangan') && $matchesOrderBranch && $order->status === \App\Models\Order::STATUS_WAITING_FINANCE && $order->is_finance_approved == 0;

        // PIC/Admin bisa kirim order ke Gudang hanya dari halaman detail (Draft saja; Ditolak harus edit dulu)
        $canKirimGudang = $isReadOnly && isset($order) && (bool) $authUser?->hasAnyRole(['admin', 'pic']) && $order->status === \App\Models\Order::STATUS_DRAFT;

        // Parsing project_type & project_name dari order (atau query prefill pada order baru)
        $projectType = $prefillProjectType ?? '';
        $projectNameValue = $prefillProjectName ?? '';
        if (isset($order)) {
            $projectType = $order->project_type ?? '';
            $projectNameValue = $order->project_name ?? '';
        }
        $projectTypeOptions = [...\App\Models\Order::PROJECT_TYPES, \App\Models\Order::PROJECT_TYPE_OTHER];
        $projectNames = $projectNames ?? collect();

        // Jenis project bebas lama tetap dipetakan ke opsi "Lainnya" saat edit.
        $isCustomProjectType = $projectType !== '' && ! in_array($projectType, $projectTypeOptions, true);
        $selectedProjectType = $isCustomProjectType ? \App\Models\Order::PROJECT_TYPE_OTHER : $projectType;
    @endphp

    <div class="max-w-7xl mx-auto">
        @include('partials.flash')

	@include('orderbarang.parts.header')

        {{-- ALASAN PENOLAKAN / REVISI ORDER (tingkat order: purchasing tolak / ditolak / dikembalikan keuangan) --}}
        @php
            $isFinanceRevision = isset($order)
                && $order->status === \App\Models\Order::STATUS_WAITING_PURCHASING
                && (int) $order->is_finance_approved === 2
                && filled($order->finance_note);
        @endphp
        @if (isset($order) && ($order->status === \App\Models\Order::STATUS_REJECTED || $isFinanceRevision))
            @php
                $orderRejectNote = $order->finance_note ?: $order->purchasing_note ?: $order->gudang_approval_note;
                if (blank($orderRejectNote) && $order->itemRejections && $order->itemRejections->count() > 0) {
                    $orderRejectNote = 'Beberapa item ditolak saat pengecekan item (lihat ringkasan Item Ditolak di bawah halaman).';
                }
            @endphp
            @if ($orderRejectNote)
                <div class="mb-6 rounded-2xl border {{ $isFinanceRevision ? 'border-amber-200 bg-amber-50/90' : 'border-rose-200 bg-rose-50/90' }} p-4 flex items-start gap-3 shadow-xs">
                    <div class="w-9 h-9 rounded-xl {{ $isFinanceRevision ? 'bg-amber-100' : 'bg-rose-100' }} flex items-center justify-center flex-shrink-0 mt-0.5">
                        <svg class="w-5 h-5 {{ $isFinanceRevision ? 'text-amber-600' : 'text-rose-600' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-bold {{ $isFinanceRevision ? 'text-amber-800' : 'text-rose-800' }} uppercase tracking-wider">
                            {{ $isFinanceRevision ? 'Ditolak Keuangan — Perlu Revisi Purchasing' : 'Alasan Penolakan' }}
                        </p>
                        <p class="text-sm font-medium {{ $isFinanceRevision ? 'text-amber-700' : 'text-rose-700' }} mt-0.5">{{ $orderRejectNote }}</p>
                    </div>
                </div>
            @endif
        @endif

        {{-- WORKFLOW STEPPER (khusus halaman detail) --}}
        @if ($isReadOnly && isset($order))
            @php
                $st = $order->status;
                $isRejectedOrder = $st === \App\Models\Order::STATUS_REJECTED;
                $step1State = in_array($st, [\App\Models\Order::STATUS_DRAFT, \App\Models\Order::STATUS_WAITING_PIC_APPROVAL], true) ? 'active' : 'done';
                $step2State = match (true) {
                    in_array($st, [\App\Models\Order::STATUS_WAITING_FINANCE, \App\Models\Order::STATUS_WAITING_PURCHASING_FINAL, \App\Models\Order::STATUS_DONE, \App\Models\Order::STATUS_ARRIVED], true) => 'done',
                    $st === \App\Models\Order::STATUS_WAITING_PURCHASING || $st === \App\Models\Order::STATUS_WAITING_GUDANG => 'active',
                    $isRejectedOrder && ((int) $order->is_purchasing_approved === 1 || (int) $order->is_finance_approved === 2) => 'done',
                    $isRejectedOrder && ((int) $order->is_purchasing_approved === 2 || (int) $order->is_gudang_approved === 2) => 'rejected',
                    default => 'pending',
                };
                $step3State = match (true) {
                    in_array($st, [\App\Models\Order::STATUS_WAITING_PURCHASING_FINAL, \App\Models\Order::STATUS_DONE, \App\Models\Order::STATUS_ARRIVED], true) => 'done',
                    $st === \App\Models\Order::STATUS_WAITING_FINANCE => 'active',
                    (int) $order->is_finance_approved === 2 => 'rejected',
                    $isRejectedOrder && (int) $order->is_finance_approved === 1 => 'done',
                    default => 'pending',
                };
                $step4State = match (true) {
                    $order->isArrivalFullyChecked() => 'done',
                    in_array($st, [\App\Models\Order::STATUS_DONE, \App\Models\Order::STATUS_ARRIVED], true) && ! $order->isArrivalFullyChecked() => 'active',
                    $st === \App\Models\Order::STATUS_WAITING_PURCHASING_FINAL => 'active',
                    default => 'pending',
                };
                $workflowSteps = [
                    ['num' => 1, 'label' => $st === \App\Models\Order::STATUS_WAITING_PIC_APPROVAL ? 'PIC Approval' : 'Pemesan', 'state' => $step1State],
                    ['num' => 2, 'label' => 'Purchasing', 'state' => $step2State],
                    ['num' => 3, 'label' => 'Keuangan', 'state' => $step3State],
                    ['num' => 4, 'label' => $st === \App\Models\Order::STATUS_WAITING_PURCHASING_FINAL ? 'Purchasing (Final)' : 'Cek Barang', 'state' => $step4State],
                ];
                $canOpenCekBanner = (bool) $authUser?->hasRole('admin')
                    || ($authUser?->hasRole('purchase') && $matchesOrderBranch)
                    || ($authUser?->hasRole('pic') && $order->ordered_by === auth()->id());
            @endphp
            @if (! $matchesOrderBranch && $authUser?->hasAnyRole(['purchase', 'keuangan', 'gudang']))
                <div class="mb-4 rounded-2xl border border-slate-200 bg-slate-50 px-5 py-3 flex items-center gap-3 text-xs text-slate-600 shadow-2xs">
                    <span class="material-symbols-outlined text-[18px] text-slate-500">location_on</span>
                    <span>Order tujuan <strong>{{ $order->deliver_to ?: $orderBranchLabel }}</strong> diproses oleh tim cabang <strong>{{ $orderBranchLabel }}</strong> (Anda sedang melihat dalam mode baca).</span>
                </div>
            @endif
            <div class="mb-6 bg-white rounded-2xl border border-slate-200/80 shadow-xs px-5 py-3.5">
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    @foreach ($workflowSteps as $step)
                        @php
                            $circleClass = match ($step['state']) {
                                'done' => 'bg-emerald-500 text-white border-emerald-500',
                                'active' => 'bg-blue-600 text-white border-blue-600 ring-4 ring-blue-100',
                                'rejected' => 'bg-rose-500 text-white border-rose-500',
                                default => 'bg-slate-100 text-slate-400 border-slate-200',
                            };
                            $textClass = match ($step['state']) {
                                'done' => 'text-emerald-700',
                                'active' => 'text-blue-700 font-bold',
                                'rejected' => 'text-rose-700 font-bold',
                                default => 'text-slate-400',
                            };
                            $subLabel = match ($step['state']) {
                                'done' => 'Selesai',
                                'active' => 'Sedang diproses',
                                'rejected' => 'Ditolak',
                                default => 'Menunggu',
                            };
                        @endphp
                        <div class="flex items-center gap-3 px-2 py-1 rounded-xl {{ $step['state'] === 'active' ? 'bg-blue-50/70' : ($step['state'] === 'rejected' ? 'bg-rose-50/70' : '') }}">
                            <span class="w-7 h-7 rounded-full border text-xs font-bold flex items-center justify-center flex-shrink-0 {{ $circleClass }}">
                                @if ($step['state'] === 'done')
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                    </svg>
                                @elseif ($step['state'] === 'rejected')
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                    </svg>
                                @else
                                    {{ $step['num'] }}
                                @endif
                            </span>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold truncate {{ $textClass }}">{{ $step['num'] }}. {{ $step['label'] }}</p>
                                <p class="text-[10px] {{ $step['state'] === 'pending' ? 'text-slate-400' : 'text-slate-500' }}">{{ $subLabel }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            @if (in_array($st, [\App\Models\Order::STATUS_DONE, \App\Models\Order::STATUS_ARRIVED], true) && ! $order->isArrivalFullyChecked())
                <div class="mb-6 rounded-2xl border border-sky-200 bg-sky-50/90 px-5 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
                    <div class="flex items-center gap-3">
                        <span class="w-9 h-9 rounded-xl bg-sky-100 text-sky-600 flex items-center justify-center flex-shrink-0 relative">
                            <span class="w-2.5 h-2.5 rounded-full bg-sky-500 animate-ping absolute"></span>
                            <span class="material-symbols-outlined text-[19px]">fact_check</span>
                        </span>
                        <div>
                            <p class="text-sm font-bold text-sky-950">Disetujui Keuangan — Siap Cek Kondisi Barang</p>
                            <p class="text-xs text-sky-700">Order selesai disetujui. Lanjutkan pemeriksaan kondisi barang (Purchasing &amp; PIC).</p>
                        </div>
                    </div>
                    @if ($canOpenCekBanner)
                        <a href="/cek-barang/{{ $order->id }}"
                            class="inline-flex items-center gap-2 px-4 py-2 bg-sky-600 hover:bg-sky-700 text-white text-xs sm:text-sm font-bold rounded-xl transition-colors shadow-xs flex-shrink-0">
                            <span>Lanjut ke Cek Kondisi</span>
                            <span aria-hidden="true">→</span>
                        </a>
                    @endif
                </div>
            @endif
        @endif

        <form id="orderForm" action="{{ isset($order) ? '/order/' . $order->id . '/update' : '/order' }}" method="POST"
            class="space-y-6" onsubmit="prepareItemsData()" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="items_data" id="itemsDataInput" value="[]">

            <!-- CARD: Informasi Order -->
            <div class="bg-white rounded-2xl shadow-xs border border-slate-200/80 relative z-20">
                <div class="px-6 py-3.5 border-b border-slate-200/80 bg-[#052659] rounded-t-2xl flex items-center gap-2.5">
                    <svg class="w-5 h-5 text-blue-200" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                    </svg>
                    <h3 class="text-sm font-bold text-white uppercase tracking-wider">Informasi Order</h3>
                </div>
                <div class="p-6 space-y-5">

                    @if ($isReadOnly)
                    {{-- ===== READ-ONLY DISPLAY MODE ===== --}}
                        @php
                            $statusPill = match($order->status) {
                                'Draft' => 'bg-yellow-100 text-yellow-700 border-yellow-200',
                                'Ditolak' => 'bg-red-100 text-red-700 border-red-200',
                                'Selesai' => 'bg-emerald-100 text-emerald-700 border-emerald-200',
                                'Barang Sampai' => 'bg-sky-100 text-sky-700 border-sky-200',
                                'Menunggu Gudang' => 'bg-indigo-100 text-indigo-700 border-indigo-200',
                                'Menunggu Keuangan' => 'bg-purple-100 text-purple-700 border-purple-200',
                                default => 'bg-blue-100 text-blue-700 border-blue-200',
                            };
                            $typeBadge = match($projectType) {
                                'Maintenance' => 'bg-blue-100 text-blue-700 border-blue-200',
                                'Asset Kantor' => 'bg-emerald-100 text-emerald-700 border-emerald-200',
                                'Project' => 'bg-purple-100 text-purple-700 border-purple-200',
                                'RND' => 'bg-amber-100 text-amber-700 border-amber-200',
                                default => 'bg-slate-100 text-slate-700 border-slate-200',
                            };
                        @endphp

                        {{-- Top Hero Row --}}
                        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                            <div class="min-w-0 space-y-1.5">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="inline-flex px-2.5 py-0.5 text-[11px] font-bold rounded-full border {{ $typeBadge }}">{{ $projectType ?: '-' }}</span>
                                    <span class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">Nama Project</span>
                                </div>
                                <h4 class="text-base sm:text-lg font-bold text-slate-900 break-words">{{ $projectNameValue ?: '-' }}</h4>
                            </div>
                            <div class="flex flex-wrap items-center gap-3 md:text-right flex-shrink-0">
                                <div class="bg-slate-50 border border-slate-200/80 rounded-xl px-3.5 py-2">
                                    <span class="block text-[10px] font-semibold text-slate-400 uppercase tracking-wider">No. Order</span>
                                    <span class="text-sm font-mono font-bold text-[#052659]">{{ $order->no_order }}</span>
                                </div>
                                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold rounded-full border {{ $statusPill }}">
                                    <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
                                    {{ $order->status }}
                                </span>
                            </div>
                        </div>

                        {{-- 5-Column Metadata Strip --}}
                        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4 pt-4 border-t border-slate-100">
                            <div>
                                <span class="block text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1">Tanggal Order</span>
                                <p class="text-sm font-semibold text-slate-800">{{ \Carbon\Carbon::parse($order->tanggal_order)->format('d/m/Y') }}</p>
                            </div>
                            <div>
                                <span class="block text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1">Request Date</span>
                                <p class="text-sm font-semibold text-slate-800">{{ $order->request_date ? \Carbon\Carbon::parse($order->request_date)->format('d/m/Y') : '-' }}</p>
                            </div>
                            <div>
                                <span class="block text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1">Estimasi</span>
                                <p class="text-sm font-semibold text-slate-800">{{ $order->deliver_date ? \Carbon\Carbon::parse($order->deliver_date)->format('d/m/Y') : '-' }}</p>
                            </div>
                            <div>
                                <span class="block text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1">Delivery To</span>
                                <p class="text-sm font-semibold text-slate-800">{{ $order->deliver_to ?: '-' }}</p>
                            </div>
                            <div>
                                <span class="block text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1">Cabang</span>
                                <p class="text-sm font-semibold text-slate-800">{{ $order->branchLabel() }}</p>
                            </div>
                        </div>

                        {{-- Bottom Info Grid --}}
                        <div class="grid grid-cols-1 lg:grid-cols-4 gap-4 pt-4 border-t border-slate-100">
                            <div class="lg:col-span-2">
                                <span class="block text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1">Address</span>
                                <p class="text-sm font-semibold text-slate-800 leading-relaxed">{{ $order->address ?: '-' }}</p>
                            </div>
                            <div>
                                <span class="block text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1.5">Pemesan</span>
                                <div class="flex items-center gap-2">
                                    <span class="w-7 h-7 rounded-lg bg-slate-100 text-slate-500 inline-flex items-center justify-center flex-shrink-0">
                                        <span class="material-symbols-outlined text-[16px]">person</span>
                                    </span>
                                    <p class="text-sm font-semibold text-slate-800 truncate">{{ $order->orderer->full_name ?? '-' }}</p>
                                </div>
                            </div>
                            <div>
                                <span class="block text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1.5">PIC Approved</span>
                                <div class="flex items-center gap-2">
                                    <span class="w-7 h-7 rounded-lg bg-blue-50 text-blue-600 inline-flex items-center justify-center flex-shrink-0">
                                        <span class="material-symbols-outlined text-[16px]">badge</span>
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-slate-800 truncate">{{ $order->picApproved->full_name ?? '-' }}</p>
                                        @if ($order->picApproved)
                                            <p class="text-[11px] text-slate-500 truncate">
                                                {{ $order->picApproved->position_name ? $order->picApproved->position_name . ' · ' : '' }}{{ $order->picApproved->id_number }}
                                            </p>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                    @else
                    {{-- ===== EDIT / CREATE MODE ===== --}}
                        <!-- Row 1: No. Order, Tanggal Order, Status -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                            <div>
                                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">No. Order</label>
                                <input type="text" name="no_order" id="noOrderPreviewInput"
                                    value="{{ isset($order) ? $order->no_order : (isset($newOrderNumber) ? $newOrderNumber : 'ORD-' . time()) }}"
                                    readonly
                                    class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-700 font-mono">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">Tanggal Order</label>
                                <input type="date" name="tanggal_order"
                                    value="{{ isset($order) ? $order->tanggal_order : \Carbon\Carbon::now()->format('Y-m-d') }}"
                                    readonly
                                    class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-700">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">Status</label>
                                <div class="w-full px-4 py-2.5 rounded-lg flex items-center gap-2
                                    @if (!isset($order) || $order->status === 'Draft') bg-yellow-50 border border-yellow-200
                                    @elseif ($order->status === 'Ditolak') bg-red-50 border border-red-200
                                    @elseif ($order->status === 'Selesai') bg-green-50 border border-green-200
                                    @else bg-blue-50 border border-blue-200
                                    @endif">
                                    <span class="w-2 h-2 rounded-full flex-shrink-0
                                        @if (!isset($order) || $order->status === 'Draft') bg-yellow-500
                                        @elseif ($order->status === 'Ditolak') bg-red-500
                                        @elseif ($order->status === 'Selesai') bg-green-500
                                        @else bg-blue-500
                                        @endif"></span>
                                    <span class="text-sm font-semibold
                                        @if (!isset($order) || $order->status === 'Draft') text-yellow-700
                                        @elseif ($order->status === 'Ditolak') text-red-700
                                        @elseif ($order->status === 'Selesai') text-green-700
                                        @else text-blue-700
                                        @endif">
                                        {{ isset($order) ? $order->status : 'Draft' }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Row 2: Project Type & Name -->
                        <div class="grid grid-cols-1 md:grid-cols-6 gap-5">
                            <div class="md:col-span-2">
                                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">
                                    Jenis Project <span class="text-red-500">*</span>
                                </label>
                                <select name="project_type" id="projectTypeInput" required
                                    onchange="toggleProjectFields()"
                                    class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                                    <option value="" disabled {{ !isset($order) || !$selectedProjectType ? 'selected' : '' }}>Pilih Jenis...</option>
                                    @foreach ($projectTypeOptions as $type)
                                        <option value="{{ $type }}" {{ $selectedProjectType === $type ? 'selected' : '' }}>{{ $type }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-4">
                                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">
                                    Nama Project <span class="text-red-500">*</span>
                                </label>

                                {{-- Jenis Maintenance: pilih/cari dari daftar project bertipe "Project" --}}
                                <div id="projectNameSelectWrap">
                                    <select name="project_name" id="projectNameSelect" required
                                        class="searchable-select w-full">
                                        <option value="" {{ !$projectNameValue ? 'selected' : '' }}>Ketik untuk cari atau pilih project...</option>
                                        @foreach ($projectNames as $projectName)
                                            <option value="{{ $projectName }}" {{ $projectNameValue === $projectName ? 'selected' : '' }}>{{ $projectName }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                {{-- Jenis Project: dropdown pilih project yang ada atau ketik nama project baru --}}
                                <div id="projectNameProjectWrap" class="hidden">
                                    <select name="project_name" id="projectNameProjectSelect" required data-create="true"
                                        class="searchable-select w-full">
                                        <option value="" {{ !$projectNameValue ? 'selected' : '' }}>Pilih project atau ketik nama project baru...</option>
                                        @foreach ($projectNames as $projectName)
                                            <option value="{{ $projectName }}" {{ $projectNameValue === $projectName ? 'selected' : '' }}>{{ $projectName }}</option>
                                        @endforeach
                                        @if ($projectNameValue !== '' && ! $projectNames->contains($projectNameValue))
                                            <option value="{{ $projectNameValue }}" selected>{{ $projectNameValue }}</option>
                                        @endif
                                    </select>
                                </div>

                                {{-- Jenis lain: ketik manual --}}
                                <input type="text" name="project_name" id="projectNameInput" required
                                    value="{{ $projectNameValue }}"
                                    placeholder="Ketik nama project..."
                                    class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                            </div>
                        </div>

                        <!-- Row 3: Dates -->
                        @php
                            $todayDate = \Carbon\Carbon::now('Asia/Jakarta')->format('Y-m-d');
                            $currentRequestDate = old('request_date', isset($order) ? $order->request_date : $todayDate);
                            $requestDateMin = (isset($order) && $order->request_date && $order->request_date < $todayDate)
                                ? $order->request_date
                                : $todayDate;
                        @endphp
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                            <div>
                                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">
                                    Request Date <span class="text-red-500">*</span>
                                </label>
                                <input type="date" name="request_date" id="requestDateInput"
                                    value="{{ $currentRequestDate }}"
                                    min="{{ $requestDateMin }}" required
                                    class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">
                                    Estimasi <span class="text-red-500">*</span>
                                </label>
                                <input type="date" name="deliver_date" id="deliverDateInput"
                                    value="{{ isset($order) ? $order->deliver_date : '' }}"
                                    min="{{ $todayDate }}" required
                                    class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                            </div>
                            <div>
                                @php
                                    $deliverToPresets = ['Bandung', 'Jakarta', 'Semarang'];
                                    $currentDeliverTo = old('deliver_to', isset($order) ? ($order->deliver_to ?: 'Bandung') : 'Bandung');
                                    $isDeliverToOther = $currentDeliverTo !== '' && ! in_array($currentDeliverTo, $deliverToPresets, true);
                                @endphp
                                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">
                                    Delivery To <span class="text-red-500">*</span>
                                </label>
                                <div class="flex gap-1 p-1 bg-gray-100 rounded-lg">
                                    @foreach(['Bandung', 'Jakarta', 'Semarang', 'Lainnya'] as $city)
                                        @php
                                            $isActiveCity = $city === 'Lainnya' ? $isDeliverToOther : ($currentDeliverTo === $city);
                                        @endphp
                                        <button type="button" onclick="setDeliverTo('{{ $city }}')"
                                            class="flex-1 py-2 px-1 text-xs sm:text-sm font-medium rounded-md transition-all duration-200 cursor-pointer
                                            {{ $isActiveCity
                                                ? 'bg-white text-gray-900 shadow-sm' 
                                                : 'text-gray-600 hover:text-gray-900 hover:bg-white/50' }}">
                                            {{ $city }}
                                        </button>
                                    @endforeach
                                    <input type="hidden" id="deliverToInput" name="deliver_to"
                                        value="{{ $currentDeliverTo }}">
                                </div>
                            </div>
                        </div>

                        <!-- Row 4: Address (full width) -->
                        <div>
                            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">
                                Address <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="address" required
                                placeholder="Jl. Moh. Toha No. 43, Bandung"
                                value="{{ isset($order) ? $order->address : '' }}"
                                class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                        </div>

                        <!-- Row 5: Pemesan, PIC Approved -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 pt-4 border-t border-gray-100">
                            <div>
                                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">Pemesan</label>
                                <input type="text"
                                    value="{{ isset($order) ? ($order->orderer->full_name ?? '-') : (auth()->user()->full_name ?? '-') }}"
                                    readonly
                                    class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-700 cursor-not-allowed">
                                <input type="hidden" name="ordered_by" value="{{ isset($order) ? $order->ordered_by : auth()->id() }}">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">
                                    PIC Approved <span class="text-red-500">*</span>
                                </label>
                                <select name="pic_approved" id="picApprovedSelect" required
                                    class="searchable-select w-full">
                                    <option value="" disabled {{ !isset($order) || !$order->pic_approved ? 'selected' : '' }}>Pilih PIC...</option>
                                    @foreach ($picUsers as $user)
                                        @php
                                            // Cari PIC bisa lewat nama, NIK, atau inisial (mis. "ASH").
                                            $initials = collect(preg_split('/\s+/u', trim((string) $user->full_name)) ?: [])
                                                ->filter()
                                                ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
                                                ->implode('');
                                            $searchText = trim($user->full_name.' '.$user->id_number.' '.$initials);
                                            $picMeta = trim(($user->position_name ? $user->position_name.' · ' : '').$user->id_number);
                                        @endphp
                                        <option value="{{ $user->id }}"
                                            data-search="{{ $searchText }}"
                                            {{ isset($order) && $order->pic_approved == $user->id ? 'selected' : '' }}>
                                            {{ $user->full_name }} ({{ $picMeta }})
                                        </option>
                                    @endforeach
                                </select>
                                <p class="mt-1.5 text-xs text-gray-400">
                                    Pilih PIC yang akan menyetujui order ini. Cari lewat nama, NIK, atau inisial.
                                </p>
                            </div>
                        </div>
                    @endif

                </div>
            </div>

            <!-- CARD: Ordering Items -->
            <div class="bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
                <div class="px-6 py-3.5 border-b border-slate-200/80 bg-[#052659] flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <svg class="w-5 h-5 text-blue-200" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                        </svg>
                        <h3 class="text-sm font-bold text-white uppercase tracking-wider">Daftar Item</h3>
                    </div>
                    <span class="text-[11px] font-medium text-blue-200/90 hidden sm:inline">
                        Klik nama item atau tombol detail untuk melihat informasi lengkap
                    </span>
                </div>
                <div class="overflow-x-auto">
                    {{-- PERBAIKAN 1: tambah id agar CSS read-only hanya menarget tabel ini --}}
                    <table id="orderItemsTable" class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-[#162b5d] border-b border-slate-200 text-[11px] font-bold text-white uppercase tracking-wider">
                                <th class="px-3.5 py-3.5 text-center w-12">No.</th>
                                <th class="px-4 py-3.5 text-left min-w-[170px]">Brand / Item</th>
                                <th class="px-4 py-3.5 text-left min-w-[160px]">Supplier</th>
                                <th class="px-4 py-3.5 text-left min-w-[180px]">Spesifikasi</th>
                                @if (!$hideEstimasi)
                                    <th class="px-4 py-3.5 text-right whitespace-nowrap">Est. Harga</th>
                                @endif
                                <th class="px-4 py-3.5 text-right whitespace-nowrap">Harga Real</th>
                                <th class="px-3.5 py-3.5 text-center w-20 whitespace-nowrap">Qty</th>
                                <th class="px-3.5 py-3.5 text-center w-24 whitespace-nowrap">Satuan</th>
                                <th class="px-4 py-3.5 text-right whitespace-nowrap">Total</th>
                                <th class="px-4 py-3.5 text-center w-36 min-w-[140px] whitespace-nowrap">
                                    {{ $isReadOnly && !$gudangMode ? 'Detail' : 'Aksi' }}
                                </th>
                            </tr>
                        </thead>
                        <tbody id="orderItemsTableBody" class="divide-y divide-slate-100 text-sm">
                            @if (!isset($order) || !$order->items || $order->items->count() == 0)
                                <tr id="emptyItemRow">
                                    <td colspan="{{ $hideEstimasi ? 9 : 10 }}" class="px-6 py-10 text-center text-sm text-gray-400">
                                        Belum ada item. Klik <span class="font-semibold text-blue-600">+ Tambah Item</span> untuk menambahkan barang.
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
                
                <!-- Footer -->
                <div class="px-6 py-4 border-t border-slate-200/80 bg-slate-50/50 flex flex-wrap items-center justify-between gap-4">
                    @if (!$isReadOnly || $gudangMode)
                        <button type="button" onclick="openModal('A')"
                            class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs sm:text-sm font-semibold rounded-xl transition-all duration-200 shadow-xs hover:shadow-md cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                            </svg>
                            Tambah Item
                        </button>
                    @else
                        <div></div>
                    @endif

                    <div class="flex items-center gap-3 sm:gap-5 flex-wrap justify-end ml-auto">
                        @if (!$hideEstimasi)
                            <div class="flex items-center gap-2.5 bg-white border border-slate-200 px-4 py-2 rounded-xl shadow-2xs">
                                <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Sub Total Est.</span>
                                <span id="subtotalA" class="text-sm font-extrabold text-slate-800 tabular-nums">Rp 0</span>
                            </div>
                        @endif
                        <div class="flex items-center gap-2.5 bg-emerald-50/90 border border-emerald-200 px-4 py-2 rounded-xl shadow-2xs">
                            <span class="text-[11px] font-bold text-emerald-700 uppercase tracking-wider">Total Real</span>
                            <span id="totalDealA" class="text-sm font-extrabold text-emerald-800 tabular-nums">-</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- CARD: Lampiran -->
            @php $hasAttachments = isset($order) && $order->attachments && count($order->attachments) > 0; @endphp
            @php $attachmentTotal = $hasAttachments ? count($order->attachments) : 0; $attachmentTotalType = ''; @endphp
            <div class="bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
                <div class="px-6 py-3.5 border-b border-slate-200/80 bg-[#052659] flex items-center justify-between gap-2.5">
                    <div class="flex items-center gap-2.5">
                        <svg class="w-5 h-5 text-blue-200" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/>
                        </svg>
                        <h3 class="text-sm font-bold text-white uppercase tracking-wider">Lampiran</h3>
                    </div>
                    @if ($isReadOnly)
                        <span class="px-2.5 py-1 rounded-full bg-white/15 text-white text-xs font-semibold tabular-nums">
                            <span id="attachmentCount">{{ $attachmentTotal }}</span> File
                        </span>
                    @endif
                </div>
                <div class="p-6">

                    {{-- Pending upload preview --}}
                    @if (!$isReadOnly)
                        <div id="selectedFilesList" class="hidden mb-4 rounded-xl border-2 border-dashed border-blue-200 bg-blue-50/40 overflow-hidden">
                            <div class="flex items-center justify-between px-4 py-3 border-b border-blue-100/80 bg-blue-50">
                                <span class="text-xs font-bold text-[#052659] uppercase tracking-wider flex items-center gap-1.5">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/>
                                    </svg>
                                    File yang akan diupload
                                </span>
                                <button type="button" onclick="clearSelectedFiles()" class="inline-flex items-center gap-1 text-xs font-semibold text-red-500 hover:text-red-700 px-2 py-1 rounded-md hover:bg-red-50 transition-colors">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/>
                                    </svg>
                                    Hapus Semua
                                </button>
                            </div>
                            <div id="selectedFilesContent" class="p-3 space-y-2 max-h-56 overflow-y-auto pr-1"></div>
                        </div>
                    @endif

                    @if ($hasAttachments)
                        @if (!$isReadOnly)
                            <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 mb-2.5 rounded-xl bg-slate-50 border border-slate-200/80">
                                <span class="text-xs font-bold text-slate-700">
                                    Lampiran Tersimpan ({{ count($order->attachments) }})
                                </span>
                                <label class="inline-flex items-center gap-2 text-xs font-semibold text-red-600 hover:text-red-700 cursor-pointer select-none">
                                    <input type="checkbox" id="selectAllRemoveAttachments" onchange="toggleAllRemoveAttachments(this)" class="w-4 h-4 rounded accent-red-600 cursor-pointer">
                                    <span>Ceklis Semua Hapus</span>
                                    <span class="text-[11px] font-normal text-slate-400">(terhapus saat Simpan)</span>
                                </label>
                            </div>
                        @endif
                        <div class="{{ $isReadOnly ? 'grid grid-cols-1 md:grid-cols-2 gap-3' : 'space-y-2' }} max-h-[360px] overflow-y-auto pr-1">
                            @foreach ($order->attachments as $index => $attachment)
                                @php
                                    $path = \App\Models\Order::attachmentPath($attachment);
                                    $filename = \App\Models\Order::attachmentName($attachment);
                                    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                                    $filepath = storage_path('app/public/' . $path);
                                    $filesize = file_exists($filepath) ? filesize($filepath) : 0;
                                    $sizeStr = $filesize > 0 ? (
                                        $filesize >= 1048576 ? number_format($filesize / 1048576, 2) . ' MB' :
                                        ($filesize >= 1024 ? number_format($filesize / 1024, 2) . ' KB' :
                                        $filesize . ' B'
                                    ) ) : '-';
                                    $iconColor = match(true) {
                                        in_array($ext, ['pdf']) => 'text-red-500 bg-red-50',
                                        in_array($ext, ['doc', 'docx']) => 'text-blue-500 bg-blue-50',
                                        in_array($ext, ['xls', 'xlsx', 'csv']) => 'text-emerald-500 bg-emerald-50',
                                        in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']) => 'text-purple-500 bg-purple-50',
                                        in_array($ext, ['zip', 'rar', '7z']) => 'text-orange-500 bg-orange-50',
                                        default => 'text-gray-500 bg-gray-50',
                                    };
                                    $url = Storage::url($path);
                                @endphp
                                {{-- File row --}}
                                <div data-attachment-row class="group flex items-center gap-3 p-3 rounded-xl border border-slate-200/70 bg-white hover:bg-blue-50/60 hover:border-blue-200 transition-colors duration-150 cursor-pointer" onclick="openAttachmentModal({{ $index }})">
                                    <div class="w-9 h-9 rounded-lg {{ $iconColor }} flex items-center justify-center flex-shrink-0">
                                        <span class="text-[11px] font-bold uppercase">{{ $ext ?: '?' }}</span>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <button type="button" onclick="event.stopPropagation(); openAttachmentModal({{ $index }})"
                                            class="text-sm font-semibold text-[#5482B4] hover:text-[#052659] truncate block w-full text-left leading-tight cursor-pointer">
                                            {{ $filename }}
                                        </button>
                                        <p class="text-[11px] text-gray-400 mt-0.5">{{ $sizeStr }}</p>
                                    </div>
                                    <div class="flex items-center gap-1.5 flex-shrink-0">
                                        <button type="button" onclick="event.stopPropagation(); openAttachmentModal({{ $index }})"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 text-[11px] font-semibold text-[#052659] bg-[#5482B4]/10 hover:bg-[#5482B4]/20 rounded-lg transition-colors cursor-pointer">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                            </svg>
                                            Lihat
                                        </button>
                                        @if (!$isReadOnly)
                                            <label onclick="event.stopPropagation()" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-[11px] font-semibold text-red-500 bg-red-50 hover:bg-red-100 rounded-lg transition-colors cursor-pointer select-none">
                                                <input type="checkbox" name="remove_attachments[]" value="{{ $path }}" onchange="syncRemoveAttachmentRow(this)" class="remove-attachment-checkbox accent-red-600 cursor-pointer">
                                                Hapus
                                            </label>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div id="emptyAttachment" class="flex flex-col items-center justify-center py-8 text-center rounded-xl border-2 border-dashed border-slate-100 bg-slate-50/50">
                            <span class="w-12 h-12 rounded-2xl bg-white shadow-2xs border border-slate-100 flex items-center justify-center mb-2.5">
                                <svg class="w-6 h-6 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/>
                                </svg>
                            </span>
                            <p class="text-sm font-medium text-slate-400">Tidak Ada Lampiran</p>
                        </div>
                    @endif
                </div>

                @if (!$isReadOnly)
                    <!-- Footer -->
                    <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/30 flex items-center justify-between flex-wrap gap-3">
                        <input type="file" name="attachment[]" id="attachment" class="hidden" multiple
                            accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.jpg,.jpeg,.png,.gif,.webp,.zip,.rar,.7z"
                            onchange="showSelectedFiles(this)">
                        <button type="button" onclick="document.getElementById('attachment').click()"
                            class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg transition-all duration-200 shadow-sm hover:shadow-md">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                            </svg>
                            Upload Lampiran
                        </button>
                        <div class="flex items-center gap-3 flex-wrap">
                            <p class="text-[11px] text-gray-400 flex items-center gap-1.5 hidden lg:flex">
                                <svg class="w-3.5 h-3.5 text-blue-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z"/>
                                </svg>
                                Upload file baru menambah lampiran, tidak menimpa yang lama.
                            </p>
                            <span class="inline-flex items-center gap-2 bg-blue-50 px-5 py-2.5 rounded-lg">
                                <span class="text-xs font-semibold text-blue-900 uppercase tracking-wider">Lampiran</span>
                                <span id="attachmentCount" class="text-sm font-bold text-blue-900 tabular-nums">{{ $attachmentTotal }}</span>
                            </span>
                        </div>
                    </div>
                @endif
            </div>

            {{-- RIWAYAT PERUBAHAN & PENYESUAIAN GUDANG vs PURCHASING (order-level) --}}
            @if ($isReadOnly && isset($order) && $order->relationLoaded('itemHistories') && $order->itemHistories->isNotEmpty())
                @php
                    $gudangActions = ['penyesuaian_gudang', 'edit_gudang', null, ''];
                    $gudangItemHistories = $order->itemHistories->filter(fn ($h) => in_array($h->action, $gudangActions, true));
                    $purchasingItemHistories = $order->itemHistories->reject(fn ($h) => in_array($h->action, $gudangActions, true));

                    $gudangActionLabels = [
                        'edit_gudang' => 'Edit Item (Purchasing)',
                        'penyesuaian_gudang' => 'Penyesuaian Stok',
                    ];
                    $purchasingActionLabels = [
                        'edit_purchasing' => 'Edit Order (Purchasing)',
                        'harga_deal_purchasing' => 'Harga Real (Purchasing)',
                        'edit_pic' => 'Edit Order (Pemesan)',
                        'edit_admin' => 'Edit Order (Admin)',
                    ];
                @endphp

                @if ($gudangItemHistories->isNotEmpty())
                    <div class="mt-6 bg-white rounded-2xl overflow-hidden border border-amber-200/80 shadow-xs">
                        <div class="px-6 py-4 flex flex-wrap items-center gap-3 bg-amber-50/80 border-b border-amber-200/80">
                            <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            </div>
                            <div class="flex-1 min-w-[200px]">
                                <h3 class="text-sm font-bold text-amber-950 uppercase tracking-wider">Riwayat Penyesuaian Stok</h3>
                                <p class="text-[11px] text-amber-800/80 mt-0.5">Catatan setiap penyesuaian QTY/stok dari inventory, lengkap dengan waktu dan nama pengubah.</p>
                            </div>
                            <span class="px-3 py-1 rounded-full bg-amber-100 border border-amber-200 text-amber-900 text-xs font-bold tabular-nums">
                                {{ $gudangItemHistories->count() }} Catatan
                            </span>
                        </div>

                        <div class="divide-y divide-slate-100">
                            @foreach ($gudangItemHistories as $history)
                                <div class="px-6 py-4 flex flex-col gap-2 md:flex-row md:items-start md:justify-between hover:bg-amber-50/40 transition-colors">
                                    <div class="min-w-0 space-y-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-bold text-slate-900 break-words">{{ $history->item_name }}</span>
                                            <span class="px-2 py-0.5 rounded-full bg-amber-100 border border-amber-200 text-[10px] font-bold text-amber-900 uppercase tracking-wide">
                                                {{ $gudangActionLabels[$history->action] ?? $history->action }}
                                            </span>
                                        </div>
                                        <div class="text-xs text-slate-700">
                                            QTY:
                                            <span class="line-through text-slate-400">{{ $history->old_qty ?? '-' }}</span>
                                            <span class="mx-0.5">➔</span>
                                            <span class="font-bold text-slate-900">{{ $history->new_qty ?? '-' }} Unit</span>
                                            @if ((int) $history->stok_gudang > 0)
                                                <span class="ml-1.5 text-emerald-700 font-semibold">(Stok Gudang: {{ (int) $history->stok_gudang }})</span>
                                            @endif
                                        </div>
                                        @if ($history->note)
                                            <p class="text-[11px] italic text-slate-700 bg-slate-50 border border-slate-200/80 rounded-lg px-2.5 py-1.5">
                                                "{{ $history->note }}"
                                            </p>
                                        @endif
                                    </div>
                                    <div class="text-left md:text-right text-[11px] text-slate-500 flex-shrink-0">
                                        <div class="font-semibold text-slate-700">{{ $history->user_name ?: ($history->user->full_name ?? 'Purchasing') }}</div>
                                        <div class="font-mono">
                                            {{ $history->created_at ? \Carbon\Carbon::parse($history->created_at)->format('d/m/Y H:i') : '-' }}
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($purchasingItemHistories->isNotEmpty())
                    <div class="mt-6 bg-white rounded-2xl overflow-hidden border border-emerald-200/80 shadow-xs">
                        <div class="px-6 py-4 flex flex-wrap items-center gap-3 bg-emerald-50/80 border-b border-emerald-200/80">
                            <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                </svg>
                            </div>
                            <div class="flex-1 min-w-[200px]">
                                <h3 class="text-sm font-bold text-emerald-950 uppercase tracking-wider">Riwayat Perubahan &amp; Harga Real Purchasing</h3>
                                <p class="text-[11px] text-emerald-800/80 mt-0.5">Catatan pengeditan item dan penentuan harga real oleh bagian Purchasing.</p>
                            </div>
                            <span class="px-3 py-1 rounded-full bg-emerald-100 border border-emerald-200 text-emerald-900 text-xs font-bold tabular-nums">
                                {{ $purchasingItemHistories->count() }} Catatan
                            </span>
                        </div>

                        <div class="divide-y divide-slate-100">
                            @foreach ($purchasingItemHistories as $history)
                                <div class="px-6 py-4 flex flex-col gap-2 md:flex-row md:items-start md:justify-between hover:bg-emerald-50/40 transition-colors">
                                    <div class="min-w-0 space-y-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-bold text-slate-900 break-words">{{ $history->item_name }}</span>
                                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 border border-emerald-200 text-[10px] font-bold text-emerald-900 uppercase tracking-wide">
                                                {{ $purchasingActionLabels[$history->action] ?? $history->action }}
                                            </span>
                                        </div>
                                        @if ($history->old_qty !== null && $history->new_qty !== null && (int) $history->old_qty !== (int) $history->new_qty)
                                            <div class="text-xs text-slate-700">
                                                QTY:
                                                <span class="line-through text-slate-400">{{ $history->old_qty }}</span>
                                                <span class="mx-0.5">➔</span>
                                                <span class="font-bold text-slate-900">{{ $history->new_qty }} Unit</span>
                                            </div>
                                        @endif
                                        @if ($history->old_price !== null && $history->new_price !== null && abs((float) $history->old_price - (float) $history->new_price) >= 0.01)
                                            <div class="text-xs text-slate-700">
                                                Harga:
                                                <span class="line-through text-slate-400">Rp {{ number_format((float) $history->old_price, 0, ',', '.') }}</span>
                                                <span class="mx-0.5">➔</span>
                                                <span class="font-bold text-emerald-700">Rp {{ number_format((float) $history->new_price, 0, ',', '.') }}</span>
                                            </div>
                                        @endif
                                        @if ($history->note)
                                            <p class="text-[11px] italic text-slate-700 bg-slate-50 border border-slate-200/80 rounded-lg px-2.5 py-1.5">
                                                "{{ $history->note }}"
                                            </p>
                                        @endif
                                    </div>
                                    <div class="text-left md:text-right text-[11px] text-slate-500 flex-shrink-0">
                                        <div class="font-semibold text-slate-700">{{ $history->user_name ?: ($history->user->full_name ?? 'Purchasing') }}</div>
                                        <div class="font-mono">
                                            {{ $history->created_at ? \Carbon\Carbon::parse($history->created_at)->format('d/m/Y H:i') : '-' }}
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endif

            {{-- RINGKASAN ITEM DITOLAK --}}
            @if (isset($order))
                @php
                    $rejectedSummary = $order->itemRejections
                        ->map(fn($rej) => [
                            'name' => $rej->item_name,
                            'supplier' => $rej->supplier,
                            'price' => (float) $rej->price,
                            'qty' => (float) $rej->qty,
                            'alasan' => $rej->alasan,
                        ])
                        ->concat(
                            ($order->items ? $order->items->where('is_gudang_approved', 2) : collect())
                                ->map(fn($item) => [
                                    'name' => $item->item_name,
                                    'supplier' => $item->supplier,
                                    'price' => (float) $item->price,
                                    'qty' => (float) $item->qty,
                                    'alasan' => $item->gudang_approval_note,
                                ])
                        )
                        ->values();
                    $rejectedTotal = $rejectedSummary->sum(fn($row) => $row['price'] * $row['qty']);
                @endphp
                @if ($rejectedSummary->isNotEmpty())
                    <div class="mt-6 bg-white rounded-2xl overflow-hidden border border-rose-200/80 shadow-xs">
                        {{-- Header --}}
                        <div class="px-6 py-4 flex flex-wrap items-center gap-3 bg-rose-50/80 border-b border-rose-200/80">
                            <div class="w-9 h-9 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                                </svg>
                            </div>
                            <div class="flex-1 min-w-[200px]">
                                <h3 class="text-sm font-bold text-rose-950 uppercase tracking-wider">Item Ditolak</h3>
                                <p class="text-[11px] text-rose-800/80 mt-0.5">Barang yang ditolak saat pengecekan item dan tidak dilanjutkan ke proses berikutnya.</p>
                            </div>
                            <span class="px-3 py-1 rounded-full bg-rose-100 border border-rose-200 text-rose-900 text-xs font-bold tabular-nums">
                                {{ $rejectedSummary->count() }} Item
                            </span>
                        </div>

                        {{-- Tabel --}}
                        <div class="overflow-x-auto">
                            <table id="rejectedItemsTable" class="w-full min-w-[900px] table-fixed text-sm">
                                <thead class="bg-slate-50 border-b border-slate-200">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider w-16">No.</th>
                                        <th class="px-6 py-3 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider w-[180px]">Item</th>
                                        <th class="px-6 py-3 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider w-[270px]">Supplier</th>
                                        <th class="px-6 py-3 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Alasan Ditolak</th>
                                        <th class="px-6 py-3 text-right text-[11px] font-bold text-slate-500 uppercase tracking-wider w-[150px]">Harga</th>
                                        <th class="px-6 py-3 text-center text-[11px] font-bold text-slate-500 uppercase tracking-wider w-20">Qty</th>
                                        <th class="px-6 py-3 text-right text-[11px] font-bold text-slate-500 uppercase tracking-wider w-[190px]">Total</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($rejectedSummary as $idx => $row)
                                        <tr class="hover:bg-rose-50/40 transition-colors">
                                            <td class="px-6 py-3.5 align-top">
                                                <span class="w-6 h-6 rounded-full bg-rose-100 text-rose-700 text-[11px] font-bold inline-flex items-center justify-center">
                                                    {{ $idx + 1 }}
                                                </span>
                                            </td>
                                            <td class="px-6 py-3.5 align-top">
                                                <span class="block font-semibold text-slate-900 break-words leading-snug">{{ $row['name'] }}</span>
                                            </td>
                                            <td class="px-6 py-3.5 align-top">
                                                <span class="text-slate-700 break-words" title="{{ $row['supplier'] }}">
                                                    @if (filled($row['supplier']))
                                                        {{ \App\Models\OrderItem::supplierHtml($row['supplier'], 'text-blue-700 underline break-all') }}
                                                    @else
                                                        <span class="text-slate-400">Tanpa supplier</span>
                                                    @endif
                                                </span>
                                            </td>
                                            <td class="px-6 py-3.5 align-top">
                                                <span class="inline-flex items-start gap-1.5 bg-rose-50 border border-rose-200/80 rounded-lg px-2.5 py-1.5 text-rose-800 text-xs leading-5">
                                                    <svg class="w-3.5 h-3.5 flex-shrink-0 text-rose-500 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                                                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                                                    </svg>
                                                    <span class="break-words">{{ $row['alasan'] ?: 'Tidak ada keterangan.' }}</span>
                                                </span>
                                            </td>
                                            <td class="px-6 py-3.5 text-right text-slate-700 tabular-nums whitespace-nowrap align-top">
                                                Rp {{ number_format($row['price'], 0, ',', '.') }}
                                            </td>
                                            <td class="px-6 py-3.5 text-center text-slate-700 tabular-nums align-top">{{ (int) $row['qty'] }}</td>
                                            <td class="px-6 py-3.5 text-right font-bold text-rose-700 tabular-nums whitespace-nowrap align-top">
                                                Rp {{ number_format($row['price'] * $row['qty'], 0, ',', '.') }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot class="bg-rose-50/70 border-t border-rose-200/80">
                                    <tr>
                                        <td colspan="6" class="px-6 py-3 text-right text-[11px] font-bold text-rose-900 uppercase tracking-wider">
                                            Total {{ $rejectedSummary->count() }} Item Ditolak
                                        </td>
                                        <td class="px-6 py-3 text-right text-sm font-bold text-rose-800 tabular-nums whitespace-nowrap">
                                            Rp {{ number_format($rejectedTotal, 0, ',', '.') }}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                @endif
            @endif

	@include('orderbarang.parts.modals_attach')

    </form>
    </div>

	@include('orderbarang.parts.modals_page')

    <!-- LAMPIRAN: floating preview modal -->

	@include('orderbarang.parts.attach_script')

    @if ($isReadOnly)
        @push('scripts')
            <script>
                (function () {
                    const orderForm = document.getElementById('orderForm');
                    if (!orderForm) return;
                    const inputs = orderForm.querySelectorAll('input, select, textarea');
                    inputs.forEach(input => {
                        input.disabled = true;
                        input.classList.add('bg-gray-100', 'cursor-not-allowed');
                    });

                    const draftBtn = document.querySelector('button[value="draft"]');
                    if (draftBtn) draftBtn.style.display = 'none';

                    const resetBtn = document.querySelector('button[onclick="resetForm()"]');
                    if (resetBtn) resetBtn.style.display = 'none';

                    orderForm.addEventListener('submit', function() {
                        inputs.forEach(input => input.disabled = false);
                    });

                    const addBtn = document.getElementById('btn-add-item');
                    if (addBtn) addBtn.style.display = 'none';
                })();
            </script>
        @endpush
        @push('styles')
            <style>
                input:disabled,
                select:disabled,
                textarea:disabled {
                    background-color: #f9fafb !important;
                    cursor: not-allowed !important;
                    opacity: 0.7;
                }

                /* Styling untuk input disabled */
            </style>
        @endpush
    @endif

	@include('orderbarang.parts.scripts')
@endsection