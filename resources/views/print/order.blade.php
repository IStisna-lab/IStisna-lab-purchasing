@extends('layouts.print')

@section('title', 'Cetak Form Order - ' . $order->no_order)
@section('page_orientation', 'landscape')
@section('sheet_width', '297mm')
@section('sheet_min_height', '210mm')
@section('doc_title', 'Form Order / Purchase Order')
@section('doc_number', $order->no_order)
@section('back_url', url('/order/' . $order->id . '/show'))

@section('content')
    <div class="info-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
        <div>
            <div class="info-item-label">Nomor Order</div>
            <div class="info-item-value">{{ $order->no_order }}</div>
        </div>
        <div>
            <div class="info-item-label">Status Order</div>
            <div class="info-item-value">{{ $order->status }}</div>
        </div>
        <div>
            <div class="info-item-label">Jenis &amp; Nama Project</div>
            <div class="info-item-value">{{ $order->project_type ?: '-' }} — {{ $order->project_name ?: '-' }}</div>
        </div>
        <div>
            <div class="info-item-label">Tanggal Order / Permintaan</div>
            <div class="info-item-value">{{ $order->tanggal_order ?: '-' }} (Req: {{ $order->request_date ?: '-' }})</div>
        </div>
        <div>
            <div class="info-item-label">Pemesan / PIC Approve</div>
            <div class="info-item-value">{{ $order->orderer->full_name ?? $order->ordered_by ?? '-' }} / {{ $order->picApproved->full_name ?? '-' }}</div>
        </div>
        <div>
            <div class="info-item-label">Tujuan Pengiriman</div>
            <div class="info-item-value">{{ $order->deliver_to ?: '-' }}@if($order->address) — {{ $order->address }}@endif</div>
        </div>
    </div>

    <div class="section-heading">Daftar Barang</div>
    <table>
        <thead>
            <tr>
                <th class="text-center" style="width: 32px;">No</th>
                <th>Nama Barang &amp; Spesifikasi</th>
                <th>Supplier</th>
                <th class="text-center nowrap" style="width: 56px;">Qty</th>
                <th class="text-center nowrap" style="width: 68px;">Satuan</th>
                <th class="text-center nowrap" style="width: 95px;">Harga Real</th>
                <th class="text-center nowrap" style="width: 105px;">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($order->items as $idx => $item)
                @php
                    $subtotal = $item->total_deal !== null ? (float) $item->total_deal : (float) ($item->total ?? ($item->price * $item->qty));
                    $itemUnit = ($itemUnits ?? [])[$item->id] ?? $item->unit ?? null;
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>
                        <strong>{{ $item->item_name }}</strong>
                        @if ($item->spesifikasi)
                            <div class="muted">{{ $item->spesifikasi }}</div>
                        @endif
                    </td>
                    <td>{{ $item->supplier ?: '-' }}</td>
                    <td class="text-center nowrap">{{ (int) $item->qty }}</td>
                    <td class="text-center nowrap">{{ $itemUnit ?: '-' }}</td>
                    <td class="text-center nowrap">
                        {{ $item->harga_deal !== null ? 'Rp ' . number_format((float) $item->harga_deal, 0, ',', '.') : '-' }}
                    </td>
                    <td class="text-center nowrap"><strong>Rp {{ number_format($subtotal, 0, ',', '.') }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center muted">Belum ada item pada order ini.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <th colspan="6" class="text-center">Grand Total Harga Real</th>
                <th class="text-center nowrap">Rp {{ number_format((float) ($order->grand_total_deal ?? $order->grand_total ?? 0), 0, ',', '.') }}</th>
            </tr>
        </tfoot>
    </table>

    @php
        $purchaseLabel = match ((int) $order->is_purchasing_approved) {
            1 => 'Disetujui',
            2 => 'Ditolak',
            default => 'Menunggu',
        };
        $financeLabel = match ((int) $order->is_finance_approved) {
            1 => 'Disetujui',
            2 => 'Ditolak',
            default => 'Menunggu',
        };
        $pemesanHistory = $order->statusHistories
            ->where('status', '!=', \App\Models\Order::STATUS_DRAFT)
            ->sortBy('id')
            ->first();
        $pemesanSignedAt = $pemesanHistory?->created_at
            ? $pemesanHistory->created_at->timezone('Asia/Jakarta')
            : null;
        $pemesanConfirmed = $order->status !== \App\Models\Order::STATUS_DRAFT;

        $picApproveHistory = $order->statusHistories
            ->filter(fn ($h) => $h->status === \App\Models\Order::STATUS_WAITING_PURCHASING
                && str_contains((string) $h->note, 'PIC Approval'))
            ->sortByDesc('id')
            ->first();
        $picApproveSignedAt = $picApproveHistory?->created_at
            ? $picApproveHistory->created_at->timezone('Asia/Jakarta')
            : null;
        $picApproveConfirmed = $order->picApproved !== null && $picApproveSignedAt !== null;

        $orderBranch = $order->branch();
        $orderBranchLabel = $order->branchLabel();

        $purchasingHistory = $order->statusHistories
            ->where('status', \App\Models\Order::STATUS_WAITING_FINANCE)
            ->sortByDesc('id')
            ->first();
        $purchasingSigner = $purchasingHistory?->changer ?? $order->gudangCheckedBy;
        if ($purchasingSigner) {
            $purchasingSignerName = $purchasingSigner->full_name;
        } else {
            $branchPurchasingUsers = \App\Models\User::query()
                ->withRole('purchase')
                ->when($orderBranch !== null, fn ($q) => $q->inBranch($orderBranch))
                ->orderBy('full_name')
                ->get(['id', 'full_name']);
            $purchasingSignerName = $branchPurchasingUsers->count() === 1
                ? $branchPurchasingUsers->first()->full_name
                : ($orderBranch !== null ? "Tim Purchasing ({$orderBranchLabel})" : 'Tim Purchasing');
        }
        $purchasingSignedAt = $purchasingHistory?->created_at
            ? $purchasingHistory->created_at->timezone('Asia/Jakarta')
            : ($order->gudang_approved_at ? \Carbon\Carbon::parse($order->gudang_approved_at)->timezone('Asia/Jakarta') : null);
        $purchasingConfirmed = (int) $order->is_purchasing_approved === 1 && $purchasingSignedAt !== null;

        $financeHistory = $order->statusHistories
            ->where('status', \App\Models\Order::STATUS_DONE)
            ->sortByDesc('id')
            ->first();
        $financeSigner = $financeHistory?->changer;
        if ($financeSigner) {
            $financeSignerName = $financeSigner->full_name;
        } else {
            $branchFinanceUsers = \App\Models\User::query()
                ->withRole('keuangan')
                ->when($orderBranch !== null, fn ($q) => $q->inBranch($orderBranch))
                ->orderBy('full_name')
                ->get(['id', 'full_name']);
            $financeSignerName = $branchFinanceUsers->count() === 1
                ? $branchFinanceUsers->first()->full_name
                : ($orderBranch !== null ? "Tim Keuangan ({$orderBranchLabel})" : 'Tim Keuangan');
        }
        $financeSignedAt = $financeHistory?->created_at
            ? $financeHistory->created_at->timezone('Asia/Jakarta')
            : null;
        $financeConfirmed = (int) $order->is_finance_approved === 1 && $financeSignedAt !== null;
        $pemesanTtd = $pemesanConfirmed ? $order->orderer?->ttdUrl() : null;
        $picApproveTtd = $picApproveConfirmed ? $order->picApproved?->ttdUrl() : null;
        $purchasingTtd = $purchasingConfirmed ? $purchasingSigner?->ttdUrl() : null;
        $financeTtd = $financeConfirmed ? $financeSigner?->ttdUrl() : null;
    @endphp

    <div class="summary-box">
        <strong>Ringkasan Persetujuan:</strong>
        Purchasing: {{ $purchaseLabel }} ·
        Keuangan: {{ $financeLabel }}
        @if ($order->finance_note || $order->purchasing_note || $order->gudang_approval_note)
            <div class="muted" style="margin-top: 3px;">
                Catatan: {{ $order->finance_note ?: ($order->purchasing_note ?: $order->gudang_approval_note) }}
            </div>
        @endif
    </div>

    <div class="signatures signatures-4">
        <div class="sig-box">
            <div class="sig-role">Pemesan</div>
            <div class="sig-space">
                @if ($pemesanTtd)
                    <img src="{{ $pemesanTtd }}" alt="TTD Pemesan" class="sig-img" onerror="this.style.display='none'">
                @endif
            </div>
            <div class="sig-line">{{ $order->orderer->full_name ?? '-' }}</div>
            @if ($pemesanConfirmed && $pemesanSignedAt)
                <div class="sig-sub">Tanggal: {{ $pemesanSignedAt->format('d/m/Y') }} · Waktu: {{ $pemesanSignedAt->format('H:i') }} WIB</div>
            @endif
        </div>
        <div class="sig-box">
            <div class="sig-role">PIC Approve</div>
            <div class="sig-space">
                @if ($picApproveTtd)
                    <img src="{{ $picApproveTtd }}" alt="TTD PIC Approve" class="sig-img" onerror="this.style.display='none'">
                @endif
            </div>
            <div class="sig-line">{{ $order->picApproved->full_name ?? '-' }}</div>
            @if ($picApproveConfirmed && $picApproveSignedAt)
                <div class="sig-sub">Tanggal: {{ $picApproveSignedAt->format('d/m/Y') }} · Waktu: {{ $picApproveSignedAt->format('H:i') }} WIB</div>
            @endif
        </div>
        <div class="sig-box">
            <div class="sig-role">Purchasing</div>
            <div class="sig-space">
                @if ($purchasingTtd)
                    <img src="{{ $purchasingTtd }}" alt="TTD Purchasing" class="sig-img" onerror="this.style.display='none'">
                @endif
            </div>
            <div class="sig-line">{{ $purchasingSignerName }}</div>
            @if ($purchasingConfirmed)
                <div class="sig-sub">Tanggal: {{ $purchasingSignedAt->format('d/m/Y') }} · Waktu: {{ $purchasingSignedAt->format('H:i') }} WIB</div>
            @endif
        </div>
        <div class="sig-box">
            <div class="sig-role">Keuangan</div>
            <div class="sig-space">
                @if ($financeTtd)
                    <img src="{{ $financeTtd }}" alt="TTD Keuangan" class="sig-img" onerror="this.style.display='none'">
                @endif
            </div>
            <div class="sig-line">{{ $financeSignerName }}</div>
            @if ($financeConfirmed)
                <div class="sig-sub">Tanggal: {{ $financeSignedAt->format('d/m/Y') }} · Waktu: {{ $financeSignedAt->format('H:i') }} WIB</div>
            @endif
        </div>
    </div>
@endsection
