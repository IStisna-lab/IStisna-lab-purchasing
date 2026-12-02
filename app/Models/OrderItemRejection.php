<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItemRejection extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'order_id',
        'item_name',
        'supplier',
        'supplier_id',
        'description',
        'price',
        'qty',
        'alasan',
        'rejected_by',
        'rejected_at',
    ];
}
