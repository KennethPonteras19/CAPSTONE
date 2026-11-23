<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    public const MAX_IMAGE_SIZE_KB = 10240;

    protected $appends = ['image_url'];

    protected $fillable = [
        'name',
        'category',
        'stock',
        'reorder_threshold',
        'brand',
        'stock_unit',
        'units_per_box',
        'price',
        'status',
        'image_path',
    ];

    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        return asset($this->hasBundledImage() ? $this->image_path : 'storage/'.$this->image_path);
    }

    public function hasBundledImage(): bool
    {
        return str_starts_with($this->image_path ?? '', 'images/products/');
    }

    public function boxStockLabel(?int $quantity = null): ?string
    {
        $unitsPerBox = (int) $this->units_per_box;
        if ($unitsPerBox < 1) {
            return null;
        }

        $quantity ??= (int) $this->stock;
        // An open box counts until the last selling unit is taken from it.
        $boxes = intdiv(max(0, $quantity) + $unitsPerBox - 1, $unitsPerBox);

        return $boxes.' '.($boxes === 1 ? 'box' : 'boxes')." ({$quantity} {$this->stock_unit})";
    }
}
