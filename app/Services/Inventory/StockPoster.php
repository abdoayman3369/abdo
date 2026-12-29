<?php

namespace App\Services\Inventory;

use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Services\Tenancy\CurrentStore;
use App\Support\ApiException;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;

class StockPoster
{
    public function __construct(
        private CurrentStore $currentStore,
        private DailyVariantSummaryWriter $dailySummaries,
    ) {}

    public function lockBalance(int $variantId): StockBalance
    {
        $balance = StockBalance::query()
            ->where('product_variant_id', $variantId)
            ->lockForUpdate()
            ->first();

        if (! $balance) {
            $balance = StockBalance::query()->create([
                'store_id' => $this->currentStore->require()->id,
                'product_variant_id' => $variantId,
            ]);
            $balance = StockBalance::query()->whereKey($balance->id)->lockForUpdate()->firstOrFail();
        }

        return $balance;
    }

    public function move(array $payload): StockMovement
    {
        $store = $this->currentStore->require();
        $variant = ProductVariant::query()->whereKey($payload['product_variant_id'])->lockForUpdate()->firstOrFail();
        $balance = $this->lockBalance($variant->id);
        $qty = (int) $payload['quantity'];
        $direction = $payload['direction'];
        $type = $payload['movement_type'];

        if ($direction === 'out' && ! $store->allow_negative_stock && ($balance->on_hand - $qty) < 0) {
            throw new ApiException('Insufficient stock for '.$variant->sku.'.', 'insufficient_stock');
        }

        $manufacturerId = $payload['manufacturer_id'] ?? $variant->manufacturer_id;
        if (! $manufacturerId) {
            throw new ApiException('Every stock movement requires a manufacturer.', 'manufacturer_required');
        }

        $movement = StockMovement::query()->create([
            'store_id' => $store->id,
            'product_variant_id' => $variant->id,
            'manufacturer_id' => $manufacturerId,
            'invoice_id' => $payload['invoice_id'] ?? null,
            'invoice_item_id' => $payload['invoice_item_id'] ?? null,
            'shift_id' => $payload['shift_id'] ?? null,
            'movement_type' => $type,
            'direction' => $direction,
            'quantity' => $qty,
            'unit_cost' => Money::of($payload['unit_cost'] ?? $variant->average_cost),
            'business_date' => $payload['business_date'],
            'occurred_at' => now(),
            'reverses_movement_id' => $payload['reverses_movement_id'] ?? null,
            'created_by' => Auth::id(),
            'created_at' => now(),
        ]);

        $delta = $direction === 'in' ? $qty : -$qty;
        $balance->on_hand += $delta;

        match ($type) {
            'sale_out' => $balance->sold_qty += $qty,
            'purchase_in' => $balance->purchased_qty += $qty,
            'sales_return_in' => $balance->returned_from_customers_qty += $qty,
            'purchase_return_out' => $balance->returned_to_manufacturers_qty += $qty,
            'damage_out' => $balance->damaged_qty += $qty,
            'void_reversal' => $this->reverseCounters($balance, $payload['original_type'] ?? null, $payload['original_direction'] ?? null, $qty),
            default => null,
        };

        $balance->save();

        $this->dailySummaries->record(
            $variant->id,
            $manufacturerId,
            $payload['business_date'],
            $type,
            $direction,
            $qty,
            (int) $balance->on_hand,
        );

        if ($type === 'purchase_in') {
            $this->applyPurchaseCost($variant, $balance->on_hand - $qty, $qty, $payload['unit_cost'] ?? $variant->default_cost_price);
        }

        return $movement;
    }

    public function reverse(StockMovement $original, string $businessDate): StockMovement
    {
        return $this->move([
            'product_variant_id' => $original->product_variant_id,
            'manufacturer_id' => $original->manufacturer_id,
            'invoice_id' => $original->invoice_id,
            'invoice_item_id' => $original->invoice_item_id,
            'shift_id' => $original->shift_id,
            'movement_type' => 'void_reversal',
            'direction' => $original->direction === 'in' ? 'out' : 'in',
            'quantity' => $original->quantity,
            'unit_cost' => $original->unit_cost,
            'business_date' => $businessDate,
            'reverses_movement_id' => $original->id,
            'original_type' => $original->movement_type,
            'original_direction' => $original->direction,
        ]);
    }

    private function reverseCounters(StockBalance $balance, ?string $originalType, ?string $originalDirection, int $qty): void
    {
        match ($originalType) {
            'sale_out' => $balance->sold_qty = max(0, $balance->sold_qty - $qty),
            'purchase_in' => $balance->purchased_qty = max(0, $balance->purchased_qty - $qty),
            'sales_return_in' => $balance->returned_from_customers_qty = max(0, $balance->returned_from_customers_qty - $qty),
            'purchase_return_out' => $balance->returned_to_manufacturers_qty = max(0, $balance->returned_to_manufacturers_qty - $qty),
            'damage_out' => $balance->damaged_qty = max(0, $balance->damaged_qty - $qty),
            default => null,
        };
    }

    private function applyPurchaseCost(ProductVariant $variant, int $oldQty, int $receivedQty, mixed $unitCost): void
    {
        $oldQty = max(0, $oldQty);
        $oldCost = Money::of($variant->average_cost ?: $variant->default_cost_price);
        $unitCost = Money::of($unitCost);
        $newQty = $oldQty + $receivedQty;

        if ($newQty <= 0) {
            $variant->average_cost = '0.00';
        } else {
            $total = Money::add(bcmul((string) $oldQty, $oldCost, 4), bcmul((string) $receivedQty, $unitCost, 4));
            $variant->average_cost = bcdiv($total, (string) $newQty, 2);
        }

        $variant->save();
    }
}
