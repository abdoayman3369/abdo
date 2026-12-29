<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id', 'direction', 'method', 'counterparty_type', 'counterparty_id', 'cashbox_id', 'shift_id',
        'amount', 'unallocated_amount', 'business_date', 'paid_at', 'reference', 'notes',
        'reverses_payment_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'unallocated_amount' => 'decimal:2',
            'business_date' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }
}
