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
        'calculation_fields',
        'calculation_defaults',
        'is_active',
        'is_customizable',
    ];

    protected $casts = [
        'stock' => 'decimal:3',
        'reserved_stock' => 'decimal:3',
        'minimum_stock' => 'decimal:3',
        'price' => 'decimal:2',
        'calculation_divisor' => 'decimal:3',
        'calculation_fields' => 'array',
        'calculation_defaults' => 'array',
        'is_active' => 'boolean',
        'is_customizable' => 'boolean',
    ];

    public static function unitLabel(string $unit): string
    {
        return match (strtolower(trim($unit))) {
            'truckload', 'truck_load', 'truck load' => 'Elf (Truckload)',
            default => $unit,
        };
    }

    public function availableStock(): ?float
    {
        return $this->stock === null ? null : max(0, (float) $this->stock);
    }

    public function sellingUnits(): HasMany
    {
        return $this->hasMany(ConsumableUnit::class)->orderBy('sort_order')->orderBy('id');
    }
}
