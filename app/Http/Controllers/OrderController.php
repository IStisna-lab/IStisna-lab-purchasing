<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Http\Requests\UpdateOrderRequest;
use App\Models\CustomItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemHistory;
use App\Models\OrderNotification;
use App\Models\OrderStatusHistory;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    /** Role yang boleh melihat modul cek kondisi. */
    private const CEK_ALLOWED_ROLES = ['admin', 'pic', 'purchase', 'gudang', 'keuangan'];

    /** Role yang boleh mengisi/menyimpan hasil cek kondisi (gudang & keuangan hanya read-only). */
    private const CEK_EDIT_ROLES = ['admin', 'pic', 'purchase'];

    public function index(Request $request)
    {
        $base = Order::query()->with(['orderer'])->visibleTo($this->currentUser());

        if ($request->filled('q')) {
            $searchTerm = $this->escapeLikeWildcard($request->input('q'));
            $base->where(function ($q) use ($searchTerm) {
                $q->where('no_order', 'like', "%{$searchTerm}%")
                    ->orWhere('status', 'like', "%{$searchTerm}%")
                    ->orWhere('project_name', 'like', "%{$searchTerm}%");
            });
        }

        if ($request->filled('status')) {
            $base->where('status', $request->input('status'));
        }

        $filter = $request->get('filter', 'terbaru');
        $query = (clone $base)->withCount('itemRejections')->orderBy('id', $filter == 'terlama' ? 'asc' : 'desc');

        // Satu query agregat untuk badge semua tab (dari $base bersih; kompatibel MySQL ONLY_FULL_GROUP_BY)
        $tabCounts = (clone $base)
            ->selectRaw("COALESCE(NULLIF(project_type, ''), 'Lainnya') as type")
            ->selectRaw('COUNT(*) as total')
            ->groupBy('type')
            ->orderBy('type')
            ->pluck('total', 'type');

        // Tab jenis project: seluruh jenis tetap (termasuk RND dan "Lainnya")
        // selalu tampil walau belum ada order-nya, lalu ditambah jenis bebas
        // yang sudah pernah dipakai (mis. "Renovasi Pabrik").
        $fixedTypes = [...Order::PROJECT_TYPES, Order::PROJECT_TYPE_OTHER];
        $customTypes = $tabCounts->keys()
            ->reject(fn ($type) => in_array($type, $fixedTypes, true))
            ->sort()
            ->values();

        $projectTypes = collect($fixedTypes)->merge($customTypes)->values();

        $tabCounts = $projectTypes->mapWithKeys(
            fn ($type) => [$type => (int) ($tabCounts[$type] ?? 0)]
        );

        $currentType = null;
        $orders = null;
        $defaultTab = 'Lainnya';

        if ($projectTypes->isNotEmpty()) {
            // Tab aktif selalu mengikuti order terbaru, terlepas dari filter urutan.
            $defaultTab = (clone $base)->orderByDesc('id')->value('project_type') ?: 'Lainnya';

            $requestedTab = $request->input('tab');
            $currentType = $requestedTab !== null && $projectTypes->contains($requestedTab)
                ? $requestedTab
                : ($projectTypes->contains($defaultTab) ? $defaultTab : $projectTypes->first());

            $pageName = 'tab_'.Str::slug($currentType, '_');
            $orders = (clone $query)
                ->where(fn ($q) => $currentType === 'Lainnya'
                    ? $q->whereNull('project_type')
                        ->orWhere('project_type', '')
                        ->orWhere('project_type', Order::PROJECT_TYPE_OTHER)
                    : $q->where('project_type', $currentType))
                ->paginate(10, ['*'], $pageName)
                ->withQueryString();
        }

        $groupedOrders = $currentType ? collect([$currentType => $orders]) : collect();
        $changeNotices = $orders ? Order::changeNoticesFor($orders->getCollection(), Auth::id()) : collect();

        return view('orderbarang.order', compact('orders', 'groupedOrders', 'projectTypes', 'filter', 'defaultTab', 'currentType', 'tabCounts', 'changeNotices'));
    }

    public function export(Request $request)
    {
        $query = $this->buildFilteredOrderQuery($request);

        $filename = 'rekap-order-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM agar Excel langsung membaca karakter Indonesia dengan benar.
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'No Order',
                'Tanggal Order',
                'Jenis Project',
                'Nama Project',
                'PIC',
                'PIC Approval',
                'Status',
                'Jumlah Item',
                'Total Estimasi',
                'Total Harga Real',
                'Tanggal Serah Terima',
                'Gudang Inventory',
            ]);

            $query->chunk(200, function ($orders) use ($out) {
                foreach ($orders as $order) {
                    fputcsv($out, [
                        $this->sanitizeCsvCell($order->no_order),
                        $this->sanitizeCsvCell($order->tanggal_order),
                        $this->sanitizeCsvCell($order->project_type),
                        $this->sanitizeCsvCell($order->project_name),
                        $this->sanitizeCsvCell($order->orderer->full_name ?? $order->ordered_by ?? '-'),
                        $this->sanitizeCsvCell($order->picApproved->full_name ?? '-'),
                        $this->sanitizeCsvCell($order->status),
                        (int) $order->items_count,
                        number_format((float) ($order->grand_total ?? 0), 2, '.', ''),
                        $order->grand_total_deal !== null ? number_format((float) $order->grand_total_deal, 2, '.', '') : '',
                        $order->handed_over_at ? $order->handed_over_at->format('Y-m-d H:i') : '',
                        $this->sanitizeCsvCell($order->inventory_synced_at ? ($order->inventory_warehouse_id ?: '-') : ''),
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function printRekap(Request $request)
    {
        $orders = $this->buildFilteredOrderQuery($request)->get();
        $totalEstimasi = (float) $orders->sum('grand_total');
        $totalDeal = (float) $orders->sum(fn (Order $o) => (float) ($o->grand_total_deal ?? 0));

        return view('print.rekap', compact('orders', 'totalEstimasi', 'totalDeal'));
    }

    private function buildFilteredOrderQuery(Request $request)
    {
        $query = Order::query()
            ->with(['orderer', 'picApproved'])
            ->withCount('items')
            ->visibleTo($this->currentUser());

        if ($request->filled('q')) {
            $searchTerm = $this->escapeLikeWildcard((string) $request->input('q'));
            $query->where(function ($q) use ($searchTerm) {
                $q->where('no_order', 'like', "%{$searchTerm}%")
                    ->orWhere('status', 'like', "%{$searchTerm}%")
                    ->orWhere('project_name', 'like', "%{$searchTerm}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('tab')) {
            $tab = (string) $request->input('tab');
            if ($tab === Order::PROJECT_TYPE_OTHER) {
                $query->where(function ($q) {
                    $q->whereNull('project_type')
                        ->orWhere('project_type', '')
                        ->orWhere('project_type', Order::PROJECT_TYPE_OTHER);
                });
            } else {
                $query->where('project_type', $tab);
            }
        }

        if ($request->filled('from')) {
            $query->where('tanggal_order', '>=', (string) $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->where('tanggal_order', '<=', (string) $request->input('to'));
        }

        $filter = $request->get('filter', 'terbaru');

        return $query->orderBy('id', $filter === 'terlama' ? 'asc' : 'desc');
    }

    private function sanitizeCsvCell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && preg_match('/^[=+\-@\t\r]/', $text) === 1) {
            return "'".$text;
        }

        return $text;
    }

    private function markChangesSeen(Order $order): void
    {
        DB::table('order_change_seens')->upsert(
            [['order_id' => $order->id, 'user_id' => Auth::id(), 'seen_at' => now()]],
            ['order_id', 'user_id'],
            ['seen_at'],
        );
    }

    public function cekBarang(Request $request)
    {
        $user = $this->currentUser();
        if (! $user->hasAnyRole(self::CEK_ALLOWED_ROLES)) {
            return redirect('/order')->with('error', 'Akses ditolak: Hanya Admin, PIC dan Purchasing yang dapat mengakses halaman ini.');
        }

        $query = Order::with(['orderer', 'picApproved', 'gudangCheckedBy', 'pemesanCheckedBy', 'purchasingCheckedBy'])
            ->withCount('items')
            ->whereIn('status', [Order::STATUS_ARRIVED, Order::STATUS_DONE]);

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

        return view('orderbarang.cekbarang', compact('orders', 'filter'));
    }

    public function cekBarangForm($id)
    {
        $user = $this->currentUser();
        if (! $user->hasAnyRole(self::CEK_ALLOWED_ROLES)) {
            return redirect('/order')->with('error', 'Akses ditolak: Hanya Admin, PIC dan Purchasing yang dapat mengakses halaman ini.');
        }

        $order = Order::with([
            'orderer', 'picApproved', 'items',
            'gudangCheckedBy', 'pemesanCheckedBy', 'purchasingCheckedBy',
        ])->findOrFail($id);

        if ($user->hasRole('pic') && ! $user->hasAnyRole(['admin', 'purchase', 'gudang', 'keuangan']) && $order->ordered_by !== $user->id) {
            return redirect('/cek-barang')->with('error', 'Akses ditolak: Anda hanya dapat mengecek order Anda sendiri.');
        }

        if (! in_array($order->status, [Order::STATUS_ARRIVED, Order::STATUS_DONE], true)) {
            return redirect('/cek-barang')->with('error', 'Order ini tidak dalam status siap dicek (Selesai / Barang Sampai).');
        }

        $cekBlocks = Order::CEK_BLOCK_CONFIG;
        $editableBlocks = array_values(array_filter(
            $this->cekRoleBlocksFor($user, $order),
            fn (string $block) => ! $order->hasChecked($block)
        ));
        $itemUnits = OrderItem::resolveUnitsFor($order->items);
        OrderNotification::markOrderReadForUser($order->id, $user->id);

        return view('orderbarang.cekbarang_form', compact('order', 'cekBlocks', 'editableBlocks', 'itemUnits'));
    }

    public function printCekBarang($id)
    {
        $user = $this->currentUser();
        if (! $user->hasAnyRole(self::CEK_ALLOWED_ROLES)) {
            return redirect('/order')->with('error', 'Akses ditolak: Hanya Admin, PIC dan Purchasing yang dapat mencetak laporan cek kondisi.');
        }

        $order = Order::with([
            'orderer', 'picApproved', 'items',
            'gudangCheckedBy', 'pemesanCheckedBy', 'purchasingCheckedBy',
        ])->findOrFail($id);

        if ($user->hasRole('pic') && ! $user->hasAnyRole(['admin', 'purchase', 'gudang', 'keuangan']) && $order->ordered_by !== $user->id) {
            return redirect('/cek-barang')->with('error', 'Akses ditolak: Anda hanya dapat mencetak order Anda sendiri.');
        }

        if (! in_array($order->status, [Order::STATUS_ARRIVED, Order::STATUS_DONE], true)) {
            return redirect('/cek-barang')->with('error', 'Order ini tidak dalam status siap dicek (Selesai / Barang Sampai).');
        }

        $cekBlocks = Order::CEK_BLOCK_CONFIG;
        $itemUnits = OrderItem::resolveUnitsFor($order->items);

        return view('print.cek_barang', compact('order', 'cekBlocks', 'itemUnits'));
    }

    public function saveCekBarang(Request $request, $id)
    {
        $user = $this->currentUser();
        if ($this->cekRoleBlocksFor($user) === []) {
            return redirect('/order')->with('error', 'Akses ditolak: Hanya Admin, PIC dan Purchasing yang dapat menyimpan hasil cek.');
        }

        $order = Order::with('items')->findOrFail($id);

        if ($user->hasRole('pic') && ! $user->hasAnyRole(['admin', 'purchase', 'gudang', 'keuangan']) && $order->ordered_by !== $user->id) {
            return redirect('/cek-barang')->with('error', 'Akses ditolak: Anda hanya dapat mengecek order Anda sendiri.');
        }

        // Catatan: pemetaan blok per role sudah dihapus — setiap user yang
        // mengakses modul ini boleh mengisi blok mana pun yang belum terisi
        // (cek kondisi butuh 2 orang yang berbeda, bukan role tertentu).
        $blocks = $this->cekRoleBlocksFor($user);
        if ($blocks === []) {
            return redirect('/cek-barang')->with('error', 'Akses ditolak: Anda tidak memiliki akses ke modul cek kondisi.');
        }

        if (! in_array($order->status, [Order::STATUS_ARRIVED, Order::STATUS_DONE], true)) {
            return redirect('/cek-barang')->with('error', 'Order ini tidak dalam status siap dicek (Selesai / Barang Sampai).');
        }

        $blocks = array_values(array_filter(
            $blocks,
            fn (string $block) => ! $order->hasChecked($block)
        ));

        if ($blocks === []) {
            return redirect("/cek-barang/{$order->id}")->with('error', 'Hasil cek kondisi sudah dikonfirmasi dan tidak dapat diubah lagi.');
        }

        // Hanya blok yang dikirim dalam request ini yang divalidasi dan
        // disimpan, sehingga dua orang dapat mengisi bagian mereka secara
        // terpisah (satu blok per kali pengiriman).
        $input = $request->all();
        $blocksToSave = [];
        foreach ($blocks as $block) {
            $cfg = Order::CEK_BLOCK_CONFIG[$block];
            if (array_key_exists($cfg['kondisi'], $input)) {
                $blocksToSave[] = $block;
            }
        }

        if ($blocksToSave === []) {
            return redirect("/cek-barang/{$order->id}")->with('error', 'Tidak ada bagian cek kondisi yang dikirim untuk disimpan.');
        }

        // Validasi hanya blok yang benar-benar diisi request ini
        // (defense-in-depth: field blok lain yang ikut terkirim diabaikan).
        $rules = [];
        $canEditCekDates = in_array('purchasing', $blocksToSave, true)
            && Schema::hasColumn('order_items', 'tanggal_pembelian')
            && Schema::hasColumn('order_items', 'tanggal_datang');
        if ($canEditCekDates) {
            $todayDate = now()->timezone('Asia/Jakarta')->format('Y-m-d');
            $rules['tanggal_pembelian'] = ['nullable', 'array'];
            $rules['tanggal_pembelian.*'] = ['nullable', 'date', 'after_or_equal:'.$todayDate];
            $rules['tanggal_datang'] = ['nullable', 'array'];
            $rules['tanggal_datang.*'] = ['nullable', 'date', 'after_or_equal:'.$todayDate];
        }
        foreach ($blocksToSave as $block) {
            $cfg = Order::CEK_BLOCK_CONFIG[$block];
            $rules[$cfg['kondisi']] = ['required', 'array'];
            $rules[$cfg['kondisi'].'.*'] = $cfg['rules'];
            $rules[$cfg['keterangan']] = ['nullable', 'array'];
            $rules[$cfg['keterangan'].'.*'] = ['nullable', 'string', 'max:1000'];
        }

        try {
            $validated = $request->validate($rules);
        } catch (ValidationException $e) {
            $errorKeys = array_keys($e->errors());
            $hasDateError = collect($errorKeys)->contains(
                fn (string $key) => str_starts_with($key, 'tanggal_pembelian') || str_starts_with($key, 'tanggal_datang')
            );
            $errorMsg = $hasDateError
                ? 'Tanggal pembelian dan tanggal datang tidak boleh sebelum hari ini.'
                : 'Kondisi pengecekan wajib diisi dengan benar untuk semua item.';

            return redirect()->back()->withInput()->with('error', $errorMsg);
        }

        // Kumpulkan dulu seluruh nilai; baru simpan setelah semua item valid
        // (mencegah penyimpanan sebagian bila ada item yang belum diisi).
        $itemUpdates = [];
        foreach ($order->items as $item) {
            $row = [];

            if ($canEditCekDates) {
                if (array_key_exists($item->id, $validated['tanggal_pembelian'] ?? [])) {
                    $row['tanggal_pembelian'] = ($validated['tanggal_pembelian'][$item->id] ?? null) ?: null;
                }
                if (array_key_exists($item->id, $validated['tanggal_datang'] ?? [])) {
                    $row['tanggal_datang'] = ($validated['tanggal_datang'][$item->id] ?? null) ?: null;
                }
            }

            foreach ($blocksToSave as $block) {
                $cfg = Order::CEK_BLOCK_CONFIG[$block];
                $kondisi = trim($validated[$cfg['kondisi']][$item->id] ?? '');
                $keterangan = trim($validated[$cfg['keterangan']][$item->id] ?? '');

                if ($kondisi === '') {
                    return redirect()->back()->withInput()->with('error', "Kondisi item '{$item->item_name}' wajib diisi.");
                }

                $row[$cfg['kondisi']] = $kondisi;
                $row[$cfg['keterangan']] = $keterangan !== '' ? $keterangan : null;
            }

            $itemUpdates[$item->id] = $row;
        }

        $becameFullyChecked = false;
        $alreadyLocked = false;
        DB::transaction(function () use ($order, $itemUpdates, $blocksToSave, &$becameFullyChecked, &$alreadyLocked) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            foreach ($blocksToSave as $block) {
                if ($lockedOrder->hasChecked($block)) {
                    $alreadyLocked = true;

                    return;
                }
            }

            foreach ($itemUpdates as $itemId => $row) {
                OrderItem::whereKey($itemId)->update($row);
            }

            $orderUpdate = [];
            foreach ($blocksToSave as $block) {
                $cfg = Order::CEK_BLOCK_CONFIG[$block];
                $orderUpdate[$cfg['checked_by']] = Auth::id();
                $orderUpdate[$cfg['checked_at']] = now();
            }
            $lockedOrder->update($orderUpdate);

            // Tandai order selesai dicek (dipakai gate Serah Terima) saat kedua pihak lengkap.
            $lockedOrder->refresh();
            if ($lockedOrder->isArrivalFullyChecked() && ! $lockedOrder->arrival_checked_at) {
                $lockedOrder->update([
                    'arrival_checked_by' => Auth::id(),
                    'arrival_checked_at' => now(),
                ]);
                $becameFullyChecked = true;
            }
        });

        if ($alreadyLocked) {
            return redirect("/cek-barang/{$order->id}")->with('error', 'Hasil cek kondisi sudah dikonfirmasi dan tidak dapat diubah lagi.');
        }

        if ($becameFullyChecked) {
            $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Sistem';
            OrderNotification::notifyRolesForOrder($order, ['purchase', 'admin'], [
                'order_id' => $order->id,
                'type' => 'arrival_checked',
                'title' => "Cek Kondisi Lengkap ({$order->no_order})",
                'message' => "Seluruh pengecekan kondisi barang untuk {$order->no_order} telah lengkap dan siap Serah Terima.",
                'url' => "/serah-terima/{$order->id}",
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
                    'type' => 'arrival_checked',
                    'title' => "Cek Kondisi Lengkap ({$order->no_order})",
                    'message' => "Seluruh pengecekan kondisi barang untuk {$order->no_order} telah lengkap dan siap Serah Terima oleh Purchasing.",
                    'url' => "/order/{$order->id}/show",
                    'actor_name' => $actorName,
                ], Auth::id());
            }
        }

        $label = implode(' & ', array_map(fn ($b) => Order::CEK_BLOCK_CONFIG[$b]['label'], $blocksToSave));

        return redirect('/cek-barang')->with('success', "Hasil cek {$label} order {$order->no_order} berhasil disimpan.");
    }

    public function create(Request $request)
    {
        if (! $this->currentUser()->can('create', Order::class)) {
            return redirect('/order')->with('error', 'Akses ditolak: Hanya PIC yang dapat menambah order barang.');
        }

        $orderNumberPreviews = [];
        foreach ([...Order::PROJECT_TYPES, Order::PROJECT_TYPE_OTHER] as $type) {
            $orderNumberPreviews[$type] = $this->generateUniqueOrderNumber($type, false);
        }
        $newOrderNumber = 'Otomatis sesuai jenis project';
        $picUsers = $this->picUsers();
        $projectNames = $this->projectNameOptions();
        $prefillProjectType = trim((string) $request->query('project_type', ''));
        $prefillProjectName = trim((string) $request->query('project_name', ''));

        return view('orderbarang.create', compact(
            'newOrderNumber',
            'orderNumberPreviews',
            'picUsers',
            'projectNames',
            'prefillProjectType',
            'prefillProjectName',
        ));
    }

    public function edit($id)
    {
        $user = $this->currentUser();

        // itemHistories dimuat sekali lalu di-hydrate ke tiap item agar riwayat gudang
        // tetap tampil di card detail item tanpa query duplikat ke order_item_histories.
        $order = Order::with(['items', 'itemHistories.user', 'itemRejections', 'orderer'])->findOrFail($id);

        if (! $user->can('update', $order)) {
            if ($user->hasRole('pic') && ! $user->hasAnyRole(['admin', 'purchase']) && $order->ordered_by !== $user->id) {
                return redirect('/order')->with('error', 'Akses ditolak: Anda hanya dapat mengedit order Anda sendiri.');
            }

            if ($user->hasRole('pic') && ! $user->hasAnyRole(['admin', 'purchase']) && ! in_array($order->status, Order::PIC_EDITABLE_STATUSES, true)) {
                return redirect('/order')->with('error', 'Order yang sudah dikirim atau disetujui role lain tidak dapat diedit lagi.');
            }

            if ($user->hasRole('purchase')) {
                $msg = ! $user->matchesBranch($order->branch())
                    ? "Akses ditolak: Order tujuan {$order->branchLabel()} hanya dapat diedit oleh Purchasing cabang {$order->branchLabel()}."
                    : 'Akses ditolak: Order hanya dapat diedit oleh Purchasing saat status Menunggu Purchasing sebelum disetujui.';

                return redirect('/order')->with('error', $msg);
            }

            if (! in_array($order->status, Order::EDITABLE_STATUSES, true)) {
                return redirect('/order')->with('error', 'Order berstatus '.$order->status.' tidak dapat diedit.');
            }

            return redirect('/order')->with('error', 'Akses ditolak: Hanya PIC pembuat order, Purchasing, dan Admin yang dapat mengedit order barang.');
        }

        $order->hydrateItemHistories();
        $picUsers = $this->picUsers();
        $projectNames = $this->projectNameOptions();

        return view('orderbarang.create', compact('order', 'picUsers', 'projectNames'));
    }

    public function show($id)
    {
        $user = $this->currentUser();

        // Pakai aturan visibilitas yang sama dengan daftar order, supaya role
        // seperti Gudang/Purchasing tidak bisa membuka order Draft via URL.
        $order = Order::query()
            ->visibleTo($user)
            ->with(['items', 'itemRejections', 'itemHistories.user', 'picApproved', 'orderer'])
            ->find($id);

        if (! $order) {
            return redirect('/order')->with('error', 'Akses ditolak: Anda tidak memiliki akses ke order ini.');
        }

        $order->hydrateItemHistories();
        $isView = true;
        $this->markChangesSeen($order);
        OrderNotification::markOrderReadForUser($order->id, Auth::id());
        $canEditView = $user->can('update', $order);
        $picUsers = collect();
        $projectNames = collect();

        return view('orderbarang.create', compact('order', 'isView', 'canEditView', 'picUsers', 'projectNames'));
    }

    public function printOrder($id)
    {
        $user = $this->currentUser();

        $order = Order::query()
            ->visibleTo($user)
            ->with(['items', 'orderer', 'picApproved', 'gudangCheckedBy', 'statusHistories.changer'])
            ->find($id);

        if (! $order) {
            return redirect('/order')->with('error', 'Akses ditolak: Anda tidak memiliki akses ke order ini.');
        }

        $itemUnits = OrderItem::resolveUnitsFor($order->items);

        return view('print.order', compact('order', 'itemUnits'));
    }

    public function store(StoreOrderRequest $request)
    {
        if (! $this->currentUser()->can('create', Order::class)) {
            return redirect('/order')->with('error', 'Akses ditolak: Hanya PIC yang dapat menambah order barang.');
        }

        $validated = $request->validated();
        $itemsData = $this->parseItemsData($request);

        $action = $request->input('action') === 'draft' ? 'draft' : 'submit';

        if (count($itemsData) === 0) {
            return redirect()->back()->withInput()->with('error', 'Tambahkan minimal satu item.');
        }

        $grandTotal = array_sum(array_column($itemsData, 'total'));
        $projectType = $this->resolveProjectType($validated);
        $attachments = $this->storeAttachments($request);

        try {
            $order = DB::transaction(function () use ($validated, $itemsData, $grandTotal, $action, $projectType, $attachments) {
                // Nomor order selalu dibuat server-side (input client tidak dipercaya)
                // dan dibuat di dalam transaksi agar tidak bentrok saat dua user submit bersamaan.
                $order = Order::create([
                    'no_order' => $this->generateUniqueOrderNumber($projectType),
                    'tanggal_order' => ($validated['tanggal_order'] ?? null) ?: date('Y-m-d'),
                    'project_type' => $projectType,
                    'project_name' => trim($validated['project_name']) ?: '-',
                    'request_date' => $validated['request_date'],
                    'deliver_date' => $validated['deliver_date'] ?? null,
                    'deliver_to' => $validated['deliver_to'] ?? null,
                    'address' => $validated['address'] ?? null,
                    'ordered_by' => Auth::id(),
                    'pic_approved' => $validated['pic_approved'] ?? null,
                    'status' => $action === 'draft' ? Order::STATUS_DRAFT : Order::STATUS_WAITING_PIC_APPROVAL,
                    'attachments' => $attachments,
                    'is_gudang_approved' => 0,
                    'grand_total' => $grandTotal,
                ]);

                foreach ($itemsData as $item) {
                    // Supplier bisa berupa nama toko (dibuat/diambil dari master)
                    // atau tautan, mis. link Tokopedia/Shopee (disimpan apa adanya).
                    [$supplierName, $supplier] = $this->resolveSupplierForItem($item['supplier'] ?? null);
                    OrderItem::create([
                        'order_id' => $order->id,
                        'section' => 'A',
                        'item_name' => $item['item_name'],
                        'supplier' => $supplierName,
                        'supplier_id' => $supplier?->id,
                        'inventory_warehouse_id' => $item['inventory_warehouse_id'] ?? null,
                        'spesifikasi' => $item['spesifikasi'] ?? null,
                        'price' => (float) $item['price'],
                        'qty' => (int) $item['qty'],
                        'unit' => $item['unit'] ?? null,
                        'total' => (float) $item['total'],
                    ]);
                }

                OrderStatusHistory::create([
                    'order_id' => $order->id,
                    'status' => $order->status,
                    'changed_by' => Auth::id(),
                    'note' => 'Order dibuat',
                ]);

                return $order;
            });
        } catch (\Throwable $e) {
            // Jangan tinggalkan file yatim bila penyimpanan DB gagal.
            foreach ($attachments as $entry) {
                $path = Order::attachmentPath($entry);
                if ($path !== '') {
                    Storage::disk('public')->delete($path);
                }
            }

            throw $e;
        }

        CustomItem::recordManyIfNotInInventory($itemsData, Auth::id());

        if ($order->status === Order::STATUS_WAITING_PIC_APPROVAL && $order->pic_approved) {
            $actorName = $this->currentUser()->full_name ?? $this->currentUser()->name ?? 'Pemesan';
            $picApproved = User::find($order->pic_approved);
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
        }

        return redirect('/order')->with('success', "Order {$order->no_order} berhasil ditambahkan");
    }

    public function update(UpdateOrderRequest $request, $id)
    {
        $user = $this->currentUser();
        $order = Order::findOrFail($id);

        if (! $user->can('update', $order)) {
            if ($user->hasRole('pic') && ! $user->hasAnyRole(['admin', 'purchase']) && $order->ordered_by !== $user->id) {
                return redirect('/order')->with('error', 'Akses ditolak: Anda hanya dapat mengubah order Anda sendiri.');
            }

            if ($user->hasRole('pic') && ! $user->hasAnyRole(['admin', 'purchase']) && ! in_array($order->status, Order::PIC_EDITABLE_STATUSES, true)) {
                return redirect('/order')->with('error', 'Order yang sudah dikirim atau disetujui role lain tidak dapat diedit lagi.');
            }

            if ($user->hasRole('purchase')) {
                $msg = ! $user->matchesBranch($order->branch())
                    ? "Akses ditolak: Order tujuan {$order->branchLabel()} hanya dapat diedit oleh Purchasing cabang {$order->branchLabel()}."
                    : 'Akses ditolak: Order hanya dapat diedit oleh Purchasing saat status Menunggu Purchasing sebelum disetujui.';

                return redirect('/order')->with('error', $msg);
            }

            if (! in_array($order->status, Order::EDITABLE_STATUSES, true)) {
                return redirect('/order')->with('error', 'Order berstatus '.$order->status.' tidak dapat diedit.');
            }

            return redirect('/order')->with('error', 'Akses ditolak: Hanya PIC pembuat order, Purchasing, dan Admin yang dapat mengedit order barang.');
        }

        $validated = $request->validated();
        $itemsData = $this->parseItemsData($request);

        $action = $request->input('action') === 'draft' ? 'draft' : 'submit';

        if (count($itemsData) === 0) {
            return redirect()->back()->withInput()->with('error', 'Tambahkan minimal satu item.');
        }

        $grandTotal = array_sum(array_column($itemsData, 'total'));
        $projectType = $this->resolveProjectType($validated);
        $previousStatus = $order->status;

        $keepPurchasingStage = $user->hasRole('purchase') && $previousStatus === Order::STATUS_WAITING_PURCHASING;

        if ($keepPurchasingStage) {
            $targetStatus = Order::STATUS_WAITING_PURCHASING;
        } else {
            $targetStatus = $action === 'submit' ? Order::STATUS_WAITING_PIC_APPROVAL : Order::STATUS_DRAFT;
        }

        $existingAttachments = $order->attachments ?? [];
        $removeSet = array_flip(array_map('strval', (array) $request->input('remove_attachments', [])));
        $keptAttachments = [];
        $removedPaths = [];

        foreach ($existingAttachments as $entry) {
            $path = Order::attachmentPath($entry);
            if ($path !== '' && isset($removeSet[$path])) {
                $removedPaths[] = $path;
            } else {
                $keptAttachments[] = $entry;
            }
        }

        $newAttachments = $this->storeAttachments($request);
        $attachments = array_values(array_merge($keptAttachments, $newAttachments));

        try {
            DB::transaction(function () use ($order, $validated, $itemsData, $grandTotal, $attachments, $action, $projectType, $targetStatus, $previousStatus, $user, $keepPurchasingStage) {
                $existingItems = $order->items()->get();
                $existingById = $existingItems->keyBy('id');
                $existingByIndex = $existingItems->values();
                $keptItemIds = [];

                $editorRole = $user->hasRole('admin')
                    ? 'admin'
                    : ($keepPurchasingStage || $user->hasRole('purchase')
                        ? 'purchase'
                        : ($user->hasRole('gudang') ? 'gudang' : 'pic'));
                $roleAction = match ($editorRole) {
                    'purchase' => 'edit_purchasing',
                    'gudang' => 'edit_gudang',
                    'pic' => 'edit_pic',
                    default => 'edit_admin',
                };
                $roleLabel = match ($editorRole) {
                    'purchase' => 'Purchasing',
                    'gudang' => 'Gudang',
                    'pic' => 'PIC',
                    default => 'Admin',
                };
                $editorName = $user->full_name ?? $user->name ?? $roleLabel;

                foreach ($itemsData as $idx => $item) {
                    // Supplier bisa berupa nama toko (dibuat/diambil dari master)
                    // atau tautan, mis. link Tokopedia/Shopee (disimpan apa adanya).
                    [$supplierName, $supplier] = $this->resolveSupplierForItem($item['supplier'] ?? null);
                    // Harga deal bukan field form order. Hanya Purchasing yang boleh
                    // menetapkannya lewat rute harga-deal; nilai lama dipertahankan.
                    $hargaDeal = null;
                    $totalDeal = null;

                    // Cocokkan item lama berdasarkan ID (atau posisi urutan bila ID tidak dikirim)
                    // agar riwayat item (order_item_histories) tetap terhubung ke item yang sama.
                    $matchedItem = null;
                    if (! empty($item['id']) && $existingById->has((int) $item['id'])) {
                        $matchedItem = $existingById->get((int) $item['id']);
                    } elseif (empty($item['id']) && isset($existingByIndex[$idx]) && ! in_array($existingByIndex[$idx]->id, $keptItemIds, true)) {
                        $matchedItem = $existingByIndex[$idx];
                    }

                    if ($matchedItem) {
                        $keptItemIds[] = $matchedItem->id;
                        $oldQty = (int) $matchedItem->qty;
                        $newQty = (int) $item['qty'];
                        $oldPrice = (float) $matchedItem->price;
                        $newPrice = (float) $item['price'];
                        $oldTotal = (float) $matchedItem->total;
                        $newTotal = (float) $item['total'];
                        $oldName = trim((string) $matchedItem->item_name);
                        $newName = trim((string) $item['item_name']);
                        $normalizeText = static fn (?string $v): string => trim(str_replace(["\r\n", "\r"], "\n", (string) $v));
                        $oldSpec = $normalizeText($matchedItem->spesifikasi);
                        $newSpec = $normalizeText($item['spesifikasi'] ?? '');
                        $oldSup = $normalizeText($matchedItem->supplier);
                        $newSup = $normalizeText($supplierName);

                        $changes = [];
                        if ($oldName !== $newName) {
                            $changes[] = "Item: {$oldName} ➔ {$newName}";
                        }
                        if ($oldQty !== $newQty) {
                            $changes[] = "QTY: {$oldQty} ➔ {$newQty} unit";
                        }
                        if (abs($oldPrice - $newPrice) >= 0.01) {
                            $changes[] = 'Est. Harga: Rp '.number_format($oldPrice, 0, ',', '.').' ➔ Rp '.number_format($newPrice, 0, ',', '.');
                        }
                        if ($oldSup !== $newSup) {
                            $changes[] = 'Supplier diubah';
                        }
                        if ($oldSpec !== $newSpec) {
                            $changes[] = 'Spesifikasi diubah';
                        }

                        $matchedItem->update([
                            'section' => 'A',
                            'item_name' => $item['item_name'],
                            'supplier' => $supplierName,
                            'supplier_id' => $supplier?->id,
                            'inventory_warehouse_id' => ! empty($item['_has_inventory_warehouse_id'])
                                ? $item['inventory_warehouse_id']
                                : $matchedItem->inventory_warehouse_id,
                            'spesifikasi' => $item['spesifikasi'] ?? null,
                            'price' => $newPrice,
                            'harga_deal' => $hargaDeal ?? $matchedItem->harga_deal,
                            'qty' => $newQty,
                            'unit' => ! empty($item['_has_unit'])
                                ? $item['unit']
                                : $matchedItem->unit,
                            'total' => $newTotal,
                            'total_deal' => $totalDeal ?? ($matchedItem->harga_deal !== null ? (float) $matchedItem->harga_deal * $newQty : null),
                        ]);

                        if (! empty($changes)) {
                            OrderItemHistory::create([
                                'order_id' => $order->id,
                                'order_item_id' => $matchedItem->id,
                                'user_id' => Auth::id(),
                                'user_name' => $editorName,
                                'item_name' => $matchedItem->item_name,
                                'action' => $roleAction,
                                'old_qty' => $oldQty,
                                'new_qty' => $newQty,
                                'stok_gudang' => (int) ($matchedItem->stok_gudang ?? 0),
                                'old_price' => $oldPrice,
                                'new_price' => $newPrice,
                                'old_total' => $oldTotal,
                                'new_total' => $newTotal,
                                'note' => "Diedit oleh {$roleLabel}: ".implode(', ', $changes),
                            ]);
                        }
                    } else {
                        $createdItem = OrderItem::create([
                            'order_id' => $order->id,
                            'section' => 'A',
                            'item_name' => $item['item_name'],
                            'supplier' => $supplierName,
                            'supplier_id' => $supplier?->id,
                            'inventory_warehouse_id' => $item['inventory_warehouse_id'] ?? null,
                            'spesifikasi' => $item['spesifikasi'] ?? null,
                            'price' => (float) $item['price'],
                            'harga_deal' => $hargaDeal,
                            'qty' => (int) $item['qty'],
                            'unit' => $item['unit'] ?? null,
                            'total' => (float) $item['total'],
                            'total_deal' => $totalDeal,
                        ]);
                        $keptItemIds[] = $createdItem->id;
                    }
                }

                // Hapus hanya item yang benar-benar dihapus oleh user
                $order->items()->whereNotIn('id', $keptItemIds)->delete();

                // Hitung ulang dari data item yang tersimpan (bukan dari payload form)
                // agar edit order tidak bisa menimpa harga deal milik Purchasing.
                $dealQuery = OrderItem::where('order_id', $order->id)->whereNotNull('total_deal');
                $hasDeal = (clone $dealQuery)->exists();
                $grandTotalDeal = $hasDeal ? $dealQuery->sum('total_deal') : null;

                $orderPayload = [
                    'tanggal_order' => ($validated['tanggal_order'] ?? null) ?: date('Y-m-d'),
                    'project_type' => $projectType,
                    'project_name' => trim($validated['project_name']) ?: '-',
                    'request_date' => $validated['request_date'],
                    'deliver_date' => $validated['deliver_date'] ?? null,
                    'deliver_to' => $validated['deliver_to'] ?? null,
                    'address' => $validated['address'] ?? null,
                    'pic_approved' => $validated['pic_approved'] ?? null,
                    'attachments' => $attachments,
                    'grand_total' => $grandTotal,
                    'grand_total_deal' => $grandTotalDeal,
                    'status' => $targetStatus,
                ];

                if (! $keepPurchasingStage) {
                    $orderPayload += [
                        'is_gudang_approved' => 0,
                        'gudang_approval_note' => null,
                        'gudang_approved_by' => null,
                        'gudang_approved_at' => null,
                        'is_purchasing_approved' => 0,
                        'purchasing_note' => null,
                        'is_finance_approved' => 0,
                        'finance_note' => null,
                    ];
                }

                $order->update($orderPayload);

                if ($keepPurchasingStage) {
                    OrderStatusHistory::create([
                        'order_id' => $order->id,
                        'status' => $targetStatus,
                        'changed_by' => Auth::id(),
                        'note' => 'Order diperbarui oleh Purchasing',
                    ]);
                } else {

                    // Order dikirim ulang ke Gudang: penyesuaian lama tidak boleh
                    // terbawa, kalau tidak finishGudang bisa lolos tanpa cek ulang item.
                    OrderItem::where('order_id', $order->id)->update([
                        'is_gudang_approved' => 0,
                        'gudang_approval_note' => null,
                        'gudang_approved_by' => null,
                        'gudang_approved_at' => null,
                        'original_qty' => DB::raw('qty'),
                        'stok_gudang' => 0,
                    ]);

                    if ($action === 'submit' || $targetStatus === Order::STATUS_WAITING_PURCHASING) {
                        OrderStatusHistory::create([
                            'order_id' => $order->id,
                            'status' => $targetStatus,
                            'changed_by' => Auth::id(),
                            'note' => $previousStatus === Order::STATUS_REJECTED
                                ? 'Order diedit setelah ditolak & dikirim ulang ke Purchasing'
                                : 'Order diubah & dikirim ulang ke Purchasing',
                        ]);
                    } elseif ($previousStatus !== $targetStatus) {
                        OrderStatusHistory::create([
                            'order_id' => $order->id,
                            'status' => $targetStatus,
                            'changed_by' => Auth::id(),
                            'note' => $previousStatus === Order::STATUS_REJECTED
                                ? 'Order diedit setelah ditolak, status dikembalikan ke Draft'
                                : 'Order diubah & status dikembalikan ke Draft',
                        ]);
                    }
                }
            });
        } catch (\Throwable $e) {
            // Jangan tinggalkan file baru yang yatim bila update DB gagal.
            foreach ($newAttachments as $entry) {
                $path = Order::attachmentPath($entry);
                if ($path !== '') {
                    Storage::disk('public')->delete($path);
                }
            }

            throw $e;
        }

        // File lama baru dihapus setelah transaksi sukses.
        foreach ($removedPaths as $path) {
            Storage::disk('public')->delete($path);
        }

        CustomItem::recordManyIfNotInInventory($itemsData, Auth::id());

        if ($targetStatus === Order::STATUS_WAITING_PIC_APPROVAL && ! $keepPurchasingStage && $order->pic_approved) {
            $actorName = $user->full_name ?? $user->name ?? 'Pemesan';
            $picApproved = User::find($order->pic_approved);
            if ($picApproved) {
                OrderNotification::notifyUsers([$picApproved->id], [
                    'order_id' => $order->id,
                    'type' => 'waiting_pic_approval',
                    'title' => "Order Diperbarui {$order->no_order}",
                    'message' => "{$actorName} memperbarui order {$order->no_order} dan mengirimkannya untuk disetujui oleh PIC Approval ({$picApproved->full_name}).",
                    'url' => "/order/{$order->id}/show",
                    'actor_name' => $actorName,
                ]);
            }
        } elseif ($keepPurchasingStage) {
            $actorName = $user->full_name ?? $user->name ?? 'Purchasing';
            OrderNotification::notifyOrderOwner($order, [
                'order_id' => $order->id,
                'type' => 'purchasing_edited',
                'title' => "Order Diedit Purchasing ({$order->no_order})",
                'message' => "{$actorName} memperbarui order {$order->no_order}.",
                'url' => "/order/{$order->id}/show",
                'actor_name' => $actorName,
            ], Auth::id());
        }

        return redirect("/order/{$order->id}/show")->with('success', 'Order berhasil diupdate');
    }

    public function destroy($id)
    {
        $order = Order::findOrFail($id);
        if (! $this->currentUser()->can('delete', $order)) {
            abort(403, 'Akses ditolak: Anda tidak memiliki izin untuk menghapus order ini.');
        }
        $attachments = $order->attachments ?? [];

        OrderNotification::where('order_id', $order->id)->delete();
        $order->delete();

        // Hapus file setelah row order benar-benar terhapus.
        foreach ($attachments as $entry) {
            $path = Order::attachmentPath($entry);
            if ($path !== '') {
                Storage::disk('public')->delete($path);
            }
        }

        return redirect('/order')->with('success', 'Order berhasil dihapus');
    }

    /**
     * Jenis project "Lainnya" disimpan sebagai nilai yang diketik user, sehingga
     * jenis bebas tersebut otomatis menjadi tab tersendiri di halaman /order.
     */
    private function resolveProjectType(array $validated): string
    {
        $type = $validated['project_type'];

        if ($type !== Order::PROJECT_TYPE_OTHER) {
            return $type;
        }

        $custom = trim((string) ($validated['project_type_other'] ?? ''));

        return $custom !== '' ? $custom : $type;
    }

    private function generateUniqueOrderNumber(?string $projectType = null, bool $forUpdate = true): string
    {
        $code = Order::projectTypeCode($projectType);
        $prefix = "ORD-{$code}-".date('Y').'-';
        $query = Order::where('no_order', 'like', $prefix.'%');
        if ($forUpdate) {
            $query->lockForUpdate();
        }
        $lastOrder = $query
            ->orderByDesc('no_order')
            ->value('no_order');

        $next = 1;
        if ($lastOrder) {
            $next = ((int) substr($lastOrder, strlen($prefix))) + 1;
        }

        return $prefix.str_pad($next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<int, string>
     */
    private function cekRoleBlocksFor(User $user, ?Order $order = null): array
    {
        if (! $user->hasAnyRole(self::CEK_EDIT_ROLES)) {
            return [];
        }

        $blocks = array_keys(Order::CEK_BLOCK_CONFIG);

        if ($order === null) {
            return $blocks;
        }

        // Blok yang sudah dikonfirmasi siapa saja terkunci untuk semua orang.
        return array_values(array_filter(
            $blocks,
            fn (string $block) => ! $order->hasChecked($block)
        ));
    }

    private function picUsers()
    {
        $users = Cache::remember(User::PIC_DROPDOWN_CACHE_KEY, 3600, function () {
            return User::withoutRole('admin')->orderBy('full_name')->get(['id', 'id_number', 'full_name', 'position_name']);
        });

        $first = $users instanceof Collection ? $users->first() : null;
        if ($first === null || ! $first instanceof User) {
            $users = User::withoutRole('admin')->orderBy('full_name')->get(['id', 'id_number', 'full_name', 'position_name']);
        }

        return $users;
    }

    /**
     * Nama project yang bertipe "Project" (dipakai sebagai pilihan dropdown
     * "Nama Project" saat jenis project = Maintenance).
     *
     * @return Collection<int, string>
     */
    private function projectNameOptions()
    {
        return Order::query()
            ->where('project_type', 'Project')
            ->whereNotNull('project_name')
            ->where('project_name', '!=', '')
            ->distinct()
            ->orderBy('project_name')
            ->pluck('project_name');
    }

    private array $resolvedSuppliers = [];

    /**
     * Pisahkan input supplier: nama toko akan di-resolve ke master supplier,
     * sedangkan tautan (link Tokopedia/Shopee, dsb.) disimpan apa adanya tanpa
     * membuat data master supplier baru yang tidak valid.
     *
     * @return array{0: ?string, 1: ?Supplier}
     */
    private function resolveSupplierForItem(?string $input): array
    {
        $value = trim((string) $input);
        if ($value === '') {
            return [null, null];
        }

        // Teks yang berisi tautan (atau terlalu panjang / multi-baris) disimpan
        // apa adanya, tidak dijadikan master Supplier.
        if (OrderItem::containsSupplierLink($value) || mb_strlen($value) > 255 || str_contains($value, "\n")) {
            return [$value, null];
        }

        $supplier = $this->resolveSupplier($value);

        return [$supplier?->nama_supplier ?? $value, $supplier];
    }

    private function resolveSupplier(?string $name): ?Supplier
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        $key = mb_strtolower($name);
        if (isset($this->resolvedSuppliers[$key])) {
            return $this->resolvedSuppliers[$key];
        }

        return $this->resolvedSuppliers[$key] = Supplier::findOrCreateByName($name);
    }

    private function parseItemsData(Request $request): array
    {
        $itemsData = $request->input('items_data', []);

        // Dukung dua bentuk input: array (hasil prepareForValidation) atau JSON string.
        if (is_string($itemsData)) {
            $itemsData = json_decode($itemsData, true);
        }

        if (! is_array($itemsData)) {
            $itemsData = [];
        }

        return array_values(array_filter(array_map(function ($item) {
            if (! is_array($item) || ! isset($item['item_name'], $item['price'], $item['qty'])) {
                return null;
            }
            $price = (float) $item['price'];
            $qty = (int) $item['qty'];
            if ($price < 0 || $price > 9999999999999.99 || $qty <= 0 || $qty > 100000) {
                return null;
            }
            $item['item_name'] = Str::limit((string) $item['item_name'], 255, '');
            $item['spesifikasi'] = isset($item['spesifikasi']) ? Str::limit((string) $item['spesifikasi'], 1000, '') : null;
            $item['supplier'] = isset($item['supplier']) ? Str::limit((string) $item['supplier'], 1000, '') : null;
            $wh = isset($item['inventory_warehouse_id']) ? mb_strtolower(trim((string) $item['inventory_warehouse_id'])) : '';
            $item['_has_inventory_warehouse_id'] = array_key_exists('inventory_warehouse_id', $item);
            $item['inventory_warehouse_id'] = $wh !== '' ? Str::limit($wh, 50, '') : null;
            $rawUnit = isset($item['unit']) ? trim((string) $item['unit']) : '';
            $item['_has_unit'] = array_key_exists('unit', $item);
            $item['unit'] = $rawUnit !== '' ? Str::limit($rawUnit, 50, '') : null;
            $item['id'] = isset($item['id']) && is_numeric($item['id']) ? (int) $item['id'] : null;
            // Harga deal hanya diisi via rute Purchasing, bukan lewat form order.
            unset($item['harga_deal']);
            $item['price'] = $price;
            $item['qty'] = $qty;
            $item['total'] = round($price * $qty, 2);

            return $item;
        }, $itemsData)));
    }

    private function storeAttachments(Request $request): array
    {
        $entries = [];
        if ($request->hasFile('attachment')) {
            foreach ($request->file('attachment') as $file) {
                if ($file && $file->isValid()) {
                    $ext = strtolower($file->getClientOriginalExtension());
                    $path = $file->storeAs('attachments', Str::random(20).($ext ? '.'.$ext : ''), 'public');
                    if ($path) {
                        $originalName = Str::limit(basename($file->getClientOriginalName()), 255, '') ?: basename($path);
                        $entries[] = [
                            'path' => $path,
                            'name' => $originalName,
                        ];
                    }
                }
            }
        }

        return $entries;
    }
}
