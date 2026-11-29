<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierProductPrice extends Model
{
    protected $fillable = ['supplier_id', 'product_id', 'unit_price', 'source', 'reference', 'recorded_at'];
    protected $casts = ['unit_price' => 'decimal:2', 'recorded_at' => 'datetime'];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
