@extends('layouts.print')

@section('title', 'Cetak Berita Acara Serah Terima - ' . $order->no_order)
@section('page_orientation', 'landscape')
@section('sheet_width', '297mm')
@section('sheet_min_height', '210mm')
@section('doc_title', 'Berita Acara Serah Terima Barang')
@section('doc_number', $order->no_order)
@section('back_url', route('order.serahterima.form', $order->id))

@push('print_styles')
    <style>
        .st-title {
            text-align: center;
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #0f172a;
            margin: 6px 0 10px;
        }

        .st-table th,
        .st-table td {
            border-color: #334155;
            font-size: 10px;
            padding: 5px 7px;
        }

        .st-table th {
            background: #f1f5f9;
            color: #0f172a;
            font-size: 9.5px;
        }

        .st-section-row td {
            background: #bae6fd;
            color: #0f172a;
            font-weight: 700;
        }

        .st-date-row {
            margin: 14px 0 8px;
            font-size: 11px;
            font-weight: 600;
            color: #0f172a;
        }

        .st-sig-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 24px;
            margin-top: 8px;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .st-sig-box {
            text-align: center;
            padding: 8px 16px;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .st-sig-role {
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #0f172a;
        }

        .st-sig-space {
            height: 68px;
            padding: 4px 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .st-sig-name {
            font-size: 11px;
            font-weight: 700;
            color: #0f172a;
            text-decoration: underline;
        }

        .st-sig-dept {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            color: #334155;
            margin-top: 2px;
        }
    </style>
@endpush

@section('content')
    @php
        $syncedWhName = $warehouses[$order->inventory_warehouse_id]
            ?? ($order->inventory_warehouse_id ? 'Gudang ' . ucfirst($order->inventory_warehouse_id) : '-');
        $picName = $order->orderer->full_name ?? $order->ordered_by ?? '-';
        $projectType = $order->project_type ?: '';
        $projectName = $order->project_name ?: '';
        $projectSummary = trim($projectType . ' ' . $projectName);
        $sectionBanner = trim(($projectSummary !== '' ? $projectSummary : '-') . ' - ' . $picName, ' -');
    @endphp

    <div class="st-title">FORM SERAH TERIMA BARANG</div>

    <table class="st-table">
        <thead>
            <tr>
                <th rowspan="2" class="text-center" style="width: 30px;">NO.</th>
                <th rowspan="2">BARANG</th>
                <th rowspan="2" class="text-center nowrap" style="width: 44px;">QTY</th>
                <th rowspan="2" class="text-center nowrap" style="width: 58px;">SATUAN</th>
                <th rowspan="2" class="text-center" style="width: 105px;">TANGGAL KEDATANGAN BARANG</th>
                <th colspan="2" class="text-center">KONDISI BARANG</th>
                <th colspan="2" class="text-center">STATUS BARANG</th>
                <th rowspan="2" style="width: 145px;">KETERANGAN</th>
            </tr>
            <tr>
                <th class="text-center" style="width: 58px;">Barang</th>
                <th class="text-center" style="width: 58px;">Fungsi</th>
                <th class="text-center" style="width: 120px; text-transform: none;">Project/Aset/RnD/dll</th>
                <th class="text-center" style="width: 85px;">PIC</th>
            </tr>
        </thead>
        <tbody>
            @if ($order->items->isNotEmpty())
                <tr class="st-section-row">
                    <td class="text-center">A</td>
                    <td colspan="9">{{ $sectionBanner }}</td>
                </tr>
            @endif
            @forelse ($order->items as $idx => $item)
                @php
                    $tglDatang = $item->tanggal_datang ?: $order->arrival_checked_at;
                    $purVal = $item->kondisi_purchasing;
                    $picVal = $item->kondisi_pemesan;
                    $notes = collect(\App\Models\Order::CEK_BLOCK_CONFIG)
                        ->map(fn ($cfg) => $item->{$cfg['keterangan']} ? $cfg['label'] . ': ' . $item->{$cfg['keterangan']} : null)
                        ->filter();
                @endphp
                @php $isRejectedPrint = $item->isRejectedInArrivalCheck(); @endphp
                <tr @if ($isRejectedPrint) style="background-color: #fee2e2; color: #991b1b;" @endif>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>
                        <strong>{{ $item->item_name }}</strong>
                        @if ($isRejectedPrint)
                            <div style="color: #b91c1c; font-size: 9px; font-weight: 700;">Ditolak di Cek Kondisi — Tidak masuk gudang</div>
                        @endif
                        @if ($item->spesifikasi)
                            <div class="muted">{{ $item->spesifikasi }}</div>
                        @endif
                    </td>
                    @php $itemUnit = ($itemUnits ?? [])[$item->id] ?? $item->unit ?? null; @endphp
                    <td class="text-center nowrap">{{ (int) $item->qty }}</td>
                    <td class="text-center nowrap">{{ $itemUnit ?: '-' }}</td>
                    <td class="text-center nowrap">{{ $tglDatang ? \Carbon\Carbon::parse($tglDatang)->format('d-M-y') : '-' }}</td>
                    <td class="text-center">
                        @if (in_array($purVal, ['Baik', 'Valid'], true))
                            <strong style="color: #065f46;">✓</strong>
                        @elseif ($purVal !== null && $purVal !== '')
                            <strong style="color: #b91c1c;">✗ {{ $purVal === 'Tidak Valid' ? 'Tidak Baik' : $purVal }}</strong>
                        @else
                            -
                        @endif
                    </td>
                    <td class="text-center">
                        @if ($picVal === 'Sesuai')
                            <strong style="color: #065f46;">✓</strong>
                        @elseif ($picVal !== null && $picVal !== '')
                            <strong style="color: #b91c1c;">✗ {{ $picVal }}</strong>
                        @else
                            -
                        @endif
                    </td>
                    <td class="text-center">{{ $projectSummary ?: '-' }}</td>
                    <td class="text-center">{{ $picName }}</td>
                    <td>
                        @if ($notes->isEmpty())
                            -
                        @else
                            @foreach ($notes as $note)
                                <div>{{ $note }}</div>
                            @endforeach
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center muted">Belum ada item pada order ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if ($order->isInventorySynced())
        <div class="summary-box">
            <strong>Status Inventory:</strong>
            Stok barang sudah masuk ke <strong>{{ $syncedWhName }}</strong> pada {{ $order->inventory_synced_at->format('d/m/Y H:i') }}@if ($order->inventorySyncedBy) oleh {{ $order->inventorySyncedBy->full_name }}@endif.
        </div>
    @endif

    @php
        $handoverAt = $order->handed_over_at ? $order->handed_over_at->timezone('Asia/Jakarta') : null;
        $handoverPenyerahTtd = $handoverAt ? $order->handedOverBy?->ttdUrl() : null;
        $handoverPenerimaTtd = $handoverAt ? $order->receivedBy?->ttdUrl() : null;
    @endphp
    <div class="st-date-row">
        Date : {{ $handoverAt ? $handoverAt->format('d-M-y') : now()->timezone('Asia/Jakarta')->format('d-M-y') }}
    </div>

    <div class="st-sig-grid">
        <div class="st-sig-box">
            <div class="st-sig-role">YANG MENYERAHKAN BARANG</div>
            <div class="st-sig-space">
                @if ($handoverPenyerahTtd)
                    <img src="{{ $handoverPenyerahTtd }}" alt="TTD Purchasing" class="sig-img" onerror="this.style.display='none'">
                @endif
            </div>
            <div class="st-sig-name">{{ $order->handedOverBy->full_name ?? '( .............................. )' }}</div>
            <div class="st-sig-dept">PURCHASING</div>
            @if ($handoverAt)
                <div class="sig-sub">Tanggal: {{ $handoverAt->format('d/m/Y') }} · Waktu: {{ $handoverAt->format('H:i') }} WIB</div>
            @endif
        </div>
        <div class="st-sig-box">
            <div class="st-sig-role">PENERIMA BARANG</div>
            <div class="st-sig-space">
                @if ($handoverPenerimaTtd)
                    <img src="{{ $handoverPenerimaTtd }}" alt="TTD PIC Gudang" class="sig-img" onerror="this.style.display='none'">
                @endif
            </div>
            <div class="st-sig-name">{{ $order->receivedBy->full_name ?? '( .............................. )' }}</div>
            <div class="st-sig-dept">PIC GUDANG</div>
            @if ($handoverAt)
                <div class="sig-sub">Tanggal: {{ $handoverAt->format('d/m/Y') }} · Waktu: {{ $handoverAt->format('H:i') }} WIB</div>
            @endif
        </div>
    </div>
@endsection
