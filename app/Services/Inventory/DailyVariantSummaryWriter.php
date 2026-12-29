<?php

namespace App\Services\Inventory;

use App\Models\DailyVariantSummary;
use App\Services\Tenancy\CurrentStore;

class DailyVariantSummaryWriter
{
    public function __construct(private CurrentStore $currentStore) {}

    public function record(int $variantId, ?int $manufacturerId, string $businessDate, string $type, string $direction, int $qty, int $closingQty): void
    {
        $storeId = $this->currentStore->require()->id;
        $row = DailyVariantSummary::query()->firstOrCreate(
            [
                'store_id' => $storeId,
                'product_variant_id' => $variantId,
                'business_date' => $businessDate,
            ],
            [
                'manufacturer_id' => $manufacturerId,
                'opening_qty' => $direction === 'in' ? $closingQty - $qty : $closingQty + $qty,
                'closing_qty' => $direction === 'in' ? $closingQty - $qty : $closingQty + $qty,
            ]
        );
        $row = DailyVariantSummary::query()->whereKey($row->id)->lockForUpdate()->firstOrFail();

        match ($type) {
            'purchase_in' => $row->purchased_qty += $qty,
            'sale_out' => $row->sold_qty += $qty,
            'sales_return_in' => $row->returned_in_qty += $qty,
            'purchase_return_out' => $row->returned_out_qty += $qty,
            'void_reversal' => $this->reverse($row, $direction, $qty),
            default => null,
        };

        $row->closing_qty = $closingQty;
        $row->manufacturer_id = $manufacturerId ?? $row->manufacturer_id;
        $row->save();
    }

    private function reverse(DailyVariantSummary $row, string $direction, int $qty): void
    {
        // A reversing "in" undoes a previous out, and vice versa.
        if ($direction === 'in') {
            if ($row->sold_qty >= $qty) {
                $row->sold_qty -= $qty;
            } elseif ($row->returned_out_qty >= $qty) {
                $row->returned_out_qty -= $qty;
            }
        } else {
            if ($row->purchased_qty >= $qty) {
                $row->purchased_qty -= $qty;
            } elseif ($row->returned_in_qty >= $qty) {
                $row->returned_in_qty -= $qty;
            }
        }
    }
}
