<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsumableUnit extends Model
{
    protected $fillable = [
        'consumable_id',
        'code',
        'label',
        'price',
        'stock_multiplier',
        'is_bulk',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'stock_multiplier' => 'decimal:6',
        'is_bulk' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function consumable(): BelongsTo
    {
        return $this->belongsTo(Consumable::class);
    }
}
