<?php

namespace App\Services\Payments;

use App\Enums\InvoiceStatus;
use App\Models\Cashbox;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Services\Audit\AuditLogger;
use App\Services\Cash\ShiftService;
use App\Services\Ledger\LedgerPoster;
use App\Services\Reports\DailySummaryService;
use App\Services\Tenancy\CurrentStore;
use App\Support\ApiException;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public const METHODS = ['cash', 'instapay', 'vodafone_cash', 'bank_transfer', 'card', 'cheque', 'offset'];

    public function __construct(
        private CurrentStore $currentStore,
        private LedgerPoster $ledger,
        private ShiftService $shifts,
        private DailySummaryService $summaries,
        private AuditLogger $audit,
    ) {}

    public function create(array $data): Payment
    {
        return DB::transaction(fn () => $this->createWithinTransaction($data));
    }

    public function createWithinTransaction(array $data): Payment
    {
        $store = $this->currentStore->require();
        $this->assertFiscalOpen($data['business_date'] ?? now($store->timezone)->toDateString());

        $method = $data['method'];
        if ($method === 'offset' && empty($data['allow_offset'])) {
            throw new ApiException('Offset payments must use POST /settlements/offset.', 'offset_requires_settlement');
        }
        if (! in_array($method, self::METHODS, true)) {
            throw new ApiException('Unsupported payment method.', 'invalid_payment_method');
        }

        $amount = Money::of($data['amount']);
        if (Money::cmp($amount, 0) <= 0) {
            throw new ApiException('Payment amount must be positive.', 'invalid_amount');
        }

        $direction = $data['direction'];
        $cashbox = null;
        $shift = null;

        if ($method !== 'offset') {
            $cashbox = Cashbox::query()->whereKey($data['cashbox_id'])->lockForUpdate()->firstOrFail();
            if ($method === 'cash' || $cashbox->kind === 'cash') {
                $shift = $this->shifts->requireOpenCashShift($cashbox->id);
            }
        }

        $businessDate = $data['business_date'] ?? now($store->timezone)->toDateString();

        $payment = Payment::query()->create([
            'direction' => $direction,
            'method' => $method,
            'counterparty_type' => $data['counterparty_type'] ?? null,
            'counterparty_id' => $data['counterparty_id'] ?? null,
            'cashbox_id' => $cashbox?->id,
            'shift_id' => $shift?->id,
            'amount' => $amount,
            'unallocated_amount' => $amount,
            'business_date' => $businessDate,
            'paid_at' => $data['paid_at'] ?? now(),
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_by' => Auth::id(),
        ]);

        $this->postLedger($payment, $cashbox);

        $allocated = '0.00';
        foreach ($data['allocations'] ?? [] as $allocation) {
            $this->allocate($payment, (int) $allocation['invoice_id'], $allocation['amount']);
            $allocated = Money::add($allocated, $allocation['amount']);
        }

        $payment->unallocated_amount = Money::sub($amount, $allocated);
        $payment->save();

        if ($cashbox) {
            $this->summaries->bump($businessDate, [
                $direction === 'in' ? 'cash_in' : 'cash_out' => $amount,
            ]);
        }

        $this->audit->record('payment.created', $payment, null, $payment->fresh()->toArray());

        return $payment->fresh('allocations');
    }

    public function allocate(Payment $payment, int $invoiceId, mixed $amount): PaymentAllocation
    {
        $amount = Money::of($amount);
        $invoice = Invoice::query()->whereKey($invoiceId)->lockForUpdate()->firstOrFail();

        if (! $invoice->status->isIssued()) {
            throw new ApiException('Only issued invoices can receive payments.', 'invoice_not_issued');
        }

        if (Money::cmp($amount, $invoice->remaining_amount) > 0) {
            throw new ApiException('Allocation exceeds invoice remaining amount.', 'allocation_exceeds_due');
        }

        $already = PaymentAllocation::query()->where('payment_id', $payment->id)->sum('amount');
        if (Money::cmp(Money::add($already, $amount), $payment->amount) > 0) {
            throw new ApiException('Allocation exceeds payment amount.', 'allocation_exceeds_payment');
        }

        $row = PaymentAllocation::query()->create([
            'payment_id' => $payment->id,
            'invoice_id' => $invoice->id,
            'amount' => $amount,
            'created_by' => Auth::id(),
        ]);

        $invoice->paid_amount = Money::add($invoice->paid_amount, $amount);
        $invoice->remaining_amount = Money::sub($invoice->total, $invoice->paid_amount);
        $invoice->status = Money::isZero($invoice->remaining_amount)
            ? InvoiceStatus::Paid
            : InvoiceStatus::PartiallyPaid;
        $invoice->save();
        app(\App\Services\Reports\AgingCache::class)->refreshInvoiceParty($invoice);

        return $row;
    }

    private function postLedger(Payment $payment, ?Cashbox $cashbox): void
    {
        $amount = Money::of($payment->amount);
        $partyLine = $this->partyLine($payment, $amount);
        $lines = [];

        if ($payment->method === 'offset') {
            return;
        }

        if ($payment->direction === 'in') {
            $lines[] = ['account' => 'cashbox', 'cashbox_id' => $cashbox->id, 'debit' => $amount, 'credit' => 0, 'memo' => 'Payment in'];
            $lines[] = $partyLine['credit'];
        } else {
            $lines[] = $partyLine['debit'];
            $lines[] = ['account' => 'cashbox', 'cashbox_id' => $cashbox->id, 'debit' => 0, 'credit' => $amount, 'memo' => 'Payment out'];
        }

        $this->ledger->post($lines, $payment->business_date->toDateString(), [
            'payment_id' => $payment->id,
            'shift_id' => $payment->shift_id,
        ]);
    }

    /**
     * @return array{debit: array<string, mixed>, credit: array<string, mixed>}
     */
    private function partyLine(Payment $payment, string $amount): array
    {
        if ($payment->counterparty_type === 'customer') {
            return [
                'debit' => ['account' => 'customer', 'customer_id' => $payment->counterparty_id, 'debit' => $amount, 'credit' => 0, 'memo' => 'Customer'],
                'credit' => ['account' => 'customer', 'customer_id' => $payment->counterparty_id, 'debit' => 0, 'credit' => $amount, 'memo' => 'Customer'],
            ];
        }

        if ($payment->counterparty_type === 'manufacturer') {
            return [
                'debit' => ['account' => 'manufacturer', 'manufacturer_id' => $payment->counterparty_id, 'debit' => $amount, 'credit' => 0, 'memo' => 'Manufacturer'],
                'credit' => ['account' => 'manufacturer', 'manufacturer_id' => $payment->counterparty_id, 'debit' => 0, 'credit' => $amount, 'memo' => 'Manufacturer'],
            ];
        }

        return [
            'debit' => ['account' => 'expense', 'debit' => $amount, 'credit' => 0, 'memo' => 'Unallocated out'],
            'credit' => ['account' => 'sales', 'debit' => 0, 'credit' => $amount, 'memo' => 'Unallocated in'],
        ];
    }

    public function assertFiscalOpen(string $businessDate): void
    {
        $lock = $this->currentStore->require()->fiscal_lock_date;
        if ($lock && $businessDate <= $lock->toDateString()) {
            throw new ApiException('The fiscal period is locked for this date.', 'fiscal_period_locked');
        }
    }
}
