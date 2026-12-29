<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id', 'cashbox_id', 'shift_id', 'payment_id', 'category', 'amount',
        'business_date', 'paid_at', 'notes', 'created_by', 'voided_at', 'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'business_date' => 'date',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }
}
