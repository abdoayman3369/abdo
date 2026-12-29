<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyVariantSummary extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id', 'product_variant_id', 'manufacturer_id', 'business_date',
        'opening_qty', 'purchased_qty', 'sold_qty', 'returned_in_qty', 'returned_out_qty', 'closing_qty',
    ];

    protected function casts(): array
    {
        return ['business_date' => 'date'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
