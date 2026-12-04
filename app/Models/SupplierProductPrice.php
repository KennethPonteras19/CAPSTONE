<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SupplierProductPrice extends Model
{
    protected $fillable = ['supplier_id', 'product_id', 'unit_price', 'source', 'reference', 'recorded_at'];
    protected $casts = ['unit_price' => 'decimal:2', 'recorded_at' => 'datetime'];

    public function scopeWithPreviousPrice(Builder $query): Builder
    {
        $previous = self::query()->from('supplier_product_prices as previous')
            ->select('previous.unit_price')
            ->whereColumn('previous.supplier_id', 'supplier_product_prices.supplier_id')
            ->whereColumn('previous.product_id', 'supplier_product_prices.product_id')
            ->where(function (Builder $older) {
                $older->whereColumn('previous.recorded_at', '<', 'supplier_product_prices.recorded_at')
                    ->orWhere(fn (Builder $sameTime) => $sameTime
                        ->whereColumn('previous.recorded_at', 'supplier_product_prices.recorded_at')
                        ->whereColumn('previous.id', '<', 'supplier_product_prices.id'));
            })
            ->orderByDesc('previous.recorded_at')->orderByDesc('previous.id')->limit(1);

        return $query->addSelect(['previous_unit_price' => $previous]);
    }

    public function priceChangeInCents(): ?int
    {
        return $this->previous_unit_price === null ? null
            : (int) round($this->unit_price * 100) - (int) round($this->previous_unit_price * 100);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
