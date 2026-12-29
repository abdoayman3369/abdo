<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBalance extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id', 'product_variant_id', 'on_hand', 'sold_qty', 'purchased_qty',
        'returned_from_customers_qty', 'returned_to_manufacturers_qty', 'reserved_qty', 'damaged_qty',
    ];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
