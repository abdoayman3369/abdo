<?php

namespace App\Services\Invoices;

use App\Enums\InvoiceType;
use App\Models\DocumentSequence;
use App\Services\Tenancy\CurrentStore;

class InvoiceNumberGenerator
{
    public function __construct(private CurrentStore $currentStore) {}

    public function next(InvoiceType $type, string $businessDate): string
    {
        $store = $this->currentStore->require();
        $period = substr($businessDate, 0, 4);

        $sequence = DocumentSequence::query()
            ->where('store_id', $store->id)
            ->where('document_type', $type->value)
            ->where('period', $period)
            ->lockForUpdate()
            ->first();

        if (! $sequence) {
            DocumentSequence::query()->create([
                'store_id' => $store->id,
                'document_type' => $type->value,
                'period' => $period,
                'next_number' => 1,
            ]);
            $sequence = DocumentSequence::query()
                ->where('store_id', $store->id)
                ->where('document_type', $type->value)
                ->where('period', $period)
                ->lockForUpdate()
                ->firstOrFail();
        }

        $number = $sequence->next_number;
        $sequence->next_number = $number + 1;
        $sequence->save();

        return sprintf('%s-%s-%s-%05d', $store->code, $type->prefix(), $period, $number);
    }
}
