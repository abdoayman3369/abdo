<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends Model
{
    use BelongsToStore, SoftDeletes;

    protected $fillable = [
        'store_id', 'product_id', 'manufacturer_id', 'sku', 'barcode', 'season', 'model_code',
        'color', 'size', 'fabric', 'default_cost_price', 'default_sale_price', 'average_cost',
        'min_stock_alert', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_cost_price' => 'decimal:2',
            'default_sale_price' => 'decimal:2',
            'average_cost' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function stockBalance(): HasOne
    {
        return $this->hasOne(StockBalance::class);
    }
}
