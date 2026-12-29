<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Manufacturer extends Model
{
    use BelongsToStore, SoftDeletes;

    protected $fillable = [
        'store_id', 'name', 'contact_name', 'phone', 'tax_id', 'commercial_id',
        'opening_balance', 'current_balance', 'payment_terms', 'notes', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'current_balance' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
