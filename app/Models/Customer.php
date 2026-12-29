<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use BelongsToStore, SoftDeletes;

    protected $fillable = [
        'store_id', 'name', 'phone', 'address', 'credit_limit', 'opening_balance',
        'current_balance', 'aging_0_30', 'aging_31_60', 'aging_61_90', 'aging_90_plus', 'is_walk_in', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'opening_balance' => 'decimal:2',
            'current_balance' => 'decimal:2',
            'aging_0_30' => 'decimal:2',
            'aging_31_60' => 'decimal:2',
            'aging_61_90' => 'decimal:2',
            'aging_90_plus' => 'decimal:2',
            'is_walk_in' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
