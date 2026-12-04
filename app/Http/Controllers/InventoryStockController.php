<?php

namespace App\Http\Controllers;

use App\Models\CustomItem;
use App\Services\InventoryStockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class InventoryStockController extends Controller
{
    /**
     * Cek stok barang di aplikasi inventory berdasarkan nama.
     * GET /inventory/stock?name=Kabel%20NYAF&fresh=1
     */
    public function show(Request $request, InventoryStockService $inventory): JsonResponse
    {
        if (! $this->currentUser()?->hasAnyRole(['admin', 'purchase'])) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $name = (string) $request->query('name', '');
        $fresh = $request->boolean('fresh');
        $warehouse = trim((string) $request->query('warehouse', ''));

        $item = $inventory->findByName($name, $fresh, $warehouse !== '' ? $warehouse : null);
        $suggestions = ($item === null && $inventory->enabled() && ! $inventory->lastQueryFailed() && trim($name) !== '')
            ? $inventory->search($name, 6, false)
            : [];

        return response()->json([
            'enabled' => $inventory->enabled(),
            'found' => $item !== null,
            'unreachable' => $inventory->lastQueryFailed(),
            'item' => $item,
            'suggestions' => $suggestions,
        ]);
    }

    /**
     * Pencarian katalog barang (gabungan DB inventory + barang manual `custom_items`)
     * untuk autocomplete di form Tambah Item.
     * GET /inventory/catalog?q=kabel
     */
    public function catalog(Request $request, InventoryStockService $inventory): JsonResponse
    {
        if (! $this->currentUser()?->hasAnyRole(['admin', 'pic', 'gudang', 'purchase'])) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $q = (string) $request->query('q', '');
        $fresh = $request->boolean('fresh', true);
        $invItems = array_map(
            fn (array $item) => array_merge($item, ['source' => 'inventory']),
            $inventory->search($q, 20, $fresh)
        );

        $excludeNorms = array_values(array_unique(array_map(
            fn (array $item) => CustomItem::normalizeName($item['name'] ?? ''),
            $invItems
        )));

        $remaining = max(0, 20 - count($invItems));
        $customItems = $remaining > 0 ? CustomItem::search($q, $remaining, $excludeNorms) : [];

        return response()->json([
            'enabled' => $inventory->enabled(),
            'unreachable' => $inventory->lastQueryFailed(),
            'items' => array_slice([...$invItems, ...$customItems], 0, 20),
        ]);
    }
}
