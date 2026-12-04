<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'section',
        'item_name',
        'supplier',
        'supplier_id',
        'tanggal_pembelian',
        'tanggal_datang',
        'inventory_warehouse_id',
        'spesifikasi',
        'price',
        'harga_deal',
        'qty',
        'unit',
        'original_qty',
        'stok_gudang',
        'total',
        'total_deal',
        'harga_deal_by',
        'harga_deal_at',
        'is_gudang_approved',
        'gudang_approval_note',
        'gudang_approved_by',
        'gudang_approved_at',
        'kondisi_gudang',
        'kondisi_pemesan',
        'kondisi_purchasing',
        'keterangan_gudang',
        'keterangan_pemesan',
        'keterangan_purchasing',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Apakah item dinyatakan bermasalah/ditolak pada salah satu blok Cek Kondisi
     * (misalnya Rusak, Kurang, Tidak Sesuai, atau Tidak Valid).
     */
    public function isRejectedInArrivalCheck(): bool
    {
        foreach (Order::CEK_BLOCK_CONFIG as $cfg) {
            $val = $this->{$cfg['kondisi']};
            if ($val !== null && $val !== '' && ! in_array($val, $cfg['good'], true)) {
                return true;
            }
        }

        return false;
    }

    public function hargaDealBy()
    {
        return $this->belongsTo(User::class, 'harga_deal_by');
    }

    /**
     * Resolve satuan (`unit`) tiap item untuk tampilan cetak.
     * Memprioritaskan nilai `unit` di `order_items`, lalu fallback ke katalog inventory.
     *
     * @param  iterable<int, self>  $items
     * @return array<int, string>
     */
    public static function resolveUnitsFor(iterable $items, ?\App\Services\InventoryStockService $inventory = null): array
    {
        $units = [];
        $inventory ??= app(\App\Services\InventoryStockService::class);
        $canLookup = $inventory->enabled();

        foreach ($items as $item) {
            $own = trim((string) ($item->unit ?? ''));
            if ($own !== '') {
                $units[$item->id] = $own;

                continue;
            }

            if ($canLookup && trim((string) $item->item_name) !== '') {
                $found = $inventory->findByName(
                    (string) $item->item_name,
                    false,
                    $item->inventory_warehouse_id
                );
                if (is_array($found) && trim((string) ($found['unit'] ?? '')) !== '') {
                    $units[$item->id] = trim((string) $found['unit']);
                }
            }
        }

        return $units;
    }

    public function histories()
    {
        // Terbaru di atas, konsisten dengan entri yang ditambahkan langsung oleh JS
        // setelah aksi gudang tanpa reload halaman.
        return $this->hasMany(OrderItemHistory::class, 'order_item_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * Supplier boleh berupa nama toko atau tautan (mis. link Tokopedia/Shopee).
     * Nilai dianggap tautan bila tanpa spasi dan berbentuk domain/URL.
     */
    public static function isSupplierLink(?string $value): bool
    {
        return self::supplierHref($value) !== null;
    }

    /**
     * Teks supplier (bebas, bisa multi-baris) mengandung minimal satu tautan.
     */
    public static function containsSupplierLink(?string $value): bool
    {
        foreach (preg_split('/\s+/', trim((string) $value)) ?: [] as $token) {
            if (self::supplierHref(rtrim($token, '.,;)')) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Render teks supplier sebagai HTML aman: setiap tautan di dalamnya
     * menjadi link yang bisa diklik dan terbuka di tab baru.
     */
    public static function supplierHtml(?string $value, string $linkClass = 'text-blue-600 hover:text-blue-800 hover:underline break-all'): HtmlString
    {
        $value = trim((string) $value);
        if ($value === '') {
            return new HtmlString('-');
        }

        $parts = preg_split('/(\s+)/', $value, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $html = '';
        foreach ($parts as $part) {
            if ($part === '' || preg_match('/^\s+$/', $part)) {
                $html .= str_contains($part, "\n") ? '<br>' : e($part);

                continue;
            }

            // Pisahkan tanda baca penutup agar tidak ikut masuk ke URL.
            $core = rtrim($part, '.,;)');
            $trail = substr($part, strlen($core));
            $href = self::supplierHref($core);

            $html .= $href
                ? '<a href="'.e($href).'" target="_blank" rel="noopener noreferrer" class="'.e($linkClass).'">'.e($core).'</a>'.e($trail)
                : e($part);
        }

        return new HtmlString($html);
    }

    /**
     * Normalisasi nilai supplier menjadi URL absolut, atau null bila bukan tautan.
     */
    public static function supplierHref(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || preg_match('/\s/', $value)) {
            return null;
        }

        if (preg_match('~^https?://~i', $value)) {
            $url = $value;
        } elseif (preg_match('~^(www\.[a-z0-9-]+(\.[a-z0-9-]+)+|[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,})([/:?#]|$)~i', $value)) {
            $url = 'https://'.$value;
        } else {
            return null;
        }

        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }
}
