<?php

namespace App\Models;

use App\Support\SearchTerms;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    public const DELETED_AT = 'archived_at';

    public const MAX_IMAGE_SIZE_KB = 10240;

    protected $appends = ['image_url'];

    protected $fillable = [
        'name',
        'category',
        'category_group',
        'size',
        'stock',
        'reorder_threshold',
        'brand',
        'stock_unit',
        'units_per_box',
        'price',
        'price_pending',
        'status',
        'image_path',
    ];

    public function scopeMatchingSearch(Builder $query, ?string $search): Builder
    {
        return SearchTerms::apply($query, $search, ['name', 'category', 'category_group', 'brand']);
    }

    public function scopeSellable(Builder $query): Builder
    {
        return $query->where(fn (Builder $products) => $products
            ->where('price_pending', false)->orWhere('price', '>', 0));
    }

    public function isPricePending(): bool
    {
        return $this->price_pending && (float) $this->price <= 0;
    }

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

    public function availableStock(): int
    {
        return $this->isPricePending() ? 0 : max(0, (int) $this->stock);
    }

    public function boxesInStock(?int $quantity = null): ?int
    {
        $unitsPerBox = (int) $this->units_per_box;
        if ($unitsPerBox < 1) {
            return null;
        }

        $quantity ??= (int) $this->stock;
        // An open box counts until the last selling unit is taken from it.
        return intdiv(max(0, $quantity) + $unitsPerBox - 1, $unitsPerBox);
    }

    public function boxStockLabel(?int $quantity = null): ?string
    {
        $quantity ??= (int) $this->stock;
        $boxes = $this->boxesInStock($quantity);
        if ($boxes === null) {
            return null;
        }

        return $boxes.' '.($boxes === 1 ? 'box' : 'boxes')." ({$quantity} {$this->stock_unit})";
    }
}
