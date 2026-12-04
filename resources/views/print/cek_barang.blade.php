@extends('layouts.print')

@section('title', 'Cetak Laporan Cek Kondisi - ' . $order->no_order)
@section('page_orientation', 'landscape')
@section('sheet_width', '297mm')
@section('sheet_min_height', '210mm')
@section('doc_title', 'Laporan Pemeriksaan Kondisi Barang')
@section('doc_number', $order->no_order)
@section('back_url', route('order.cekbarang.form', $order->id))

@push('print_styles')
    <style>
        .cek-info-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .cek-table th,
        .cek-table td {
            font-size: 9.5px;
            padding: 5px 6px;
        }

        .cek-table th {
            font-size: 8.5px;
            text-align: left;
        }

        .cek-supplier {
            word-break: break-word;
            overflow-wrap: anywhere;
            max-width: 150px;
        }

        .cek-ok { color: #065f46; }
        .cek-bad { color: #991b1b; }
        .cek-pending { color: #64748b; }

        .cek-tfoot td {
            background: #ecfdf5;
            color: #065f46;
            font-weight: 700;
        }
    </style>
@endpush

@section('content')
    <div class="info-grid cek-info-grid">
        <div>
            <div class="info-item-label">Nomor Order</div>
            <div class="info-item-value">{{ $order->no_order }}</div>
        </div>
        <div>
            <div class="info-item-label">Jenis Project</div>
            <div class="info-item-value">{{ $order->project_type ?: '-' }}</div>
        </div>
        <div>
            <div class="info-item-label">Nama Project</div>
            <div class="info-item-value">{{ $order->project_name ?: '-' }}</div>
        </div>
        <div>
            <div class="info-item-label">Pemesan</div>
            <div class="info-item-value">{{ $order->orderer->full_name ?? $order->ordered_by ?? '-' }}</div>
        </div>
        <div>
            <div class="info-item-label">PIC Approved</div>
            <div class="info-item-value">{{ $order->picApproved->full_name ?? '-' }}</div>
        </div>
        <div>
            <div class="info-item-label">Status Pemeriksaan (2 Pihak)</div>
            <div class="info-item-value">
                {{ $order->arrival_checked_at ? 'Lengkap (' . $order->arrival_checked_at->format('d/m/Y H:i') . ')' : 'Belum Lengkap' }}
            </div>
        </div>
    </div>

    <div class="section-heading">Hasil Pemeriksaan Per Barang</div>
    <table class="cek-table">
        <thead>
            <tr>
                <th rowspan="2" class="text-center" style="width: 24px;">No</th>
                <th rowspan="2">Nama Barang</th>
                <th rowspan="2" class="text-center nowrap" style="width: 36px;">Qty</th>
                <th rowspan="2" class="text-center nowrap" style="width: 52px;">Satuan</th>
                <th rowspan="2" class="nowrap">Tgl Beli</th>
                <th rowspan="2">Supplier</th>
                <th rowspan="2" class="nowrap">Tgl Datang</th>
                <th colspan="2" class="text-center">Status</th>
                <th rowspan="2">Jenis</th>
                <th rowspan="2">Pemesan</th>
                <th rowspan="2" class="text-right nowrap">Harga Satuan</th>
                <th rowspan="2" class="text-right nowrap">Harga Total</th>
            </tr>
            <tr>
                <th class="text-center">Barang</th>
                <th class="text-center">Fungsi</th>
            </tr>
        </thead>
        <tbody>
            @php $grandTotalDeal = 0; $hasAnyDeal = false; @endphp
            @forelse ($order->items as $idx => $item)
                @php
                    $purVal = $item->kondisi_purchasing;
                    $purKet = $item->keterangan_purchasing;
                    $purGood = in_array($purVal, ['Baik', 'Valid'], true);
                    $purClass = $purVal ? ($purGood ? 'cek-ok' : 'cek-bad') : 'cek-pending';
                    $purLabel = $purVal
                        ? ($purGood ? '☑ Baik' : '☐ ' . ($purVal === 'Tidak Valid' ? 'Tidak Baik' : $purVal))
                        : '☐ Belum diisi';

                    $picVal = $item->kondisi_pemesan;
                    $picKet = $item->keterangan_pemesan;
                    $picGood = $picVal === 'Sesuai';
                    $picClass = $picVal ? ($picGood ? 'cek-ok' : 'cek-bad') : 'cek-pending';

                    $unitDeal = $item->harga_deal !== null ? (float) $item->harga_deal : null;
                    $rowTotalDeal = $item->total_deal !== null
                        ? (float) $item->total_deal
                        : ($unitDeal !== null ? $unitDeal * (int) $item->qty : null);
                    if ($rowTotalDeal !== null) {
                        $grandTotalDeal += $rowTotalDeal;
                        $hasAnyDeal = true;
                    }
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>
                        <strong>{{ $item->item_name }}</strong>
                        @if ($item->spesifikasi)
                            <div class="muted">{{ $item->spesifikasi }}</div>
                        @endif
                    </td>
                    @php $itemUnit = ($itemUnits ?? [])[$item->id] ?? $item->unit ?? null; @endphp
                    <td class="text-center nowrap">{{ (int) $item->qty }}</td>
                    <td class="text-center nowrap">{{ $itemUnit ?: '-' }}</td>
                    <td class="nowrap">
                        {{ $item->tanggal_pembelian ? \Carbon\Carbon::parse($item->tanggal_pembelian)->format('d/m/Y') : '-' }}
                    </td>
                    <td class="cek-supplier">{{ $item->supplier ?: '-' }}</td>
                    <td class="nowrap">
                        {{ $item->tanggal_datang ? \Carbon\Carbon::parse($item->tanggal_datang)->format('d/m/Y') : '-' }}
                    </td>
                    <td>
                        <div class="{{ $purClass }}"><strong>{{ $purLabel }}</strong></div>
                        @if ($purKet)
                            <div class="muted">{{ $purKet }}</div>
                        @endif
                    </td>
                    <td>
                        <div class="{{ $picClass }}"><strong>{{ $picVal ? ($picGood ? '☑ Berfungsi' : '☐ ' . $picVal) : '☐ Belum diisi' }}</strong></div>
                        @if ($picKet)
                            <div class="muted">{{ $picKet }}</div>
                        @endif
                    </td>
                    <td>{{ $order->project_type ?: 'Lainnya' }}</td>
                    <td>{{ $order->orderer->full_name ?? $order->ordered_by ?? '-' }}</td>
                    <td class="text-right nowrap">
                        {{ $unitDeal !== null ? 'Rp ' . number_format($unitDeal, 0, ',', '.') : '-' }}
                    </td>
                    <td class="text-right nowrap">
                        <strong>{{ $rowTotalDeal !== null ? 'Rp ' . number_format($rowTotalDeal, 0, ',', '.') : '-' }}</strong>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="13" class="text-center muted">Belum ada item pada order ini.</td>
                </tr>
            @endforelse
        </tbody>
        @if ($order->items->isNotEmpty())
            <tfoot class="cek-tfoot">
                <tr>
                    <td colspan="12" class="text-center">Total Harga Real</td>
                    <td class="text-center nowrap">{{ $hasAnyDeal ? 'Rp ' . number_format($grandTotalDeal, 0, ',', '.') : '-' }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @php
        $pemesanAt = $order->pemesan_checked_at ? \Carbon\Carbon::parse($order->pemesan_checked_at)->timezone('Asia/Jakarta') : null;
        $purchasingAt = $order->purchasing_checked_at ? \Carbon\Carbon::parse($order->purchasing_checked_at)->timezone('Asia/Jakarta') : null;
        $pemesanPrintUser = $order->orderer ?? $order->pemesanCheckedBy;
        $purCheckedPrint = $order->purchasingCheckedBy;
        $purchasingPrintUser = ($purCheckedPrint && $purCheckedPrint->hasAnyRole(['purchase', 'admin']))
            ? $purCheckedPrint
            : ($order->gudangCheckedBy ?? $order->defaultBranchUserForRole('purchase') ?? $purCheckedPrint);
        $pemesanTtd = $pemesanAt ? ($pemesanPrintUser?->ttdUrl() ?? $order->pemesanCheckedBy?->ttdUrl()) : null;
        $purchasingTtd = $purchasingAt ? $purchasingPrintUser?->ttdUrl() : null;
    @endphp
    <div class="section-heading">Tanda Tangan</div>
    <div class="signatures signatures-2" style="margin-top: 10px;">
        <div class="sig-box">
            <div class="sig-role">Pemesan</div>
            <div class="sig-space">
                @if ($pemesanTtd)
                    <img src="{{ $pemesanTtd }}" alt="TTD Pemesan" class="sig-img" onerror="this.style.display='none'">
                @endif
            </div>
            <div class="sig-line">{{ $pemesanPrintUser->full_name ?? '-' }}</div>
            @if ($pemesanAt)
                <div class="sig-sub">
                    Tanggal: {{ $pemesanAt->format('d/m/Y') }} · Waktu: {{ $pemesanAt->format('H:i') }} WIB
                </div>
            @endif
        </div>
        <div class="sig-box">
            <div class="sig-role">Purchasing</div>
            <div class="sig-space">
                @if ($purchasingTtd)
                    <img src="{{ $purchasingTtd }}" alt="TTD Purchasing" class="sig-img" onerror="this.style.display='none'">
                @endif
            </div>
            <div class="sig-line">{{ $purchasingPrintUser->full_name ?? '-' }}</div>
            @if ($purchasingAt)
                <div class="sig-sub">
                    Tanggal: {{ $purchasingAt->format('d/m/Y') }} · Waktu: {{ $purchasingAt->format('H:i') }} WIB
                </div>
            @endif
        </div>
    </div>
@endsection
