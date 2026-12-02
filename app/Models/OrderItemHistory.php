<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItemHistory extends Model
{
    /** Aksi Purchasing yang memicu notifikasi perubahan di daftar order. */
    public const NOTIFY_ACTIONS = [
        'penyesuaian_gudang' => 'Purchasing',
        'edit_gudang' => 'Purchasing',
        'edit_purchasing' => 'Purchasing',
        'harga_deal_purchasing' => 'Purchasing',
    ];

    protected $fillable = [
        'order_id',
        'order_item_id',
        'user_id',
        'user_name',
        'item_name',
        'action',
        'old_qty',
        'new_qty',
        'stok_gudang',
        'old_price',
        'new_price',
        'old_total',
        'new_total',
        'note',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function item()
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
