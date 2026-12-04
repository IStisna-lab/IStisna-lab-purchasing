<?php

namespace App\Http\Controllers;

use App\Models\CustomItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemHistory;
use App\Models\OrderItemRejection;
use App\Models\OrderNotification;
use App\Models\OrderStatusHistory;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderWorkflowController extends Controller
{
    private function gudangAccess(Request $request, Order $order): bool
    {
        $user = $this->currentUser();
        if ($user->can('manageGudang', $order)) {
            return true;
        }

        $message = $user->hasRole('purchase')
            ? "Akses ditolak: Order tujuan {$order->branchLabel()} hanya dapat diproses oleh Purchasing cabang {$order->branchLabel()}."
            : 'Akses ditolak: Hanya bagian Purchasing yang dapat mengecek barang.';

        if ($request->ajax() || $request->expectsJson()) {
            abort(403, $message);
        }

        return false;
    }

    private function gudangDeniedMessage(Order $order, string $defaultMessage): string
    {
        return $this->currentUser()->hasRole('purchase')
            ? "Akses ditolak: Order tujuan {$order->branchLabel()} hanya dapat diproses oleh Purchasing cabang {$order->branchLabel()}."
            : $defaultMessage;
    }

    public function submitToGudang($id)
    {
        $user = $this->currentUser();
        $order = Order::findOrFail($id);

        if (! $user->can('submitToGudang', $order)) {
            if (! $user->hasAnyRole(['admin', 'pic'])) {
                return redirect('/order')->with('error', 'Akses ditolak: Hanya PIC yang dapat mengirim order ke Purchasing.');
            }

            return redirect('/order')->with('error', 'Akses ditolak: Anda hanya dapat mengirim order Anda sendiri.');
        }

        if ($order->status !== Order::STATUS_DRAFT) {
            return redirect()->back()->with('error', 'Order hanya dapat dikirim ke PIC Approval dari status Draft. Edit order terlebih dahulu jika ingin mengirim ulang.');
        }

        $changed = DB::transaction(function () use ($id) {
            // Kunci baris agar dua submit bersamaan tidak membuat dua riwayat status.
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($order->status !== Order::STATUS_DRAFT) {
                return false;
            }

            $order->update([
                'status' => Order::STATUS_WAITING_PIC_APPROVAL,
                'is_gudang_approved' => 0,
                'gudang_approval_note' => null,
                'gudang_approved_by' => null,
                'gudang_approved_at' => null,
                'is_purchasing_approved' => 0,
                'is_finance_approved' => 0,
                'purchasing_note' => null,
                'finance_note' => null,
            ]);

            OrderItem::where('order_id', $order->id)->update([
                'is_gudang_approved' => 0,
                'original_qty' => DB::raw('COALESCE(original_qty, qty)'),
            ]);

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'status' => Order::STATUS_WAITING_PIC_APPROVAL,
                'changed_by' => Auth::id(),
                'note' => 'Order dikirim ke PIC Approval',
            ]);

            return true;
        });

        if (! $changed) {
            return redirect()->back()->with('error', 'Order sudah diproses user lain. Muat ulang halaman sebelum mencoba lagi.');
        }

        $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'PIC';
        $picApproved = $order->picApproved;

        // Notifikasi ke PIC Approved yang bersangkutan (bukan ke Purchasing).
        if ($picApproved) {
            OrderNotification::notifyUsers([$picApproved->id], [
                'order_id' => $order->id,
                'type' => 'waiting_pic_approval',
                'title' => "Order Menunggu Persetujuan PIC ({$order->no_order})",
                'message' => "{$actorName} telah mengirim order {$order->no_order} ({$order->project_name}) untuk disetujui oleh PIC Approval ({$picApproved->full_name}).",
                'url' => "/order/{$order->id}/show",
                'actor_name' => $actorName,
            ]);
        }

        return redirect('/order')->with('success', "Order {$order->no_order} dikirim ke PIC Approval");
    }

    public function picApprove($id)
    {
        $user = $this->currentUser();
        $order = Order::findOrFail($id);

        if ($order->status !== Order::STATUS_WAITING_PIC_APPROVAL) {
            return redirect()->back()->with('error', 'Order tidak dalam status Menunggu PIC Approval.');
        }

        if (! $user->hasRole('admin') && $order->pic_approved !== $user->id) {
            return redirect('/order')->with('error', 'Akses ditolak: Hanya PIC Approved yang bersangkutan yang dapat menyetujui order ini.');
        }

        $changed = DB::transaction(function () use ($id) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($order->status !== Order::STATUS_WAITING_PIC_APPROVAL) {
                return false;
            }

            $order->update([
                'status' => Order::STATUS_WAITING_PURCHASING,
            ]);

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'status' => Order::STATUS_WAITING_PURCHASING,
                'changed_by' => Auth::id(),
                'note' => 'PIC Approval menyetujui order, dilanjutkan ke Purchasing',
            ]);

            return true;
        });

        if (! $changed) {
            return redirect()->back()->with('error', 'Order sudah diproses user lain. Muat ulang halaman sebelum mencoba lagi.');
        }

        $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'PIC';
        OrderNotification::notifyRolesForOrder($order, ['purchase', 'admin'], [
            'order_id' => $order->id,
            'type' => 'order_submitted',
            'title' => "Order Masuk {$order->no_order}",
            'message' => "{$actorName} (PIC Approval) menyetujui order {$order->no_order} ({$order->project_name}) dan dilanjutkan ke Purchasing {$order->branchLabel()}.",
            'url' => "/order/{$order->id}/show",
            'actor_name' => $actorName,
        ], Auth::id());

        return redirect('/order')->with('success', "Order {$order->no_order} disetujui PIC Approval dan dikirim ke Purchasing");
    }

    public function picReject($id)
    {
        $user = $this->currentUser();
        $order = Order::findOrFail($id);

        if ($order->status !== Order::STATUS_WAITING_PIC_APPROVAL) {
            return redirect()->back()->with('error', 'Order tidak dalam status Menunggu PIC Approval.');
        }

        if (! $user->hasRole('admin') && $order->pic_approved !== $user->id) {
            return redirect('/order')->with('error', 'Akses ditolak: Hanya PIC Approved yang bersangkutan yang dapat menolak order ini.');
        }

        $changed = DB::transaction(function () use ($id) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($order->status !== Order::STATUS_WAITING_PIC_APPROVAL) {
                return false;
            }

            $order->update([
                'status' => Order::STATUS_REJECTED,
            ]);

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'status' => Order::STATUS_REJECTED,
                'changed_by' => Auth::id(),
                'note' => 'PIC Approval menolak order',
            ]);

            return true;
        });

        if (! $changed) {
            return redirect()->back()->with('error', 'Order sudah diproses user lain. Muat ulang halaman sebelum mencoba lagi.');
        }

        $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'PIC';
        OrderNotification::notifyOrderOwner($order, [
            'order_id' => $order->id,
            'type' => 'order_rejected',
            'title' => "Order Ditolak ({$order->no_order})",
            'message' => "{$actorName} (PIC Approval) menolak order {$order->no_order} ({$order->project_name}).",
            'url' => "/order/{$order->id}/show",
            'actor_name' => $actorName,
        ], $order->ordered_by);

        return redirect('/order')->with('success', "Order {$order->no_order} ditolak oleh PIC Approval");
    }

    public function approveItemGudang(Request $request, $id, $itemId)
    {
        $order = Order::findOrFail($id);
        if (! $this->gudangAccess($request, $order)) {
            return redirect('/order')->with('error', $this->gudangDeniedMessage($order, 'Akses ditolak: Hanya bagian Purchasing yang dapat mengecek barang.'));
        }

        if ($order->status !== Order::STATUS_WAITING_PURCHASING || (int) $order->is_purchasing_approved !== 0) {
            return response()->json(['success' => false, 'message' => 'Item hanya dapat dicek saat status Menunggu Purchasing.'], 422);
        }

        $item = OrderItem::where('id', $itemId)->where('order_id', $order->id)->firstOrFail();

        $validated = $request->validate([
            'qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'stok_gudang' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $oldQty = (int) $item->qty;
        $originalQty = (int) ($item->original_qty ?: $oldQty);
        $oldPrice = (float) $item->price;
        $oldTotal = (float) $item->total;

        $hasQtyInput = isset($validated['qty']);
        $newQty = $hasQtyInput ? (int) $validated['qty'] : $oldQty;
        $stokGudang = isset($validated['stok_gudang'])
            ? (int) $validated['stok_gudang']
            : max(0, $originalQty - $newQty);

        $isAdjusted = ($newQty !== $oldQty) || ($stokGudang > 0);

        $defaultNote = $isAdjusted
            ? "Stok di gudang ada {$stokGudang} unit, disetujui beli {$newQty} unit."
            : 'Barang tersedia';
        $note = trim((string) ($validated['note'] ?? '')) ?: $defaultNote;
        $newTotal = $newQty * $oldPrice;

        $stillPending = DB::transaction(function () use ($order, $item, $originalQty, $stokGudang, $newQty, $newTotal, $note, $isAdjusted, $oldQty, $oldPrice, $oldTotal) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Order::STATUS_WAITING_PURCHASING || (int) $locked->is_purchasing_approved !== 0) {
                return false;
            }

            $updateItem = [
                'original_qty' => $originalQty,
                'stok_gudang' => $stokGudang,
                'qty' => $newQty,
                'total' => $newTotal,
                'is_gudang_approved' => 1,
                'gudang_approval_note' => $note,
                'gudang_approved_by' => Auth::id(),
                'gudang_approved_at' => now(),
            ];
            if ($item->harga_deal !== null) {
                $updateItem['total_deal'] = round((float) $item->harga_deal * $newQty, 2);
            }

            $item->update($updateItem);

            $orderTotals = [
                'grand_total' => OrderItem::where('order_id', $order->id)->where('is_gudang_approved', '!=', 2)->sum('total'),
            ];
            $dealQuery = OrderItem::where('order_id', $order->id)->where('is_gudang_approved', '!=', 2)->whereNotNull('total_deal');
            if ((clone $dealQuery)->exists()) {
                $orderTotals['grand_total_deal'] = (clone $dealQuery)->sum('total_deal');
            }
            $locked->update($orderTotals);

            if ($isAdjusted) {
                OrderItemHistory::create([
                    'order_id' => $order->id,
                    'order_item_id' => $item->id,
                    'user_id' => Auth::id(),
                    'user_name' => $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Purchasing',
                    'item_name' => $item->item_name,
                    'action' => 'penyesuaian_gudang',
                    'old_qty' => $oldQty,
                    'new_qty' => $newQty,
                    'stok_gudang' => $stokGudang,
                    'old_price' => $oldPrice,
                    'new_price' => $oldPrice,
                    'old_total' => $oldTotal,
                    'new_total' => $newTotal,
                    'note' => $note,
                ]);
            }

            return true;
        });

        if (! $stillPending) {
            return response()->json(['success' => false, 'message' => 'Item hanya dapat dicek saat status Menunggu Purchasing.'], 422);
        }

        if ($isAdjusted) {
            $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Purchasing';
            OrderNotification::notifyOrderOwner($order, [
                'order_id' => $order->id,
                'type' => 'gudang_adjusted',
                'title' => "Penyesuaian Stok {$order->no_order}",
                'message' => "{$actorName} menyesuaikan stok item \"{$item->item_name}\" menjadi {$newQty} unit (stok gudang: {$stokGudang}).",
                'url' => "/order/{$order->id}/show",
                'actor_name' => $actorName,
            ], Auth::id());
        }

        if ($request->ajax() || $request->expectsJson()) {
            $item->refresh();

            return response()->json([
                'success' => true,
                'message' => $isAdjusted ? "Item disetujui dengan penyesuaian QTY: {$newQty} unit." : 'Item disetujui.',
                'item' => $item,
            ]);
        }

        return redirect()->back()->with('success', 'Item disetujui oleh Purchasing');
    }

    public function editItemGudang(Request $request, $id, $itemId)
    {
        if (! config('features.gudang_edit_item', false)) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Fitur edit item oleh Gudang sedang dinonaktifkan.',
                ], 403);
            }

            return redirect('/order')->with('error', 'Fitur edit item oleh Gudang sedang dinonaktifkan.');
        }

        $order = Order::findOrFail($id);
        if (! $this->gudangAccess($request, $order)) {
            return redirect('/order')->with('error', $this->gudangDeniedMessage($order, 'Akses ditolak: Hanya bagian Purchasing yang dapat mengedit item.'));
        }

        if ($order->status !== Order::STATUS_WAITING_PURCHASING || (int) $order->is_purchasing_approved !== 0) {
            return response()->json(['success' => false, 'message' => 'Item hanya dapat diedit saat status Menunggu Purchasing.'], 422);
        }

        $item = OrderItem::where('id', $itemId)->where('order_id', $order->id)->firstOrFail();

        $validated = $request->validate([
            'item_name' => ['sometimes', 'required', 'string', 'max:255'],
            'supplier' => ['nullable', 'string', 'max:1000'],
            'spesifikasi' => ['nullable', 'string', 'max:1000'],
            'price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'stok_gudang' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'note' => ['required', 'string', 'max:500'],
        ]);

        $oldQty = (int) $item->qty;
        $originalQty = (int) ($item->original_qty ?: $oldQty);
        $newQty = (int) $validated['qty'];
        $stokGudang = (int) ($validated['stok_gudang'] ?? 0);

        $oldPrice = (float) $item->price;
        $oldTotal = (float) $item->total;
        $newItemName = array_key_exists('item_name', $validated) ? trim($validated['item_name']) : $item->item_name;
        $newPrice = array_key_exists('price', $validated) ? (float) $validated['price'] : $oldPrice;
        $newTotal = round($newQty * $newPrice, 2);
        $note = trim($validated['note']);

        $stillPending = DB::transaction(function () use ($order, $item, $originalQty, $stokGudang, $newQty, $newItemName, $newPrice, $newTotal, $note, $oldQty, $oldPrice, $oldTotal, $validated) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Order::STATUS_WAITING_PURCHASING || (int) $locked->is_purchasing_approved !== 0) {
                return false;
            }

            $updateData = [
                'item_name' => $newItemName,
                'price' => $newPrice,
                'original_qty' => $originalQty,
                'stok_gudang' => $stokGudang,
                'qty' => $newQty,
                'total' => $newTotal,
                'gudang_approval_note' => $note,
            ];
            if (array_key_exists('spesifikasi', $validated)) {
                $spec = trim((string) ($validated['spesifikasi'] ?? ''));
                $updateData['spesifikasi'] = $spec !== '' ? $spec : null;
            }
            if (array_key_exists('supplier', $validated)) {
                $supVal = trim((string) ($validated['supplier'] ?? ''));
                if ($supVal === '') {
                    $updateData['supplier'] = null;
                    $updateData['supplier_id'] = null;
                } elseif (OrderItem::containsSupplierLink($supVal) || mb_strlen($supVal) > 255 || str_contains($supVal, "\n")) {
                    $updateData['supplier'] = $supVal;
                    $updateData['supplier_id'] = null;
                } else {
                    $supModel = Supplier::findOrCreateByName($supVal);
                    $updateData['supplier'] = $supModel?->nama_supplier ?? $supVal;
                    $updateData['supplier_id'] = $supModel?->id;
                }
            }
            $item->update($updateData);

            $locked->update([
                'grand_total' => OrderItem::where('order_id', $order->id)->sum('total'),
            ]);

            OrderItemHistory::create([
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'user_id' => Auth::id(),
                'user_name' => $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Gudang',
                'item_name' => $newItemName,
                'action' => 'edit_gudang',
                'old_qty' => $oldQty,
                'new_qty' => $newQty,
                'stok_gudang' => $stokGudang,
                'old_price' => $oldPrice,
                'new_price' => $newPrice,
                'old_total' => $oldTotal,
                'new_total' => $newTotal,
                'note' => $note,
            ]);

            return true;
        });

        if (! $stillPending) {
            return response()->json(['success' => false, 'message' => 'Item hanya dapat diedit saat status Menunggu Purchasing.'], 422);
        }

        $freshForCatalog = $item->fresh();
        CustomItem::recordIfNotInInventory(
            $newItemName,
            $newPrice,
            $freshForCatalog?->supplier,
            $freshForCatalog?->spesifikasi,
            Auth::id()
        );

        $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Purchasing';
        OrderNotification::notifyOrderOwner($order, [
            'order_id' => $order->id,
            'type' => 'gudang_edited',
            'title' => "Item Diedit Purchasing ({$order->no_order})",
            'message' => "{$actorName} mengedit item \"{$newItemName}\" pada order {$order->no_order}.",
            'url' => "/order/{$order->id}/show",
            'actor_name' => $actorName,
        ], Auth::id());

        if ($request->ajax() || $request->expectsJson()) {
            $item->refresh();

            return response()->json([
                'success' => true,
                'message' => 'Perubahan item berhasil disimpan dan dicatat dalam history.',
                'item' => $item,
            ]);
        }

        return redirect()->back()->with('success', 'Perubahan item berhasil disimpan.');
    }

    public function rejectItemGudang(Request $request, $id, $itemId)
    {
        $order = Order::findOrFail($id);
        if (! $this->gudangAccess($request, $order)) {
            return redirect('/order')->with('error', $this->gudangDeniedMessage($order, 'Akses ditolak: Hanya bagian Purchasing yang dapat menolak item.'));
        }

        if ($order->status !== Order::STATUS_WAITING_PURCHASING || (int) $order->is_purchasing_approved !== 0) {
            return response()->json(['success' => false, 'message' => 'Item hanya dapat ditolak saat status Menunggu Purchasing.'], 422);
        }

        $item = OrderItem::where('id', $itemId)->where('order_id', $order->id)->firstOrFail();

        try {
            $validated = $request->validate([
                'alasan' => ['required', 'string', 'max:1000'],
                'alasan_lainnya' => ['nullable', 'string', 'max:1000'],
            ]);
        } catch (ValidationException $e) {
            $message = $e->errors()['alasan'][0] ?? 'Alasan penolakan wajib diisi.';
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return redirect()->back()->withInput()->with('error', $message);
        }

        $reason = trim((string) ($validated['alasan'] ?? ''));
        if ($reason === 'Lainnya') {
            $detail = trim($validated['alasan_lainnya'] ?? '');
            $reason = $detail !== '' ? 'Lainnya: '.$detail : '';
        }
        if ($reason === '') {
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Alasan penolakan wajib diisi.'], 422);
            }

            return redirect()->back()->withInput()->with('error', 'Alasan penolakan wajib diisi.');
        }

        $result = DB::transaction(function () use ($id, $item, $reason) {
            $locked = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Order::STATUS_WAITING_PURCHASING || (int) $locked->is_purchasing_approved !== 0) {
                return null;
            }

            $item->update([
                'is_gudang_approved' => 2,
                'gudang_approval_note' => $reason,
                'gudang_approved_by' => Auth::id(),
                'gudang_approved_at' => now(),
            ]);

            // Kalau seluruh item sudah ditolak dan tidak ada yang menunggu atau disetujui,
            // order langsung ditutup sebagai Ditolak.
            $items = OrderItem::where('order_id', $locked->id)->lockForUpdate()->get();
            if ($items->where('is_gudang_approved', 0)->isEmpty()
                && $items->where('is_gudang_approved', 1)->isEmpty()) {
                return $this->completeGudangCheck($locked, $items);
            }

            $orderTotals = [
                'grand_total' => $items->where('is_gudang_approved', '!=', 2)->sum('total'),
            ];
            $approvedDeal = $items->where('is_gudang_approved', '!=', 2)->whereNotNull('total_deal');
            if ($approvedDeal->isNotEmpty()) {
                $orderTotals['grand_total_deal'] = $approvedDeal->sum('total_deal');
            } else {
                $orderTotals['grand_total_deal'] = null;
            }
            $locked->update($orderTotals);

            return ['new_status' => null];
        });

        if ($result === null) {
            return response()->json(['success' => false, 'message' => 'Item hanya dapat ditolak saat status Menunggu Purchasing.'], 422);
        }

        $orderRejected = ($result['new_status'] ?? null) === Order::STATUS_REJECTED;

        if ($orderRejected) {
            $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Purchasing';
            OrderNotification::notifyOrderOwner($order, [
                'order_id' => $order->id,
                'type' => 'order_rejected',
                'title' => "Order Ditolak ({$order->no_order})",
                'message' => "{$actorName} menolak semua item pada order {$order->no_order}.",
                'url' => "/order/{$order->id}/show",
                'actor_name' => $actorName,
            ], Auth::id());
        }

        if ($request->ajax() || $request->expectsJson()) {
            if ($orderRejected) {
                return response()->json([
                    'success' => true,
                    'order_rejected' => true,
                    'message' => 'Item terakhir ditolak. Order berstatus Ditolak.',
                ]);
            }

            return response()->json(['success' => true, 'message' => 'Item ditolak: '.$reason]);
        }

        if ($orderRejected) {
            return redirect('/order')->with('error', 'Semua item ditolak oleh Gudang. Order berstatus Ditolak.');
        }

        return redirect()->back()->with('error', 'Item ditolak oleh Gudang: '.$reason);
    }

    public function undoItemApproval(Request $request, $id, $itemId)
    {
        $user = $this->currentUser();
        $order = Order::findOrFail($id);
        if (! $user->can('manageHargaDeal', $order)) {
            $deniedMsg = $this->gudangDeniedMessage($order, 'Akses ditolak: Hanya bagian Purchasing yang dapat membatalkan persetujuan item.');
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $deniedMsg], 403);
            }

            return redirect('/order')->with('error', $deniedMsg);
        }

        if (! in_array($order->status, Order::DEAL_EDITABLE_STATUSES, true) || (int) $order->is_purchasing_approved !== 0) {
            $message = 'Persetujuan item tidak dapat dibatalkan karena order telah disetujui/dikirim ke tahap berikutnya.';
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return redirect('/order')->with('error', $message);
        }

        $item = OrderItem::where('id', $itemId)->where('order_id', $order->id)->firstOrFail();

        if ((int) $item->is_gudang_approved !== 1) {
            $message = 'Item ini belum dalam status disetujui.';
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return redirect()->back()->with('error', $message);
        }

        DB::transaction(function () use ($order, $item) {
            $item->update([
                'is_gudang_approved' => 0,
                'gudang_approved_by' => null,
                'gudang_approved_at' => null,
            ]);

            OrderItemHistory::create([
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'user_id' => Auth::id(),
                'user_name' => $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Purchasing',
                'item_name' => $item->item_name,
                'action' => 'undo_approve',
                'old_qty' => (int) $item->qty,
                'new_qty' => (int) $item->qty,
                'stok_gudang' => (int) ($item->stok_gudang ?? 0),
                'note' => 'Persetujuan item dibatalkan (Undo) oleh Purchasing',
            ]);
        });

        $item->refresh()->load('histories.user');

        if ($request->ajax() || $request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Persetujuan item berhasil dibatalkan.',
                'item' => $item,
            ]);
        }

        return redirect()->back()->with('success', 'Persetujuan item berhasil dibatalkan.');
    }

    public function updateHargaDeal(Request $request, $id, $itemId)
    {
        $user = $this->currentUser();
        $order = Order::findOrFail($id);
        if (! $user->can('manageHargaDeal', $order)) {
            $deniedMsg = $this->gudangDeniedMessage($order, 'Akses ditolak: Hanya bagian Purchasing yang dapat mengedit item.');
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $deniedMsg], 403);
            }

            return redirect('/order')->with('error', $deniedMsg);
        }

        $item = OrderItem::where('id', $itemId)->where('order_id', $order->id)->firstOrFail();

        if (! in_array($order->status, Order::DEAL_EDITABLE_STATUSES, true) || (int) $order->is_purchasing_approved !== 0) {
            $message = 'Supplier dan harga real sudah dikunci karena order telah disetujui/dikirim ke tahap berikutnya.';

            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return redirect('/order')->with('error', $message);
        }

        try {
            $validated = $request->validate([
                'item_name' => ['nullable', 'string', 'max:255'],
                'spesifikasi' => ['nullable', 'string', 'max:1000'],
                'harga_deal' => ['required', 'numeric', 'min:0', 'max:999999999999'],
                'supplier' => ['nullable', 'string', 'max:1000'],
                'qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
                'stok_gudang' => ['nullable', 'integer', 'min:0', 'max:100000'],
                'note' => ['nullable', 'string', 'max:1000'],
            ], [
                'harga_deal.required' => 'Harga real wajib diisi.',
            ]);
        } catch (ValidationException $e) {
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->validator->errors()->first(),
                    'errors' => $e->errors(),
                ], 422);
            }

            throw $e;
        }

        $hasSupplierInput = array_key_exists('supplier', $validated);

        $oldItemName = $item->item_name;
        $oldSpec = $item->spesifikasi;
        $oldHargaDeal = $item->harga_deal !== null ? (float) $item->harga_deal : null;
        $oldSupplier = $item->supplier;
        $oldQty = (int) $item->qty;
        $oldStok = (int) ($item->stok_gudang ?? 0);
        $originalQty = (int) ($item->original_qty ?? $oldQty);

        $newQty = array_key_exists('qty', $validated) && $validated['qty'] !== null
            ? (int) $validated['qty']
            : $oldQty;
        $newStok = array_key_exists('stok_gudang', $validated) && $validated['stok_gudang'] !== null
            ? (int) $validated['stok_gudang']
            : $oldStok;

        $updateData = [
            'is_gudang_approved' => 1,
            'gudang_approved_by' => $item->gudang_approved_by ?? Auth::id(),
            'gudang_approved_at' => $item->gudang_approved_at ?? now(),
            'original_qty' => $originalQty,
            'qty' => $newQty,
            'stok_gudang' => $newStok,
        ];
        $noteParts = [];

        $isNameChanged = false;
        if (array_key_exists('item_name', $validated)) {
            $newItemName = trim((string) ($validated['item_name'] ?? ''));
            if ($newItemName !== '') {
                $isNameChanged = ($oldItemName ?? '') !== $newItemName;
                $updateData['item_name'] = $newItemName;
                if ($isNameChanged) {
                    $noteParts[] = 'Nama item diubah oleh Purchasing: '.($oldItemName ?: '-').' ➔ '.$newItemName;
                }
            }
        }

        $isSpecChanged = false;
        if (array_key_exists('spesifikasi', $validated)) {
            $rawSpec = trim((string) ($validated['spesifikasi'] ?? ''));
            $newSpec = $rawSpec === '' ? null : $rawSpec;
            $isSpecChanged = ($oldSpec ?? '') !== ($newSpec ?? '');
            $updateData['spesifikasi'] = $newSpec;
            if ($isSpecChanged) {
                $noteParts[] = 'Spesifikasi diperbarui oleh Purchasing';
            }
        }

        $isSupplierChanged = false;
        if ($hasSupplierInput) {
            $supVal = trim((string) ($validated['supplier'] ?? ''));
            if ($supVal === '') {
                $newSupplierName = null;
                $newSupplierId = null;
            } elseif (OrderItem::containsSupplierLink($supVal) || mb_strlen($supVal) > 255 || str_contains($supVal, "\n")) {
                $newSupplierName = $supVal;
                $newSupplierId = null;
            } else {
                $supModel = Supplier::findOrCreateByName($supVal);
                $newSupplierName = $supModel?->nama_supplier ?? $supVal;
                $newSupplierId = $supModel?->id;
            }

            $isSupplierChanged = ($oldSupplier ?? '') !== ($newSupplierName ?? '');
            $updateData['supplier'] = $newSupplierName;
            $updateData['supplier_id'] = $newSupplierId;

            if ($isSupplierChanged) {
                $noteParts[] = 'Supplier diubah oleh Purchasing: '.($oldSupplier ?: '-').' ➔ '.($newSupplierName ?: '-');
            }
        }

        $hargaDeal = (float) $validated['harga_deal'];
        $newTotalEst = round((float) $item->price * $newQty, 2);
        $totalDeal = round($hargaDeal * $newQty, 2);
        $isDealChanged = $oldHargaDeal === null || abs($oldHargaDeal - $hargaDeal) >= 0.01;
        $oldPriceRef = $oldHargaDeal ?? (float) $item->price;
        $oldTotalRef = $item->total_deal !== null ? (float) $item->total_deal : (float) $item->total;
        $newPriceRef = $hargaDeal;
        $newTotalRef = $totalDeal;

        $updateData['total'] = $newTotalEst;
        $updateData['harga_deal'] = $hargaDeal;
        $updateData['total_deal'] = $totalDeal;
        $updateData['harga_deal_by'] = Auth::id();
        $updateData['harga_deal_at'] = now();

        $isStockChanged = $newQty !== $oldQty || $newStok !== $oldStok;
        $stockNote = '';
        if (array_key_exists('note', $validated) || $isStockChanged) {
            $rawNote = trim((string) ($validated['note'] ?? ''));
            $stockNote = $rawNote !== ''
                ? $rawNote
                : ($newStok > 0
                    ? "Stok di gudang ada {$newStok} unit, kebutuhan beli disesuaikan menjadi {$newQty} unit."
                    : ($newQty !== $oldQty
                        ? "QTY disesuaikan oleh Purchasing dari {$oldQty} menjadi {$newQty} unit."
                        : 'Barang disetujui oleh Purchasing'));
            $updateData['gudang_approval_note'] = $stockNote;
        } elseif (! $item->gudang_approval_note) {
            $updateData['gudang_approval_note'] = 'Barang disetujui oleh Purchasing';
        }

        if ($isDealChanged) {
            $noteParts[] = $oldHargaDeal !== null
                ? 'Harga Real diubah oleh Purchasing: Rp '.number_format($oldHargaDeal, 0, ',', '.').' ➔ Rp '.number_format($hargaDeal, 0, ',', '.')
                : 'Harga Real ditetapkan oleh Purchasing: Rp '.number_format($hargaDeal, 0, ',', '.').' (Est. Rp '.number_format((float) $item->price, 0, ',', '.').')';
        }

        $isChanged = $isDealChanged || $isSupplierChanged || $isNameChanged || $isSpecChanged;
        $historyAction = $isDealChanged ? 'harga_deal_purchasing' : 'edit_purchasing';
        $noteDeal = implode(' | ', $noteParts);
        $historyItemName = $updateData['item_name'] ?? $item->item_name;

        $stillInPurchasing = DB::transaction(function () use (
            $order,
            $item,
            $updateData,
            $oldQty,
            $newQty,
            $newStok,
            $newTotalEst,
            $oldPriceRef,
            $newPriceRef,
            $oldTotalRef,
            $newTotalRef,
            $noteDeal,
            $historyAction,
            $historyItemName,
            $user,
            $isChanged,
            $isStockChanged,
            $stockNote
        ) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, Order::DEAL_EDITABLE_STATUSES, true) || (int) $locked->is_purchasing_approved !== 0) {
                return false;
            }

            $oldItemTotal = (float) $item->total;
            $item->update($updateData);

            if ($isStockChanged) {
                OrderItemHistory::create([
                    'order_id' => $order->id,
                    'order_item_id' => $item->id,
                    'user_id' => Auth::id(),
                    'user_name' => $user->full_name ?? $user->name ?? 'Purchasing',
                    'item_name' => $historyItemName,
                    'action' => 'penyesuaian_gudang',
                    'old_qty' => $oldQty,
                    'new_qty' => $newQty,
                    'stok_gudang' => $newStok,
                    'old_price' => (float) $item->price,
                    'new_price' => (float) $item->price,
                    'old_total' => $oldItemTotal,
                    'new_total' => $newTotalEst,
                    'note' => $stockNote,
                ]);
            }

            if ($isChanged) {
                OrderItemHistory::create([
                    'order_id' => $order->id,
                    'order_item_id' => $item->id,
                    'user_id' => Auth::id(),
                    'user_name' => $user->full_name ?? $user->name ?? 'Purchasing',
                    'item_name' => $historyItemName,
                    'action' => $historyAction,
                    'old_qty' => $newQty,
                    'new_qty' => $newQty,
                    'stok_gudang' => $newStok,
                    'old_price' => $oldPriceRef,
                    'new_price' => $newPriceRef,
                    'old_total' => $oldTotalRef,
                    'new_total' => $newTotalRef,
                    'note' => $noteDeal,
                ]);
            }

            $grandTotal = OrderItem::where('order_id', $order->id)->where('is_gudang_approved', '!=', 2)->sum('total');
            $dealQuery = OrderItem::where('order_id', $order->id)->where('is_gudang_approved', '!=', 2)->whereNotNull('total_deal');
            $grandTotalDeal = (clone $dealQuery)->exists() ? $dealQuery->sum('total_deal') : null;
            $order->update([
                'grand_total' => $grandTotal,
                'grand_total_deal' => $grandTotalDeal,
            ]);

            return true;
        });

        if (! $stillInPurchasing) {
            $message = 'Supplier dan harga real hanya dapat diubah saat order berada di tahap Purchasing.';

            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return redirect('/order')->with('error', $message);
        }

        if ($isChanged) {
            $actorName = $user->full_name ?? $user->name ?? 'Purchasing';
            if ($isDealChanged) {
                $hargaDealFmt = number_format($newPriceRef, 0, ',', '.');
                $notifTitle = "Harga Real Ditetapkan ({$order->no_order})";
                $notifMessage = $isSupplierChanged
                    ? "{$actorName} memperbarui supplier dan harga real item \"{$item->item_name}\" menjadi Rp {$hargaDealFmt}."
                    : "{$actorName} menetapkan harga real item \"{$item->item_name}\" sebesar Rp {$hargaDealFmt}.";
                $notifType = 'harga_deal';
            } else {
                $notifTitle = "Item Order Diperbarui Purchasing ({$order->no_order})";
                $notifMessage = $isSupplierChanged
                    ? "{$actorName} memperbarui supplier item \"{$item->item_name}\" menjadi ".($item->supplier ?: '-').'.'
                    : "{$actorName} memperbarui detail item \"{$item->item_name}\".";
                $notifType = 'purchasing_edited';
            }

            OrderNotification::notifyOrderOwner($order, [
                'order_id' => $order->id,
                'type' => $notifType,
                'title' => $notifTitle,
                'message' => $notifMessage,
                'url' => "/order/{$order->id}/show",
                'actor_name' => $actorName,
            ], Auth::id());
        }

        if ($request->ajax() || $request->expectsJson()) {
            $item->refresh()->load('histories.user');
            $order->refresh();

            return response()->json([
                'success' => true,
                'message' => 'Perubahan & persetujuan item berhasil disimpan.',
                'item' => $item,
                'grand_total' => (float) $order->grand_total,
                'grand_total_deal' => $order->grand_total_deal !== null ? (float) $order->grand_total_deal : null,
            ]);
        }

        return redirect()->back()->with('success', 'Perubahan & persetujuan item berhasil disimpan.');
    }

    public function addPurchasingItem(Request $request, $id)
    {
        $order = Order::findOrFail($id);
        if (! $this->currentUser()->can('manageGudang', $order)) {
            $deniedMsg = $this->gudangDeniedMessage($order, 'Akses ditolak: Hanya bagian Purchasing yang dapat menambahkan item.');
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $deniedMsg], 403);
            }

            return redirect('/order')->with('error', $deniedMsg);
        }

        if (! in_array($order->status, Order::DEAL_EDITABLE_STATUSES, true) || (int) $order->is_purchasing_approved !== 0) {
            $message = 'Item hanya dapat ditambahkan saat order berada di tahap Purchasing.';
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return redirect('/order')->with('error', $message);
        }

        try {
            $validated = $request->validate([
                'item_name' => ['required', 'string', 'max:255'],
                'supplier' => ['nullable', 'string', 'max:1000'],
                'spesifikasi' => ['nullable', 'string', 'max:1000'],
                'price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
                'qty' => ['required', 'integer', 'min:1', 'max:100000'],
                'unit' => ['nullable', 'string', 'max:50'],
                'inventory_warehouse_id' => ['nullable', 'string', 'max:100'],
            ], [
                'item_name.required' => 'Nama item wajib diisi.',
                'price.required' => 'Harga wajib diisi.',
                'qty.required' => 'QTY wajib diisi.',
            ]);
        } catch (ValidationException $e) {
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->validator->errors()->first(),
                    'errors' => $e->errors(),
                ], 422);
            }

            throw $e;
        }

        $user = $this->currentUser();
        $itemName = trim((string) $validated['item_name']);
        $supVal = trim((string) ($validated['supplier'] ?? ''));
        if ($supVal === '') {
            $supplierName = null;
            $supplierId = null;
        } elseif (OrderItem::containsSupplierLink($supVal) || mb_strlen($supVal) > 255 || str_contains($supVal, "\n")) {
            $supplierName = $supVal;
            $supplierId = null;
        } else {
            $supModel = Supplier::findOrCreateByName($supVal);
            $supplierName = $supModel?->nama_supplier ?? $supVal;
            $supplierId = $supModel?->id;
        }

        $rawSpec = trim((string) ($validated['spesifikasi'] ?? ''));
        $spesifikasi = $rawSpec === '' ? null : $rawSpec;
        $price = (float) $validated['price'];
        $qty = (int) $validated['qty'];
        $rawUnit = trim((string) ($validated['unit'] ?? ''));
        $unit = $rawUnit === '' ? null : $rawUnit;
        $total = round($price * $qty, 2);
        $warehouseId = trim((string) ($validated['inventory_warehouse_id'] ?? '')) ?: null;

        $createdItem = DB::transaction(function () use (
            $order,
            $itemName,
            $supplierName,
            $supplierId,
            $spesifikasi,
            $price,
            $qty,
            $unit,
            $total,
            $warehouseId,
            $user
        ) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, Order::DEAL_EDITABLE_STATUSES, true) || (int) $locked->is_purchasing_approved !== 0) {
                return null;
            }

            $item = OrderItem::create([
                'order_id' => $order->id,
                'section' => 'A',
                'item_name' => $itemName,
                'supplier' => $supplierName,
                'supplier_id' => $supplierId,
                'spesifikasi' => $spesifikasi,
                'price' => $price,
                'harga_deal' => $price,
                'qty' => $qty,
                'unit' => $unit,
                'original_qty' => $qty,
                'stok_gudang' => 0,
                'total' => $total,
                'total_deal' => $total,
                'harga_deal_by' => Auth::id(),
                'harga_deal_at' => now(),
                'is_gudang_approved' => 1,
                'gudang_approved_by' => Auth::id(),
                'gudang_approved_at' => now(),
                'gudang_approval_note' => 'Ditambahkan oleh Purchasing',
                'inventory_warehouse_id' => $warehouseId,
            ]);

            OrderItemHistory::create([
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'user_id' => Auth::id(),
                'user_name' => $user->full_name ?? $user->name ?? 'Purchasing',
                'item_name' => $itemName,
                'action' => 'edit_purchasing',
                'old_qty' => 0,
                'new_qty' => $qty,
                'stok_gudang' => 0,
                'old_price' => 0,
                'new_price' => $price,
                'old_total' => 0,
                'new_total' => $total,
                'note' => 'Item ditambahkan oleh Purchasing',
            ]);

            $grandTotal = OrderItem::where('order_id', $order->id)->where('is_gudang_approved', '!=', 2)->sum('total');
            $dealQuery = OrderItem::where('order_id', $order->id)->where('is_gudang_approved', '!=', 2)->whereNotNull('total_deal');
            $grandTotalDeal = (clone $dealQuery)->exists() ? $dealQuery->sum('total_deal') : null;
            $order->update([
                'grand_total' => $grandTotal,
                'grand_total_deal' => $grandTotalDeal,
            ]);

            return $item;
        });

        if (! $createdItem) {
            $message = 'Item hanya dapat ditambahkan saat order berada di tahap Purchasing.';
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return redirect('/order')->with('error', $message);
        }

        if ($request->ajax() || $request->expectsJson()) {
            $createdItem->load('histories.user');
            $order->refresh();

            return response()->json([
                'success' => true,
                'message' => 'Item berhasil ditambahkan.',
                'item' => $createdItem,
                'grand_total' => (float) $order->grand_total,
                'grand_total_deal' => $order->grand_total_deal !== null ? (float) $order->grand_total_deal : null,
            ]);
        }

        return redirect()->back()->with('success', 'Item berhasil ditambahkan.');
    }

    public function finishGudang(Request $request, $id)
    {
        $order = Order::with(['items', 'orderer'])->findOrFail($id);
        if (! $this->gudangAccess($request, $order)) {
            return redirect('/order')->with('error', $this->gudangDeniedMessage($order, 'Akses ditolak: Hanya bagian Purchasing yang dapat menyelesaikan pengecekan.'));
        }

        if (! in_array($order->status, [Order::STATUS_WAITING_GUDANG, Order::STATUS_WAITING_PURCHASING], true)) {
            return redirect()->back()->with('error', 'Order ini tidak sedang dalam status pengecekan.');
        }

        $result = DB::transaction(function () use ($id) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, [Order::STATUS_WAITING_GUDANG, Order::STATUS_WAITING_PURCHASING], true)) {
                return ['error' => 'Order ini tidak sedang dalam status pengecekan.'];
            }

            $items = $order->items()->lockForUpdate()->get();
            $pending = $items->where('is_gudang_approved', 0)->count();
            if ($pending > 0) {
                return ['error' => 'Masih ada '.$pending.' item yang belum dicek.'];
            }

            return $this->completeGudangCheck($order, $items);
        });

        if (isset($result['error'])) {
            return redirect()->back()->with('error', $result['error']);
        }

        $newStatus = $result['new_status'];
        $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Purchasing';
        if ($newStatus !== Order::STATUS_WAITING_PURCHASING) {
            OrderNotification::notifyOrderOwner($order, [
                'order_id' => $order->id,
                'type' => 'order_rejected',
                'title' => "Order Ditolak ({$order->no_order})",
                'message' => "{$actorName} menolak semua item pada order {$order->no_order}.",
                'url' => "/order/{$order->id}/show",
                'actor_name' => $actorName,
            ], Auth::id());
        }

        $message = $newStatus === Order::STATUS_WAITING_PURCHASING
            ? 'Pengecekan item selesai ('.$result['remaining_count'].' item disetujui).'
            : 'Semua item ditolak. Order berstatus Ditolak.';

        return redirect('/order')->with($newStatus === Order::STATUS_WAITING_PURCHASING ? 'success' : 'error', $message);
    }

    /**
     * Tutup pengecekan item untuk satu order yang barisnya sudah dikunci.
     *
     * Item yang ditolak dipindahkan ke `order_item_rejections` lalu dihapus dari
     * `order_items`. Status order tetap Menunggu Purchasing bila masih ada item
     * yang disetujui, atau Ditolak bila seluruh item ditolak.
     *
     * @param  Collection<int, OrderItem>  $items
     * @return array{new_status:string,remaining_count:int,note:string}
     */
    private function completeGudangCheck(Order $order, $items): array
    {
        $approvedItems = $items->where('is_gudang_approved', 1);
        $rejectedItems = $items->where('is_gudang_approved', 2);
        $hasRemaining = $approvedItems->isNotEmpty();
        $newStatus = $hasRemaining ? Order::STATUS_WAITING_PURCHASING : Order::STATUS_REJECTED;

        $gudangNote = $hasRemaining
            ? 'Semua item telah dicek oleh Purchasing'
            : 'Semua item ditolak oleh Purchasing'.($rejectedItems->isNotEmpty() ? ': '.$rejectedItems->pluck('gudang_approval_note')->implode(' | ') : '');

        if ($rejectedItems->isNotEmpty()) {
            OrderItemRejection::insert($rejectedItems->map(fn ($item) => [
                'order_id' => $order->id,
                'item_name' => $item->item_name,
                'supplier' => $item->supplier,
                'supplier_id' => $item->supplier_id,
                'description' => $item->spesifikasi ?? null,
                'price' => $item->price,
                'qty' => $item->qty,
                'alasan' => $item->gudang_approval_note,
                'rejected_by' => $item->gudang_approved_by,
                'rejected_at' => $item->gudang_approved_at,
            ])->toArray());
            OrderItem::where('order_id', $order->id)->where('is_gudang_approved', 2)->delete();
        }

        $orderUpdate = [
            'is_gudang_approved' => $hasRemaining ? 1 : 2,
            'gudang_approval_note' => $gudangNote,
            'gudang_approved_by' => Auth::id(),
            'gudang_approved_at' => now(),
            'status' => $newStatus,
            'grand_total' => $approvedItems->sum('total'),
        ];
        if (! $hasRemaining) {
            $orderUpdate['is_purchasing_approved'] = 2;
            $orderUpdate['purchasing_note'] = $gudangNote;
            $orderUpdate['grand_total_deal'] = 0;
        }
        $order->update($orderUpdate);

        OrderStatusHistory::create([
            'order_id' => $order->id,
            'status' => $newStatus,
            'changed_by' => Auth::id(),
            'note' => $hasRemaining ? 'Pengecekan item selesai' : $gudangNote,
        ]);

        return [
            'new_status' => $newStatus,
            'remaining_count' => $approvedItems->count(),
            'note' => $gudangNote,
        ];
    }

    public function approvePurchasing($id)
    {
        $order = Order::findOrFail($id);
        if (! $this->currentUser()->can('managePurchasing', $order)) {
            $msg = $this->currentUser()->hasRole('purchase')
                ? "Akses ditolak: Order tujuan {$order->branchLabel()} hanya dapat disetujui oleh Purchasing cabang {$order->branchLabel()}."
                : 'Akses ditolak: Hanya bagian Purchase yang dapat menyetujui order.';

            return redirect('/order')->with('error', $msg);
        }

        if (! in_array($order->status, [Order::STATUS_WAITING_PURCHASING, Order::STATUS_WAITING_PURCHASING_FINAL])) {
            return redirect()->back()->with('error', 'Order tidak sedang menunggu persetujuan Purchasing.');
        }

        if ($order->status === Order::STATUS_WAITING_PURCHASING) {
            $items = OrderItem::where('order_id', $order->id)->get();
            if ($items->where('is_gudang_approved', 0)->isNotEmpty()) {
                return redirect()->back()->with('error', 'Masih ada item yang belum dicek (setujui/tolak).');
            }
            $approvedItems = $items->where('is_gudang_approved', 1);
            if ($approvedItems->isEmpty()) {
                return redirect()->back()->with('error', 'Tidak ada item yang disetujui untuk dikirim ke Keuangan.');
            }
            if ($approvedItems->whereNull('harga_deal')->isNotEmpty()) {
                return redirect()->back()->with('error', 'Harga real wajib diisi untuk semua item yang disetujui.');
            }
        }

        $result = DB::transaction(function () use ($id) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, [Order::STATUS_WAITING_PURCHASING, Order::STATUS_WAITING_PURCHASING_FINAL])) {
                return null;
            }

            $isFinal = $order->status === Order::STATUS_WAITING_PURCHASING_FINAL;
            if (! $isFinal) {
                $items = OrderItem::where('order_id', $order->id)->lockForUpdate()->get();
                if ($items->where('is_gudang_approved', 0)->isNotEmpty()) {
                    return 'pending_items';
                }
                $approvedItems = $items->where('is_gudang_approved', 1);
                if ($approvedItems->isEmpty()) {
                    return 'no_approved_items';
                }
                if ($approvedItems->whereNull('harga_deal')->isNotEmpty()) {
                    return 'missing_deal';
                }

                $rejectedItems = $items->where('is_gudang_approved', 2);
                if ($rejectedItems->isNotEmpty()) {
                    OrderItemRejection::insert($rejectedItems->map(fn ($item) => [
                        'order_id' => $order->id,
                        'item_name' => $item->item_name,
                        'supplier' => $item->supplier,
                        'supplier_id' => $item->supplier_id,
                        'description' => $item->spesifikasi ?? null,
                        'price' => $item->price,
                        'qty' => $item->qty,
                        'alasan' => $item->gudang_approval_note,
                        'rejected_by' => $item->gudang_approved_by,
                        'rejected_at' => $item->gudang_approved_at,
                    ])->toArray());
                    OrderItem::where('order_id', $order->id)->where('is_gudang_approved', 2)->delete();
                }

                $order->update([
                    'is_gudang_approved' => 1,
                    'gudang_approved_by' => $order->gudang_approved_by ?? Auth::id(),
                    'gudang_approved_at' => $order->gudang_approved_at ?? now(),
                    'is_purchasing_approved' => 1,
                    'is_finance_approved' => 0,
                    'status' => Order::STATUS_WAITING_FINANCE,
                    'grand_total' => $approvedItems->sum('total'),
                    'grand_total_deal' => $approvedItems->whereNotNull('total_deal')->sum('total_deal'),
                ]);
            } else {
                $order->update([
                    'is_purchasing_approved' => 1,
                    'status' => Order::STATUS_DONE,
                ]);
            }

            $targetStatus = $isFinal ? Order::STATUS_DONE : Order::STATUS_WAITING_FINANCE;
            OrderStatusHistory::create([
                'order_id' => $order->id,
                'status' => $targetStatus,
                'changed_by' => Auth::id(),
                'note' => $isFinal ? 'Order selesai diproses oleh Purchasing' : 'Disetujui oleh Purchasing dan dikirim ke Keuangan',
            ]);

            return [$isFinal, $targetStatus];
        });

        if ($result === 'pending_items') {
            return redirect()->back()->with('error', 'Masih ada item yang belum dicek (setujui/tolak).');
        }

        if ($result === 'no_approved_items') {
            return redirect()->back()->with('error', 'Tidak ada item yang disetujui untuk dikirim ke Keuangan.');
        }

        if ($result === 'missing_deal') {
            return redirect()->back()->with('error', 'Harga real wajib diisi untuk semua item yang disetujui.');
        }

        if ($result === null) {
            return redirect()->back()->with('error', 'Order sudah diproses user lain. Muat ulang halaman sebelum mencoba lagi.');
        }

        $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Purchasing';
        if ($result[0]) {
            OrderNotification::notifyRolesForOrder($order, ['purchase', 'admin'], [
                'order_id' => $order->id,
                'type' => 'order_done',
                'title' => "Order Selesai ({$order->no_order})",
                'message' => "{$actorName} menyelesaikan order {$order->no_order}. Barang siap dicek kondisinya.",
                'url' => "/cek-barang/{$order->id}",
                'actor_name' => $actorName,
            ], Auth::id());
            OrderNotification::notifyOrderOwner($order, [
                'order_id' => $order->id,
                'type' => 'order_done',
                'title' => "Order Selesai ({$order->no_order})",
                'message' => "{$actorName} menyelesaikan order {$order->no_order}. Barang siap dicek kondisinya.",
                'url' => "/cek-barang/{$order->id}",
                'actor_name' => $actorName,
            ], Auth::id());
        } else {
            OrderNotification::notifyRolesForOrder($order, ['keuangan', 'admin'], [
                'order_id' => $order->id,
                'type' => 'waiting_finance',
                'title' => "Menunggu Keuangan ({$order->no_order})",
                'message' => "{$actorName} mengirim order {$order->no_order} untuk persetujuan Keuangan {$order->branchLabel()}.",
                'url' => "/order/{$order->id}/show",
                'actor_name' => $actorName,
            ], Auth::id());

            $ownerAlreadyNotified = $order->ordered_by
                && User::whereKey($order->ordered_by)->where(function ($q) use ($order) {
                    $branch = $order->branch();
                    $q->withRole('admin')
                        ->orWhere(fn ($sub) => $sub->withRole('keuangan')->when($branch !== null, fn ($bq) => $bq->inBranch($branch)));
                })->exists();

            if (! $ownerAlreadyNotified) {
                OrderNotification::notifyOrderOwner($order, [
                    'order_id' => $order->id,
                    'type' => 'purchasing_approved',
                    'title' => "Disetujui Purchasing ({$order->no_order})",
                    'message' => "{$actorName} menyetujui order {$order->no_order} dan mengirimkannya ke Keuangan.",
                    'url' => "/order/{$order->id}/show",
                    'actor_name' => $actorName,
                ], Auth::id());
            }
        }

        return redirect()->back()->with('success', $result[0]
            ? 'Order telah selesai diproses'
            : 'Order disetujui oleh Purchasing dan dikirim ke Keuangan');
    }

    public function rejectPurchasing(Request $request, $id)
    {
        $order = Order::findOrFail($id);
        if (! $this->currentUser()->can('managePurchasing', $order)) {
            $msg = $this->currentUser()->hasRole('purchase')
                ? "Akses ditolak: Order tujuan {$order->branchLabel()} hanya dapat ditolak oleh Purchasing cabang {$order->branchLabel()}."
                : 'Akses ditolak: Hanya bagian Purchase yang dapat menolak order.';

            return redirect('/order')->with('error', $msg);
        }

        $validated = $request->validate([
            'alasan' => ['required', 'string', 'max:1000'],
        ]);
        $note = 'Ditolak oleh Purchasing: '.trim($validated['alasan']);

        if (! in_array($order->status, [Order::STATUS_WAITING_PURCHASING, Order::STATUS_WAITING_PURCHASING_FINAL])) {
            return redirect()->back()->with('error', 'Order tidak sedang menunggu persetujuan Purchasing.');
        }

        $changed = DB::transaction(function () use ($id, $note) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, [Order::STATUS_WAITING_PURCHASING, Order::STATUS_WAITING_PURCHASING_FINAL])) {
                return false;
            }

            $order->update([
                'is_purchasing_approved' => 2,
                'status' => Order::STATUS_REJECTED,
                'purchasing_note' => $note,
            ]);
            OrderStatusHistory::create([
                'order_id' => $order->id,
                'status' => Order::STATUS_REJECTED,
                'changed_by' => Auth::id(),
                'note' => $note,
            ]);

            return true;
        });

        if (! $changed) {
            return redirect()->back()->with('error', 'Order sudah diproses user lain. Muat ulang halaman sebelum mencoba lagi.');
        }

        $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Purchasing';
        OrderNotification::notifyOrderOwner($order, [
            'order_id' => $order->id,
            'type' => 'order_rejected',
            'title' => "Order Ditolak Purchasing ({$order->no_order})",
            'message' => $note,
            'url' => "/order/{$order->id}/show",
            'actor_name' => $actorName,
        ], Auth::id());

        return redirect()->back()->with('warning', $note);
    }

    public function sendToFinance($id)
    {
        $order = Order::findOrFail($id);
        if (! $this->currentUser()->can('managePurchasing', $order)) {
            $msg = $this->currentUser()->hasRole('purchase')
                ? "Akses ditolak: Order tujuan {$order->branchLabel()} hanya dapat dikirim oleh Purchasing cabang {$order->branchLabel()}."
                : 'Akses ditolak.';

            return redirect('/order')->with('error', $msg);
        }

        if ($order->status !== Order::STATUS_WAITING_PURCHASING) {
            return redirect()->back()->with('error', 'Order tidak sedang dalam status Menunggu Purchasing.');
        }

        if ($order->is_purchasing_approved != 1) {
            return redirect()->back()->with('error', 'Order belum disetujui oleh Purchasing. Setujui terlebih dahulu sebelum dikirim ke Keuangan.');
        }

        if (OrderItem::where('order_id', $order->id)->whereNull('harga_deal')->exists()) {
            return redirect()->back()->with('error', 'Harga real wajib diisi untuk semua item terlebih dahulu.');
        }

        $changed = DB::transaction(function () use ($id) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($order->status !== Order::STATUS_WAITING_PURCHASING || $order->is_purchasing_approved != 1) {
                return false;
            }

            if (OrderItem::where('order_id', $order->id)->whereNull('harga_deal')->exists()) {
                return 'missing_deal';
            }

            $order->update([
                'status' => Order::STATUS_WAITING_FINANCE,
                'is_finance_approved' => 0,
            ]);
            OrderStatusHistory::create([
                'order_id' => $order->id,
                'status' => Order::STATUS_WAITING_FINANCE,
                'changed_by' => Auth::id(),
                'note' => 'Dikirim ke Keuangan oleh Purchasing',
            ]);

            return true;
        });

        if ($changed === 'missing_deal') {
            return redirect()->back()->with('error', 'Harga real wajib diisi untuk semua item terlebih dahulu.');
        }

        if (! $changed) {
            return redirect()->back()->with('error', 'Order sudah diproses user lain. Muat ulang halaman sebelum mencoba lagi.');
        }

        $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Purchasing';
        OrderNotification::notifyRolesForOrder($order, ['keuangan', 'admin'], [
            'order_id' => $order->id,
            'type' => 'waiting_finance',
            'title' => "Menunggu Keuangan ({$order->no_order})",
            'message' => "{$actorName} mengirim order {$order->no_order} untuk persetujuan Keuangan {$order->branchLabel()}.",
            'url' => "/order/{$order->id}/show",
            'actor_name' => $actorName,
        ], Auth::id());

        return redirect()->back()->with('success', 'Order dikirim ke Keuangan');
    }

    public function approveFinance($id)
    {
        $order = Order::findOrFail($id);
        if (! $this->currentUser()->can('manageFinance', $order)) {
            $msg = $this->currentUser()->hasRole('keuangan')
                ? "Akses ditolak: Order tujuan {$order->branchLabel()} hanya dapat disetujui oleh Keuangan cabang {$order->branchLabel()}."
                : 'Akses ditolak: Hanya bagian Keuangan yang dapat menyetujui order.';

            return redirect('/order')->with('error', $msg);
        }

        if ($order->status !== Order::STATUS_WAITING_FINANCE) {
            return redirect()->back()->with('error', 'Order tidak sedang dalam status Menunggu Keuangan.');
        }

        $changed = DB::transaction(function () use ($id) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($order->status !== Order::STATUS_WAITING_FINANCE) {
                return false;
            }

            $order->update([
                'is_finance_approved' => 1,
                'status' => Order::STATUS_DONE,
            ]);
            OrderStatusHistory::create([
                'order_id' => $order->id,
                'status' => Order::STATUS_DONE,
                'changed_by' => Auth::id(),
                'note' => 'Disetujui oleh Keuangan — Order selesai dan siap Cek Kondisi Barang',
            ]);

            return true;
        });

        if (! $changed) {
            return redirect()->back()->with('error', 'Order sudah diproses user lain. Muat ulang halaman sebelum mencoba lagi.');
        }

        $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Keuangan';
        OrderNotification::notifyRolesForOrder($order, ['purchase', 'admin'], [
            'order_id' => $order->id,
            'type' => 'order_done',
            'title' => "Siap Cek Kondisi ({$order->no_order})",
            'message' => "{$actorName} menyetujui order {$order->no_order}. Order selesai dan langsung siap Cek Kondisi Barang.",
            'url' => "/cek-barang/{$order->id}",
            'actor_name' => $actorName,
        ], Auth::id());

        $ownerAlreadyNotified = $order->ordered_by
            && User::whereKey($order->ordered_by)->where(function ($q) use ($order) {
                $branch = $order->branch();
                $q->withRole('admin')
                    ->orWhere(fn ($sub) => $sub->withRole('purchase')->when($branch !== null, fn ($bq) => $bq->inBranch($branch)));
            })->exists();

        if (! $ownerAlreadyNotified) {
            OrderNotification::notifyOrderOwner($order, [
                'order_id' => $order->id,
                'type' => 'finance_approved',
                'title' => "Disetujui Keuangan ({$order->no_order})",
                'message' => "Order {$order->no_order} disetujui oleh {$actorName} dan langsung siap Cek Kondisi Barang.",
                'url' => "/cek-barang/{$order->id}",
                'actor_name' => $actorName,
            ], Auth::id());
        }

        return redirect()->back()->with('success', 'Order disetujui oleh Keuangan dan langsung siap Cek Kondisi Barang');
    }

    public function rejectFinance(Request $request, $id)
    {
        $order = Order::findOrFail($id);
        if (! $this->currentUser()->can('manageFinance', $order)) {
            $msg = $this->currentUser()->hasRole('keuangan')
                ? "Akses ditolak: Order tujuan {$order->branchLabel()} hanya dapat ditolak oleh Keuangan cabang {$order->branchLabel()}."
                : 'Akses ditolak: Hanya bagian Keuangan yang dapat menolak order.';

            return redirect('/order')->with('error', $msg);
        }

        $validated = $request->validate([
            'alasan' => ['required', 'string', 'max:1000'],
        ]);
        $note = 'Ditolak oleh Keuangan: '.trim($validated['alasan']);

        if ($order->status !== Order::STATUS_WAITING_FINANCE) {
            return redirect()->back()->with('error', 'Order tidak sedang dalam status Menunggu Keuangan.');
        }

        $changed = DB::transaction(function () use ($id, $note) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($order->status !== Order::STATUS_WAITING_FINANCE) {
                return false;
            }

            $order->update([
                'is_finance_approved' => 2,
                'is_purchasing_approved' => 0,
                'status' => Order::STATUS_WAITING_PURCHASING,
                'finance_note' => $note,
            ]);
            OrderStatusHistory::create([
                'order_id' => $order->id,
                'status' => Order::STATUS_WAITING_PURCHASING,
                'changed_by' => Auth::id(),
                'note' => $note.' (Dikembalikan ke Purchasing untuk revisi)',
            ]);

            return true;
        });

        if (! $changed) {
            return redirect()->back()->with('error', 'Order sudah diproses user lain. Muat ulang halaman sebelum mencoba lagi.');
        }

        $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Keuangan';
        OrderNotification::notifyRolesForOrder($order, ['purchase', 'admin'], [
            'order_id' => $order->id,
            'type' => 'order_rejected',
            'title' => "Revisi dari Keuangan ({$order->no_order})",
            'message' => "{$note} — Order dikembalikan ke Purchasing {$order->branchLabel()} untuk diedit ulang.",
            'url' => "/order/{$order->id}/show",
            'actor_name' => $actorName,
        ], Auth::id());

        $ownerAlreadyNotified = $order->ordered_by
            && User::whereKey($order->ordered_by)->where(function ($q) use ($order) {
                $branch = $order->branch();
                $q->withRole('admin')
                    ->orWhere(fn ($sub) => $sub->withRole('purchase')->when($branch !== null, fn ($bq) => $bq->inBranch($branch)));
            })->exists();

        if (! $ownerAlreadyNotified) {
            OrderNotification::notifyOrderOwner($order, [
                'order_id' => $order->id,
                'type' => 'order_rejected',
                'title' => "Revisi dari Keuangan ({$order->no_order})",
                'message' => "{$note} — Order dikembalikan ke Purchasing untuk diedit ulang.",
                'url' => "/order/{$order->id}/show",
                'actor_name' => $actorName,
            ], Auth::id());
        }

        return redirect()->back()->with('warning', $note.' — Order dikembalikan ke Purchasing untuk diedit ulang.');
    }
}
