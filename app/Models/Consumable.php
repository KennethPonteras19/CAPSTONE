<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Consumable extends Model
{
    protected $fillable = [
        'name',
        'category',
        'unit',
        'stock',
        'minimum_stock',
        'price',
        'calculation_type',
        'calculation_divisor',
        'calculation_output_unit',
        'truck_load_price',
        'truck_load_quantity',
        'is_active',
        'is_customizable',
        'is_customizable',
    ];

    protected $casts = [
        'stock' => 'decimal:3',
        'reserved_stock' => 'decimal:3',
        'minimum_stock' => 'decimal:3',
        'price' => 'decimal:2',
        'calculation_divisor' => 'decimal:3',
        'truck_load_price' => 'decimal:2',
        'truck_load_quantity' => 'decimal:3',
        'is_active' => 'boolean',
        'is_customizable' => 'boolean',
    ];

    public function availableStock(): float
    {
        return max(0, (float) $this->stock);
    }

    public function sellingUnits(): HasMany
    {
        return $this->hasMany(ConsumableUnit::class)->orderBy('sort_order')->orderBy('id');
    }
}
