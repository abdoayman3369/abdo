<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreUserPermission extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id', 'user_id', 'role_id', 'status',
        'max_discount_percent', 'max_discount_amount', 'allow_credit_sales', 'max_credit_limit',
        'require_manager_approval_above', 'can_issue_posted_directly', 'draft_only',
        'max_backdated_days', 'can_reprint_or_void_after_shift_close',
    ];

    protected function casts(): array
    {
        return [
            'allow_credit_sales' => 'boolean',
            'can_issue_posted_directly' => 'boolean',
            'draft_only' => 'boolean',
            'can_reprint_or_void_after_shift_close' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
