<?php

namespace App\Services\Payments;

use App\Models\Customer;
use App\Models\Manufacturer;
use App\Models\Settlement;
use App\Services\Audit\AuditLogger;
use App\Services\Ledger\LedgerPoster;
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

            $customer = Customer::query()->whereKey($data['customer_id'])->lockForUpdate()->firstOrFail();
            $manufacturer = Manufacturer::query()->whereKey($data['manufacturer_id'])->lockForUpdate()->firstOrFail();

            if (Money::cmp($customer->current_balance, $amount) < 0) {
                throw new ApiException('Customer receivable is smaller than the offset amount.', 'offset_exceeds_receivable');
            }
            if (Money::cmp($manufacturer->current_balance, $amount) < 0) {
                throw new ApiException('Manufacturer payable is smaller than the offset amount.', 'offset_exceeds_payable');
            }

            $payment = $this->payments->createWithinTransaction([
                'direction' => 'in',
                'method' => 'offset',
                'counterparty_type' => 'customer',
                'counterparty_id' => $customer->id,
                'amount' => $amount,
                'business_date' => $businessDate,
                'notes' => $data['notes'] ?? 'مقاصة',
                'allocations' => $data['allocations'] ?? [],
            ]);

            $this->ledger->post([
                ['account' => 'customer', 'customer_id' => $customer->id, 'debit' => 0, 'credit' => $amount, 'memo' => 'Offset settlement'],
                ['account' => 'manufacturer', 'manufacturer_id' => $manufacturer->id, 'debit' => $amount, 'credit' => 0, 'memo' => 'Offset settlement'],
            ], $businessDate, ['payment_id' => $payment->id]);

            $settlement = Settlement::query()->create([
                'customer_id' => $customer->id,
                'manufacturer_id' => $manufacturer->id,
                'payment_id' => $payment->id,
                'amount' => $amount,
                'business_date' => $businessDate,
                'notes' => $data['notes'] ?? 'مقاصة',
                'created_by' => Auth::id(),
            ]);

            $this->audit->record('settlement.offset', $settlement, null, $settlement->toArray());

            return $settlement;
        });
    }
}
