@extends('layouts.app')

@section('title', 'Form Serah Terima Barang - ' . $order->no_order)

@section('content')
    @php
        $projectName = $order->project_name ?? '-';
        $projectType = $order->project_type ?? '-';
        $noForm = $order->no_order ?? '-';
        $picPemesan = $order->orderer->full_name ?? '-';
        $sudahDiserahterimakan = $order->isHandedOver();
        $canConfirmSerahTerima = (bool) (
            auth()->user()?->hasRole('admin')
            || (auth()->user()?->hasRole('purchase') && auth()->user()?->matchesBranch($order->branch()))
        );
        $syncedWhName = $warehouses[$order->inventory_warehouse_id]
            ?? ($order->inventory_warehouse_id ? 'Gudang ' . ucfirst($order->inventory_warehouse_id) : 'Inventory');
        $rejectedArrivalCount = $order->items->filter(fn ($i) => $i->isRejectedInArrivalCheck())->count();
        $eligibleInventoryCount = $order->items->count() - $rejectedArrivalCount;
    @endphp

    <div class="mb-5 rounded-xl overflow-hidden" style="background: linear-gradient(135deg, #052659 0%, #1d4ed8 100%);">
        <div class="px-5 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="flex items-center gap-3.5">
                <a href="{{ route('order.serahterima') }}"
                    class="inline-flex items-center justify-center w-9 h-9 rounded-lg bg-white/15 text-white hover:bg-white/25 transition-all duration-200 backdrop-blur-sm flex-shrink-0 print:hidden">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                    </svg>
                </a>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-lg sm:text-xl font-bold text-white">Form Serah Terima Barang</h1>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 text-xs font-semibold rounded-full bg-sky-400/25 text-sky-100">
                            <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
                            {{ $order->status }}
                        </span>
                        @if ($sudahDiserahterimakan)
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 text-xs font-semibold rounded-full bg-emerald-400/25 text-emerald-100">
                                <span class="material-symbols-outlined text-[14px] leading-none">task_alt</span>
                                Sudah Diserahterimakan
                            </span>
                        @endif
                    </div>
                    <p class="text-white/70 text-xs sm:text-sm mt-0.5 font-mono">{{ $noForm }}</p>
                </div>
            </div>
        </div>
    </div>

    @include('partials.flash')

    {{-- Info Order --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-5">
        <div class="px-5 py-3.5 border-b border-gray-200 bg-[#052659] flex items-center gap-2.5 rounded-t-xl">
            <svg class="w-4 h-4 text-blue-200" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
            </svg>
            <h3 class="text-xs sm:text-sm font-bold text-white uppercase tracking-wider">Info Order</h3>
        </div>
        <div class="p-5">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                <div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
                    <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-1">Order</label>
                    <p class="text-sm font-mono font-bold text-[#052659]">{{ $noForm }}</p>
                </div>
                <div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
                    <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-1">Project</label>
                    <p class="text-sm font-semibold text-gray-800">{{ $projectName }}</p>
                </div>
                <div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
                    <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-1">Jenis Project</label>
                    <p class="text-sm font-semibold text-gray-800">{{ $projectType }}</p>
                </div>
                <div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
                    <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-1">PIC</label>
                    <p class="text-sm font-semibold text-gray-800">{{ $picPemesan }}</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Daftar Barang --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden mb-5">
        <div class="px-5 py-3.5 border-b border-gray-200 bg-[#052659] flex items-center justify-between gap-2 rounded-t-xl">
            <div class="flex items-center gap-2.5">
                <span class="material-symbols-outlined text-blue-200 text-lg">list_alt</span>
                <h3 class="text-xs sm:text-sm font-bold text-white uppercase tracking-wider">Daftar Barang</h3>
            </div>
            <span class="px-2 py-0.5 rounded-full bg-white/15 text-blue-100 text-[11px] font-semibold tabular-nums">
                {{ $order->items->count() }} item
            </span>
        </div>
        <div class="overflow-x-auto">
            @php
                $projectSummary = trim(($projectType !== '-' ? $projectType : '') . ' ' . ($projectName !== '-' ? $projectName : ''));
                $sectionBanner = trim(($projectSummary !== '' ? $projectSummary : '-') . ' - ' . $picPemesan, ' -');
            @endphp
            <table class="w-full min-w-[980px] text-sm border-collapse">
                <thead>
                    <tr class="bg-[#162b5d] border-b border-blue-900/50 text-[11px] font-bold text-white uppercase tracking-wider">
                        <th rowspan="2" class="px-4 py-3 text-center w-12 border-r border-blue-900/40">NO.</th>
                        <th rowspan="2" class="px-5 py-3 text-left min-w-[200px] border-r border-blue-900/40">BARANG</th>
                        <th rowspan="2" class="px-4 py-3 text-center w-16 border-r border-blue-900/40">QTY</th>
                        <th rowspan="2" class="px-4 py-3 text-center w-20 border-r border-blue-900/40">SATUAN</th>
                        <th rowspan="2" class="px-4 py-3 text-center w-36 border-r border-blue-900/40">TANGGAL KEDATANGAN BARANG</th>
                        <th colspan="2" class="px-4 py-2 text-center border-b border-r border-blue-900/40">KONDISI BARANG</th>
                        <th colspan="2" class="px-4 py-2 text-center border-b border-r border-blue-900/40">STATUS BARANG</th>
                        <th rowspan="2" class="px-5 py-3 text-left min-w-[160px]">KETERANGAN</th>
                    </tr>
                    <tr class="bg-[#162b5d] border-b border-blue-900/50 text-[10px] font-bold text-white uppercase tracking-wider">
                        <th class="px-3 py-2 text-center w-20 border-r border-blue-900/40">Barang</th>
                        <th class="px-3 py-2 text-center w-20 border-r border-blue-900/40">Fungsi</th>
                        <th class="px-4 py-2 text-center min-w-[140px] border-r border-blue-900/40 normal-case">Project/Aset/RnD/dll</th>
                        <th class="px-4 py-2 text-center w-28 border-r border-blue-900/40">PIC</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @if ($order->items->isNotEmpty())
                        <tr class="bg-sky-100/70 border-b border-sky-200 text-xs font-bold text-slate-800">
                            <td class="px-4 py-2 text-center border-r border-sky-200/80">A</td>
                            <td colspan="9" class="px-5 py-2">{{ $sectionBanner }}</td>
                        </tr>
                    @endif
                    @forelse ($order->items as $idx => $item)
                        @php
                            $isRejected = $item->isRejectedInArrivalCheck();
                            $tglDatang = $item->tanggal_datang ?: $order->arrival_checked_at;
                            $purVal = $item->kondisi_purchasing;
                            $picVal = $item->kondisi_pemesan;
                            $catatan = collect(\App\Models\Order::CEK_BLOCK_CONFIG)
                                ->map(fn ($cfg) => $item->{$cfg['keterangan']} ? $cfg['label'] . ': ' . $item->{$cfg['keterangan']} : null)
                                ->filter();
                        @endphp
                        <tr class="{{ $isRejected ? 'bg-rose-100/90 hover:bg-rose-100 text-rose-900 border-l-4 border-l-rose-600' : 'hover:bg-gray-50/60' }} transition-colors">
                            <td class="px-4 py-3 text-center {{ $isRejected ? 'text-rose-700 font-bold' : 'text-gray-500 font-medium' }} border-r border-gray-100">{{ $idx + 1 }}</td>
                            <td class="px-5 py-3 border-r border-gray-100">
                                <p class="font-semibold {{ $isRejected ? 'text-rose-800' : 'text-gray-800' }}">{{ $item->item_name }}</p>
                                @if ($isRejected)
                                    <span class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-600 text-white shadow-2xs">
                                        Ditolak di Cek Kondisi — Tidak masuk gudang
                                    </span>
                                @endif
                                @if ($item->spesifikasi)
                                    <p class="text-xs text-gray-400 mt-0.5">{{ $item->spesifikasi }}</p>
                                @endif
                            </td>
                            @php $itemUnit = ($itemUnits ?? [])[$item->id] ?? $item->unit ?? null; @endphp
                            <td class="px-4 py-3 text-center text-gray-700 font-semibold tabular-nums border-r border-gray-100">{{ (int) $item->qty }}</td>
                            <td class="px-4 py-3 text-center text-gray-600 text-xs font-medium whitespace-nowrap border-r border-gray-100">{{ $itemUnit ?: '-' }}</td>
                            <td class="px-4 py-3 text-center text-gray-600 whitespace-nowrap border-r border-gray-100">
                                {{ $tglDatang ? \Carbon\Carbon::parse($tglDatang)->format('d-M-y') : '-' }}
                            </td>
                            <td class="px-3 py-3 text-center border-r border-gray-100">
                                @if (in_array($purVal, ['Baik', 'Valid'], true))
                                    <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-emerald-50 text-emerald-600 font-bold text-sm" title="Baik">✓</span>
                                @elseif ($purVal !== null && $purVal !== '')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-semibold">✗ {{ $purVal === 'Tidak Valid' ? 'Tidak Baik' : $purVal }}</span>
                                @else
                                    <span class="text-gray-400 text-xs">-</span>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-center border-r border-gray-100">
                                @if ($picVal === 'Sesuai')
                                    <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-emerald-50 text-emerald-600 font-bold text-sm" title="Berfungsi / Sesuai">✓</span>
                                @elseif ($picVal !== null && $picVal !== '')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-semibold">✗ {{ $picVal }}</span>
                                @else
                                    <span class="text-gray-400 text-xs">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center text-gray-700 font-medium border-r border-gray-100">{{ $projectSummary ?: '-' }}</td>
                            <td class="px-4 py-3 text-center text-gray-700 border-r border-gray-100">{{ $picPemesan }}</td>
                            <td class="px-5 py-3 text-gray-600">
                                @if ($catatan->isEmpty())
                                    -
                                @else
                                    <ul class="space-y-0.5 text-xs">
                                        @foreach ($catatan as $note)
                                            <li>{{ $note }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-6 py-10 text-center text-gray-400">Belum ada item pada order ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <form action="{{ route('order.serahterima.konfirmasi', $order->id) }}" method="POST" id="serahTerimaForm"
        onsubmit="const btn = this.querySelector('button[type=submit]'); if (btn) { btn.disabled = true; btn.classList.add('opacity-60', 'cursor-not-allowed'); }">
        @csrf

        {{-- Penandatangan --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden mb-5">
            <div class="px-5 py-3.5 border-b border-gray-200 bg-[#052659] flex flex-wrap items-center justify-between gap-2 rounded-t-xl">
                <div class="flex items-center gap-2.5">
                    <span class="material-symbols-outlined text-blue-200 text-lg">signature</span>
                    <h3 class="text-xs sm:text-sm font-bold text-white uppercase tracking-wider">Penandatangan</h3>
                </div>
                @if ($sudahDiserahterimakan)
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-400/20 border border-emerald-300/30 text-emerald-100 text-[11px] font-semibold">
                        <span class="material-symbols-outlined text-[14px] leading-none">task_alt</span>
                        Terkonfirmasi {{ $order->handed_over_at->format('d/m/Y H:i') }}
                    </span>
                @endif
            </div>
            <div class="p-5">
                <p class="text-xs font-semibold text-gray-600 mb-3">
                    Date : {{ $order->handed_over_at ? $order->handed_over_at->format('d-M-y') : now()->format('d-M-y') }}
                </p>
                @php
                    $penyerahUser = $employees->firstWhere('id', (string) $defaultPenyerah);
                    $penerimaUser = $employees->firstWhere('id', (string) $defaultPenerima);
                    $penyerahTtd = $sudahDiserahterimakan ? $order->handedOverBy?->ttdUrl() : null;
                    $penerimaTtd = $sudahDiserahterimakan ? $order->receivedBy?->ttdUrl() : null;
                @endphp
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="border border-dashed border-gray-200 rounded-xl p-4 sm:p-5 text-center bg-gray-50/40">
                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-gray-500 mb-3">YANG MENYERAHKAN BARANG</p>
                        <div class="h-14 flex items-center justify-center">
                            @if ($penyerahTtd)
                                <img src="{{ $penyerahTtd }}" alt="TTD Purchasing" class="max-h-12 max-w-[160px] object-contain mx-auto">
                            @endif
                        </div>
                        <div class="mt-3 border-t border-gray-200 pt-3">
                            @if ($sudahDiserahterimakan)
                                <p class="font-semibold text-sm text-gray-900">{{ $order->handedOverBy->full_name ?? '-' }}</p>
                                <p class="text-xs font-semibold text-gray-500 mt-0.5 uppercase tracking-wider">PURCHASING</p>
                            @else
                                <input type="hidden" name="handed_over_by" value="{{ $defaultPenyerah }}">
                                <p class="font-semibold text-sm text-gray-900">{{ $penyerahUser->full_name ?? '-' }}</p>
                                <p class="text-[11px] font-semibold text-gray-400 mt-0.5 uppercase tracking-wider">PURCHASING</p>
                                @error('handed_over_by')
                                    <p class="mt-2 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            @endif
                        </div>
                    </div>
                    <div class="border border-dashed border-gray-200 rounded-xl p-4 sm:p-5 text-center bg-gray-50/40">
                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-gray-500 mb-3">PENERIMA BARANG</p>
                        <div class="h-14 flex items-center justify-center">
                            @if ($penerimaTtd)
                                <img src="{{ $penerimaTtd }}" alt="TTD PIC Gudang" class="max-h-12 max-w-[160px] object-contain mx-auto">
                            @endif
                        </div>
                        <div class="mt-3 border-t border-gray-200 pt-3">
                            @if ($sudahDiserahterimakan)
                                <p class="font-semibold text-sm text-gray-900">{{ $order->receivedBy->full_name ?? '-' }}</p>
                                <p class="text-xs font-semibold text-gray-500 mt-0.5 uppercase tracking-wider">PIC GUDANG</p>
                            @else
                                @php
                                    $gudangEmployees = $employees->filter(fn ($emp) => $emp->hasRole('gudang'))->values();
                                    if ($gudangEmployees->isEmpty()) {
                                        $gudangEmployees = $employees;
                                    }
                                    $selectedPenerimaId = (string) old('received_by', $defaultPenerima);
                                @endphp
                                <select name="received_by" id="received_by" required
                                    @disabled(! $canConfirmSerahTerima)
                                    class="w-full max-w-xs mx-auto px-3 py-1.5 bg-white border border-gray-300 rounded-lg text-sm font-semibold text-gray-900 text-center focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 disabled:bg-gray-100 disabled:text-gray-500">
                                    @foreach ($gudangEmployees as $emp)
                                        <option value="{{ $emp->id }}"
                                            data-branch="{{ $emp->branch() ?? '' }}"
                                            @selected($selectedPenerimaId === (string) $emp->id)>
                                            {{ $emp->full_name }}
                                        </option>
                                    @endforeach
                                </select>
                                <p class="text-[11px] font-semibold text-gray-400 mt-1.5 uppercase tracking-wider">PIC GUDANG</p>
                                @error('received_by')
                                    <p class="mt-2 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Sinkronisasi Inventory (sebelum serah terima / status sudah masuk) --}}
        @if ($canConfirmSerahTerima && $inventoryEnabled && ! $sudahDiserahterimakan)
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden mb-5 print:hidden">
                <div class="px-5 py-3.5 border-b border-gray-200 bg-[#052659] flex flex-wrap items-center justify-between gap-2 rounded-t-xl">
                    <div class="flex items-center gap-2.5">
                        <span class="material-symbols-outlined text-blue-200 text-lg">warehouse</span>
                        <h3 class="text-xs sm:text-sm font-bold text-white uppercase tracking-wider">Sinkronisasi Inventory</h3>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full bg-white/15 text-blue-100 text-[11px] font-medium">
                        Otomatis saat konfirmasi
                    </span>
                </div>
                <div class="p-5 space-y-4">
                    @if ($rejectedArrivalCount > 0)
                        <div class="rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900">
                            @if ($eligibleInventoryCount === 0)
                                <strong>Catatan Cek Kondisi:</strong> Seluruh {{ $rejectedArrivalCount }} item ditolak/bermasalah di Cek Kondisi, sehingga tidak ada stok yang akan dimasukkan ke gudang inventory.
                            @else
                                <strong>Catatan Cek Kondisi:</strong> {{ $rejectedArrivalCount }} item yang ditolak/bermasalah di Cek Kondisi tidak akan dimasukkan ke gudang inventory (hanya {{ $eligibleInventoryCount }} item layak yang disinkronkan).
                            @endif
                        </div>
                    @endif

                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div>
                            <label for="inventory_warehouse_id" class="block text-sm font-semibold text-gray-800">
                                Gudang Tujuan Inventory
                            </label>
                            <p class="text-xs text-gray-500 mt-0.5">
                                Stok barang yang dibeli (QTY final) akan ditambahkan ke gudang terpilih di database inventory.
                            </p>
                        </div>
                        <div class="sm:w-64 shrink-0">
                            <select name="inventory_warehouse_id" id="inventory_warehouse_id" required
                                class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium text-gray-800 focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                @foreach ($warehouses as $whId => $whName)
                                    <option value="{{ $whId }}" @selected(old('inventory_warehouse_id', $defaultWarehouse) === (string) $whId)>
                                        {{ $whName }}
                                    </option>
                                @endforeach
                            </select>
                            @error('inventory_warehouse_id')
                                <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    @if (! empty($newInventoryItems))
                        <div class="pt-4 border-t border-gray-100">
                            <div class="flex items-center justify-between gap-2 mb-2.5">
                                <p class="text-xs font-bold uppercase tracking-wider text-gray-700">
                                    Kategori &amp; Satuan Barang Baru
                                </p>
                                <span class="text-[11px] font-medium text-gray-400">
                                    {{ count($newInventoryItems) }} item belum terdaftar di inventory
                                </span>
                            </div>
                            <div class="rounded-lg border border-gray-200 overflow-hidden">
                                <div class="hidden md:grid md:grid-cols-12 gap-3 px-3.5 py-2 bg-gray-50 border-b border-gray-200 text-[11px] font-semibold uppercase tracking-wider text-gray-500">
                                    <div class="col-span-5">Nama Barang</div>
                                    <div class="col-span-4">Kategori</div>
                                    <div class="col-span-3">Satuan</div>
                                </div>
                                <div class="divide-y divide-gray-100">
                                    @foreach ($newInventoryItems as $newItem)
                                        <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center px-3.5 py-2.5 bg-white">
                                            <div class="md:col-span-5 min-w-0">
                                                <p class="text-xs font-semibold text-gray-800 truncate">{{ $newItem->item_name }}</p>
                                                <p class="text-[11px] text-gray-400">Qty masuk: {{ $newItem->qty }}</p>
                                            </div>
                                            <div class="md:col-span-4">
                                                <select name="item_meta[{{ $newItem->id }}][category_id]"
                                                    class="w-full px-2.5 py-1.5 bg-white border border-gray-300 rounded-md text-xs text-gray-800 focus:outline-none focus:border-blue-500">
                                                    @foreach ($inventoryCategories as $catId => $catName)
                                                        <option value="{{ $catId }}" @selected(old("item_meta.{$newItem->id}.category_id", config('inventory.default_category_id', 'CAT-03')) === (string) $catId)>
                                                            {{ $catName }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="md:col-span-3">
                                                <input type="text" name="item_meta[{{ $newItem->id }}][unit]"
                                                    value="{{ old("item_meta.{$newItem->id}.unit", $newItem->unit ?: config('inventory.default_unit', 'pcs')) }}"
                                                    list="inventoryUnitOptions" maxlength="50" placeholder="Satuan (pcs, meter...)"
                                                    class="w-full px-2.5 py-1.5 bg-white border border-gray-300 rounded-md text-xs text-gray-800 focus:outline-none focus:border-blue-500">
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @elseif ($sudahDiserahterimakan && $order->isInventorySynced())
            @if ($eligibleInventoryCount === 0)
                <div class="mb-5 flex items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 print:hidden">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="material-symbols-outlined text-rose-600 text-[20px]">block</span>
                        <p class="text-xs sm:text-sm font-medium text-rose-800">
                            Tidak ada barang yang dimasukkan ke database <strong>{{ $syncedWhName }}</strong> karena seluruh item ditolak di Cek Kondisi.
                        </p>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[11px] font-bold whitespace-nowrap shrink-0">
                        Tidak Masuk Stok
                    </span>
                </div>
            @else
                <div class="mb-5 flex items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 print:hidden">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="material-symbols-outlined text-emerald-600 text-[20px]">inventory_2</span>
                        <p class="text-xs sm:text-sm font-medium text-emerald-800">
                            Stok barang sudah masuk ke <strong>{{ $syncedWhName }}</strong> pada {{ $order->inventory_synced_at->format('d/m/Y H:i') }}@if ($order->inventorySyncedBy) oleh {{ $order->inventorySyncedBy->full_name }}@endif.
                        </p>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-[11px] font-bold whitespace-nowrap shrink-0">
                        Tersinkron
                    </span>
                </div>
            @endif
        @endif

        {{-- Action Bar --}}
        <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
            <a href="{{ route('order.serahterima') }}"
                class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 rounded-lg text-sm font-semibold transition-all duration-200 shadow-sm">
                <span class="material-symbols-outlined text-lg">arrow_back</span>
                Kembali
            </a>
            <div class="flex flex-wrap items-center gap-2.5">
                <a href="{{ route('order.serahterima.print', $order->id) }}" target="_blank"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 border border-gray-200 hover:bg-gray-50 rounded-lg text-sm font-semibold transition-all duration-200 shadow-sm">
                    <span class="material-symbols-outlined text-lg">print</span>
                    Cetak Berita Acara
                </a>
                @if ($sudahDiserahterimakan)
                    <span class="inline-flex items-center gap-2 px-4 py-2 bg-gray-100 text-gray-500 rounded-lg text-sm font-semibold cursor-not-allowed">
                        <span class="material-symbols-outlined text-lg">check_circle</span>
                        Sudah Diserahterimakan
                    </span>
                @elseif ($canConfirmSerahTerima)
                    <button type="button" onclick="openConfirmSerahTerimaModal()"
                        class="inline-flex items-center gap-2 px-5 py-2 bg-emerald-600 hover:bg-emerald-700 transition-colors text-white rounded-lg text-sm font-semibold shadow-sm cursor-pointer">
                        <span class="material-symbols-outlined text-lg">check_circle</span>
                        Konfirmasi Serah Terima
                    </button>
                @else
                    <span class="inline-flex items-center gap-2 px-4 py-2 bg-amber-50 text-amber-700 border border-amber-200 rounded-lg text-sm font-semibold">
                        <span class="material-symbols-outlined text-lg">schedule</span>
                        Menunggu Konfirmasi Purchasing
                    </span>
                @endif
            </div>
        </div>
    </form>

    {{-- Retry Sinkronisasi Inventory --}}
    @if ($canConfirmSerahTerima && $sudahDiserahterimakan && ! $order->isInventorySynced() && $inventoryEnabled)
        <form action="{{ route('order.serahterima.syncInventory', $order->id) }}" method="POST"
            onsubmit="const btn = this.querySelector('button[type=submit]'); if (btn) { btn.disabled = true; btn.classList.add('opacity-60', 'cursor-not-allowed'); }"
            class="mt-5 bg-white rounded-xl shadow-sm border border-amber-200 overflow-hidden print:hidden">
            @csrf
            <div class="px-5 py-3.5 border-b border-amber-200 bg-amber-50 flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-amber-600 text-lg">sync_problem</span>
                    <h3 class="text-xs sm:text-sm font-bold text-amber-950 uppercase tracking-wider">Sinkronisasi Inventory</h3>
                </div>
                <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold">
                    Belum Sinkron
                </span>
            </div>
            <div class="p-5 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-gray-800">Stok Belum Masuk ke Inventory</p>
                        <p class="text-xs text-gray-500 mt-0.5">
                            Serah terima sudah selesai, tetapi stok barang belum tersinkron ke database inventory. Pilih gudang tujuan lalu kirim ulang.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                        <select name="inventory_warehouse_id" required
                            class="px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium text-gray-800 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500">
                            @foreach ($warehouses as $whId => $whName)
                                <option value="{{ $whId }}" @selected(old('inventory_warehouse_id', $defaultWarehouse) === (string) $whId)>
                                    {{ $whName }}
                                </option>
                            @endforeach
                        </select>
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-4 py-2 bg-amber-600 hover:bg-amber-700 transition-colors text-white rounded-lg text-sm font-semibold shadow-sm cursor-pointer">
                            <span class="material-symbols-outlined text-base">sync</span>
                            Kirim ke Inventory
                        </button>
                    </div>
                </div>
                @if (! empty($newInventoryItems))
                    <div class="pt-4 border-t border-gray-100">
                        <div class="flex items-center justify-between gap-2 mb-2.5">
                            <p class="text-xs font-bold uppercase tracking-wider text-gray-700">
                                Kategori &amp; Satuan Barang Baru
                            </p>
                            <span class="text-[11px] font-medium text-gray-400">
                                {{ count($newInventoryItems) }} item belum terdaftar di inventory
                            </span>
                        </div>
                        <div class="rounded-lg border border-gray-200 overflow-hidden">
                            <div class="hidden md:grid md:grid-cols-12 gap-3 px-3.5 py-2 bg-gray-50 border-b border-gray-200 text-[11px] font-semibold uppercase tracking-wider text-gray-500">
                                <div class="col-span-5">Nama Barang</div>
                                <div class="col-span-4">Kategori</div>
                                <div class="col-span-3">Satuan</div>
                            </div>
                            <div class="divide-y divide-gray-100">
                                @foreach ($newInventoryItems as $newItem)
                                    <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center px-3.5 py-2.5 bg-white">
                                        <div class="md:col-span-5 min-w-0">
                                            <p class="text-xs font-semibold text-gray-800 truncate">{{ $newItem->item_name }}</p>
                                            <p class="text-[11px] text-gray-400">Qty masuk: {{ $newItem->qty }}</p>
                                        </div>
                                        <div class="md:col-span-4">
                                            <select name="item_meta[{{ $newItem->id }}][category_id]"
                                                class="w-full px-2.5 py-1.5 bg-white border border-gray-300 rounded-md text-xs text-gray-800 focus:outline-none focus:border-amber-500">
                                                @foreach ($inventoryCategories as $catId => $catName)
                                                    <option value="{{ $catId }}" @selected(old("item_meta.{$newItem->id}.category_id", config('inventory.default_category_id', 'CAT-03')) === (string) $catId)>
                                                        {{ $catName }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="md:col-span-3">
                                            <input type="text" name="item_meta[{{ $newItem->id }}][unit]"
                                                value="{{ old("item_meta.{$newItem->id}.unit", config('inventory.default_unit', 'pcs')) }}"
                                                list="inventoryUnitOptions" maxlength="50" placeholder="Satuan (pcs, meter...)"
                                                class="w-full px-2.5 py-1.5 bg-white border border-gray-300 rounded-md text-xs text-gray-800 focus:outline-none focus:border-amber-500">
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </form>
    @endif

    @if ($canConfirmSerahTerima && ! $sudahDiserahterimakan)
        <div id="confirmSerahTerimaModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-[999] flex items-center justify-center hidden p-4" onclick="if(event.target === this) closeConfirmSerahTerimaModal()">
            <div class="bg-white w-full max-w-md rounded-2xl shadow-xl overflow-hidden border border-gray-100">
                <div class="bg-emerald-600 text-white px-6 py-4 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-[20px]">check_circle</span>
                        <h3 class="font-semibold text-sm uppercase tracking-wider">Konfirmasi Serah Terima</h3>
                    </div>
                    <button type="button" onclick="closeConfirmSerahTerimaModal()" class="text-white/80 hover:text-white cursor-pointer">
                        <span class="material-symbols-outlined text-[20px]">close</span>
                    </button>
                </div>
                <div class="p-6 space-y-3 text-sm text-gray-700">
                    <p>Yakin ingin mengonfirmasi serah terima barang untuk order <strong class="font-mono text-[#052659]">{{ $order->no_order }}</strong>?</p>
                    <div id="confirmSerahTerimaWarehouseBox" class="hidden rounded-lg bg-emerald-50 border border-emerald-200 px-3.5 py-2.5 text-xs text-emerald-900">
                        Gudang tujuan inventory: <strong id="confirmSerahTerimaWarehouseName">-</strong>
                    </div>
                    <p class="text-xs text-gray-500">Berita acara serah terima akan dikunci dan stok layak akan dicatat masuk ke gudang tujuan.</p>
                </div>
                <div class="flex items-center justify-end gap-2.5 px-6 py-4 bg-gray-50 border-t border-gray-100">
                    <button type="button" onclick="closeConfirmSerahTerimaModal()"
                        class="px-4 py-2 border border-gray-300 text-gray-700 font-medium rounded-lg text-xs bg-white hover:bg-gray-50 cursor-pointer">
                        Batal
                    </button>
                    <button type="button" id="btnConfirmSerahTerimaSubmit" onclick="submitConfirmSerahTerimaForm()"
                        class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg text-xs shadow-sm cursor-pointer">
                        ✓ Ya, Konfirmasi Serah Terima
                    </button>
                </div>
            </div>
        </div>
        <script>
            function openConfirmSerahTerimaModal() {
                const whSelect = document.getElementById('inventory_warehouse_id');
                const whBox = document.getElementById('confirmSerahTerimaWarehouseBox');
                const whName = document.getElementById('confirmSerahTerimaWarehouseName');
                if (whBox && whName) {
                    if (whSelect && whSelect.selectedOptions && whSelect.selectedOptions[0]) {
                        whName.textContent = whSelect.selectedOptions[0].textContent.trim();
                        whBox.classList.remove('hidden');
                    } else {
                        whBox.classList.add('hidden');
                    }
                }
                const modal = document.getElementById('confirmSerahTerimaModal');
                if (modal) modal.classList.remove('hidden');
            }

            function closeConfirmSerahTerimaModal() {
                const modal = document.getElementById('confirmSerahTerimaModal');
                if (modal) modal.classList.add('hidden');
            }

            function submitConfirmSerahTerimaForm() {
                const form = document.getElementById('serahTerimaForm');
                if (!form) return;
                const btn = document.getElementById('btnConfirmSerahTerimaSubmit');
                if (btn) btn.disabled = true;
                closeConfirmSerahTerimaModal();
                form.submit();
            }

            (function initWarehouseReceiverSync() {
                const whSelect = document.getElementById('inventory_warehouse_id');
                const recSelect = document.getElementById('received_by');
                if (!whSelect || !recSelect) return;

                function syncReceiverByWarehouse(preserveCurrent) {
                    const branch = (whSelect.value || '').toLowerCase();
                    const options = Array.from(recSelect.options);
                    const hasBranchMatch = options.some(
                        opt => (opt.dataset.branch || '').toLowerCase() === branch
                    );

                    options.forEach(opt => {
                        const optBranch = (opt.dataset.branch || '').toLowerCase();
                        const visible = !hasBranchMatch || optBranch === branch;
                        opt.hidden = !visible;
                        opt.disabled = !visible;
                    });

                    const selectedOpt = recSelect.selectedOptions && recSelect.selectedOptions[0];
                    if (!preserveCurrent || !selectedOpt || selectedOpt.disabled) {
                        const firstValid = options.find(opt => !opt.disabled);
                        if (firstValid) {
                            recSelect.value = firstValid.value;
                        }
                    }
                }

                syncReceiverByWarehouse(true);
                whSelect.addEventListener('change', () => syncReceiverByWarehouse(false));
            })();
        </script>
    @endif

    @if ($inventoryEnabled && ! empty($newInventoryItems))
        <datalist id="inventoryUnitOptions">
            <option value="pcs">
            <option value="unit">
            <option value="meter">
            <option value="pack">
            <option value="box">
            <option value="set">
            <option value="roll">
            <option value="kg">
            <option value="liter">
        </datalist>
    @endif
@endsection
