<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Store extends Model
{
    protected $fillable = [
        'name', 'code', 'phone', 'address', 'currency', 'timezone', 'receipt_header',
        'fiscal_lock_date', 'allow_negative_stock', 'default_tax_rate', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'receipt_header' => 'array',
            'fiscal_lock_date' => 'date',
            'allow_negative_stock' => 'boolean',
            'is_active' => 'boolean',
            'default_tax_rate' => 'decimal:4',
        ];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(StoreUserPermission::class);
    }
}
