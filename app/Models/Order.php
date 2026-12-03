<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @mixin Builder
 */
class Order extends Model
{
    /** Jenis project tetap yang bisa dipilih di form order. */
    public const PROJECT_TYPES = ['Maintenance', 'Project', 'Asset Kantor', 'RND'];

    /** Opsi "Lainnya": user mengetik jenis project baru sendiri. */
    public const PROJECT_TYPE_OTHER = 'Lainnya';

    /** Jenis project yang "Nama Project"-nya dipilih dari daftar project yang sudah ada. */
    public const PROJECT_TYPE_LINKED = 'Maintenance';

    /** Kode singkatan jenis project untuk format nomor order (`ORD-{KODE}-{TAHUN}-{URUT}`). */
    public const PROJECT_TYPE_CODES = [
        'Maintenance' => 'MNT',
        'Project' => 'PRJ',
        'Asset Kantor' => 'AST',
        'RND' => 'RND',
        self::PROJECT_TYPE_OTHER => 'LNY',
    ];

    public static function projectTypeCode(?string $projectType): string
    {
        return self::PROJECT_TYPE_CODES[$projectType ?? ''] ?? 'LNY';
    }

    /** Status workflow order (satu-satunya sumber kebenaran untuk string status). */
    public const STATUS_DRAFT = 'Draft';

    public const STATUS_WAITING_PIC_APPROVAL = 'Menunggu PIC Approval';

    public const STATUS_WAITING_GUDANG = 'Menunggu Gudang';

    public const STATUS_WAITING_PURCHASING = 'Menunggu Purchasing';

    public const STATUS_WAITING_FINANCE = 'Menunggu Keuangan';

    public const STATUS_WAITING_PURCHASING_FINAL = 'Menunggu Purchasing (Final)';

    public const STATUS_DONE = 'Selesai';

    /** Status legacy: hanya dibaca, tidak pernah diset lagi. */
    public const STATUS_ARRIVED = 'Barang Sampai';

    public const STATUS_REJECTED = 'Ditolak';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_WAITING_PIC_APPROVAL,
        self::STATUS_WAITING_GUDANG,
        self::STATUS_WAITING_PURCHASING,
        self::STATUS_WAITING_FINANCE,
        self::STATUS_WAITING_PURCHASING_FINAL,
        self::STATUS_DONE,
        self::STATUS_ARRIVED,
        self::STATUS_REJECTED,
    ];

    /** Status yang masih boleh diedit ulang oleh pembuat/purchasing. */
    public const EDITABLE_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_REJECTED,
        self::STATUS_WAITING_GUDANG,
        self::STATUS_WAITING_PURCHASING,
        self::STATUS_WAITING_FINANCE,
        self::STATUS_WAITING_PURCHASING_FINAL,
    ];

    /**
     * Status di mana PIC (pemilik order) masih boleh mengedit.
     *
     * PIC hanya boleh mengedit saat order masih Draft atau Ditolak; setelah
     * dikirim dan diproses role lain (Gudang/Purchasing/Keuangan), order terkunci.
     */
    public const PIC_EDITABLE_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_REJECTED,
    ];

    /**
     * Status di mana Purchasing boleh mengedit order (penuh maupun per item).
     */
    public const PURCHASE_EDITABLE_STATUSES = [
        self::STATUS_WAITING_PURCHASING,
    ];

    /** Status di mana Purchasing boleh menetapkan atau mengubah supplier & harga deal. */
    public const DEAL_EDITABLE_STATUSES = [
        self::STATUS_WAITING_PURCHASING,
    ];

    // Tabel orders tidak memakai kolom created_at/updated_at
    public $timestamps = false;

    protected $fillable = [
        'no_order',
        'tanggal_order',
        'project_type',
        'project_name',
        'request_date',
        'deliver_date',
        'deliver_to',
        'address',
        'ordered_by',
        'pic_approved',
        'status',
        'attachments',
        'is_gudang_approved',
        'gudang_approval_note',
        'gudang_approved_by',
        'gudang_approved_at',
        'is_purchasing_approved',
        'purchasing_note',
        'is_finance_approved',
        'finance_note',
        'grand_total',
        'grand_total_deal',
        'arrival_checked_by',
        'arrival_checked_at',
        'gudang_checked_by',
        'gudang_checked_at',
        'pemesan_checked_by',
        'pemesan_checked_at',
        'purchasing_checked_by',
        'purchasing_checked_at',
        'handed_over_by',
        'handed_over_at',
        'received_by',
        'inventory_warehouse_id',
        'inventory_synced_at',
        'inventory_synced_by',
    ];

    protected $casts = [
        'attachments' => 'array',
        'gudang_approved_at' => 'datetime',
        'arrival_checked_at' => 'datetime',
        'gudang_checked_at' => 'datetime',
        'pemesan_checked_at' => 'datetime',
        'purchasing_checked_at' => 'datetime',
        'handed_over_at' => 'datetime',
        'inventory_synced_at' => 'datetime',
    ];

    /**
     * Ambil path file di disk dari entri lampiran (mendukung format lama string
     * maupun format baru ['path' => ..., 'name' => ...]).
     */
    public static function attachmentPath(mixed $entry): string
    {
        return is_array($entry) ? (string) ($entry['path'] ?? '') : (string) $entry;
    }

    /**
     * Ambil nama asli file untuk ditampilkan di UI (fallback ke basename path).
     */
    public static function attachmentName(mixed $entry): string
    {
        if (is_array($entry) && ! empty($entry['name'])) {
            return (string) $entry['name'];
        }

        return basename(self::attachmentPath($entry));
    }

    public function orderer()
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function picApproved()
    {
        return $this->belongsTo(User::class, 'pic_approved');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function itemRejections()
    {
        return $this->hasMany(OrderItemRejection::class);
    }

    public function statusHistories()
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    public function itemHistories()
    {
        return $this->hasMany(OrderItemHistory::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * Isi relasi `histories` pada tiap item dari `itemHistories` yang sudah dimuat,
     * menghindari query duplikat ke tabel `order_item_histories`.
     */
    public function hydrateItemHistories(): self
    {
        if ($this->relationLoaded('items') && $this->relationLoaded('itemHistories')) {
            $byItem = $this->itemHistories->groupBy('order_item_id');
            foreach ($this->items as $item) {
                $item->setRelation('histories', $byItem->get($item->id, collect())->values());
            }
        }

        return $this;
    }

    /** Employee yang menyerahkan barang (sisi Purchasing). */
    public function handedOverBy()
    {
        return $this->belongsTo(User::class, 'handed_over_by');
    }

    /** Employee yang menerima barang (sisi Gudang/PIC). */
    public function receivedBy()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** Employee yang memicu sinkronisasi stok ke inventory. */
    public function inventorySyncedBy()
    {
        return $this->belongsTo(User::class, 'inventory_synced_by');
    }

    /** Employee (role Gudang) yang menyelesaikan cek kondisi. */
    public function gudangCheckedBy()
    {
        return $this->belongsTo(User::class, 'gudang_checked_by');
    }

    /** Employee (PIC pemesan) yang menyelesaikan cek kondisi. */
    public function pemesanCheckedBy()
    {
        return $this->belongsTo(User::class, 'pemesan_checked_by');
    }

    /** Employee (Purchasing) yang menyelesaikan validasi barang. */
    public function purchasingCheckedBy()
    {
        return $this->belongsTo(User::class, 'purchasing_checked_by');
    }

    /**
     * Definisi tiap blok cek kondisi (label, kolom, opsi, validasi).
     * Dipakai controller (validasi & simpan) dan view (render form/list).
     * Urutan blok = urutan tampil pada form (2 pihak: Purchasing & PIC).
     */
    public const CEK_BLOCK_CONFIG = [
        'purchasing' => [
            'label' => 'Barang',
            'subtitle' => 'Kondisi Barang',
            'kondisi' => 'kondisi_purchasing',
            'keterangan' => 'keterangan_purchasing',
            'checked_by' => 'purchasing_checked_by',
            'checked_at' => 'purchasing_checked_at',
            'rules' => ['required', 'in:Baik,Tidak Baik,Valid,Rusak,Kurang,Tidak Valid'],
            'options' => ['Baik', 'Tidak Baik', 'Valid', 'Rusak', 'Kurang', 'Tidak Valid'],
            'good' => ['Baik', 'Valid'],
        ],
        'pemesan' => [
            'label' => 'Fungsi',
            'subtitle' => 'Kondisi Fungsi',
            'kondisi' => 'kondisi_pemesan',
            'keterangan' => 'keterangan_pemesan',
            'checked_by' => 'pemesan_checked_by',
            'checked_at' => 'pemesan_checked_at',
            'rules' => ['required', 'in:Sesuai,Tidak Sesuai'],
            'options' => ['Sesuai', 'Tidak Sesuai'],
            'good' => ['Sesuai'],
        ],
    ];

    /** Apakah blok cek kondisi untuk $role sudah diselesaikan. */
    public function hasChecked(string $role): bool
    {
        $column = self::CEK_BLOCK_CONFIG[$role]['checked_at'] ?? null;

        return $column !== null && $this->{$column} !== null;
    }

    /** Kedua blok cek kondisi (Purchasing & PIC) sudah selesai. */
    public function isArrivalFullyChecked(): bool
    {
        foreach (array_keys(self::CEK_BLOCK_CONFIG) as $role) {
            if (! $this->hasChecked($role)) {
                return false;
            }
        }

        return true;
    }

    /** Order sudah pernah dikonfirmasi serah terima. */
    public function isHandedOver(): bool
    {
        return $this->handed_over_at !== null;
    }

    /** Stok barang dari order sudah masuk ke database inventory. */
    public function isInventorySynced(): bool
    {
        return $this->inventory_synced_at !== null;
    }

    /**
     * Cabang operasional order berdasarkan tujuan pengiriman (`deliver_to`).
     * Hanya "Bandung" dan "Jakarta" yang mengikat ke cabang masing-masing;
     * tujuan lain ("Semarang", "Lainnya", dst.) bernilai null (bebas / dapat diproses semua cabang).
     */
    public function branch(): ?string
    {
        $deliverTo = mb_strtolower(trim((string) ($this->deliver_to ?? '')));
        if ($deliverTo === '') {
            return null;
        }

        if (str_contains($deliverTo, 'bandung')) {
            return User::BRANCH_BANDUNG;
        }

        if (str_contains($deliverTo, 'jakarta')) {
            return User::BRANCH_JAKARTA;
        }

        return null;
    }

    public function branchLabel(): string
    {
        return User::BRANCH_LABELS[$this->branch() ?? ''] ?? 'Bebas (Semua Cabang)';
    }

    /**
     * Ambil kandidat default user untuk role tertentu sesuai cabang order (atau siapa saja bila bebas).
     */
    public function defaultBranchUserForRole(string $role): ?User
    {
        $branch = $this->branch();

        return User::query()
            ->withRole($role)
            ->when($branch !== null, fn (Builder $q) => $q->inBranch($branch))
            ->orderBy('full_name')
            ->first();
    }

    /**
     * Batasi query ke order yang boleh dilihat role tertentu.
     * Dipakai halaman /order dan dashboard agar aturan visibilitas tidak duplikat.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            if ($user->hasAnyRole(['gudang', 'purchase'])) {
                $q->orWhere('status', '!=', self::STATUS_DRAFT);
            }

            if ($user->hasRole('keuangan')) {
                $q->orWhere(function (Builder $fq) {
                    $fq->whereIn('status', [
                        self::STATUS_WAITING_FINANCE,
                        self::STATUS_WAITING_PURCHASING_FINAL,
                        self::STATUS_DONE,
                    ])->orWhere('is_finance_approved', 2);
                });
            }

            if ($user->hasRole('pic') || ! $user->hasAnyRole(['gudang', 'purchase', 'keuangan'])) {
                $q->orWhere('ordered_by', $user->id)
                    ->orWhere(function (Builder $pq) use ($user) {
                        $pq->where('pic_approved', $user->id)
                            ->where('status', '!=', self::STATUS_DRAFT);
                    });
            }
        });
    }

    /**
     * Ringkasan notifikasi perubahan item oleh Gudang / Purchasing untuk daftar order.
     * Selalu tampil pada setiap order yang pernah diubah/disesuaikan oleh Gudang atau
     * Purchasing, dengan penanda `is_unread` bila ada perubahan yang belum dilihat user.
     *
     * @param  iterable<int, Order>  $orders
     * @return Collection<int, array{roles: array<int, string>, count: int, last_at: mixed, last_by: ?string, last_note: ?string, is_unread: bool}>
     */
    public static function changeNoticesFor(iterable $orders, ?string $viewerId = null): Collection
    {
        $orderList = collect($orders);
        $ids = $orderList->pluck('id')->filter()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        $seen = $viewerId
            ? DB::table('order_change_seens')
                ->where('user_id', $viewerId)
                ->whereIn('order_id', $ids)
                ->pluck('seen_at', 'order_id')
            : collect();

        $histories = OrderItemHistory::query()
            ->whereIn('order_id', $ids)
            ->whereIn('action', array_keys(OrderItemHistory::NOTIFY_ACTIONS))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy('order_id');

        $itemsByOrder = OrderItem::query()
            ->whereIn('order_id', $ids)
            ->get(['id', 'order_id', 'item_name', 'qty', 'original_qty', 'stok_gudang', 'harga_deal', 'gudang_approved_at', 'harga_deal_at'])
            ->groupBy('order_id');

        $result = collect();

        foreach ($ids as $orderId) {
            $rows = $histories->get($orderId, collect());
            $roles = $rows->map(fn ($h) => OrderItemHistory::NOTIFY_ACTIONS[$h->action] ?? null)
                ->filter()
                ->unique()
                ->values()
                ->all();

            $count = $rows->count();
            $last = $rows->last();
            $lastAt = $last?->created_at;
            $lastBy = $last?->user_name;
            $lastNote = $last?->note;

            // Fallback untuk data item yang sudah punya penyesuaian stok gudang atau harga deal
            $orderItems = $itemsByOrder->get($orderId, collect());
            $hasGudangItemChange = $orderItems->contains(fn ($it) => (int) $it->stok_gudang > 0 || ($it->original_qty !== null && (int) $it->original_qty !== (int) $it->qty));
            $hasPurchasingItemChange = $orderItems->contains(fn ($it) => $it->harga_deal !== null && (float) $it->harga_deal > 0);

            if ($hasGudangItemChange && ! in_array('Purchasing', $roles, true)) {
                $roles[] = 'Purchasing';
                $count = max(1, $count);
            }
            if ($hasPurchasingItemChange && ! in_array('Purchasing', $roles, true)) {
                $roles[] = 'Purchasing';
                $count = max(1, $count);
            }

            if (empty($roles)) {
                continue;
            }

            $seenAt = isset($seen[$orderId]) ? Carbon::parse($seen[$orderId]) : null;
            $unseenRows = $rows->filter(function ($h) use ($seenAt, $viewerId) {
                if ($viewerId && (string) $h->user_id === (string) $viewerId) {
                    return false;
                }

                return ! $seenAt || ($h->created_at && $h->created_at->gt($seenAt));
            });

            $isUnread = $unseenRows->isNotEmpty() || ($rows->isEmpty() && ! $seenAt);

            $result->put($orderId, [
                'roles' => $roles,
                'count' => max(1, $count),
                'last_at' => $lastAt,
                'last_by' => $lastBy,
                'last_note' => $lastNote,
                'is_unread' => $isUnread,
            ]);
        }

        return $result;
    }
}
