<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id', 'type', 'status', 'number', 'counterparty_type', 'counterparty_id',
        'reference_invoice_id', 'cashbox_id', 'shift_id', 'business_date', 'day_reference', 'issued_at',
        'subtotal', 'discount', 'tax', 'shipping', 'total', 'paid_amount', 'remaining_amount', 'notes',
        'issued_by', 'approved_by', 'discounted_by', 'created_by', 'posted_at', 'voided_by', 'voided_at', 'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'type' => InvoiceType::class,
            'status' => InvoiceStatus::class,
            'business_date' => 'date',
            'day_reference' => 'date',
            'issued_at' => 'datetime',
            'posted_at' => 'datetime',
            'voided_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'shipping' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'remaining_amount' => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function referenceInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'reference_invoice_id');
    }
}
