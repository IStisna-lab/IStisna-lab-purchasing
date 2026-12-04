@extends('layouts.print')

@section('title', 'Cetak Project - ' . $name)
@section('page_orientation', 'landscape')
@section('sheet_width', '297mm')
@section('sheet_min_height', '210mm')
@section('doc_title', 'Laporan Order Project')
@section('doc_number', $name)
@section('back_url', route('project.show', ['name' => $name]))

@section('content')
    @php
        $totalAll = (float) $projectGrandTotal + (float) $maintenanceGrandTotal;
    @endphp
    <div class="info-grid">
        <div>
            <div class="info-item-label">Nama Project</div>
            <div class="info-item-value">{{ $name }}</div>
        </div>
        <div>
            <div class="info-item-label">Ringkasan Order</div>
            <div class="info-item-value">
                Project: {{ $orders->count() }} Order · Maintenance: {{ $maintenanceOrders->count() }} Order
            </div>
        </div>
        <div>
            <div class="info-item-label">Total Keseluruhan</div>
            <div class="info-item-value">Rp {{ number_format($totalAll, 0, ',', '.') }}</div>
        </div>
    </div>

    <div class="section-heading">Order Project ({{ $orders->count() }} Order)</div>
    <table>
        <thead>
            <tr>
                <th style="width: 30px;">No</th>
                <th class="nowrap">No. Order</th>
                <th class="nowrap">Tgl. Order</th>
                <th>Pemesan</th>
                <th>PIC Approve</th>
                <th>Status</th>
                <th>Item</th>
                <th class="nowrap">Grand Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($orders as $idx => $order)
                @php
                    $rowTotal = (float) ($order->grand_total_deal ?? $order->grand_total ?? 0);
                @endphp
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td class="nowrap"><strong>{{ $order->no_order }}</strong></td>
                    <td class="nowrap">{{ $order->tanggal_order ?: '-' }}</td>
                    <td>{{ $order->orderer->full_name ?? $order->ordered_by ?? '-' }}</td>
                    <td>{{ $order->picApproved->full_name ?? '-' }}</td>
                    <td>{{ $order->status }}</td>
                    <td>{{ $order->items->count() }}</td>
                    <td class="nowrap"><strong>Rp {{ number_format($rowTotal, 0, ',', '.') }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="muted">Belum ada order untuk project ini.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <th colspan="7">Grand Total Order Project</th>
                <th class="nowrap">Rp {{ number_format((float) $projectGrandTotal, 0, ',', '.') }}</th>
            </tr>
        </tfoot>
    </table>

    <div class="section-heading">Order Maintenance Terkait ({{ $maintenanceOrders->count() }} Order)</div>
    <table>
        <thead>
            <tr>
                <th style="width: 30px;">No</th>
                <th class="nowrap">No. Order</th>
                <th class="nowrap">Tgl. Order</th>
                <th>Pemesan</th>
                <th>PIC Approve</th>
                <th>Status</th>
                <th>Item</th>
                <th class="nowrap">Grand Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($maintenanceOrders as $idx => $order)
                @php
                    $rowTotal = (float) ($order->grand_total_deal ?? $order->grand_total ?? 0);
                @endphp
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td class="nowrap"><strong>{{ $order->no_order }}</strong></td>
                    <td class="nowrap">{{ $order->tanggal_order ?: '-' }}</td>
                    <td>{{ $order->orderer->full_name ?? $order->ordered_by ?? '-' }}</td>
                    <td>{{ $order->picApproved->full_name ?? '-' }}</td>
                    <td>{{ $order->status }}</td>
                    <td>{{ $order->items->count() }}</td>
                    <td class="nowrap"><strong>Rp {{ number_format($rowTotal, 0, ',', '.') }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="muted">Belum ada order maintenance untuk project ini.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <th colspan="7">Grand Total Order Maintenance</th>
                <th class="nowrap">Rp {{ number_format((float) $maintenanceGrandTotal, 0, ',', '.') }}</th>
            </tr>
        </tfoot>
    </table>
@endsection
