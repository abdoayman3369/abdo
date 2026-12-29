<?php

namespace App\Services\Reports;

use App\Models\Customer;
use App\Models\DailySummary;
use App\Models\DailyVariantSummary;
use App\Models\FinancialLedgerEntry;
use App\Models\Invoice;
use App\Models\Manufacturer;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\Tenancy\CurrentStore;
use App\Support\BalanceLabel;
use App\Support\Money;

class ReportService
{
    public function __construct(private CurrentStore $currentStore) {}

    public function overview(array $filters): array
    {
        $query = DailySummary::query();
        $this->applyDates($query, $filters);
        $rows = $query->orderBy('business_date')->get();

        $sales = $rows->sum('sales_total');
        $returns = $rows->sum('sales_return_total');
        $cogs = $rows->sum('cogs_total');
        $expenses = $rows->sum('expense_total');

        $customerReceivable = '0.00';
        $customerPayable = '0.00';
        foreach (Customer::query()->where('is_walk_in', false)->get(['current_balance']) as $customer) {
            if (Money::cmp($customer->current_balance, 0) > 0) {
                $customerReceivable = Money::add($customerReceivable, $customer->current_balance);
            } elseif (Money::cmp($customer->current_balance, 0) < 0) {
                $customerPayable = Money::add($customerPayable, Money::abs($customer->current_balance));
            }
        }

        $manufacturerPayable = '0.00';
        $manufacturerReceivable = '0.00';
        foreach (Manufacturer::query()->get(['current_balance']) as $manufacturer) {
            if (Money::cmp($manufacturer->current_balance, 0) > 0) {
                $manufacturerPayable = Money::add($manufacturerPayable, $manufacturer->current_balance);
            } elseif (Money::cmp($manufacturer->current_balance, 0) < 0) {
                $manufacturerReceivable = Money::add($manufacturerReceivable, Money::abs($manufacturer->current_balance));
            }
        }

        $receivables = Money::add($customerReceivable, $manufacturerReceivable);
        $payables = Money::add($manufacturerPayable, $customerPayable);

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
            'receivables_lina' => $receivables,
            'receivables_label_ar' => 'ليا',
            'payables_alayna' => $payables,
            'payables_label_ar' => 'عليا',
            'customer_receivables' => $customerReceivable,
            'customer_payables' => $customerPayable,
            'manufacturer_payables' => $manufacturerPayable,
            'manufacturer_receivables' => $manufacturerReceivable,
            'days' => $rows->map(fn (DailySummary $row) => [
                'business_date' => optional($row->business_date)?->toDateString(),
                'sales_total' => $row->sales_total,
                'sales_return_total' => $row->sales_return_total,
                'purchase_total' => $row->purchase_total,
                'expense_total' => $row->expense_total,
                'cogs_total' => $row->cogs_total,
            ])->all(),
        ];
    }

    public function manufacturers(array $filters): array
    {
        $manufacturers = Manufacturer::query()
            ->when($filters['manufacturer_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->orderBy('name')
            ->get();

        $variants = ProductVariant::query()
            ->with('stockBalance')
            ->when($filters['season'] ?? null, fn ($q, $season) => $q->where('season', $season))
            ->when($filters['category_id'] ?? null, fn ($q, $categoryId) => $q->whereHas('product', fn ($p) => $p->where('category_id', $categoryId)))
            ->get()
            ->groupBy('manufacturer_id');

        $period = ! empty($filters['from']) || ! empty($filters['to']);

        return $manufacturers->map(function (Manufacturer $manufacturer) use ($filters, $variants, $period) {
            $mine = $variants->get($manufacturer->id, collect());
            $variantIds = $mine->pluck('id');
            $onHand = 0;
            $stockValue = '0.00';
            $purchased = 0;
            $sold = 0;
            $returnedIn = 0;
            $returnedOut = 0;

            if ($period) {
                $summaries = DailyVariantSummary::query()
                    ->whereIn('product_variant_id', $variantIds)
                    ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('business_date', '>=', $from))
                    ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('business_date', '<=', $to))
                    ->get();
                $purchased = (int) $summaries->sum('purchased_qty');
                $sold = (int) $summaries->sum('sold_qty');
                $returnedIn = (int) $summaries->sum('returned_in_qty');
                $returnedOut = (int) $summaries->sum('returned_out_qty');
            }

            foreach ($mine as $variant) {
                $balance = $variant->stockBalance;
                $qty = (int) ($balance?->on_hand ?? 0);
                $onHand += $qty;
                $stockValue = Money::add($stockValue, Money::mul($qty, $variant->average_cost ?: $variant->default_cost_price));
                if (! $period && $balance) {
                    $purchased += (int) $balance->purchased_qty;
                    $sold += (int) $balance->sold_qty;
                    $returnedIn += (int) $balance->returned_from_customers_qty;
                    $returnedOut += (int) $balance->returned_to_manufacturers_qty;
                }
            }

            $labels = BalanceLabel::forManufacturer($manufacturer->current_balance);

            return array_merge([
                'manufacturer_id' => $manufacturer->id,
                'name' => $manufacturer->name,
                'purchased_qty' => $purchased,
                'returned_to_manufacturer_qty' => $returnedOut,
                'sold_qty' => $sold,
                'returned_from_customers_qty' => $returnedIn,
                'on_hand' => $onHand,
                'stock_value' => $stockValue,
                'payable_alayna' => $labels['balance_side'] === 'payable' ? $labels['balance_amount'] : '0.00',
                'receivable_lina' => $labels['balance_side'] === 'receivable' ? $labels['balance_amount'] : '0.00',
                'aging' => [
                    '0_30' => Money::of($manufacturer->aging_0_30),
                    '31_60' => Money::of($manufacturer->aging_31_60),
                    '61_90' => Money::of($manufacturer->aging_61_90),
                    '90_plus' => Money::of($manufacturer->aging_90_plus),
                ],
            ], $labels);
        })->all();
    }

    public function receivablesPayables(array $filters): array
    {
        return [
            'as_of' => $filters['to'] ?? now($this->currentStore->require()->timezone)->toDateString(),
            'customers' => Customer::query()->where('is_walk_in', false)->orderBy('name')->get()->map(function (Customer $customer) {
                return array_merge([
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'aging' => [
                        '0_30' => Money::of($customer->aging_0_30),
                        '31_60' => Money::of($customer->aging_31_60),
                        '61_90' => Money::of($customer->aging_61_90),
                        '90_plus' => Money::of($customer->aging_90_plus),
                    ],
                ], BalanceLabel::forCustomer($customer->current_balance));
            })->all(),
            'manufacturers' => Manufacturer::query()->orderBy('name')->get()->map(function (Manufacturer $manufacturer) {
                return array_merge([
                    'id' => $manufacturer->id,
                    'name' => $manufacturer->name,
                    'aging' => [
                        '0_30' => Money::of($manufacturer->aging_0_30),
                        '31_60' => Money::of($manufacturer->aging_31_60),
                        '61_90' => Money::of($manufacturer->aging_61_90),
                        '90_plus' => Money::of($manufacturer->aging_90_plus),
                    ],
                ], BalanceLabel::forManufacturer($manufacturer->current_balance));
            })->all(),
        ];
    }

    public function inventoryMovement(array $filters): array
    {
        $variants = ProductVariant::query()
            ->with('stockBalance')
            ->when($filters['manufacturer_id'] ?? null, fn ($q, $id) => $q->where('manufacturer_id', $id))
            ->when($filters['season'] ?? null, fn ($q, $season) => $q->where('season', $season))
            ->when($filters['category_id'] ?? null, fn ($q, $categoryId) => $q->whereHas('product', fn ($p) => $p->where('category_id', $categoryId)))
            ->orderBy('sku')
            ->get();

        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $rows = [];
        $alerts = [];

        foreach ($variants as $variant) {
            $balance = $variant->stockBalance;
            $onHand = (int) ($balance?->on_hand ?? 0);
            $summaries = DailyVariantSummary::query()
                ->where('product_variant_id', $variant->id)
                ->when($from, fn ($q) => $q->whereDate('business_date', '>=', $from))
                ->when($to, fn ($q) => $q->whereDate('business_date', '<=', $to))
                ->orderBy('business_date')
                ->get();

            if ($summaries->isNotEmpty()) {
                $opening = (int) $summaries->first()->opening_qty;
                $closing = (int) $summaries->last()->closing_qty;
                $purchased = (int) $summaries->sum('purchased_qty');
                $sold = (int) $summaries->sum('sold_qty');
                $returnedIn = (int) $summaries->sum('returned_in_qty');
                $returnedOut = (int) $summaries->sum('returned_out_qty');
            } else {
                $prior = null;
                if ($from) {
                    $prior = DailyVariantSummary::query()
                        ->where('product_variant_id', $variant->id)
                        ->whereDate('business_date', '<', $from)
                        ->orderByDesc('business_date')
                        ->first();
                }
                $opening = $prior ? (int) $prior->closing_qty : $onHand;
                $closing = $opening;
                $purchased = $sold = $returnedIn = $returnedOut = 0;
            }

            $row = [
                'product_variant_id' => $variant->id,
                'sku' => $variant->sku,
                'manufacturer_id' => $variant->manufacturer_id,
                'opening_qty' => $opening,
                'purchased_qty' => $purchased,
                'sold_qty' => $sold,
                'returned_in_qty' => $returnedIn,
                'returned_out_qty' => $returnedOut,
                'closing_qty' => $closing,
                'on_hand' => $onHand,
                'min_stock_alert' => (int) $variant->min_stock_alert,
                'low_stock' => $onHand <= (int) $variant->min_stock_alert,
            ];
            $rows[] = $row;
            if ($row['low_stock']) {
                $alerts[] = [
                    'product_variant_id' => $variant->id,
                    'sku' => $variant->sku,
                    'on_hand' => $onHand,
                    'min_stock_alert' => (int) $variant->min_stock_alert,
                ];
            }
        }

        return [
            'from' => $from,
            'to' => $to,
            'variants' => $rows,
            'low_stock_alerts' => $alerts,
        ];
    }

    public function issuingAudit(array $filters): array
    {
        $invoices = Invoice::query()
            ->whereNotNull('issued_at')
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('business_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('business_date', '<=', $to))
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $userIds = $invoices->flatMap(fn (Invoice $invoice) => [
            $invoice->issued_by, $invoice->approved_by, $invoice->discounted_by, $invoice->voided_by,
        ])->filter()->unique()->values();
        $users = User::query()->whereIn('id', $userIds)->get(['id', 'name', 'email'])->keyBy('id');

        $actor = function (?int $id) use ($users) {
            if (! $id || ! $users->has($id)) {
                return null;
            }

            return ['id' => $id, 'name' => $users[$id]->name, 'email' => $users[$id]->email];
        };

        return $invoices->map(fn (Invoice $invoice) => [
            'invoice_id' => $invoice->id,
            'number' => $invoice->number,
            'type' => $invoice->type?->value ?? $invoice->type,
            'status' => $invoice->status?->value ?? $invoice->status,
            'business_date' => optional($invoice->business_date)?->toDateString(),
            'discount' => $invoice->discount,
            'issued_by' => $actor($invoice->issued_by),
            'approved_by' => $actor($invoice->approved_by),
            'discounted_by' => $actor($invoice->discounted_by),
            'voided_by' => $actor($invoice->voided_by),
            'void_reason' => $invoice->void_reason,
        ])->all();
    }

    public function statement(string $type, int $id): array
    {
        if ($type === 'customer') {
            $party = Customer::query()->findOrFail($id);
            $labels = BalanceLabel::forCustomer($party->current_balance);
            $entries = FinancialLedgerEntry::query()->where('customer_id', $id)->orderBy('id')->limit(500)->get();
        } else {
            $party = Manufacturer::query()->findOrFail($id);
            $labels = BalanceLabel::forManufacturer($party->current_balance);
            $entries = FinancialLedgerEntry::query()->where('manufacturer_id', $id)->orderBy('id')->limit(500)->get();
        }

        return [
            'party' => $party,
            'balance' => $labels,
            'entries' => $entries->map(fn (FinancialLedgerEntry $entry) => [
                'id' => $entry->id,
                'business_date' => optional($entry->business_date)?->toDateString(),
                'account' => $entry->account,
                'debit' => $entry->debit,
                'credit' => $entry->credit,
                'memo' => $entry->memo,
                'invoice_id' => $entry->invoice_id,
                'payment_id' => $entry->payment_id,
            ])->all(),
        ];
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
