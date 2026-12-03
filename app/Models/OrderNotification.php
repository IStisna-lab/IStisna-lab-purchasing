<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class OrderNotification extends Model
{
    protected $fillable = [
        'user_id',
        'order_id',
        'type',
        'title',
        'message',
        'url',
        'actor_name',
        'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    /**
     * Kirim notifikasi ke daftar user tertentu, menghindari duplikasi dan pengirim sendiri.
     *
     * @param  iterable<int, string|int|null>  $userIds
     * @param  array{order_id?: ?int, type: string, title: string, message: string, url?: ?string, actor_name?: ?string}  $payload
     */
    public static function notifyUsers(iterable $userIds, array $payload, ?string $excludeUserId = null): void
    {
        $exclude = $excludeUserId !== null && $excludeUserId !== '' ? (string) $excludeUserId : null;

        $recipients = collect($userIds)
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->when($exclude !== null, fn ($col) => $col->reject(fn (string $id) => $id === $exclude))
            ->values();

        if ($recipients->isEmpty()) {
            return;
        }

        $now = now();
        $rows = $recipients->map(fn (string $userId) => [
            'user_id' => $userId,
            'order_id' => $payload['order_id'] ?? null,
            'type' => $payload['type'],
            'title' => $payload['title'],
            'message' => $payload['message'],
            'url' => $payload['url'] ?? null,
            'actor_name' => $payload['actor_name'] ?? null,
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        self::insert($rows);
    }

    /**
     * Kirim notifikasi ke semua user dengan role tertentu.
     *
     * @param  array<int, string>  $roles
     * @param  array{order_id?: ?int, type: string, title: string, message: string, url?: ?string, actor_name?: ?string}  $payload
     */
    public static function notifyRoles(array $roles, array $payload, ?string $excludeUserId = null): void
    {
        if ($roles === []) {
            return;
        }

        $userIds = User::query()
            ->withAnyRole($roles)
            ->pluck('id');

        self::notifyUsers($userIds, $payload, $excludeUserId);
    }

    /**
     * Kirim notifikasi ke role terkait sesuai cabang tujuan order
     * (Admin menerima semua cabang; Purchasing/Keuangan/Gudang hanya cabang yang sesuai).
     *
     * @param  array<int, string>  $roles
     * @param  array{order_id?: ?int, type: string, title: string, message: string, url?: ?string, actor_name?: ?string}  $payload
     */
    public static function notifyRolesForOrder(Order $order, array $roles, array $payload, ?string $excludeUserId = null): void
    {
        if ($roles === []) {
            return;
        }

        $includeAdmin = in_array('admin', $roles, true);
        $branchRoles = array_values(array_diff($roles, ['admin']));
        $branch = $order->branch();

        $userIds = collect();

        if ($includeAdmin) {
            $userIds = $userIds->merge(
                User::query()->withRole('admin')->pluck('id')
            );
        }

        if ($branchRoles !== []) {
            $userIds = $userIds->merge(
                User::query()
                    ->withAnyRole($branchRoles)
                    ->when($branch !== null, fn (Builder $q) => $q->inBranch($branch))
                    ->pluck('id')
            );
        }

        self::notifyUsers($userIds->unique()->values(), array_merge([
            'order_id' => $order->id,
        ], $payload), $excludeUserId);
    }

    /**
     * Kirim notifikasi ke pembuat (PIC) order.
     *
     * @param  array{order_id?: ?int, type: string, title: string, message: string, url?: ?string, actor_name?: ?string}  $payload
     */
    public static function notifyOrderOwner(Order $order, array $payload, ?string $excludeUserId = null): void
    {
        if (! $order->ordered_by) {
            return;
        }

        self::notifyUsers([$order->ordered_by], array_merge([
            'order_id' => $order->id,
        ], $payload), $excludeUserId);
    }

    /**
     * Tandai seluruh notifikasi terkait order tertentu sebagai terbaca bagi user.
     */
    public static function markOrderReadForUser(int $orderId, ?string $userId): void
    {
        if (! $userId) {
            return;
        }

        self::query()
            ->where('user_id', $userId)
            ->where('order_id', $orderId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
