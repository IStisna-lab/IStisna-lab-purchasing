@extends('layouts.app')

@section('title', 'Cek Kondisi - ' . $order->no_order)

@section('content')
    {{-- =====================================================================
         HALAMAN FORM CEK BARANG — 2 bagian: Kondisi Barang & Kondisi Fungsi (Pemesan).
         Setiap user boleh mengisi bagian mana pun yang belum terisi (bukan role tertentu),
         sehingga cek kondisi bisa diisi oleh 2 orang yang berbeda. Kolom bagian lain read-only.
         Harga hanya menampilkan Harga Deal (tidak menampilkan Harga Estimasi).
         ===================================================================== --}}
    @php
        $authUser = auth()->user();
        $isAdmin = (bool) $authUser?->hasRole('admin');
        $canEditPurchasing = in_array('purchasing', $editableBlocks, true);
        $canEditPic = in_array('pemesan', $editableBlocks, true);
    @endphp

    {{-- HERO HEADER --}}
    <div class="mb-6 rounded-2xl overflow-hidden shadow-sm" style="background: linear-gradient(135deg, #0c4a6e 0%, #0284c7 100%);">
        <div class="px-6 py-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="flex items-center gap-4">
                <a href="/cek-barang"
                    class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-white/15 text-white hover:bg-white/25 transition-all duration-200 backdrop-blur-sm flex-shrink-0 border border-white/15">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                    </svg>
                </a>
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h1 class="text-xl font-bold text-white tracking-tight">Form Cek Kondisi</h1>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-full bg-sky-400/25 text-sky-100 border border-sky-300/30">
                            <span class="w-1.5 h-1.5 rounded-full bg-current animate-pulse"></span>
                            {{ $order->status }}
                        </span>
                    </div>
                    <p class="text-white/75 text-sm mt-0.5 font-mono">{{ $order->no_order }}</p>
                </div>
            </div>
            <div class="flex items-center gap-2 rounded-xl bg-white/10 px-3.5 py-2 border border-white/15">
                <span class="material-symbols-outlined text-white/80 text-lg">account_circle</span>
                <div class="leading-tight">
                    <p class="text-[10px] uppercase tracking-widest text-white/60">Anda mengisi sebagai</p>
                    <p class="text-sm font-semibold text-white">{{ $authUser->full_name ?? $authUser->name ?? 'User' }}</p>
                </div>
            </div>
        </div>
    </div>

    @include('partials.flash')

    {{-- ====== CARD: PROGRES CEK PER ROLE ====== --}}
    <div class="bg-white rounded-2xl shadow-xs border border-slate-200/80 mb-6 overflow-hidden">
        <div class="px-6 py-3.5 border-b border-slate-200/80 bg-[#052659] flex items-center gap-2.5">
            <span class="material-symbols-outlined text-blue-200 text-lg">checklist</span>
            <h3 class="text-sm font-bold text-white uppercase tracking-wider">Progres Pengecekan</h3>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach ($cekBlocks as $blockKey => $cfg)
                @php
                    $done = $order->hasChecked($blockKey);
                    $by = $order->{$blockKey . 'CheckedBy'} ?? null;
                    $at = $order->{$cfg['checked_at']} ?? null;
                    $isMine = in_array($blockKey, $editableBlocks, true);
                @endphp
                <div class="rounded-xl border p-4 {{ $done ? 'border-emerald-200 bg-emerald-50/60' : 'border-slate-200 bg-slate-50/70' }}">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="material-symbols-outlined text-lg {{ $done ? 'text-emerald-600' : 'text-slate-400' }}">
                                {{ $done ? 'task_alt' : 'radio_button_unchecked' }}
                            </span>
                            <span class="text-sm font-bold text-slate-800">{{ $cfg['label'] }}</span>
                        </div>
                        @if ($isMine)
                            <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full bg-sky-100 text-sky-700 border border-sky-200">Bagian Anda</span>
                        @endif
                    </div>
                    <p class="text-xs text-slate-500 mt-1">{{ $cfg['subtitle'] }}</p>
                    <div class="mt-2.5 text-xs">
                        @if ($done)
                            <p class="font-semibold text-emerald-700">{{ $by->full_name ?? '-' }}</p>
                            <p class="text-slate-400">{{ $at ? \Carbon\Carbon::parse($at)->format('d/m/Y H:i') : '-' }}</p>
                        @else
                            <p class="font-medium text-slate-400">Belum diisi</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- ====== CARD: INFORMASI ORDER ====== --}}
    <div class="bg-white rounded-2xl shadow-xs border border-slate-200/80 mb-6 overflow-hidden">
        <div class="px-6 py-3.5 border-b border-slate-200/80 bg-[#052659] flex items-center gap-2.5">
            <svg class="w-5 h-5 text-blue-200" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
            </svg>
            <h3 class="text-sm font-bold text-white uppercase tracking-wider">Informasi Order</h3>
        </div>
        <div class="p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="bg-slate-50/80 rounded-xl p-3 border border-slate-200/70">
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">No. Order</label>
                <p class="text-sm font-mono font-bold text-[#052659]">{{ $order->no_order }}</p>
            </div>
            <div class="bg-slate-50/80 rounded-xl p-3 border border-slate-200/70">
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Jenis Project</label>
                <p class="text-sm font-semibold text-slate-800">{{ $order->project_type ?: '-' }}</p>
            </div>
            <div class="bg-slate-50/80 rounded-xl p-3 border border-slate-200/70">
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Nama Project</label>
                <p class="text-sm font-semibold text-slate-800">{{ $order->project_name ?? '-' }}</p>
            </div>
            <div class="bg-slate-50/80 rounded-xl p-3 border border-slate-200/70">
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Pemesan</label>
                <p class="text-sm font-semibold text-slate-800">{{ $order->orderer->full_name ?? $order->ordered_by }}</p>
            </div>
            <div class="bg-slate-50/80 rounded-xl p-3 border border-slate-200/70">
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">PIC Approved</label>
                <p class="text-sm font-semibold text-slate-800">{{ $order->picApproved->full_name ?? '-' }}</p>
            </div>
            <div class="bg-slate-50/80 rounded-xl p-3 border border-slate-200/70">
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Cabang</label>
                <p class="text-sm font-semibold text-slate-800">{{ $order->branchLabel() }}</p>
            </div>
        </div>
    </div>

    <form action="/cek-barang/{{ $order->id }}/save" method="POST" id="cekForm">
        @csrf

        {{-- ====== CARD: DAFTAR ITEM ====== --}}
        <div class="bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden mb-6">
            <div class="px-6 py-3.5 border-b border-slate-200/80 bg-[#052659] flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <span class="material-symbols-outlined text-blue-200 text-lg">list_alt</span>
                    <h3 class="text-sm font-bold text-white uppercase tracking-wider">Daftar Item Barang</h3>
                </div>
                <span class="text-[11px] font-medium text-blue-200/90">
                    Centang jika kondisi baik/berfungsi · Harga yang tampil adalah Harga Real
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[1250px] text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-[#162b5d] border-b border-blue-900/50 text-[11px] font-bold text-white uppercase tracking-wider">
                            <th rowspan="2" class="px-3 py-3 text-center w-12 border-r border-blue-900/40">No</th>
                            <th rowspan="2" class="px-3.5 py-3 min-w-[170px] border-r border-blue-900/40">Nama Barang</th>
                            <th rowspan="2" class="px-3 py-3 text-center w-16 border-r border-blue-900/40">Qty</th>
                            <th rowspan="2" class="px-3 py-3 text-center w-20 border-r border-blue-900/40">Satuan</th>
                            <th rowspan="2" class="px-3 py-3 min-w-[140px] border-r border-blue-900/40 whitespace-nowrap">Tanggal Pembelian</th>
                            <th rowspan="2" class="px-3.5 py-3 min-w-[145px] border-r border-blue-900/40">Supplier</th>
                            <th rowspan="2" class="px-3 py-3 min-w-[140px] border-r border-blue-900/40 whitespace-nowrap">Tanggal Datang</th>
                            <th colspan="2" class="px-3 py-2 text-center border-b border-r border-blue-900/40">Status</th>
                            <th rowspan="2" class="px-3 py-3 min-w-[110px] border-r border-blue-900/40">Jenis</th>
                            <th rowspan="2" class="px-3 py-3 min-w-[125px] border-r border-blue-900/40">Pemesan</th>
                            <th rowspan="2" class="px-3.5 py-3 text-right min-w-[120px] border-r border-blue-900/40 whitespace-nowrap">Harga Satuan</th>
                            <th rowspan="2" class="px-3.5 py-3 text-right min-w-[130px] whitespace-nowrap">Harga Total</th>
                        </tr>
                        <tr class="bg-[#162b5d] border-b border-blue-900/50 text-[10px] font-bold text-white uppercase tracking-wider">
                            <th class="px-3 py-2 min-w-[185px] border-r border-blue-900/40 text-center">Barang</th>
                            <th class="px-3 py-2 min-w-[185px] border-r border-blue-900/40 text-center">Fungsi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @php
                            $grandTotalDeal = 0;
                            $hasAnyDeal = false;
                            $todayDate = now()->timezone('Asia/Jakarta')->format('Y-m-d');
                        @endphp
                        @forelse ($order->items as $idx => $item)
                            @php
                                $purchasingVal = old('kondisi_purchasing.' . $item->id, $item->kondisi_purchasing);
                                $purchasingKet = old('keterangan_purchasing.' . $item->id, $item->keterangan_purchasing);
                                $picVal = old('kondisi_pemesan.' . $item->id, $item->kondisi_pemesan);
                                $picKet = old('keterangan_pemesan.' . $item->id, $item->keterangan_pemesan);

                                $tglBeli = old('tanggal_pembelian.' . $item->id, $item->tanggal_pembelian ?? '');
                                $tglDatang = old('tanggal_datang.' . $item->id, $item->tanggal_datang ?? '');

                                $unitDeal = $item->harga_deal !== null ? (float) $item->harga_deal : null;
                                $rowTotalDeal = $item->total_deal !== null
                                    ? (float) $item->total_deal
                                    : ($unitDeal !== null ? $unitDeal * (int) $item->qty : null);
                                if ($rowTotalDeal !== null) {
                                    $grandTotalDeal += $rowTotalDeal;
                                    $hasAnyDeal = true;
                                }
                            @endphp
                            <tr class="hover:bg-slate-50/70 align-top">
                                <td class="px-3 py-3.5 text-center font-semibold text-slate-500">{{ $idx + 1 }}</td>
                                <td class="px-3.5 py-3.5">
                                    <p class="font-semibold text-slate-900 leading-snug">{{ $item->item_name }}</p>
                                    @if ($item->spesifikasi)
                                        <p class="text-xs text-slate-400 mt-0.5 leading-snug">{{ $item->spesifikasi }}</p>
                                    @endif
                                </td>
                                @php $itemUnit = ($itemUnits ?? [])[$item->id] ?? $item->unit ?? null; @endphp
                                <td class="px-3 py-3.5 text-center font-bold text-slate-800 tabular-nums">{{ (int) $item->qty }}</td>
                                <td class="px-3 py-3.5 text-center text-xs font-medium text-slate-600 whitespace-nowrap">{{ $itemUnit ?: '-' }}</td>
                                <td class="px-3 py-3.5 whitespace-nowrap">
                                    @if ($canEditPurchasing)
                                        <input type="date" name="tanggal_pembelian[{{ $item->id }}]" value="{{ $tglBeli }}"
                                            min="{{ $todayDate }}" data-item-id="{{ $item->id }}"
                                            class="cek-date-beli w-full px-2.5 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                    @else
                                        <span class="text-xs text-slate-700 font-medium">
                                            {{ $item->tanggal_pembelian ? \Carbon\Carbon::parse($item->tanggal_pembelian)->format('d/m/Y') : '-' }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-3.5 py-3.5 text-xs text-slate-700 break-words">
                                    {{ \App\Models\OrderItem::supplierHtml($item->supplier) }}
                                </td>
                                <td class="px-3 py-3.5 whitespace-nowrap">
                                    @if ($canEditPurchasing)
                                        @php
                                            $datangMin = ($tglBeli !== '' && $tglBeli > $todayDate) ? $tglBeli : $todayDate;
                                        @endphp
                                        <input type="date" name="tanggal_datang[{{ $item->id }}]" value="{{ $tglDatang }}"
                                            min="{{ $datangMin }}" data-item-id="{{ $item->id }}"
                                            class="cek-date-datang w-full px-2.5 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                    @else
                                        <span class="text-xs text-slate-700 font-medium">
                                            {{ $item->tanggal_datang ? \Carbon\Carbon::parse($item->tanggal_datang)->format('d/m/Y') : '-' }}
                                        </span>
                                    @endif
                                </td>

                                {{-- Kolom Kondisi Barang --}}
                                <td class="px-3 py-3.5 bg-sky-50/20">
                                    @php
                                        $purIsGood = in_array($purchasingVal, ['Baik', 'Valid'], true);
                                        $purDisplayLabel = $purIsGood
                                            ? 'Baik'
                                            : (($purchasingVal === 'Tidak Baik' || $purchasingVal === 'Tidak Valid' || ! $purchasingVal) ? 'Tidak Baik' : $purchasingVal);
                                    @endphp
                                    @if ($canEditPurchasing)
                                        <div class="space-y-2">
                                            <input type="hidden" name="kondisi_purchasing[{{ $item->id }}]" value="Tidak Baik">
                                            <label class="cond-check-wrap flex items-center gap-2 px-2.5 py-1.5 rounded-lg border cursor-pointer transition-colors {{ $purIsGood ? 'border-emerald-300 bg-emerald-50/80 text-emerald-800' : 'border-slate-300 bg-white text-slate-700' }}">
                                                <input type="checkbox"
                                                    name="kondisi_purchasing[{{ $item->id }}]"
                                                    value="Baik"
                                                    class="cond-checkbox w-4 h-4 rounded accent-emerald-600 cursor-pointer"
                                                    data-good-label="Baik"
                                                    data-bad-label="Tidak Baik"
                                                    {{ $purIsGood ? 'checked' : '' }}>
                                                <span class="cond-check-label text-xs font-semibold">
                                                    {{ $purDisplayLabel }}
                                                </span>
                                            </label>
                                            <textarea name="keterangan_purchasing[{{ $item->id }}]" rows="2"
                                                placeholder="Catatan barang..."
                                                class="w-full px-2.5 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 resize-y">{{ $purchasingKet }}</textarea>
                                        </div>
                                    @else
                                        @php
                                            $purFilled = $item->kondisi_purchasing !== null && $item->kondisi_purchasing !== '';
                                            $purGood = in_array($item->kondisi_purchasing, ['Baik', 'Valid'], true);
                                            $purReadonlyText = $purFilled
                                                ? ($purGood ? 'Baik' : ($item->kondisi_purchasing === 'Tidak Valid' ? 'Tidak Baik' : $item->kondisi_purchasing))
                                                : 'Belum diisi';
                                        @endphp
                                        <div class="space-y-1">
                                            <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-xs font-semibold {{ !$purFilled ? 'bg-slate-50 border-slate-200 text-slate-400' : ($purGood ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-rose-50 border-rose-200 text-rose-700') }}">
                                                @if ($purGood)
                                                    <span class="material-symbols-outlined text-[16px] leading-none text-emerald-600" style="font-variation-settings:'FILL' 1">check_box</span>
                                                @elseif ($purFilled)
                                                    <span class="material-symbols-outlined text-[16px] leading-none text-rose-500">disabled_by_default</span>
                                                @else
                                                    <span class="material-symbols-outlined text-[16px] leading-none text-slate-400">check_box_outline_blank</span>
                                                @endif
                                                <span>{{ $purReadonlyText }}</span>
                                            </div>
                                            @if ($item->keterangan_purchasing)
                                                <p class="text-[11px] text-slate-500 leading-snug">{{ $item->keterangan_purchasing }}</p>
                                            @endif
                                        </div>
                                    @endif
                                </td>

                                {{-- Kolom Kondisi Fungsi (Pemesan) --}}
                                <td class="px-3 py-3.5 bg-indigo-50/15">
                                    @if ($canEditPic)
                                        <div class="space-y-2">
                                            <input type="hidden" name="kondisi_pemesan[{{ $item->id }}]" value="Tidak Sesuai">
                                            <label class="cond-check-wrap flex items-center gap-2 px-2.5 py-1.5 rounded-lg border cursor-pointer transition-colors {{ $picVal === 'Sesuai' ? 'border-emerald-300 bg-emerald-50/80 text-emerald-800' : 'border-slate-300 bg-white text-slate-700' }}">
                                                <input type="checkbox"
                                                    name="kondisi_pemesan[{{ $item->id }}]"
                                                    value="Sesuai"
                                                    class="cond-checkbox w-4 h-4 rounded accent-emerald-600 cursor-pointer"
                                                    data-good-label="Berfungsi"
                                                    data-bad-label="Tidak Sesuai"
                                                    {{ $picVal === 'Sesuai' ? 'checked' : '' }}>
                                                <span class="cond-check-label text-xs font-semibold">
                                                    {{ $picVal === 'Sesuai' ? 'Berfungsi' : ($picVal ?: 'Tidak Sesuai') }}
                                                </span>
                                            </label>
                                            <textarea name="keterangan_pemesan[{{ $item->id }}]" rows="2"
                                                placeholder="Catatan fungsi..."
                                                class="w-full px-2.5 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 resize-y">{{ $picKet }}</textarea>
                                        </div>
                                    @else
                                        @php
                                            $picFilled = $item->kondisi_pemesan !== null && $item->kondisi_pemesan !== '';
                                            $picGood = $item->kondisi_pemesan === 'Sesuai';
                                        @endphp
                                        <div class="space-y-1">
                                            <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-xs font-semibold {{ !$picFilled ? 'bg-slate-50 border-slate-200 text-slate-400' : ($picGood ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-rose-50 border-rose-200 text-rose-700') }}">
                                                @if ($picGood)
                                                    <span class="material-symbols-outlined text-[16px] leading-none text-emerald-600" style="font-variation-settings:'FILL' 1">check_box</span>
                                                @elseif ($picFilled)
                                                    <span class="material-symbols-outlined text-[16px] leading-none text-rose-500">disabled_by_default</span>
                                                @else
                                                    <span class="material-symbols-outlined text-[16px] leading-none text-slate-400">check_box_outline_blank</span>
                                                @endif
                                                <span>{{ $picFilled ? ($picGood ? 'Berfungsi' : $item->kondisi_pemesan) : 'Belum diisi' }}</span>
                                            </div>
                                            @if ($item->keterangan_pemesan)
                                                <p class="text-[11px] text-slate-500 leading-snug">{{ $item->keterangan_pemesan }}</p>
                                            @endif
                                        </div>
                                    @endif
                                </td>

                                <td class="px-3 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                        {{ $order->project_type ?: 'Lainnya' }}
                                    </span>
                                </td>
                                <td class="px-3 py-3.5 text-xs font-medium text-slate-700">
                                    {{ $order->orderer->full_name ?? $order->ordered_by ?? '-' }}
                                </td>
                                <td class="px-3.5 py-3.5 text-right font-semibold text-emerald-700 tabular-nums whitespace-nowrap">
                                    {{ $unitDeal !== null ? 'Rp ' . number_format($unitDeal, 0, ',', '.') : '-' }}
                                </td>
                                <td class="px-3.5 py-3.5 text-right font-bold text-emerald-800 tabular-nums whitespace-nowrap">
                                    {{ $rowTotalDeal !== null ? 'Rp ' . number_format($rowTotalDeal, 0, ',', '.') : '-' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="13" class="px-6 py-10 text-center text-slate-400">Belum ada item pada order ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($order->items->isNotEmpty())
                        <tfoot class="bg-emerald-50/70 border-t border-emerald-200/80">
                            <tr>
                                <td colspan="11" class="px-4 py-3 text-right text-xs font-bold text-emerald-900 uppercase tracking-wider">
                                    Total Harga Real
                                </td>
                                <td class="px-3.5 py-3 text-right text-sm font-extrabold text-emerald-800 tabular-nums whitespace-nowrap">
                                    {{ $hasAnyDeal ? 'Rp ' . number_format($grandTotalDeal, 0, ',', '.') : '-' }}
                                </td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        {{-- ====== CARD: TANDA TANGAN PIC & PURCHASING ====== --}}
        <div class="bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden mb-6">
            <div class="px-6 py-3.5 border-b border-slate-200/80 bg-[#052659] flex items-center gap-2.5">
                <span class="material-symbols-outlined text-blue-200 text-lg">signature</span>
                <h3 class="text-sm font-bold text-white uppercase tracking-wider">Tanda Tangan</h3>
            </div>
            <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                @php
                    $picSigned = $order->hasChecked('pemesan');
                    $purSigned = $order->hasChecked('purchasing');
                    $pemesanDisplayUser = $order->orderer ?? $order->pemesanCheckedBy;
                    $purCheckedUser = $order->purchasingCheckedBy;
                    $purchasingDisplayUser = ($purCheckedUser && $purCheckedUser->hasAnyRole(['purchase', 'admin']))
                        ? $purCheckedUser
                        : ($order->gudangCheckedBy ?? $order->defaultBranchUserForRole('purchase') ?? $purCheckedUser);
                    $picFormTtd = $picSigned ? ($pemesanDisplayUser?->ttdUrl() ?? $order->pemesanCheckedBy?->ttdUrl()) : null;
                    $purFormTtd = $purSigned ? $purchasingDisplayUser?->ttdUrl() : null;
                @endphp
                {{-- Tanda Tangan Pemesan --}}
                <div class="border border-dashed border-slate-300 rounded-xl p-5 text-center bg-slate-50/50">
                    <div class="flex items-center justify-center gap-2 mb-2">
                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-slate-500">Pemesan</p>
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border {{ $picSigned ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-slate-100 border-slate-200 text-slate-500' }}">
                            {{ $picSigned ? 'Sudah Dicek' : 'Belum Dicek' }}
                        </span>
                    </div>
                    <div class="h-16 flex items-center justify-center">
                        @if ($picFormTtd)
                            <img src="{{ $picFormTtd }}" alt="TTD Pemesan" class="max-h-14 max-w-[160px] object-contain mx-auto">
                        @endif
                    </div>
                    <div class="mt-2 border-t border-slate-200 pt-3">
                        <p class="font-semibold text-sm text-slate-900">
                            {{ $pemesanDisplayUser->full_name ?? '-' }}
                        </p>
                        @if ($order->pemesan_checked_at)
                            @php $picAt = \Carbon\Carbon::parse($order->pemesan_checked_at)->timezone('Asia/Jakarta'); @endphp
                            <p class="text-xs text-slate-400 mt-0.5">
                                Tanggal: {{ $picAt->format('d/m/Y') }} · Waktu: {{ $picAt->format('H:i') }} WIB
                            </p>
                        @endif
                    </div>
                </div>

                {{-- Tanda Tangan Purchasing --}}
                <div class="border border-dashed border-slate-300 rounded-xl p-5 text-center bg-slate-50/50">
                    <div class="flex items-center justify-center gap-2 mb-2">
                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-slate-500">Purchasing</p>
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border {{ $purSigned ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-slate-100 border-slate-200 text-slate-500' }}">
                            {{ $purSigned ? 'Sudah Dicek' : 'Belum Dicek' }}
                        </span>
                    </div>
                    <div class="h-16 flex items-center justify-center">
                        @if ($purFormTtd)
                            <img src="{{ $purFormTtd }}" alt="TTD Purchasing" class="max-h-14 max-w-[160px] object-contain mx-auto">
                        @endif
                    </div>
                    <div class="mt-2 border-t border-slate-200 pt-3">
                        <p class="font-semibold text-sm text-slate-900">
                            {{ $purchasingDisplayUser->full_name ?? '-' }}
                        </p>
                        @if ($order->purchasing_checked_at)
                            @php $purAt = \Carbon\Carbon::parse($order->purchasing_checked_at)->timezone('Asia/Jakarta'); @endphp
                            <p class="text-xs text-slate-400 mt-0.5">
                                Tanggal: {{ $purAt->format('d/m/Y') }} · Waktu: {{ $purAt->format('H:i') }} WIB
                            </p>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- ====== TOMBOL AKSI ====== --}}
        <div class="flex flex-wrap items-center justify-end gap-3">
            <a href="{{ route('order.cekbarang.print', $order->id) }}" target="_blank"
                class="inline-flex items-center gap-2 px-5 py-2.5 bg-white text-[#052659] border border-[#5482B4] hover:bg-blue-50 rounded-xl text-sm font-semibold transition-all duration-200 shadow-xs">
                <span class="material-symbols-outlined text-lg">print</span>
                Cetak Laporan Cek
            </a>
            @if (! empty($editableBlocks))
                <button type="button" onclick="openConfirmCekModal()"
                    class="inline-flex items-center gap-2 px-5 py-2.5 bg-[#052659] hover:bg-[#5482B4] transition-colors text-white rounded-xl text-sm font-semibold shadow-xs cursor-pointer">
                    <span class="material-symbols-outlined text-lg">save</span>
                    {{ $isAdmin ? 'Simpan Semua Bagian' : 'Simpan Bagian Anda' }}
                </button>
            @else
                <span class="inline-flex items-center gap-2 px-5 py-2.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-xl text-sm font-semibold">
                    <span class="material-symbols-outlined text-lg">lock</span>
                    Sudah Dikonfirmasi
                </span>
            @endif
        </div>
    </form>

    @if (! empty($editableBlocks))
        <div id="confirmCekModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-[999] flex items-center justify-center hidden p-4" onclick="if(event.target === this) closeConfirmCekModal()">
            <div class="bg-white w-full max-w-md rounded-2xl shadow-xl overflow-hidden border border-gray-100">
                <div class="bg-[#052659] text-white px-6 py-4 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-[20px] text-blue-200">verified_user</span>
                        <h3 class="font-semibold text-sm uppercase tracking-wider">Konfirmasi Simpan Cek Kondisi</h3>
                    </div>
                    <button type="button" onclick="closeConfirmCekModal()" class="text-white/80 hover:text-white cursor-pointer">
                        <span class="material-symbols-outlined text-[20px]">close</span>
                    </button>
                </div>
                <div class="p-6 space-y-2.5 text-sm text-gray-700">
                    <p>Yakin ingin menyimpan &amp; mengonfirmasi hasil cek kondisi order <strong class="font-mono text-[#052659]">{{ $order->no_order }}</strong>?</p>
                    <p class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                        Setelah disimpan, hasil cek kondisi akan terkunci dan tidak dapat diubah kembali.
                    </p>
                </div>
                <div class="flex items-center justify-end gap-2.5 px-6 py-4 bg-gray-50 border-t border-gray-100">
                    <button type="button" onclick="closeConfirmCekModal()"
                        class="px-4 py-2 border border-gray-300 text-gray-700 font-medium rounded-lg text-xs bg-white hover:bg-gray-50 cursor-pointer">
                        Batal
                    </button>
                    <button type="button" id="btnConfirmCekSubmit" onclick="submitConfirmCekForm()"
                        class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg text-xs shadow-sm cursor-pointer">
                        ✓ Ya, Simpan &amp; Konfirmasi
                    </button>
                </div>
            </div>
        </div>
    @endif

    <script>
        function openConfirmCekModal() {
            const form = document.getElementById('cekForm');
            if (form && typeof form.reportValidity === 'function' && !form.reportValidity()) {
                return;
            }
            const modal = document.getElementById('confirmCekModal');
            if (modal) modal.classList.remove('hidden');
        }

        function closeConfirmCekModal() {
            const modal = document.getElementById('confirmCekModal');
            if (modal) modal.classList.add('hidden');
        }

        function submitConfirmCekForm() {
            const form = document.getElementById('cekForm');
            if (!form) return;
            const btn = document.getElementById('btnConfirmCekSubmit');
            if (btn) btn.disabled = true;
            closeConfirmCekModal();
            form.submit();
        }
        (function () {
            document.querySelectorAll('#cekForm input.cond-checkbox').forEach(function (cb) {
                const sync = function () {
                    const wrap = cb.closest('.cond-check-wrap');
                    const label = wrap ? wrap.querySelector('.cond-check-label') : null;
                    if (!wrap || !label) return;

                    if (cb.checked) {
                        wrap.classList.remove('border-slate-300', 'bg-white', 'text-slate-700', 'border-rose-300', 'bg-rose-50/80', 'text-rose-800');
                        wrap.classList.add('border-emerald-300', 'bg-emerald-50/80', 'text-emerald-800');
                        label.textContent = cb.dataset.goodLabel || 'Baik';
                    } else {
                        wrap.classList.remove('border-emerald-300', 'bg-emerald-50/80', 'text-emerald-800', 'border-slate-300', 'bg-white', 'text-slate-700');
                        wrap.classList.add('border-slate-300', 'bg-white', 'text-slate-700');
                        label.textContent = cb.dataset.badLabel || 'Tidak Baik';
                    }
                };
                cb.addEventListener('change', sync);
            });

            const todayStr = '{{ now()->timezone('Asia/Jakarta')->format('Y-m-d') }}';
            document.querySelectorAll('#cekForm input.cek-date-beli').forEach(function (beliInput) {
                const itemId = beliInput.dataset.itemId;
                const datangInput = document.querySelector('#cekForm input.cek-date-datang[data-item-id="' + itemId + '"]');
                const syncMin = function () {
                    if (!datangInput) return;
                    const minVal = (beliInput.value && beliInput.value > todayStr) ? beliInput.value : todayStr;
                    datangInput.min = minVal;
                    if (datangInput.value && datangInput.value < minVal) {
                        datangInput.value = '';
                    }
                };
                beliInput.addEventListener('change', syncMin);
                syncMin();
            });
        })();
    </script>
@endsection
