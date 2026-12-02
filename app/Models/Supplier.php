<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Supplier extends Model
{
    use HasFactory;

    /** Key cache dropdown supplier pada form order. */
    public const DROPDOWN_CACHE_KEY = 'dropdown.suppliers.v2';

    protected $table = 'suppliers';

    protected $fillable = [
        'nama_supplier',
        'contact_person',
        'telepon',
        'email',
        'alamat',
        'is_active',
    ];

    public $timestamps = false;

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Ambil supplier berdasarkan nama (case-insensitive); buat baru jika belum ada.
     */
    public static function findOrCreateByName(?string $name): ?self
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        $exists = self::whereRaw('LOWER(TRIM(nama_supplier)) = ?', [mb_strtolower($name)])->first();
        if ($exists) {
            return $exists;
        }

        $supplier = self::create(['nama_supplier' => $name]);
        Cache::forget(self::DROPDOWN_CACHE_KEY);

        return $supplier;
    }
}
