<?php

namespace App\Services\Reports;

use App\Models\DailySummary;
use App\Services\Tenancy\CurrentStore;
use App\Support\Money;

class DailySummaryService
{
    public function __construct(private CurrentStore $currentStore) {}

    public function bump(string $businessDate, array $deltas): DailySummary
    {
        $storeId = $this->currentStore->require()->id;
        $summary = DailySummary::query()->firstOrCreate(
            ['store_id' => $storeId, 'business_date' => $businessDate],
            []
        );
        $summary = DailySummary::query()->whereKey($summary->id)->lockForUpdate()->firstOrFail();

        foreach ($deltas as $field => $amount) {
            if ($field === 'invoice_count') {
                $summary->invoice_count = (int) $summary->invoice_count + (int) $amount;
            } else {
                $summary->{$field} = Money::add($summary->{$field}, $amount);
            }
        }

        $summary->save();

        return $summary;
    }
}
