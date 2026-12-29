<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    use BelongsToStore;

    public $timestamps = false;

    protected $fillable = [
        'store_id', 'product_variant_id', 'manufacturer_id', 'invoice_id', 'invoice_item_id', 'shift_id',
        'movement_type', 'direction', 'quantity', 'unit_cost', 'business_date', 'occurred_at',
        'reverses_movement_id', 'created_by', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
            'unit_cost' => 'decimal:2',
        ];
    }
}
