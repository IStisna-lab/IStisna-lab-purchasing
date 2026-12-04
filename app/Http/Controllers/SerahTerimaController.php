<?php

namespace App\Http\Controllers;

use App\Models\CustomItem;
use App\Models\Order;
use App\Models\OrderNotification;
use App\Models\User;
use App\Services\InventoryStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Modul Serah Terima Barang.
 *
 * Alur: order berstatus "Selesai" yang sudah dicek kondisi barangnya
 * (arrival_checked_at terisi) bisa diformalkan lewat Berita Acara.
 * Konfirmasi tidak mengubah status order, hanya mencatat penandatangan & waktunya.
 */
class SerahTerimaController extends Controller
{
    /** Role yang boleh melihat daftar & berita acara serah terima. */
    private const ALLOWED_ROLES = ['admin', 'purchase', 'pic', 'gudang', 'keuangan'];

    /** Role yang boleh mengonfirmasi serah terima & sinkronisasi inventory. */
    private const ACTION_ROLES = ['admin', 'purchase'];

    public function index(Request $request, InventoryStockService $inventory)
    {
        if (! $this->canAccess()) {
            return redirect('/order')->with('error', 'Akses ditolak: Hanya Admin, Purchasing, PIC, Gudang dan Keuangan yang dapat mengakses halaman ini.');
        }

        $query = Order::with(['orderer', 'picApproved', 'handedOverBy', 'receivedBy'])->withCount('items')
            ->where('status', Order::STATUS_DONE)
            ->whereNotNull('arrival_checked_at');

        $user = $this->currentUser();
        // PIC (yang bukan admin/purchase/gudang/keuangan) hanya melihat order yang ia buat sendiri.
        if ($user->hasRole('pic') && ! $user->hasAnyRole(['admin', 'purchase', 'gudang', 'keuangan'])) {
            $query->where('ordered_by', $user->id);
        }

        if ($request->filled('q')) {
            $searchTerm = $this->escapeLikeWildcard($request->input('q'));
            $query->where(function ($q) use ($searchTerm) {
                $q->where('no_order', 'like', "%{$searchTerm}%")
                    ->orWhere('project_name', 'like', "%{$searchTerm}%");
            });
        }

        $filter = $request->get('filter', 'terbaru');
        $query->orderBy('id', $filter == 'terlama' ? 'asc' : 'desc');

        $orders = $query->paginate(15)->withQueryString();
        $warehouses = $inventory->warehouses();
        $inventoryEnabled = $inventory->enabled();

        return view('orderbarang.serahterima', compact('orders', 'filter', 'warehouses', 'inventoryEnabled'));
    }

    public function form($id, InventoryStockService $inventory)
    {
        if (! $this->canAccess()) {
            return redirect('/order')->with('error', 'Akses ditolak: Hanya Admin, Purchasing dan PIC yang dapat mengakses halaman ini.');
        }

        $order = Order::with(['orderer', 'picApproved', 'items', 'handedOverBy', 'receivedBy', 'inventorySyncedBy'])->findOrFail($id);

        if (! $this->canView($order)) {
            return redirect('/serah-terima')->with('error', 'Akses ditolak: Anda tidak memiliki akses ke order ini.');
        }

        if ($order->status !== Order::STATUS_DONE) {
            return redirect('/serah-terima')->with('error', 'Order ini tidak dalam status siap diserahterimakan (Selesai).');
        }

        if (! $order->arrival_checked_at) {
            return redirect('/serah-terima')->with('error', 'Kondisi barang pada order ini belum diperiksa. Selesaikan cek kondisi terlebih dahulu.');
        }

        OrderNotification::markOrderReadForUser($order->id, Auth::id());

        $employees = $this->signatoryOptions();
        $branch = $order->branch();

        // Default sesuai cabang tujuan order:
        // Penyerah dari Purchasing yang mengecek -> Purchasing cabang order -> Purchasing mana pun -> Admin -> employee pertama.
        // Penerima dari Gudang cabang order -> Gudang mana pun -> user login -> employee pertama.
        $defaultPenyerah = ($order->purchasing_checked_by ? $employees->firstWhere('id', $order->purchasing_checked_by)?->id : null)
            ?? ($branch !== null ? $employees->first(fn (User $emp) => $emp->hasRole('purchase') && $emp->branch() === $branch)?->id : null)
            ?? $employees->first(fn (User $emp) => $emp->hasRole('purchase'))?->id
            ?? $employees->first(fn (User $emp) => $emp->hasRole('admin'))?->id
            ?? $employees->first()?->id;
        $defaultPenerima = ($branch !== null ? $employees->first(fn (User $emp) => $emp->hasRole('gudang') && $emp->branch() === $branch)?->id : null)
            ?? $employees->first(fn (User $emp) => $emp->hasRole('gudang'))?->id
            ?? $employees->firstWhere('id', Auth::id())?->id
            ?? $employees->first()?->id;

        $warehouses = $inventory->warehouses();
        $defaultWarehouse = (string) ($order->inventory_warehouse_id ?: (
            $branch !== null && array_key_exists($branch, $warehouses) ? $branch : config('inventory.default_warehouse', 'bandung')
        ));
        $inventoryEnabled = $inventory->enabled();
        $inventoryCategories = $inventory->categories();
        $newInventoryItems = $inventoryEnabled ? $inventory->newItemsForSync($order) : [];
        $itemUnits = \App\Models\OrderItem::resolveUnitsFor($order->items, $inventory);

        return view('orderbarang.serahterima_form', compact(
            'order',
            'employees',
            'defaultPenyerah',
            'defaultPenerima',
            'warehouses',
            'defaultWarehouse',
            'inventoryEnabled',
            'inventoryCategories',
            'newInventoryItems',
            'itemUnits',
        ));
    }

    public function print($id, InventoryStockService $inventory)
    {
        if (! $this->canAccess()) {
            return redirect('/order')->with('error', 'Akses ditolak: Hanya Admin, Purchasing dan PIC yang dapat mencetak berita acara serah terima.');
        }

        $order = Order::with(['orderer', 'picApproved', 'items', 'handedOverBy', 'receivedBy', 'inventorySyncedBy'])->findOrFail($id);

        if (! $this->canView($order)) {
            return redirect('/serah-terima')->with('error', 'Akses ditolak: Anda tidak memiliki akses ke order ini.');
        }

        if ($order->status !== Order::STATUS_DONE) {
            return redirect('/serah-terima')->with('error', 'Order ini tidak dalam status siap diserahterimakan (Selesai).');
        }

        if (! $order->arrival_checked_at) {
            return redirect('/serah-terima')->with('error', 'Kondisi barang pada order ini belum diperiksa. Selesaikan cek kondisi terlebih dahulu.');
        }

        $warehouses = $inventory->warehouses();
        $itemUnits = \App\Models\OrderItem::resolveUnitsFor($order->items, $inventory);

        return view('print.serah_terima', compact('order', 'warehouses', 'itemUnits'));
    }

    public function konfirmasi(Request $request, $id, InventoryStockService $inventory)
    {
        if (! $this->canPerformAction()) {
            return redirect('/order')->with('error', 'Akses ditolak: Hanya Admin dan Purchasing yang dapat melakukan serah terima.');
        }

        $order = Order::with('items')->findOrFail($id);

        if (! $this->canPerformActionFor($order)) {
            return redirect('/serah-terima')->with('error', "Akses ditolak: Order tujuan {$order->branchLabel()} hanya dapat diserahterimakan oleh Purchasing cabang {$order->branchLabel()}.");
        }

        if (! $this->canView($order)) {
            return redirect('/serah-terima')->with('error', 'Akses ditolak: Anda tidak memiliki akses ke order ini.');
        }

        if ($order->status !== Order::STATUS_DONE) {
            return redirect('/serah-terima')->with('error', 'Order ini tidak dalam status siap diserahterimakan (Selesai).');
        }

        if (! $order->arrival_checked_at) {
            return redirect('/serah-terima')->with('error', 'Kondisi barang pada order ini belum diperiksa. Selesaikan cek kondisi terlebih dahulu.');
        }

        if ($order->isHandedOver()) {
            return redirect('/serah-terima')->with('error', 'Serah terima order ini sudah pernah dikonfirmasi.');
        }

        $warehouses = $inventory->warehouses();

        $validated = $request->validate([
            'handed_over_by' => ['required', 'string', Rule::exists('ar_employee', 'id')],
            'received_by' => ['required', 'string', Rule::exists('ar_employee', 'id')],
            'inventory_warehouse_id' => ['nullable', 'string', Rule::in(array_keys($warehouses))],
            'item_meta' => ['nullable', 'array'],
            'item_meta.*.category_id' => ['nullable', 'string', 'max:20'],
            'item_meta.*.unit' => ['nullable', 'string', 'max:50'],
        ], [
            'handed_over_by.required' => 'Penanda tangan yang menyerahkan wajib dipilih.',
            'handed_over_by.exists' => 'Penanda tangan yang menyerahkan tidak valid.',
            'received_by.required' => 'Penanda tangan penerima barang wajib dipilih.',
            'received_by.exists' => 'Penanda tangan penerima barang tidak valid.',
            'inventory_warehouse_id.in' => 'Gudang tujuan inventory tidak valid.',
        ]);

        $warehouseId = $validated['inventory_warehouse_id'] ?? (string) config('inventory.default_warehouse', 'bandung');
        $warehouseName = $warehouses[$warehouseId] ?? ('Gudang '.ucfirst($warehouseId));
        $itemMeta = $validated['item_meta'] ?? [];
        $categories = $inventory->categories();
        $alreadyConfirmed = false;
        $lockedOrder = null;
        $successMessage = '';

        DB::transaction(function () use ($id, $validated, $warehouseId, $warehouseName, $itemMeta, $categories, $inventory, &$alreadyConfirmed, &$lockedOrder, &$successMessage) {
            $lockedOrder = Order::whereKey($id)->lockForUpdate()->with('items')->firstOrFail();

            if ($lockedOrder->isHandedOver()) {
                $alreadyConfirmed = true;

                return;
            }

            $lockedOrder->update([
                'handed_over_by' => $validated['handed_over_by'],
                'handed_over_at' => now(),
                'received_by' => $validated['received_by'],
                'inventory_warehouse_id' => $warehouseId,
            ]);

            CustomItem::recordHandoverDestination($lockedOrder, $warehouseId, $warehouseName, $itemMeta, $categories);

            $successMessage = "Serah terima order {$lockedOrder->no_order} berhasil dikonfirmasi.";

            if ($inventory->enabled() && ! $lockedOrder->isInventorySynced()) {
                $syncResult = $inventory->syncOrderItems($lockedOrder, $warehouseId, $itemMeta);
                if ($syncResult['ok']) {
                    $lockedOrder->update([
                        'inventory_synced_at' => now(),
                        'inventory_synced_by' => Auth::id(),
                    ]);
                    $successMessage .= ' '.$this->formatInventorySyncMessage($syncResult, $lockedOrder, true);
                } else {
                    $successMessage .= " Catatan: sinkronisasi ke database inventory ({$syncResult['warehouse_name']}) gagal dan bisa dicoba ulang dari halaman Serah Terima.";
                }
            }
        });

        if ($alreadyConfirmed || ! $lockedOrder) {
            return redirect('/serah-terima')->with('error', 'Serah terima order ini sudah pernah dikonfirmasi.');
        }

        $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Sistem';
        OrderNotification::notifyOrderOwner($lockedOrder, [
            'order_id' => $lockedOrder->id,
            'type' => 'handover_confirmed',
            'title' => "Serah Terima {$lockedOrder->no_order}",
            'message' => "{$actorName} mengonfirmasi serah terima barang untuk {$lockedOrder->no_order}.",
            'url' => "/serah-terima/{$lockedOrder->id}",
            'actor_name' => $actorName,
        ], Auth::id());

        return redirect('/serah-terima')->with('success', $successMessage);
    }

    public function syncInventory(Request $request, $id, InventoryStockService $inventory)
    {
        if (! $this->canPerformAction()) {
            return redirect('/order')->with('error', 'Akses ditolak: Hanya Admin dan Purchasing yang dapat mengirim stok ke inventory.');
        }

        $order = Order::with('items')->findOrFail($id);

        if (! $this->canPerformActionFor($order)) {
            return redirect('/serah-terima')->with('error', "Akses ditolak: Order tujuan {$order->branchLabel()} hanya dapat disinkronkan oleh Purchasing cabang {$order->branchLabel()}.");
        }

        if (! $this->canView($order)) {
            return redirect('/serah-terima')->with('error', 'Akses ditolak: Anda tidak memiliki akses ke order ini.');
        }

        if ($order->status !== Order::STATUS_DONE) {
            return redirect('/serah-terima')->with('error', 'Order ini tidak dalam status Selesai.');
        }

        if (! $order->arrival_checked_at || ! $order->isHandedOver()) {
            return redirect("/serah-terima/{$order->id}")->with('error', 'Konfirmasi Serah Terima terlebih dahulu sebelum memasukkan barang ke inventory.');
        }

        if ($order->isInventorySynced()) {
            return redirect("/serah-terima/{$order->id}")->with('error', 'Stok barang dari order ini sudah pernah dimasukkan ke inventory.');
        }

        if (! $inventory->enabled()) {
            return redirect("/serah-terima/{$order->id}")->with('error', 'Integrasi database inventory sedang nonaktif.');
        }

        $warehouses = $inventory->warehouses();
        $validated = $request->validate([
            'inventory_warehouse_id' => ['required', 'string', Rule::in(array_keys($warehouses))],
            'item_meta' => ['nullable', 'array'],
            'item_meta.*.category_id' => ['nullable', 'string', 'max:20'],
            'item_meta.*.unit' => ['nullable', 'string', 'max:50'],
        ], [
            'inventory_warehouse_id.required' => 'Gudang tujuan inventory wajib dipilih.',
            'inventory_warehouse_id.in' => 'Gudang tujuan inventory tidak valid.',
        ]);

        $itemMeta = $validated['item_meta'] ?? [];
        $categories = $inventory->categories();

        $outcome = DB::transaction(function () use ($id, $validated, $warehouses, $itemMeta, $categories, $inventory) {
            $lockedOrder = Order::whereKey($id)->lockForUpdate()->with('items')->firstOrFail();

            if ($lockedOrder->isInventorySynced()) {
                return ['status' => 'error', 'message' => 'Stok barang dari order ini sudah pernah dimasukkan ke inventory.'];
            }

            $syncResult = $inventory->syncOrderItems($lockedOrder, $validated['inventory_warehouse_id'], $itemMeta);
            if (! $syncResult['ok']) {
                $detail = config('app.debug') && ! empty($syncResult['error'])
                    ? ': '.$syncResult['error']
                    : '. Periksa koneksi dan hak akses database inventory, lalu coba lagi.';

                return ['status' => 'error', 'message' => "Gagal mengirim stok ke {$syncResult['warehouse_name']}{$detail}"];
            }

            $lockedOrder->update([
                'inventory_warehouse_id' => $syncResult['warehouse_id'],
                'inventory_synced_at' => now(),
                'inventory_synced_by' => Auth::id(),
            ]);

            $whId = (string) $syncResult['warehouse_id'];
            $whName = $warehouses[$whId] ?? ($syncResult['warehouse_name'] ?? 'Gudang '.ucfirst($whId));
            CustomItem::recordHandoverDestination($lockedOrder, $whId, $whName, $itemMeta, $categories);

            return [
                'status' => 'success',
                'message' => $this->formatInventorySyncMessage($syncResult, $lockedOrder, false),
            ];
        });

        return redirect("/serah-terima/{$order->id}")->with($outcome['status'], $outcome['message']);
    }

    /**
     * Susun ringkasan hasil sinkronisasi inventory (termasuk info item ditolak di Cek Kondisi).
     *
     * @param  array{warehouse_name: string, updated: int, created: int, rejected_items?: int}  $syncResult
     */
    private function formatInventorySyncMessage(array $syncResult, Order $order, bool $isConfirmation): string
    {
        $rejected = (int) ($syncResult['rejected_items'] ?? 0);
        $updated = (int) ($syncResult['updated'] ?? 0);
        $created = (int) ($syncResult['created'] ?? 0);

        if ($updated === 0 && $created === 0 && $rejected > 0) {
            return "Tidak ada barang yang dimasukkan ke {$syncResult['warehouse_name']} ({$rejected} item ditolak di Cek Kondisi).";
        }

        $rejectedNote = $rejected > 0 ? ", {$rejected} ditolak di Cek Kondisi dilewati" : '';

        if ($isConfirmation) {
            return "Stok masuk ke {$syncResult['warehouse_name']} ({$updated} diperbarui, {$created} barang baru{$rejectedNote}).";
        }

        return "Stok order {$order->no_order} berhasil dimasukkan ke {$syncResult['warehouse_name']} ({$updated} diperbarui, {$created} barang baru{$rejectedNote}).";
    }

    /** Role pengguna saat ini boleh melihat modul serah terima. */
    private function canAccess(): bool
    {
        return $this->currentUser()->hasAnyRole(self::ALLOWED_ROLES);
    }

    /** Role pengguna saat ini boleh melakukan konfirmasi serah terima & sinkronisasi inventory. */
    private function canPerformAction(): bool
    {
        return $this->currentUser()->hasAnyRole(self::ACTION_ROLES);
    }

    /** Validasi hak aksi serah terima sesuai cabang tujuan order. */
    private function canPerformActionFor(Order $order): bool
    {
        $user = $this->currentUser();
        if ($user->hasRole('admin')) {
            return true;
        }

        return $user->hasRole('purchase') && $user->matchesBranch($order->branch());
    }

    /**
     * PIC hanya boleh melihat order miliknya sendiri; Gudang melihat seluruh order.
     */
    private function canView(Order $order): bool
    {
        $user = $this->currentUser();
        if ($user->hasAnyRole(['admin', 'purchase', 'gudang', 'keuangan'])) {
            return true;
        }

        return $order->ordered_by === $user->id;
    }

    /**
     * Daftar kandidat penandatangan.
     *
     * Seluruh employee dapat dipilih sebagai penandatangan (bukan hanya role
     * tertentu) karena penandatangan di lapangan bisa berasal dari role apa pun,
     * termasuk "staff". Role tetap ditampilkan sebagai keterangan.
     *
     * @return Collection<int, User>
     */
    private function signatoryOptions(): Collection
    {
        $users = Cache::remember(User::SIGNATORY_CACHE_KEY, 3600, function () {
            return User::with('userRoles')->orderBy('full_name')->get(['id', 'full_name', 'company_id', 'company_name', 'role']);
        });

        if (! $users instanceof Collection || $users->isEmpty()) {
            $users = User::with('userRoles')->orderBy('full_name')->get(['id', 'full_name', 'company_id', 'company_name', 'role']);
        }

        return $users;
    }
}
