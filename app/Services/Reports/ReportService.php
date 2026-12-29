<?php

namespace App\Services\Reports;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\DailySummary;
use App\Models\Invoice;
use App\Models\Manufacturer;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Services\Tenancy\CurrentStore;
use App\Support\BalanceLabel;
use App\Support\Money;
use Carbon\Carbon;

class ReportService
{
    public function __construct(private CurrentStore $currentStore) {}

    public function overview(array $filters): array
    {
        $query = DailySummary::query();
        $this->applyDates($query, $filters);
        $rows = $query->get();

        $sales = $rows->sum('sales_total');
        $returns = $rows->sum('sales_return_total');
        $cogs = $rows->sum('cogs_total');
        $expenses = $rows->sum('expense_total');

        return [
            'from' => $filters['from'] ?? null,
            'to' => $filters['to'] ?? null,
            'sales_total' => Money::of($sales),
            'sales_return_total' => Money::of($returns),
            'purchase_total' => Money::of($rows->sum('purchase_total')),
            'purchase_return_total' => Money::of($rows->sum('purchase_return_total')),
            'expense_total' => Money::of($expenses),
            'cogs_total' => Money::of($cogs),
            'net_sales' => Money::sub($sales, $returns),
            'gross_profit' => Money::sub(Money::sub($sales, $returns), $cogs),
            'net_profit' => Money::sub(Money::sub(Money::sub($sales, $returns), $cogs), $expenses),
            'cash_in' => Money::of($rows->sum('cash_in')),
            'cash_out' => Money::of($rows->sum('cash_out')),
            'days' => $rows,
        ];
    }

    public function manufacturers(array $filters): array
    {
        $manufacturers = Manufacturer::query()
            ->when($filters['manufacturer_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->orderBy('name')
            ->get();

        return $manufacturers->map(function (Manufacturer $manufacturer) use ($filters) {
            $movements = StockMovement::query()
                ->where('manufacturer_id', $manufacturer->id)
                ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('business_date', '>=', $from))
                ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('business_date', '<=', $to))
                ->when($filters['season'] ?? null, function ($q, $season) {
                    $q->whereIn('product_variant_id', ProductVariant::query()->where('season', $season)->pluck('id'));
                })
                ->when($filters['category_id'] ?? null, function ($q, $categoryId) {
                    $q->whereIn('product_variant_id', ProductVariant::query()->whereHas('product', fn ($p) => $p->where('category_id', $categoryId))->pluck('id'));
                })
                ->get();

            $sum = fn (string $type) => (int) $movements->where('movement_type', $type)->sum('quantity');

            $variantIds = ProductVariant::query()->where('manufacturer_id', $manufacturer->id)->pluck('id');
            $onHand = (int) StockBalance::query()->whereIn('product_variant_id', $variantIds)->sum('on_hand');

            return array_merge([
                'manufacturer_id' => $manufacturer->id,
                'name' => $manufacturer->name,
                'purchased_qty' => $sum('purchase_in'),
                'returned_to_manufacturer_qty' => $sum('purchase_return_out'),
                'sold_qty' => $sum('sale_out'),
                'returned_from_customers_qty' => $sum('sales_return_in'),
                'on_hand' => $onHand,
            ], BalanceLabel::forManufacturer($manufacturer->current_balance));
        })->all();
    }

    public function receivablesPayables(array $filters): array
    {
        $asOf = Carbon::parse($filters['to'] ?? now($this->currentStore->require()->timezone)->toDateString());

        return [
            'customers' => $this->aging('customer', Customer::query()->where('is_walk_in', false)->get(), $asOf, true),
            'manufacturers' => $this->aging('manufacturer', Manufacturer::query()->get(), $asOf, false),
        ];
    }

    public function inventoryMovement(array $filters): array
    {
        $query = StockMovement::query()->orderBy('id');
        $this->applyDates($query, $filters, 'business_date');
        if (! empty($filters['manufacturer_id'])) {
            $query->where('manufacturer_id', $filters['manufacturer_id']);
        }
        if (! empty($filters['season']) || ! empty($filters['category_id'])) {
            $variants = ProductVariant::query()
                ->when($filters['season'] ?? null, fn ($q, $season) => $q->where('season', $season))
                ->when($filters['category_id'] ?? null, fn ($q, $categoryId) => $q->whereHas('product', fn ($p) => $p->where('category_id', $categoryId)))
                ->pluck('id');
            $query->whereIn('product_variant_id', $variants);
        }

        return [
            'movements' => $query->limit(500)->get(),
            'balances' => StockBalance::query()->with('variant')->get(),
        ];
    }

    public function issuingAudit(array $filters): array
    {
        $query = AuditLog::query()
            ->where('store_id', $this->currentStore->require()->id)
            ->where('action', 'like', 'invoice.%')
            ->orderByDesc('id');
        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        return $query->limit(500)->get()->all();
    }

    public function statement(string $type, int $id): array
    {
        if ($type === 'customer') {
            $party = Customer::query()->findOrFail($id);
            $labels = BalanceLabel::forCustomer($party->current_balance);
            $entries = \App\Models\FinancialLedgerEntry::query()->where('customer_id', $id)->orderBy('id')->get();
        } else {
            $party = Manufacturer::query()->findOrFail($id);
            $labels = BalanceLabel::forManufacturer($party->current_balance);
            $entries = \App\Models\FinancialLedgerEntry::query()->where('manufacturer_id', $id)->orderBy('id')->get();
        }

        return [
            'party' => $party,
            'balance' => $labels,
            'entries' => $entries,
        ];
    }

    private function aging(string $counterpartyType, $parties, Carbon $asOf, bool $customer): array
    {
        return $parties->map(function ($party) use ($counterpartyType, $asOf, $customer) {
            $invoices = Invoice::query()
                ->where('counterparty_type', $counterpartyType)
                ->where('counterparty_id', $party->id)
                ->whereIn('status', [InvoiceStatus::Posted->value, InvoiceStatus::PartiallyPaid->value])
                ->whereIn('type', $customer ? [InvoiceType::Sale->value] : [InvoiceType::Purchase->value])
                ->get();

            $buckets = ['0_30' => '0.00', '31_60' => '0.00', '61_90' => '0.00', '90_plus' => '0.00'];
            foreach ($invoices as $invoice) {
                $days = $invoice->business_date->diffInDays($asOf);
                $key = $days <= 30 ? '0_30' : ($days <= 60 ? '31_60' : ($days <= 90 ? '61_90' : '90_plus'));
                $buckets[$key] = Money::add($buckets[$key], $invoice->remaining_amount);
            }

            $labels = $customer
                ? BalanceLabel::forCustomer($party->current_balance)
                : BalanceLabel::forManufacturer($party->current_balance);

            return array_merge([
                'id' => $party->id,
                'name' => $party->name,
                'aging' => $buckets,
            ], $labels);
        })->all();
    }

    private function applyDates($query, array $filters, string $column = 'business_date'): void
    {
        if (! empty($filters['from'])) {
            $query->whereDate($column, '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate($column, '<=', $filters['to']);
        }
    }
}
