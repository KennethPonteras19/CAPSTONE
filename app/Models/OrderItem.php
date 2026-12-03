<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['customization' => 'array'];

    public function scopeOnOpenOrders(Builder $query): Builder
    {
        return $query->whereIn('order_id', Order::query()->select('id')
            ->whereIn('status', ['Pending', 'Processing', 'Ready', 'Out for Delivery']));
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
