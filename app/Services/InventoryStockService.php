<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pembaca stok & kategori barang dari database aplikasi inventory (artimuco).
 *
 * Sifat integrasi: READ-ONLY. Tidak ada operasi tulis ke DB inventory.
 * Semua kegagalan koneksi ditelan (di-log) supaya aplikasi purchasing
 * tetap berjalan dengan pengisian stok manual.
 */
class InventoryStockService
{
    private bool $lastQueryFailed = false;

    public function lastQueryFailed(): bool
    {
        return $this->lastQueryFailed;
    }

    public function enabled(): bool
    {
        if (! config('inventory.enabled')) {
            return false;
        }

        $connection = $this->connectionName();

        return filled(config("database.connections.{$connection}.database"));
    }

    /**
     * Cari satu barang inventory berdasarkan nama (dinormalisasi).
     * Bila $warehouseId diisi, kembalikan stok khusus gudang tersebut
     * beserta daftar stok gudang lain di `other_warehouses`.
     *
     * @return array{id: mixed, name: string, stock: int, minimum_stock: int, is_low_stock: bool, unit: ?string, price: ?float, category_id: mixed, category_name: ?string}|null
     */
    public function findByName(?string $name, bool $fresh = false, ?string $warehouseId = null): ?array
    {
        $normalized = $this->normalize($name);
        if ($normalized === '') {
            return null;
        }

        $item = $this->all($fresh)[$normalized] ?? null;
        if ($item === null || $warehouseId === null || trim($warehouseId) === '') {
            return $item;
        }

        $target = mb_strtolower(trim($warehouseId));
        $warehouses = $item['warehouses'] ?? [];
        $matched = null;
        $others = [];

        foreach ($warehouses as $w) {
            if (mb_strtolower((string) ($w['warehouse_id'] ?? '')) === $target && $matched === null) {
                $matched = $w;
            } else {
                $others[] = $w;
            }
        }

        if ($matched !== null) {
            return array_merge($item, [
                'id' => $matched['id'],
                'stock' => (int) $matched['stock'],
                'minimum_stock' => (int) $matched['minimum_stock'],
                'is_low_stock' => (bool) $matched['is_low_stock'],
                'price' => $matched['price'],
                'warehouse_id' => $matched['warehouse_id'],
                'warehouse_name' => $matched['warehouse_name'],
                'warehouses' => [$matched],
                'other_warehouses' => $others,
            ]);
        }

        $label = $this->warehouses()[$target] ?? ('Gudang '.ucfirst($target));

        return array_merge($item, [
            'stock' => 0,
            'minimum_stock' => 0,
            'is_low_stock' => false,
            'warehouse_id' => $target,
            'warehouse_name' => $label,
            'warehouses' => [],
            'other_warehouses' => $others,
        ]);
    }

    /**
     * Cari daftar barang inventory yang cocok atau mirip (toleran typo) untuk
     * autocomplete form Tambah Item dan saran koreksi di modal Gudang.
     *
     * @return array<int, array{id: mixed, name: string, stock: int, minimum_stock: int, is_low_stock: bool, unit: ?string, price: ?float, category_id: mixed, category_name: ?string}>
     */
    public function search(?string $query, int $limit = 8, bool $fresh = false): array
    {
        $rows = $this->allRows($fresh);
        if ($rows === []) {
            return [];
        }

        $q = $this->normalize($query);
        if ($q === '') {
            return array_slice($rows, 0, $limit);
        }

        $qTokens = array_values(array_filter(explode(' ', $q), fn (string $t) => $t !== ''));
        $scored = [];

        foreach ($rows as $item) {
            $norm = $this->normalize($item['name']);
            $score = $this->matchScore($q, $qTokens, $norm);

            $warehouseSearch = $this->normalize(trim(($item['warehouse_name'] ?? '').' '.($item['warehouse_id'] ?? '')));
            if ($warehouseSearch !== '') {
                $combinedScore = $this->matchScore($q, $qTokens, trim($norm.' '.$warehouseSearch));
                if ($combinedScore > 0) {
                    $score = max($score, $combinedScore - 5);
                }

                if ($score >= 50 && $this->matchesAnyToken($qTokens, $warehouseSearch)) {
                    $score += 10;
                }
            }

            if ($score >= 50) {
                $scored[] = ['score' => $score, 'item' => $item];
            }
        }

        usort($scored, function (array $a, array $b) {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }

            $nameCmp = strcasecmp($a['item']['name'], $b['item']['name']);
            if ($nameCmp !== 0) {
                return $nameCmp;
            }

            return strcasecmp((string) ($a['item']['warehouse_name'] ?? ''), (string) ($b['item']['warehouse_name'] ?? ''));
        });

        return array_map(
            fn (array $row) => $row['item'],
            array_slice($scored, 0, $limit)
        );
    }

    /**
     * Katalog barang inventory teragregasi per nama yang sudah dinormalisasi
     * (menjumlahkan stok lintas gudang beserta rincian per gudang).
     *
     * @return array<string, array{id: mixed, name: string, stock: int, minimum_stock: int, is_low_stock: bool, unit: ?string, price: ?float, category_id: mixed, category_name: ?string, warehouse_id: ?string, warehouse_name: ?string, warehouses: array<int, array<string, mixed>>}>
     */
    public function all(bool $fresh = false): array
    {
        $rows = $this->allRows($fresh);
        if ($rows === []) {
            return [];
        }

        $catalog = [];
        foreach ($rows as $row) {
            $normalized = $this->normalize($row['name']);
            if ($normalized === '') {
                continue;
            }

            $whEntry = [
                'id' => $row['id'],
                'warehouse_id' => $row['warehouse_id'],
                'warehouse_name' => $row['warehouse_name'],
                'stock' => $row['stock'],
                'minimum_stock' => $row['minimum_stock'],
                'is_low_stock' => $row['is_low_stock'],
                'price' => $row['price'],
            ];

            if (! isset($catalog[$normalized])) {
                $catalog[$normalized] = array_merge($row, [
                    'warehouses' => [$whEntry],
                ]);

                continue;
            }

            $catalog[$normalized]['stock'] += $row['stock'];
            $catalog[$normalized]['minimum_stock'] += $row['minimum_stock'];
            $catalog[$normalized]['is_low_stock'] = $catalog[$normalized]['minimum_stock'] > 0
                && $catalog[$normalized]['stock'] <= $catalog[$normalized]['minimum_stock'];
            $catalog[$normalized]['warehouses'][] = $whEntry;
            $catalog[$normalized]['warehouse_id'] = null;
            $catalog[$normalized]['warehouse_name'] = implode(' & ', array_values(array_filter(array_unique(
                array_column($catalog[$normalized]['warehouses'], 'warehouse_name')
            ))));
        }

        return $catalog;
    }

    /**
     * Seluruh baris barang inventory per gudang (tanpa digabung antar-gudang).
     *
     * @return array<int, array{id: mixed, name: string, stock: int, minimum_stock: int, is_low_stock: bool, unit: ?string, price: ?float, category_id: mixed, category_name: ?string, warehouse_id: ?string, warehouse_name: ?string}>
     */
    public function allRows(bool $fresh = false): array
    {
        $this->lastQueryFailed = false;

        if (! $this->enabled()) {
            return [];
        }

        $cacheKey = $this->cacheKey();

        if (! $fresh) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                if (($cached['__error__'] ?? false) === true) {
                    $this->lastQueryFailed = true;

                    return [];
                }

                return $cached;
            }
        }

        try {
            $rows = $this->fetchConsumableRows(true);
        } catch (QueryException $e) {
            if (! $this->isMissingWarehouseSchemaError($e)) {
                return $this->handleQueryFailure($cacheKey, $e);
            }

            try {
                // Fallback untuk DB inventory lama yang belum memiliki tabel inv_warehouses / kolom warehouse_id.
                $rows = $this->fetchConsumableRows(false);
            } catch (Throwable $fallbackException) {
                return $this->handleQueryFailure($cacheKey, $fallbackException);
            }
        } catch (Throwable $e) {
            return $this->handleQueryFailure($cacheKey, $e);
        }

        $items = [];
        foreach ($rows as $row) {
            $normalized = $this->normalize($row->name);
            if ($normalized === '') {
                continue;
            }

            $stock = (int) $row->stock;
            $minStock = (int) ($row->minimum_stock ?? 0);
            $warehouseId = isset($row->warehouse_id) ? trim((string) $row->warehouse_id) : '';
            $warehouseName = isset($row->warehouse_name) && trim((string) $row->warehouse_name) !== ''
                ? trim((string) $row->warehouse_name)
                : ($warehouseId !== '' ? 'Gudang '.ucfirst($warehouseId) : null);

            $items[] = [
                'id' => $row->id,
                'name' => $row->name,
                'stock' => $stock,
                'minimum_stock' => $minStock,
                'is_low_stock' => $minStock > 0 && $stock <= $minStock,
                'unit' => $row->unit,
                'price' => $row->price !== null ? (float) $row->price : null,
                'category_id' => $row->category_id,
                'category_name' => $row->category_name ?? null,
                'warehouse_id' => $warehouseId !== '' ? $warehouseId : null,
                'warehouse_name' => $warehouseName,
            ];
        }

        Cache::put($cacheKey, $items, max(1, (int) config('inventory.cache_ttl', 60)));

        return $items;
    }

    public function forgetCache(): void
    {
        Cache::forget($this->cacheKey());
    }

    /**
     * Daftar gudang tujuan dari database inventory (`inv_warehouses`),
     * fallback ke daftar standar Bandung & Jakarta bila DB belum terjangkau.
     *
     * @return array<string, string>
     */
    public function warehouses(): array
    {
        $fallback = [
            'bandung' => 'Gudang Bandung',
            'jakarta' => 'Gudang Jakarta',
        ];

        if (! $this->enabled()) {
            return $fallback;
        }

        try {
            $rows = DB::connection($this->connectionName())
                ->table('inv_warehouses')
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all();

            return $rows !== [] ? $rows : $fallback;
        } catch (Throwable $e) {
            return $fallback;
        }
    }

    /**
     * Daftar kategori consumable dari database inventory (`inv_category`).
     *
     * @return array<string, string>
     */
    public function categories(): array
    {
        $defaultId = (string) config('inventory.default_category_id', 'CAT-03');
        $fallback = [$defaultId => 'Sparepart'];

        if (! $this->enabled()) {
            return $fallback;
        }

        try {
            $rows = DB::connection($this->connectionName())
                ->table('inv_category')
                ->orderBy('category_name')
                ->pluck('category_name', 'id')
                ->all();

            return $rows !== [] ? $rows : $fallback;
        } catch (Throwable $e) {
            return $fallback;
        }
    }

    /**
     * Item pada order yang belum ada di katalog inventory (barang ketik manual baru)
     * sehingga user bisa memilih kategori & satuan sebelum masuk `inv_consumables`.
     *
     * @return array<int, OrderItem>
     */
    public function newItemsForSync(Order $order): array
    {
        $order->loadMissing('items');
        $catalog = $this->all(false);
        $newItems = [];
        $seenNorms = [];

        foreach ($order->items as $item) {
            if ((int) $item->qty <= 0 || $item->isRejectedInArrivalCheck()) {
                continue;
            }

            $norm = $this->normalize($item->item_name);
            if ($norm === '' || isset($catalog[$norm]) || isset($seenNorms[$norm])) {
                continue;
            }

            $seenNorms[$norm] = true;
            $newItems[] = $item;
        }

        return $newItems;
    }

    /**
     * Masukkan item-item pada order yang sudah selesai diserahterimakan ke tabel
     * `inv_consumables` pada database inventory (tambah stok jika sudah ada di
     * gudang tujuan, atau buat baris baru jika belum ada).
     *
     * @param  array<int|string, array{category_id?: ?string, unit?: ?string}>  $itemMeta
     * @return array{ok: bool, skipped: bool, warehouse_id: string, warehouse_name: string, updated: int, created: int, skipped_items: int, rejected_items: int, error: ?string}
     */
    public function syncOrderItems(Order $order, string $warehouseId, array $itemMeta = []): array
    {
        $warehouseId = trim($warehouseId) !== ''
            ? trim($warehouseId)
            : (string) config('inventory.default_warehouse', 'bandung');
        $warehouseName = $this->warehouses()[$warehouseId] ?? ('Gudang '.ucfirst($warehouseId));

        if (! $this->enabled()) {
            return [
                'ok' => false,
                'skipped' => true,
                'warehouse_id' => $warehouseId,
                'warehouse_name' => $warehouseName,
                'updated' => 0,
                'created' => 0,
                'skipped_items' => 0,
                'rejected_items' => 0,
                'error' => null,
            ];
        }

        $order->loadMissing('items');
        $rejectedCount = 0;
        $hasEligible = false;
        foreach ($order->items as $item) {
            if ($item->isRejectedInArrivalCheck()) {
                $rejectedCount++;
                continue;
            }
            if ((int) $item->qty > 0 && $this->normalize($item->item_name) !== '') {
                $hasEligible = true;
            }
        }

        if (! $hasEligible) {
            return [
                'ok' => true,
                'skipped' => false,
                'warehouse_id' => $warehouseId,
                'warehouse_name' => $warehouseName,
                'updated' => 0,
                'created' => 0,
                'skipped_items' => $order->items->count(),
                'rejected_items' => $rejectedCount,
                'error' => null,
            ];
        }

        $updated = 0;
        $created = 0;
        $skippedItems = 0;
        $rejectedItems = 0;

        try {
            $connection = DB::connection($this->connectionName());

            $connection->transaction(function () use ($connection, $order, $warehouseId, $itemMeta, &$warehouseName, &$updated, &$created, &$skippedItems, &$rejectedItems) {
                $now = now();

                $dbWarehouseName = $connection->table('inv_warehouses')
                    ->where('id', $warehouseId)
                    ->value('name');
                if (is_string($dbWarehouseName) && trim($dbWarehouseName) !== '') {
                    $warehouseName = trim($dbWarehouseName);
                }

                $existingRows = $connection->table('inv_consumables')
                    ->select(['id', 'name', 'category_id', 'stock', 'minimum_stock', 'unit', 'price', 'warehouse_id'])
                    ->orderBy('id')
                    ->get();

                $byNormAndWarehouse = [];
                $byNormAnyWarehouse = [];
                foreach ($existingRows as $row) {
                    $norm = $this->normalize($row->name);
                    if ($norm === '') {
                        continue;
                    }
                    $rowWh = mb_strtolower(trim((string) ($row->warehouse_id ?? '')));
                    if ($rowWh !== '' && ! isset($byNormAndWarehouse["{$norm}|{$rowWh}"])) {
                        $byNormAndWarehouse["{$norm}|{$rowWh}"] = $row;
                    }
                    if (! isset($byNormAnyWarehouse[$norm])) {
                        $byNormAnyWarehouse[$norm] = $row;
                    }
                }

                $preferredCategoryId = (string) config('inventory.default_category_id', 'CAT-03');
                $validCategoryIds = $connection->table('inv_category')->pluck('id')->all();
                $defaultCategoryId = in_array($preferredCategoryId, $validCategoryIds, true)
                    ? $preferredCategoryId
                    : ($validCategoryIds[0] ?? $preferredCategoryId);
                $defaultUnit = trim((string) config('inventory.default_unit', 'pcs')) ?: 'pcs';

                foreach ($order->items as $item) {
                    if ($item->isRejectedInArrivalCheck()) {
                        $rejectedItems++;
                        $skippedItems++;

                        continue;
                    }

                    $qty = (int) $item->qty;
                    $norm = $this->normalize($item->item_name);
                    if ($qty <= 0 || $norm === '') {
                        $skippedItems++;

                        continue;
                    }

                    $rawPrice = $item->harga_deal ?? $item->price;
                    $unitPrice = ($rawPrice !== null && (float) $rawPrice > 0)
                        ? (int) round((float) $rawPrice)
                        : null;

                    $whKey = mb_strtolower($warehouseId);
                    $key = "{$norm}|{$whKey}";
                    $itemUnit = trim((string) ($item->unit ?? ''));
                    if (isset($byNormAndWarehouse[$key])) {
                        $existing = $byNormAndWarehouse[$key];
                        $extraUpdates = ['updated_at' => $now];
                        if (($existing->price === null || (int) $existing->price <= 0) && $unitPrice !== null) {
                            $extraUpdates['price'] = $unitPrice;
                            $existing->price = $unitPrice;
                        }
                        if (trim((string) ($existing->unit ?? '')) === '' && $itemUnit !== '') {
                            $extraUpdates['unit'] = mb_substr($itemUnit, 0, 50);
                            $existing->unit = $extraUpdates['unit'];
                        }

                        $connection->table('inv_consumables')
                            ->where('id', $existing->id)
                            ->increment('stock', $qty, $extraUpdates);

                        $existing->stock = (int) $existing->stock + $qty;
                        $updated++;

                        continue;
                    }

                    $template = $byNormAnyWarehouse[$norm] ?? null;
                    $meta = $itemMeta[$item->id] ?? $itemMeta[$norm] ?? [];
                    $metaCategoryId = isset($meta['category_id']) ? trim((string) $meta['category_id']) : '';
                    $metaUnit = isset($meta['unit']) ? trim((string) $meta['unit']) : '';

                    if ($template && trim((string) ($template->category_id ?? '')) !== '') {
                        $categoryId = trim((string) $template->category_id);
                    } elseif ($metaCategoryId !== '' && in_array($metaCategoryId, $validCategoryIds, true)) {
                        $categoryId = $metaCategoryId;
                    } else {
                        $categoryId = (string) $defaultCategoryId;
                    }

                    if ($template && trim((string) ($template->unit ?? '')) !== '') {
                        $unit = trim((string) $template->unit);
                    } elseif ($metaUnit !== '') {
                        $unit = mb_substr($metaUnit, 0, 50);
                    } elseif ($itemUnit !== '') {
                        $unit = mb_substr($itemUnit, 0, 50);
                    } else {
                        $unit = $defaultUnit;
                    }
                    $minStock = $template ? (int) ($template->minimum_stock ?? 0) : 0;
                    $insertPrice = $unitPrice ?? ($template && $template->price !== null ? (int) $template->price : null);
                    $cleanName = mb_substr(trim((string) $item->item_name), 0, 200);

                    $newId = $connection->table('inv_consumables')->insertGetId([
                        'name' => $cleanName,
                        'category_id' => $categoryId,
                        'stock' => $qty,
                        'minimum_stock' => $minStock,
                        'unit' => $unit,
                        'price' => $insertPrice,
                        'warehouse_id' => $warehouseId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    $createdRow = (object) [
                        'id' => $newId,
                        'name' => $cleanName,
                        'category_id' => $categoryId,
                        'stock' => $qty,
                        'minimum_stock' => $minStock,
                        'unit' => $unit,
                        'price' => $insertPrice,
                        'warehouse_id' => $warehouseId,
                    ];
                    $byNormAndWarehouse[$key] = $createdRow;
                    if (! isset($byNormAnyWarehouse[$norm])) {
                        $byNormAnyWarehouse[$norm] = $createdRow;
                    }
                    $created++;
                }
            });
        } catch (Throwable $e) {
            Log::warning('InventoryStock: gagal sinkronisasi order ke inventory.', [
                'order_id' => $order->id,
                'no_order' => $order->no_order,
                'warehouse_id' => $warehouseId,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'skipped' => false,
                'warehouse_id' => $warehouseId,
                'warehouse_name' => $warehouseName,
                'updated' => 0,
                'created' => 0,
                'skipped_items' => $skippedItems,
                'rejected_items' => $rejectedItems,
                'error' => $e->getMessage(),
            ];
        }

        $this->forgetCache();

        return [
            'ok' => true,
            'skipped' => false,
            'warehouse_id' => $warehouseId,
            'warehouse_name' => $warehouseName,
            'updated' => $updated,
            'created' => $created,
            'skipped_items' => $skippedItems,
            'rejected_items' => $rejectedItems,
            'error' => null,
        ];
    }

    public function connectionName(): string
    {
        return (string) config('inventory.connection', 'inventory');
    }

    /**
     * Normalisasi nama barang agar "Kabel  NYAF " == "kabel nyaf".
     */
    public function normalize(?string $name): string
    {
        $name = (string) $name;
        $name = str_replace(["\u{00A0}", "\u{200B}"], ' ', $name);
        $name = mb_strtolower(trim($name));
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;

        return $name;
    }

    /**
     * @param  array<int, string>  $qTokens
     */
    private function matchesAnyToken(array $qTokens, string $text): bool
    {
        $words = array_values(array_filter(explode(' ', $text), fn (string $w) => $w !== ''));
        foreach ($qTokens as $token) {
            foreach ($words as $word) {
                if (str_contains($word, $token) || str_contains($token, $word)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $qTokens
     */
    private function matchScore(string $q, array $qTokens, string $norm): int
    {
        if ($norm === $q) {
            return 100;
        }
        if (str_starts_with($norm, $q)) {
            return 90;
        }
        if (str_contains($norm, $q)) {
            return 80;
        }

        $score = 0;
        $targetWords = array_values(array_filter(explode(' ', $norm), fn (string $w) => $w !== ''));

        if ($qTokens !== [] && $targetWords !== []) {
            $matched = 0;
            foreach ($qTokens as $token) {
                $tokenMatched = false;
                foreach ($targetWords as $word) {
                    if (str_contains($word, $token) || str_contains($token, $word)) {
                        $tokenMatched = true;
                        break;
                    }
                    if (strlen($token) >= 2 && strlen($word) >= 2 && levenshtein($token, $word) <= 2) {
                        $tokenMatched = true;
                        break;
                    }
                }
                if ($tokenMatched) {
                    $matched++;
                }
            }

            if ($matched === count($qTokens)) {
                $score = 70;
            } elseif ($matched > 0) {
                $score = 50 + (int) round(($matched / count($qTokens)) * 15);
            }
        }

        similar_text($q, $norm, $pct);
        if ($pct >= 55) {
            $score = max($score, (int) round($pct));
        }

        return $score;
    }

    private function fetchConsumableRows(bool $withWarehouses): Collection
    {
        $query = DB::connection($this->connectionName())
            ->table('inv_consumables')
            ->leftJoin('inv_category', 'inv_category.id', '=', 'inv_consumables.category_id');

        $columns = [
            'inv_consumables.id',
            'inv_consumables.name',
            'inv_consumables.category_id',
            'inv_consumables.stock',
            'inv_consumables.minimum_stock',
            'inv_consumables.unit',
            'inv_consumables.price',
            'inv_category.category_name',
        ];

        if ($withWarehouses) {
            $query->leftJoin('inv_warehouses', 'inv_warehouses.id', '=', 'inv_consumables.warehouse_id');
            $columns[] = 'inv_consumables.warehouse_id';
            $columns[] = 'inv_warehouses.name as warehouse_name';
        }

        return $query->select($columns)
            ->orderBy('inv_consumables.id')
            ->get();
    }

    private function isMissingWarehouseSchemaError(QueryException $e): bool
    {
        $message = mb_strtolower($e->getMessage());

        return str_contains($message, 'inv_warehouses') || str_contains($message, 'warehouse_id');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function handleQueryFailure(string $cacheKey, Throwable $e): array
    {
        // DB inventory sedang down / schema berubah: jangan sampai
        // menggagalkan halaman purchasing.
        $this->lastQueryFailed = true;
        Log::warning('InventoryStock: gagal membaca stok inventory.', [
            'error' => $e->getMessage(),
        ]);
        // Cache kegagalan sebentar supaya tidak query berulang-ulang.
        Cache::put($cacheKey, ['__error__' => true], 10);

        return [];
    }

    private function cacheKey(): string
    {
        $connection = $this->connectionName();
        $database = (string) config("database.connections.{$connection}.database", '');

        return 'inventory:catalog:v3:'.$connection.':'.$database;
    }
}
