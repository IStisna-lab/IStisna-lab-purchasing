@extends('layouts.print')

@section('title', 'Cetak Rekap Order')
@section('page_orientation', 'landscape')
@section('sheet_width', '297mm')
@section('sheet_min_height', '210mm')
@section('doc_title', 'Laporan Rekap Order Barang')
@section('doc_number', 'Total: ' . $orders->count() . ' Order')
@section('back_url', url('/order'))

@section('content')
    <div class="info-grid">
        <div>
            <div class="info-item-label">Filter Aktif</div>
            <div class="info-item-value">
                Status: {{ request('status') ?: 'Semua' }} ·
                Tab: {{ request('tab') ?: 'Semua' }}
                @if (request('q')) · Cari: "{{ request('q') }}" @endif
            </div>
        </div>
        @php
            $rekapTotalReal = (float) $orders->sum(fn ($o) => (float) ($o->grand_total_deal ?? $o->grand_total ?? 0));
        @endphp
        <div>
            <div class="info-item-label">Ringkasan Nilai</div>
            <div class="info-item-value">
                Total Real: Rp {{ number_format($rekapTotalReal, 0, ',', '.') }}
            </div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th class="text-center" style="width: 30px;">No</th>
                <th class="nowrap">No. Order</th>
                <th class="nowrap">Tgl. Order</th>
                <th>Jenis</th>
                <th>Nama Project</th>
                <th>PIC</th>
                <th>Status</th>
                <th class="text-center">Item</th>
                <th class="text-right nowrap">Total Real</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($orders as $idx => $order)
                @php
                    $rowReal = $order->grand_total_deal !== null ? (float) $order->grand_total_deal : (float) ($order->grand_total ?? 0);
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td class="nowrap"><strong>{{ $order->no_order }}</strong></td>
                    <td class="nowrap">{{ $order->tanggal_order ?: '-' }}</td>
                    <td>{{ $order->project_type ?: '-' }}</td>
                    <td>{{ $order->project_name ?: '-' }}</td>
                    <td>{{ $order->orderer->full_name ?? $order->ordered_by ?? '-' }}</td>
                    <td>{{ $order->status }}</td>
                    <td class="text-center">{{ (int) $order->items_count }}</td>
                    <td class="text-right nowrap">Rp {{ number_format($rowReal, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center muted">Tidak ada order yang sesuai filter.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <th colspan="8" class="text-right">Total Keseluruhan</th>
                <th class="text-right nowrap">Rp {{ number_format($rekapTotalReal, 0, ',', '.') }}</th>
            </tr>
        </tfoot>
    </table>
@endsection
