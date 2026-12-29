<?php

namespace App\Services\Payments;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Manufacturer;
use App\Models\Settlement;
use App\Services\Audit\AuditLogger;
use App\Services\Ledger\LedgerPoster;
use App\Services\Reports\AgingCache;
use App\Services\Tenancy\CurrentStore;
use App\Support\ApiException;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SettlementService
{
    public function __construct(
        private CurrentStore $currentStore,
        private PaymentService $payments,
        private LedgerPoster $ledger,
        private AuditLogger $audit,
        private AgingCache $aging,
    ) {}

    public function offset(array $data): Settlement
    {
        return DB::transaction(function () use ($data) {
            $store = $this->currentStore->require();
            $businessDate = $data['business_date'] ?? now($store->timezone)->toDateString();
            $this->payments->assertFiscalOpen($businessDate);
            $amount = Money::of($data['amount']);

            if (Money::cmp($amount, 0) <= 0) {
                throw new ApiException('Settlement amount must be positive.', 'invalid_amount');
            }

            $customerId = $data['customer_id'] ?? null;
            $manufacturerId = $data['manufacturer_id'] ?? null;

            if ($customerId && $manufacturerId) {
                return $this->paired((int) $customerId, (int) $manufacturerId, $amount, $businessDate, $data);
            }
            if ($customerId) {
                return $this->sameCustomer((int) $customerId, $amount, $businessDate, $data);
            }
            if ($manufacturerId) {
                return $this->sameManufacturer((int) $manufacturerId, $amount, $businessDate, $data);
            }

            throw new ApiException('Offset requires a customer, a manufacturer, or both.', 'offset_party_required');
        });
    }

    private function paired(int $customerId, int $manufacturerId, string $amount, string $businessDate, array $data): Settlement
    {
        $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->firstOrFail();
        $manufacturer = Manufacturer::query()->whereKey($manufacturerId)->lockForUpdate()->firstOrFail();

        if (Money::cmp($customer->current_balance, $amount) < 0) {
            throw new ApiException('Customer receivable is smaller than the offset amount.', 'offset_exceeds_receivable');
        }
        if (Money::cmp($manufacturer->current_balance, $amount) < 0) {
            throw new ApiException('Manufacturer payable is smaller than the offset amount.', 'offset_exceeds_payable');
        }

        $customerAllocations = $data['allocations'] ?? $this->fifoAllocations('customer', $customer->id, [InvoiceType::Sale->value], $amount);
        $this->assertAllocationTotal($customerAllocations, $amount, allowPartial: ! isset($data['allocations']));

        $payment = $this->offsetPayment('customer', $customer->id, $amount, $businessDate, $data, $customerAllocations);
        $manufacturerAllocations = $data['manufacturer_allocations'] ?? $this->fifoAllocations('manufacturer', $manufacturer->id, [InvoiceType::Purchase->value], $amount);
        if ($manufacturerAllocations !== []) {
            $this->assertAllocationTotal($manufacturerAllocations, $amount, allowPartial: true);
            $manufacturerPayment = $this->offsetPayment('manufacturer', $manufacturer->id, $amount, $businessDate, $data, $manufacturerAllocations);
        }

        $this->ledger->post([
            ['account' => 'customer', 'customer_id' => $customer->id, 'debit' => 0, 'credit' => $amount, 'memo' => 'Offset settlement'],
            ['account' => 'manufacturer', 'manufacturer_id' => $manufacturer->id, 'debit' => $amount, 'credit' => 0, 'memo' => 'Offset settlement'],
        ], $businessDate, ['payment_id' => $payment->id]);

        $this->aging->refreshCustomer($customer->id);
        $this->aging->refreshManufacturer($manufacturer->id);

        return $this->record($customer->id, $manufacturer->id, $payment->id, $amount, $businessDate, $data);
    }

    private function sameCustomer(int $customerId, string $amount, string $businessDate, array $data): Settlement
    {
        $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->firstOrFail();
        $openReceivable = $this->openTotal('customer', $customer->id, [InvoiceType::Sale->value]);
        $openCredit = $this->openTotal('customer', $customer->id, [InvoiceType::SalesReturn->value]);
        $nonInvoiceCredit = Money::max(Money::sub(Money::sub($openReceivable, $openCredit), Money::max($customer->current_balance, 0)), 0);
        $capacity = Money::add($openCredit, $nonInvoiceCredit);

        if (Money::cmp($amount, $openReceivable) > 0 || Money::cmp($amount, $capacity) > 0) {
            throw new ApiException('Same-party offset exceeds the customer credit available.', 'offset_exceeds_credit');
        }

        $receivableAllocations = $data['allocations'] ?? $this->fifoAllocations('customer', $customer->id, [InvoiceType::Sale->value], $amount);
        $this->assertAllocationTotal($receivableAllocations, $amount);
        $payment = $this->offsetPayment('customer', $customer->id, $amount, $businessDate, $data, $receivableAllocations);

        $creditToApply = Money::min($amount, $openCredit);
        if (Money::cmp($creditToApply, 0) > 0) {
            $creditAllocations = $this->fifoAllocations('customer', $customer->id, [InvoiceType::SalesReturn->value], $creditToApply);
            $this->offsetPayment('customer', $customer->id, $creditToApply, $businessDate, $data, $creditAllocations);
        }

        $this->ledger->post([
            ['account' => 'customer', 'customer_id' => $customer->id, 'debit' => $amount, 'credit' => 0, 'memo' => 'Same-party offset'],
            ['account' => 'customer', 'customer_id' => $customer->id, 'debit' => 0, 'credit' => $amount, 'memo' => 'Same-party offset'],
        ], $businessDate, ['payment_id' => $payment->id]);
        $this->aging->refreshCustomer($customer->id);

        return $this->record($customer->id, null, $payment->id, $amount, $businessDate, $data);
    }

    private function sameManufacturer(int $manufacturerId, string $amount, string $businessDate, array $data): Settlement
    {
        $manufacturer = Manufacturer::query()->whereKey($manufacturerId)->lockForUpdate()->firstOrFail();
        $openPayable = $this->openTotal('manufacturer', $manufacturer->id, [InvoiceType::Purchase->value]);
        $openCredit = $this->openTotal('manufacturer', $manufacturer->id, [InvoiceType::PurchaseReturn->value]);
        $nonInvoiceCredit = Money::max(Money::sub(Money::sub($openPayable, $openCredit), Money::max($manufacturer->current_balance, 0)), 0);
        $capacity = Money::add($openCredit, $nonInvoiceCredit);

        if (Money::cmp($amount, $openPayable) > 0 || Money::cmp($amount, $capacity) > 0) {
            throw new ApiException('Same-party offset exceeds the manufacturer credit available.', 'offset_exceeds_credit');
        }

        $payableAllocations = $data['allocations'] ?? $this->fifoAllocations('manufacturer', $manufacturer->id, [InvoiceType::Purchase->value], $amount);
        $this->assertAllocationTotal($payableAllocations, $amount);
        $payment = $this->offsetPayment('manufacturer', $manufacturer->id, $amount, $businessDate, $data, $payableAllocations);

        $creditToApply = Money::min($amount, $openCredit);
        if (Money::cmp($creditToApply, 0) > 0) {
            $creditAllocations = $this->fifoAllocations('manufacturer', $manufacturer->id, [InvoiceType::PurchaseReturn->value], $creditToApply);
            $this->offsetPayment('manufacturer', $manufacturer->id, $creditToApply, $businessDate, $data, $creditAllocations);
        }

        $this->ledger->post([
            ['account' => 'manufacturer', 'manufacturer_id' => $manufacturer->id, 'debit' => $amount, 'credit' => 0, 'memo' => 'Same-party offset'],
            ['account' => 'manufacturer', 'manufacturer_id' => $manufacturer->id, 'debit' => 0, 'credit' => $amount, 'memo' => 'Same-party offset'],
        ], $businessDate, ['payment_id' => $payment->id]);
        $this->aging->refreshManufacturer($manufacturer->id);

        return $this->record(null, $manufacturer->id, $payment->id, $amount, $businessDate, $data);
    }

    private function offsetPayment(string $type, int $id, string $amount, string $businessDate, array $data, array $allocations)
    {
        return $this->payments->createWithinTransaction([
            'direction' => 'in',
            'method' => 'offset',
            'allow_offset' => true,
            'counterparty_type' => $type,
            'counterparty_id' => $id,
            'amount' => $amount,
            'business_date' => $businessDate,
            'notes' => $data['notes'] ?? 'مقاصة',
            'allocations' => $allocations,
        ]);
    }

    private function record(?int $customerId, ?int $manufacturerId, int $paymentId, string $amount, string $businessDate, array $data): Settlement
    {
        $settlement = Settlement::query()->create([
            'customer_id' => $customerId,
            'manufacturer_id' => $manufacturerId,
            'payment_id' => $paymentId,
            'amount' => $amount,
            'business_date' => $businessDate,
            'notes' => $data['notes'] ?? 'مقاصة',
            'created_by' => Auth::id(),
        ]);
        $this->audit->record('settlement.offset', $settlement, null, $settlement->toArray());

        return $settlement;
    }

    /**
     * @param  list<string>  $types
     */
    private function openTotal(string $partyType, int $partyId, array $types): string
    {
        $sum = Invoice::query()
            ->where('counterparty_type', $partyType)
            ->where('counterparty_id', $partyId)
            ->whereIn('type', $types)
            ->whereIn('status', [InvoiceStatus::Posted->value, InvoiceStatus::PartiallyPaid->value])
            ->sum('remaining_amount');

        return Money::of($sum);
    }

    /**
     * @param  list<string>  $types
     * @return list<array{invoice_id: int, amount: string}>
     */
    private function fifoAllocations(string $partyType, int $partyId, array $types, string $amount): array
    {
        $left = Money::of($amount);
        $rows = [];
        $invoices = Invoice::query()
            ->where('counterparty_type', $partyType)
            ->where('counterparty_id', $partyId)
            ->whereIn('type', $types)
            ->whereIn('status', [InvoiceStatus::Posted->value, InvoiceStatus::PartiallyPaid->value])
            ->orderBy('business_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($invoices as $invoice) {
            if (Money::cmp($left, 0) <= 0) {
                break;
            }
            $take = Money::min($left, $invoice->remaining_amount);
            if (Money::cmp($take, 0) <= 0) {
                continue;
            }
            $rows[] = ['invoice_id' => $invoice->id, 'amount' => $take];
            $left = Money::sub($left, $take);
        }

        return $rows;
    }

    private function assertAllocationTotal(array $allocations, string $amount, bool $allowPartial = false): void
    {
        $sum = '0.00';
        foreach ($allocations as $allocation) {
            $sum = Money::add($sum, $allocation['amount']);
        }
        if ($allowPartial) {
            if (Money::cmp($sum, $amount) > 0) {
                throw new ApiException('Allocations exceed the settlement amount.', 'allocation_exceeds_payment');
            }

            return;
        }
        if (Money::cmp($sum, $amount) !== 0) {
            throw new ApiException('Allocations must equal the settlement amount.', 'allocation_mismatch');
        }
    }
}
