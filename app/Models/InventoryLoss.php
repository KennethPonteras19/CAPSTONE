<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryLoss extends Model
{
    protected $fillable = [
        'request_key', 'item_type', 'item_id', 'item_name', 'unit',
        'quantity', 'cause', 'admin_id', 'recorded_by',
    ];

    protected $casts = ['quantity' => 'decimal:3'];
}
