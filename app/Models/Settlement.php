<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

class Settlement extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id', 'customer_id', 'manufacturer_id', 'payment_id', 'amount', 'business_date', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'business_date' => 'date',
        ];
    }
}
