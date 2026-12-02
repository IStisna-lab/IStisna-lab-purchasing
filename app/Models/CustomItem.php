<?php

namespace App\Models;

use App\Services\InventoryStockService;
use Illuminate\Database\Eloquent\Model;

class CustomItem extends Model
{
    protected $fillable = [
        'name',
        'normalized_name',
        'last_price',
        'last_supplier',
        'last_spesifikasi',
        'category_name',
        'warehouse_id',
        'warehouse_name',
        'usage_count',
        'created_by',
    ];

    protected $casts = [
        'last_price' => 'float',
        'usage_count' => 'integer',
    ];

    public static function normalizeName(?string $name): string
    {
        $name = (string) $name;
        $name = str_replace(["\u{00A0}", "\u{200B}"], ' ', $name);
        $name = mb_strtolower(trim($name));
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;

        return $name;
    }

    /**
     * Simpan item ketikan manual ke `custom_items` bila belum terdaftar di database inventory.
     */
    public static function recordIfNotInInventory(
        ?string $name,
        ?float $price = null,
        ?string $supplier = null,
        ?string $spesifikasi = null,
        ?string $userId = null,
        ?InventoryStockService $inventory = null
    ): void {
        $trimmedName = trim((string) $name);
        $normalized = self::normalizeName($trimmedName);
        if ($normalized === '') {
            return;
        }

        $inventory ??= app(InventoryStockService::class);
        if ($inventory->enabled()) {
            $found = $inventory->findByName($trimmedName);
            if ($found !== null || $inventory->lastQueryFailed()) {
                return;
            }
        }

        $existing = self::where('normalized_name', $normalized)->first();
        $cleanSupplier = trim((string) $supplier);
        $cleanSpec = trim((string) $spesifikasi);

        if ($existing) {
            $updates = [
                'usage_count' => $existing->usage_count + 1,
            ];
            if ($price !== null) {
                $updates['last_price'] = $price;
            }
            if ($cleanSupplier !== '') {
                $updates['last_supplier'] = $cleanSupplier;
            }
            if ($cleanSpec !== '') {
                $updates['last_spesifikasi'] = $cleanSpec;
            }
            $existing->update($updates);

            return;
        }

        self::create([
            'name' => $trimmedName,
            'normalized_name' => $normalized,
            'last_price' => $price,
            'last_supplier' => $cleanSupplier !== '' ? $cleanSupplier : null,
            'last_spesifikasi' => $cleanSpec !== '' ? $cleanSpec : null,
            'usage_count' => 1,
            'created_by' => $userId,
        ]);
    }

    /**
     * Simpan sekumpulan item ketikan manual secara batch ke `custom_items`
     * bila belum terdaftar di database inventory (menggantikan query per item).
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public static function recordManyIfNotInInventory(
        array $items,
        ?string $userId = null,
        ?InventoryStockService $inventory = null
    ): void {
        $candidates = [];
        foreach ($items as $item) {
            $trimmedName = trim((string) ($item['item_name'] ?? ''));
            $normalized = self::normalizeName($trimmedName);
            if ($normalized === '') {
                continue;
            }

            $price = isset($item['price']) ? (float) $item['price'] : null;
            $cleanSupplier = trim((string) ($item['supplier'] ?? ''));
            $cleanSpec = trim((string) ($item['spesifikasi'] ?? ''));

            if (! isset($candidates[$normalized])) {
                $candidates[$normalized] = [
                    'name' => $trimmedName,
                    'price' => $price,
                    'supplier' => $cleanSupplier,
                    'spesifikasi' => $cleanSpec,
                    'count' => 1,
                ];
            } else {
                $candidates[$normalized]['count']++;
                if ($price !== null) {
                    $candidates[$normalized]['price'] = $price;
                }
                if ($cleanSupplier !== '') {
                    $candidates[$normalized]['supplier'] = $cleanSupplier;
                }
                if ($cleanSpec !== '') {
                    $candidates[$normalized]['spesifikasi'] = $cleanSpec;
                }
            }
        }

        if ($candidates === []) {
            return;
        }

        $inventory ??= app(InventoryStockService::class);
        if ($inventory->enabled()) {
            foreach ($candidates as $normalized => $entry) {
                $found = $inventory->findByName($entry['name']);
                if ($inventory->lastQueryFailed()) {
                    return;
                }
                if ($found !== null) {
                    unset($candidates[$normalized]);
                }
            }
        }

        if ($candidates === []) {
            return;
        }

        $existing = self::whereIn('normalized_name', array_keys($candidates))
            ->get()
            ->keyBy('normalized_name');

        $toInsert = [];
        $now = now();

        foreach ($candidates as $normalized => $entry) {
            $row = $existing->get($normalized);
            if ($row) {
                $updates = [
                    'usage_count' => $row->usage_count + $entry['count'],
                ];
                if ($entry['price'] !== null) {
                    $updates['last_price'] = $entry['price'];
                }
                if ($entry['supplier'] !== '') {
                    $updates['last_supplier'] = $entry['supplier'];
                }
                if ($entry['spesifikasi'] !== '') {
                    $updates['last_spesifikasi'] = $entry['spesifikasi'];
                }
                $row->update($updates);
            } else {
                $toInsert[] = [
                    'name' => $entry['name'],
                    'normalized_name' => $normalized,
                    'last_price' => $entry['price'],
                    'last_supplier' => $entry['supplier'] !== '' ? $entry['supplier'] : null,
                    'last_spesifikasi' => $entry['spesifikasi'] !== '' ? $entry['spesifikasi'] : null,
                    'usage_count' => $entry['count'],
                    'created_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if ($toInsert !== []) {
            self::insertOrIgnore($toInsert);
        }
    }

    /**
     * Catat tujuan gudang & kategori barang pada custom_items setelah Serah Terima,
     * sehingga di order berikutnya barang menampilkan jenis & gudang tujuannya.
     *
     * @param  array<int|string, array<string, mixed>>  $itemMeta
     * @param  array<string, string>  $categories
     */
    public static function recordHandoverDestination(
        Order $order,
        string $warehouseId,
        string $warehouseName,
        array $itemMeta = [],
        array $categories = []
    ): void {
        $order->loadMissing('items');
        $defaultCategoryId = (string) config('inventory.default_category_id', 'CAT-03');
        $defaultCategoryName = $categories[$defaultCategoryId] ?? null;

        foreach ($order->items as $item) {
            if ($item->isRejectedInArrivalCheck()) {
                continue;
            }

            $normalized = self::normalizeName($item->item_name);
            if ($normalized === '') {
                continue;
            }

            $customItem = self::where('normalized_name', $normalized)->first();
            if (! $customItem) {
                continue;
            }

            $meta = is_array($itemMeta[$item->id] ?? null) ? $itemMeta[$item->id] : [];
            $catId = trim((string) ($meta['category_id'] ?? ''));
            $resolvedCategoryName = $catId !== '' && isset($categories[$catId])
                ? $categories[$catId]
                : ($customItem->category_name ?: $defaultCategoryName);

            $updates = [
                'warehouse_id' => $warehouseId,
                'warehouse_name' => $warehouseName,
            ];
            if ($resolvedCategoryName !== null && $resolvedCategoryName !== '') {
                $updates['category_name'] = $resolvedCategoryName;
            }

            $customItem->update($updates);
        }
    }

    /**
     * Cari barang manual untuk digabung ke autocomplete form Tambah Item.
     *
     * @param  array<int, string>  $excludeNormalized
     * @return array<int, array<string, mixed>>
     */
    public static function search(?string $query, int $limit = 8, array $excludeNormalized = []): array
    {
        $q = self::normalizeName($query);

        $builder = self::query()
            ->orderByDesc('usage_count')
            ->orderBy('name');

        if ($q !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            $builder->where('normalized_name', 'like', "%{$escaped}%");
        }

        if ($excludeNormalized !== []) {
            $builder->whereNotIn('normalized_name', $excludeNormalized);
        }

        return $builder
            ->limit($limit)
            ->get()
            ->map(fn (self $row) => [
                'id' => 'custom-'.$row->id,
                'source' => 'custom',
                'name' => $row->name,
                'stock' => null,
                'minimum_stock' => 0,
                'is_low_stock' => false,
                'unit' => null,
                'price' => $row->last_price !== null ? (float) $row->last_price : null,
                'supplier' => $row->last_supplier,
                'spesifikasi' => $row->last_spesifikasi,
                'category_id' => null,
                'category_name' => $row->category_name,
                'warehouse_id' => $row->warehouse_id,
                'warehouse_name' => $row->warehouse_name,
            ])
            ->all();
    }
}
