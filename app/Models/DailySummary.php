<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

class DailySummary extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id', 'business_date', 'sales_total', 'sales_return_total', 'purchase_total',
        'purchase_return_total', 'expense_total', 'cogs_total', 'cash_in', 'cash_out', 'invoice_count',
    ];

    protected function casts(): array
    {
        return ['business_date' => 'date'];
    }
}
