<?php

namespace App\Services\Inventory;

use App\Models\Manufacturer;
use App\Services\Ledger\LedgerPoster;
use App\Services\Tenancy\CurrentStore;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class OpeningStockPoster
{
    public function __construct(
        private CurrentStore $currentStore,
        private StockPoster $stock,
        private LedgerPoster $ledger,
    ) {}

    public function receive(int $variantId, int $manufacturerId, int $quantity, mixed $unitCost, string $businessDate): void
    {
        DB::transaction(function () use ($variantId, $manufacturerId, $quantity, $unitCost, $businessDate) {
            $this->stock->move([
                'product_variant_id' => $variantId,
                'manufacturer_id' => $manufacturerId,
                'movement_type' => 'purchase_in',
                'direction' => 'in',
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'business_date' => $businessDate,
            ]);

            $amount = Money::mul($unitCost, $quantity);
            if (Money::isZero($amount)) {
                return;
            }

            $manufacturer = Manufacturer::query()->whereKey($manufacturerId)->lockForUpdate()->firstOrFail();
            $manufacturer->opening_balance = Money::add($manufacturer->opening_balance, $amount);
            $manufacturer->save();

            $this->ledger->post([
                ['account' => 'inventory', 'debit' => $amount, 'credit' => 0, 'memo' => 'Opening stock'],
                ['account' => 'manufacturer', 'manufacturer_id' => $manufacturerId, 'debit' => 0, 'credit' => $amount, 'memo' => 'Opening stock'],
            ], $businessDate);
        });
    }
}
