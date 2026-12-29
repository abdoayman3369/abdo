<?php

namespace App\Services\Invoices;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Customer;
use App\Models\FinancialLedgerEntry;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceStatusEvent;
use App\Models\Manufacturer;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Services\Access\IssuingPolicyResolver;
use App\Services\Audit\AuditLogger;
use App\Services\Cash\ShiftService;
use App\Services\Inventory\StockPoster;
use App\Services\Ledger\LedgerPoster;
use App\Services\Payments\PaymentService;
use App\Services\Reports\AgingCache;
use App\Services\Reports\DailySummaryService;
use App\Services\Tenancy\CurrentStore;
use App\Support\ApiException;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function __construct(
        private CurrentStore $currentStore,
        private InvoiceCalculator $calculator,
        private InvoiceNumberGenerator $numbers,
        private IssuingPolicyResolver $policies,
        private StockPoster $stock,
        private LedgerPoster $ledger,
        private PaymentService $payments,
        private ShiftService $shifts,
        private DailySummaryService $summaries,
        private AgingCache $aging,
        private AuditLogger $audit,
    ) {}

    public function createDraft(array $data): Invoice
    {
        return DB::transaction(function () use ($data) {
            $invoice = $this->persistDraft(new Invoice, $data);
            $this->transition($invoice, null, InvoiceStatus::Draft->value, 'created');
            $this->audit->record('invoice.created', $invoice, null, $invoice->load('items')->toArray());

            return $invoice->load('items');
        });
    }

    public function updateDraft(Invoice $invoice, array $data): Invoice
    {
        return DB::transaction(function () use ($invoice, $data) {
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->status !== InvoiceStatus::Draft) {
                throw new ApiException('Only draft invoices can be edited.', 'invoice_not_draft');
            }
            $before = $invoice->load('items')->toArray();
            $invoice = $this->persistDraft($invoice, $data);
            $this->audit->record('invoice.updated', $invoice, $before, $invoice->load('items')->toArray());

            return $invoice->load('items');
        });
    }

    public function deleteDraft(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->status !== InvoiceStatus::Draft) {
                throw new ApiException('Only draft invoices can be deleted.', 'invoice_not_draft');
            }
            $invoice->items()->delete();
            $invoice->delete();
        });
    }

    public function submit(Invoice $invoice, array $data = []): Invoice
    {
        return DB::transaction(function () use ($invoice, $data) {
            $invoice = $this->lockInvoice($invoice);
            if (! in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::PendingApproval], true) && $invoice->status !== InvoiceStatus::Draft) {
                // keep going
            }
            if ($invoice->status !== InvoiceStatus::Draft) {
                throw new ApiException('Only draft invoices can be submitted.', 'invoice_not_draft');
            }

            $decision = $this->evaluateIssue($invoice, $data, posting: true);
            if ($decision['needs_approval']) {
                $this->transition($invoice, $invoice->status->value, InvoiceStatus::PendingApproval->value, $decision['reason']);
                $invoice->status = InvoiceStatus::PendingApproval;
                $invoice->save();
                $this->audit->record('invoice.submitted', $invoice, null, $invoice->toArray());

                return $invoice->fresh('items');
            }

            return $this->postLocked($invoice, $data);
        });
    }

    public function approve(Invoice $invoice, array $data = []): Invoice
    {
        return DB::transaction(function () use ($invoice, $data) {
            $invoice = $this->lockInvoice($invoice);
            if ($invoice->status !== InvoiceStatus::PendingApproval) {
                throw new ApiException('Invoice is not pending approval.', 'invoice_not_pending');
            }

            $membership = $this->currentStore->membership();
            if (! $this->policies->can($membership, 'invoices.approve')) {
                throw new ApiException('You cannot approve invoices.', 'approval_forbidden', 403);
            }

            $this->evaluateIssue($invoice, $data, posting: true, approving: true);
            $invoice->approved_by = Auth::id();
            $invoice->save();

            return $this->postLocked($invoice, $data);
        });
    }

    public function reject(Invoice $invoice, string $reason): Invoice
    {
        return DB::transaction(function () use ($invoice, $reason) {
            $invoice = $this->lockInvoice($invoice);
            if ($invoice->status !== InvoiceStatus::PendingApproval) {
                throw new ApiException('Invoice is not pending approval.', 'invoice_not_pending');
            }
            $this->transition($invoice, $invoice->status->value, InvoiceStatus::Draft->value, $reason);
            $invoice->status = InvoiceStatus::Draft;
            $invoice->save();
            $this->audit->record('invoice.rejected', $invoice, null, ['reason' => $reason]);

            return $invoice->fresh('items');
        });
    }

    public function void(Invoice $invoice, string $reason): Invoice
    {
        return DB::transaction(function () use ($invoice, $reason) {
            $invoice = $this->lockInvoice($invoice);
            if (! $invoice->status->isIssued()) {
                throw new ApiException('Only issued invoices can be voided.', 'invoice_not_issued');
            }

            $membership = $this->currentStore->membership();
            $policy = $this->policies->resolve($membership);
            if (! $this->policies->can($membership, 'invoices.void')) {
                throw new ApiException('You cannot void invoices.', 'void_forbidden', 403);
            }

            if ($invoice->shift_id) {
                $shift = $invoice->shift()->first() ?? \App\Models\Shift::query()->find($invoice->shift_id);
                if ($shift && $shift->status !== 'open' && ! $policy['can_reprint_or_void_after_shift_close']) {
                    throw new ApiException('Voiding after shift close is not allowed.', 'void_after_shift_close');
                }
            }

            $hasReturns = Invoice::query()
                ->where('reference_invoice_id', $invoice->id)
                ->whereNotIn('status', [InvoiceStatus::Draft->value, InvoiceStatus::Voided->value])
                ->exists();
            if ($hasReturns) {
                throw new ApiException('Void returns before voiding the original invoice.', 'invoice_has_returns');
            }

            $businessDate = now($this->currentStore->require()->timezone)->toDateString();
            $this->payments->assertFiscalOpen($businessDate);

            foreach ($invoice->allocations()->with('payment')->get() as $allocation) {
                $payment = $allocation->payment;
                $this->payments->createWithinTransaction([
                    'direction' => $payment->direction === 'in' ? 'out' : 'in',
                    'method' => $payment->method === 'offset' ? 'cash' : $payment->method,
                    'counterparty_type' => $payment->counterparty_type,
                    'counterparty_id' => $payment->counterparty_id,
                    'cashbox_id' => $payment->cashbox_id,
                    'amount' => $allocation->amount,
                    'business_date' => $businessDate,
                    'notes' => 'Void reversal of payment '.$payment->id,
                    'allocations' => [],
                ]);
            }

            $movements = StockMovement::query()->where('invoice_id', $invoice->id)->whereNull('reverses_movement_id')->lockForUpdate()->get();
            foreach ($movements as $movement) {
                $this->stock->reverse($movement, $businessDate);
            }

            $entries = FinancialLedgerEntry::query()->where('invoice_id', $invoice->id)->whereNull('reverses_entry_id')->whereNull('payment_id')->get();
            if ($entries->isNotEmpty()) {
                $this->ledger->reverseBatchEntries($entries, $businessDate, ['invoice_id' => $invoice->id]);
            }

            $this->bumpSummary($invoice, $businessDate, reverse: true);

            $before = $invoice->toArray();
            $this->transition($invoice, $invoice->status->value, InvoiceStatus::Voided->value, $reason);
            $invoice->status = InvoiceStatus::Voided;
            $invoice->voided_by = Auth::id();
            $invoice->voided_at = now();
            $invoice->void_reason = $reason;
            $invoice->save();
            $this->aging->refreshInvoiceParty($invoice);
            $this->audit->record('invoice.voided', $invoice, $before, $invoice->fresh()->toArray());

            return $invoice->fresh('items');
        });
    }

    private function persistDraft(Invoice $invoice, array $data): Invoice
    {
        $store = $this->currentStore->require();
        $type = InvoiceType::from($data['type'] ?? $invoice->type?->value);
        $membership = $this->currentStore->membership();
        if (! $this->policies->can($membership, $type->permission())) {
            throw new ApiException('You cannot create this invoice type.', 'invoice_type_forbidden', 403);
        }

        $counterparty = $this->resolveCounterparty($type, $data);
        $businessDate = $data['business_date'] ?? now($store->timezone)->toDateString();
        if (! empty($data['reference_invoice_id'])) {
            $invoice->reference_invoice_id = $data['reference_invoice_id'];
        }
        $items = $this->normalizeItems($type, $data['items'] ?? [], $invoice);
        $totals = $this->calculator->calculate(
            $items,
            $data['discount'] ?? 0,
            $data['shipping'] ?? 0,
            $store->default_tax_rate,
        );

        $invoice->fill([
            'type' => $type,
            'status' => InvoiceStatus::Draft,
            'counterparty_type' => $type->counterpartyType(),
            'counterparty_id' => $counterparty,
            'reference_invoice_id' => $data['reference_invoice_id'] ?? $invoice->reference_invoice_id,
            'cashbox_id' => $data['cashbox_id'] ?? $invoice->cashbox_id,
            'business_date' => $businessDate,
            'day_reference' => $data['day_reference'] ?? $businessDate,
            'subtotal' => $totals['subtotal'],
            'discount' => $totals['discount'],
            'tax' => $totals['tax'],
            'shipping' => $totals['shipping'],
            'total' => $totals['total'],
            'paid_amount' => 0,
            'remaining_amount' => $totals['total'],
            'notes' => $data['notes'] ?? $invoice->notes,
            'created_by' => $invoice->created_by ?? Auth::id(),
        ])->save();

        $invoice->items()->delete();
        foreach ($totals['items'] as $item) {
            InvoiceItem::query()->create([
                'invoice_id' => $invoice->id,
                'product_variant_id' => $item['product_variant_id'],
                'manufacturer_id' => $item['manufacturer_id'],
                'reference_invoice_item_id' => $item['reference_invoice_item_id'] ?? null,
                'description' => $item['description'] ?? null,
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'discount' => $item['discount'],
                'tax' => $item['tax'],
                'line_total' => $item['line_total'],
            ]);
        }

        return $invoice->fresh('items');
    }

    private function postLocked(Invoice $invoice, array $data): Invoice
    {
        $store = $this->currentStore->require();
        $invoice->load('items.variant');
        $type = $invoice->type;
        $businessDate = $invoice->business_date->toDateString();
        $this->payments->assertFiscalOpen($businessDate);

        $shiftId = null;
        if (! empty($data['payment']['method']) && $data['payment']['method'] === 'cash') {
            $cashboxId = $data['payment']['cashbox_id'] ?? $invoice->cashbox_id;
            $shiftId = $this->shifts->requireOpenCashShift((int) $cashboxId)->id;
        }

        $cogs = '0.00';
        foreach ($invoice->items as $item) {
            $variant = ProductVariant::query()->whereKey($item->product_variant_id)->lockForUpdate()->firstOrFail();
            $manufacturerId = $item->manufacturer_id ?: $variant->manufacturer_id;
            $unitCost = $this->unitCostForPost($type, $item, $variant);

            $item->manufacturer_id = $manufacturerId;
            $item->unit_cost_at_sale = $unitCost;
            $item->save();

            if ($type === InvoiceType::PurchaseReturn) {
                $balance = $this->stock->lockBalance($variant->id);
                if (($balance->returned_to_manufacturers_qty + $item->quantity) > $balance->purchased_qty) {
                    throw new ApiException('Purchase return exceeds purchased history.', 'purchase_history_exceeded');
                }
            }

            [$movementType, $direction] = $this->stockEffect($type);
            $this->stock->move([
                'product_variant_id' => $variant->id,
                'manufacturer_id' => $manufacturerId,
                'invoice_id' => $invoice->id,
                'invoice_item_id' => $item->id,
                'shift_id' => $shiftId,
                'movement_type' => $movementType,
                'direction' => $direction,
                'quantity' => $item->quantity,
                'unit_cost' => $unitCost,
                'business_date' => $businessDate,
            ]);

            $cogs = Money::add($cogs, Money::mul($unitCost, $item->quantity));
        }

        $this->postInvoiceLedger($invoice, $cogs);

        $invoice->number = $this->numbers->next($type, $businessDate);
        $invoice->status = InvoiceStatus::Posted;
        $invoice->issued_by = Auth::id();
        $invoice->issued_at = now();
        $invoice->posted_at = now();
        if (Money::cmp($invoice->discount, 0) > 0) {
            $invoice->discounted_by = Auth::id();
        }
        $invoice->shift_id = $shiftId;
        $invoice->paid_amount = 0;
        $invoice->remaining_amount = $invoice->total;
        $invoice->save();
        $this->transition($invoice, InvoiceStatus::Draft->value, InvoiceStatus::Posted->value, 'posted');

        $this->bumpSummary($invoice, $businessDate, reverse: false, cogs: $cogs);
        $this->aging->refreshInvoiceParty($invoice);

        if (! empty($data['payment'])) {
            $payment = $data['payment'];
            $this->payments->createWithinTransaction([
                'direction' => in_array($type, [InvoiceType::Sale, InvoiceType::PurchaseReturn], true) ? 'in' : 'out',
                'method' => $payment['method'],
                'counterparty_type' => $invoice->counterparty_type,
                'counterparty_id' => $invoice->counterparty_id,
                'cashbox_id' => $payment['cashbox_id'] ?? $invoice->cashbox_id,
                'amount' => $payment['amount'] ?? $invoice->total,
                'business_date' => $businessDate,
                'allocations' => [
                    ['invoice_id' => $invoice->id, 'amount' => Money::min($payment['amount'] ?? $invoice->total, $invoice->total)],
                ],
            ]);
            $invoice->refresh();
        }

        $this->audit->record('invoice.posted', $invoice, null, $invoice->fresh('items')->toArray());

        return $invoice->fresh('items');
    }

    private function evaluateIssue(Invoice $invoice, array $data, bool $posting, bool $approving = false): array
    {
        $membership = $this->currentStore->membership();
        $policy = $this->policies->resolve($membership);
        $store = $this->currentStore->require();
        $invoice->load('items.variant');

        if (! $this->policies->can($membership, $invoice->type->permission()) && ! $approving) {
            throw new ApiException('You cannot issue this invoice type.', 'invoice_type_forbidden', 403);
        }

        $today = now($store->timezone)->toDateString();
        $businessDate = $invoice->business_date->toDateString();
        if ($businessDate > $today) {
            throw new ApiException('Future business dates are not allowed.', 'future_date_forbidden');
        }
        if ($businessDate < $today) {
            $days = Carbon::parse($businessDate)->diffInDays(Carbon::parse($today));
            if (! $this->policies->can($membership, 'invoices.backdate') || $days > (int) $policy['max_backdated_days']) {
                throw new ApiException('Backdating exceeds the issuing policy.', 'backdate_forbidden');
            }
        }

        $discountPercent = Money::isZero($invoice->subtotal) ? '0.00' : bcmul(bcdiv(Money::of($invoice->discount), Money::of($invoice->subtotal), 4), '100', 2);
        $overDiscount = Money::cmp($discountPercent, $policy['max_discount_percent']) > 0
            || ($policy['max_discount_amount'] !== null && Money::cmp($invoice->discount, $policy['max_discount_amount']) > 0);

        if ($overDiscount && ! $this->policies->can($membership, 'invoices.discount.override') && ! $approving) {
            return ['needs_approval' => true, 'reason' => 'discount_cap_exceeded'];
        }
        if ($overDiscount && $approving && Money::cmp($discountPercent, $policy['max_discount_percent']) > 0 && ! $this->policies->can($membership, 'invoices.discount.override')) {
            throw new ApiException('Discount exceeds the approver policy.', 'discount_cap_exceeded');
        }

        foreach ($invoice->items as $item) {
            $default = $invoice->type === InvoiceType::Purchase || $invoice->type === InvoiceType::PurchaseReturn
                ? $item->variant->default_cost_price
                : $item->variant->default_sale_price;
            if (Money::cmp($item->unit_price, $default) !== 0 && ! $this->policies->can($membership, 'invoices.discount.override') && ! $approving) {
                return ['needs_approval' => true, 'reason' => 'price_override'];
            }
        }

        $willPay = isset($data['payment']['amount']) ? Money::of($data['payment']['amount']) : (isset($data['payment']) ? Money::of($invoice->total) : '0.00');
        $remaining = Money::sub($invoice->total, $willPay);
        if (Money::cmp($remaining, 0) > 0 && $invoice->counterparty_type === 'customer') {
            $customer = Customer::query()->findOrFail($invoice->counterparty_id);
            if ($customer->is_walk_in) {
                throw new ApiException('Walk-in customers cannot take credit.', 'walk_in_credit_forbidden');
            }
            if (! $policy['allow_credit_sales'] || ! $this->policies->can($membership, 'invoices.credit.issue')) {
                if (! $approving) {
                    return ['needs_approval' => true, 'reason' => 'credit_forbidden'];
                }
                throw new ApiException('Credit sales are not allowed.', 'credit_forbidden');
            }
            $projected = Money::add($customer->current_balance, $remaining);
            $limit = $policy['max_credit_limit'] ?? $customer->credit_limit;
            if ($limit !== null && Money::cmp($projected, $limit) > 0) {
                throw new ApiException('Customer credit limit exceeded.', 'credit_limit_exceeded');
            }
        }

        $needsApproval = false;
        $reason = null;
        if ($policy['require_manager_approval_above'] !== null && Money::cmp($invoice->total, $policy['require_manager_approval_above']) > 0 && ! $approving && ! $this->policies->can($membership, 'invoices.approve')) {
            $needsApproval = true;
            $reason = 'approval_threshold';
        }

        if (! $approving && ($policy['draft_only'] || ! $policy['can_issue_posted_directly'])) {
            $needsApproval = true;
            $reason = $reason ?? 'draft_only';
        }

        return ['needs_approval' => $needsApproval, 'reason' => $reason];
    }

    private function postInvoiceLedger(Invoice $invoice, string $cogs): void
    {
        $total = Money::of($invoice->total);
        $date = $invoice->business_date->toDateString();
        $lines = [];

        if ($invoice->type === InvoiceType::Sale) {
            $lines[] = ['account' => 'customer', 'customer_id' => $invoice->counterparty_id, 'debit' => $total, 'credit' => 0, 'memo' => 'Sale'];
            $lines[] = ['account' => 'sales', 'debit' => 0, 'credit' => $total, 'memo' => 'Sale'];
            $lines[] = ['account' => 'cogs', 'debit' => $cogs, 'credit' => 0, 'memo' => 'COGS'];
            $lines[] = ['account' => 'inventory', 'debit' => 0, 'credit' => $cogs, 'memo' => 'Inventory'];
        } elseif ($invoice->type === InvoiceType::Purchase) {
            $lines[] = ['account' => 'inventory', 'debit' => $total, 'credit' => 0, 'memo' => 'Purchase'];
            $lines[] = ['account' => 'manufacturer', 'manufacturer_id' => $invoice->counterparty_id, 'debit' => 0, 'credit' => $total, 'memo' => 'Purchase'];
        } elseif ($invoice->type === InvoiceType::SalesReturn) {
            $lines[] = ['account' => 'sales_returns', 'debit' => $total, 'credit' => 0, 'memo' => 'Sales return'];
            $lines[] = ['account' => 'customer', 'customer_id' => $invoice->counterparty_id, 'debit' => 0, 'credit' => $total, 'memo' => 'Sales return'];
            $lines[] = ['account' => 'inventory', 'debit' => $cogs, 'credit' => 0, 'memo' => 'Inventory'];
            $lines[] = ['account' => 'cogs', 'debit' => 0, 'credit' => $cogs, 'memo' => 'COGS'];
        } else {
            $lines[] = ['account' => 'manufacturer', 'manufacturer_id' => $invoice->counterparty_id, 'debit' => $total, 'credit' => 0, 'memo' => 'Purchase return'];
            $lines[] = ['account' => 'inventory', 'debit' => 0, 'credit' => $total, 'memo' => 'Purchase return'];
        }

        $this->ledger->post($lines, $date, ['invoice_id' => $invoice->id, 'shift_id' => $invoice->shift_id]);
    }

    private function bumpSummary(Invoice $invoice, string $date, bool $reverse, mixed $cogs = 0): void
    {
        $sign = $reverse ? -1 : 1;
        $total = Money::mul($invoice->total, $sign);
        $cogs = Money::mul($cogs, $sign);
        $deltas = ['invoice_count' => $sign];
        match ($invoice->type) {
            InvoiceType::Sale => $deltas += ['sales_total' => $total, 'cogs_total' => $cogs],
            InvoiceType::SalesReturn => $deltas += ['sales_return_total' => $total, 'cogs_total' => Money::mul($cogs, -1)],
            InvoiceType::Purchase => $deltas += ['purchase_total' => $total],
            InvoiceType::PurchaseReturn => $deltas += ['purchase_return_total' => $total],
        };
        $this->summaries->bump($date, $deltas);
    }

    private function resolveCounterparty(InvoiceType $type, array $data): int
    {
        $storeId = $this->currentStore->require()->id;
        if ($type->counterpartyType() === 'customer') {
            $id = $data['counterparty_id'] ?? Customer::query()->where('is_walk_in', true)->value('id');
            $customer = Customer::query()->whereKey($id)->first();
            if (! $customer) {
                throw new ApiException('Customer is required.', 'customer_required');
            }

            return $customer->id;
        }

        $id = $data['counterparty_id'] ?? null;
        if (! $id || ! Manufacturer::query()->whereKey($id)->exists()) {
            throw new ApiException('Manufacturer is required.', 'manufacturer_required');
        }

        return (int) $id;
    }

    private function normalizeItems(InvoiceType $type, array $items, Invoice $invoice): array
    {
        if ($items === []) {
            throw new ApiException('Invoice items are required.', 'items_required');
        }

        $reference = null;
        if ($type->isReturn()) {
            $referenceId = $invoice->reference_invoice_id;
            if (! $referenceId) {
                throw new ApiException('Returns require reference_invoice_id.', 'reference_invoice_required');
            }
            $reference = Invoice::query()->with('items')->find($referenceId);
            if (! $reference || ! $reference->status->isIssued()) {
                throw new ApiException('Returns must reference an issued invoice.', 'reference_invoice_invalid');
            }
            $expected = $type === InvoiceType::SalesReturn ? InvoiceType::Sale : InvoiceType::Purchase;
            if ($reference->type !== $expected) {
                throw new ApiException('Return type does not match the original invoice.', 'reference_invoice_type');
            }
        }

        $normalized = [];
        foreach ($items as $item) {
            $variant = ProductVariant::query()->with('product')->find($item['product_variant_id'] ?? 0);
            if (! $variant) {
                throw new ApiException('Variant not found.', 'variant_not_found', 404);
            }
            $manufacturerId = $item['manufacturer_id'] ?? $variant->manufacturer_id;
            $referenceItemId = $item['reference_invoice_item_id'] ?? null;
            if ($reference) {
                $original = $reference->items->firstWhere('product_variant_id', $variant->id);
                if (! $original) {
                    throw new ApiException('Return item was not on the original invoice.', 'return_item_missing');
                }
                $already = InvoiceItem::query()
                    ->where('reference_invoice_item_id', $original->id)
                    ->whereHas('invoice', fn ($q) => $q->whereNotIn('status', [InvoiceStatus::Draft->value, InvoiceStatus::Voided->value])->where('id', '!=', $invoice->id ?? 0))
                    ->sum('quantity');
                if (($already + (int) $item['quantity']) > $original->quantity) {
                    throw new ApiException('Return quantity exceeds the original invoice.', 'return_qty_exceeded');
                }
                $manufacturerId = $original->manufacturer_id;
                $referenceItemId = $original->id;
            }
            if (! $manufacturerId) {
                throw new ApiException('Variant '.$variant->sku.' has no manufacturer.', 'manufacturer_required');
            }

            $normalized[] = [
                'product_variant_id' => $variant->id,
                'manufacturer_id' => $manufacturerId,
                'reference_invoice_item_id' => $referenceItemId,
                'description' => $item['description'] ?? $variant->product?->name,
                'quantity' => (int) $item['quantity'],
                'unit_price' => $item['unit_price'] ?? ($type === InvoiceType::Purchase || $type === InvoiceType::PurchaseReturn ? $variant->default_cost_price : $variant->default_sale_price),
                'discount' => $item['discount'] ?? 0,
            ];
        }

        return $normalized;
    }

    private function unitCostForPost(InvoiceType $type, InvoiceItem $item, ProductVariant $variant): string
    {
        if ($type === InvoiceType::Purchase) {
            return Money::of($item->unit_price);
        }
        if ($type === InvoiceType::SalesReturn && $item->reference_invoice_item_id) {
            $original = InvoiceItem::query()->find($item->reference_invoice_item_id);

            return Money::of($original?->unit_cost_at_sale ?? $variant->average_cost);
        }
        if ($type === InvoiceType::PurchaseReturn) {
            return Money::of($item->unit_price);
        }

        return Money::of($variant->average_cost ?: $variant->default_cost_price);
    }

    private function stockEffect(InvoiceType $type): array
    {
        return match ($type) {
            InvoiceType::Sale => ['sale_out', 'out'],
            InvoiceType::Purchase => ['purchase_in', 'in'],
            InvoiceType::SalesReturn => ['sales_return_in', 'in'],
            InvoiceType::PurchaseReturn => ['purchase_return_out', 'out'],
        };
    }

    private function lockInvoice(Invoice $invoice): Invoice
    {
        return Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
    }

    private function transition(Invoice $invoice, ?string $from, string $to, ?string $reason): void
    {
        InvoiceStatusEvent::query()->create([
            'store_id' => $invoice->store_id,
            'invoice_id' => $invoice->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => Auth::id(),
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}
