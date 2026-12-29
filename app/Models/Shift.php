<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shift extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id', 'cashbox_id', 'opened_by', 'closed_by', 'opened_at', 'closed_at',
        'opening_cash', 'expected_cash', 'actual_counted_cash', 'variance', 'status', 'is_locked', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'is_locked' => 'boolean',
            'opening_cash' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'actual_counted_cash' => 'decimal:2',
            'variance' => 'decimal:2',
        ];
    }

    public function cashbox(): BelongsTo
    {
        return $this->belongsTo(Cashbox::class);
    }
}
