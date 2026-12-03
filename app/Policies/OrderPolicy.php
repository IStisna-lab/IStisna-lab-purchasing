<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

/**
 * Satu tempat untuk seluruh keputusan otorisasi order.
 *
 * Controller tetap menentukan bentuk respons (redirect/JSON) dan melakukan
 * validasi status workflow. Aturan otorisasi untuk create/edit/delete order
 * dan aksi workflow utama dipusatkan di sini.
 */
class OrderPolicy
{
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'pic']);
    }

    public function update(User $user, Order $order): bool
    {
        if (! in_array($order->status, Order::EDITABLE_STATUSES, true)) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        if ($user->hasRole('purchase')
            && $user->matchesBranch($order->branch())
            && in_array($order->status, Order::PURCHASE_EDITABLE_STATUSES, true)
            && (int) $order->is_purchasing_approved === 0) {
            return true;
        }

        return $user->hasRole('pic')
            && $order->ordered_by === $user->id
            && in_array($order->status, Order::PIC_EDITABLE_STATUSES, true);
    }

    public function delete(User $user, Order $order): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        return $user->hasRole('pic')
            && $order->ordered_by === $user->id
            && in_array($order->status, [Order::STATUS_DRAFT, Order::STATUS_REJECTED], true);
    }

    public function submitToGudang(User $user, Order $order): bool
    {
        return $user->hasAnyRole(['admin', 'pic'])
            && ($user->hasRole('admin') || $order->ordered_by === $user->id)
            && $order->status === Order::STATUS_DRAFT;
    }

    public function picApprove(User $user, Order $order): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        return $order->status === Order::STATUS_WAITING_PIC_APPROVAL
            && $order->pic_approved === $user->id;
    }

    public function picReject(User $user, Order $order): bool
    {
        return $this->picApprove($user, $order);
    }

    /** Cek item & sesuaikan stok inventory oleh Purchasing sesuai cabang order. Status divalidasi controller. */
    public function manageGudang(User $user, Order $order): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        return $user->hasRole('purchase') && $user->matchesBranch($order->branch());
    }

    /** Status divalidasi controller (422) agar pesannya tetap spesifik. */
    public function manageHargaDeal(User $user, Order $order): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        return $user->hasRole('purchase') && $user->matchesBranch($order->branch());
    }

    public function managePurchasing(User $user, Order $order): bool
    {
        return $user->hasRole('purchase') && $user->matchesBranch($order->branch());
    }

    public function manageFinance(User $user, Order $order): bool
    {
        return $user->hasRole('keuangan') && $user->matchesBranch($order->branch());
    }

    /** Cek kondisi barang; status divalidasi controller. */
    public function checkCondition(User $user, Order $order): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        if ($user->hasRole('purchase') && $user->matchesBranch($order->branch())) {
            return true;
        }

        return $user->hasRole('pic') && $order->ordered_by === $user->id;
    }

    /** Serah terima; status/gate arrival_checked divalidasi controller. */
    public function handOverItem(User $user, Order $order): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        if ($user->hasRole('purchase') && $user->matchesBranch($order->branch())) {
            return true;
        }

        return $user->hasRole('pic') && $order->ordered_by === $user->id;
    }
}
