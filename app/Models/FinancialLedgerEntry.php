<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

class FinancialLedgerEntry extends Model
{
    use BelongsToStore;

    public $timestamps = false;

    protected $fillable = [
        'store_id', 'batch_id', 'business_date', 'occurred_at', 'account', 'customer_id', 'manufacturer_id',
        'cashbox_id', 'invoice_id', 'payment_id', 'expense_id', 'shift_id', 'debit', 'credit', 'memo',
        'reverses_entry_id', 'created_by', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
        ];
    }
}
