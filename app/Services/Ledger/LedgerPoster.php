<?php

namespace App\Services\Ledger;

use App\Models\Cashbox;
use App\Models\Customer;
use App\Models\FinancialLedgerEntry;
use App\Models\Manufacturer;
use App\Services\Tenancy\CurrentStore;
use App\Support\ApiException;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class LedgerPoster
{
    public function __construct(private CurrentStore $currentStore) {}

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function post(array $lines, string $businessDate, array $context = []): string
    {
        $debit = '0.00';
        $credit = '0.00';

        foreach ($lines as $line) {
            $debit = Money::add($debit, $line['debit'] ?? 0);
            $credit = Money::add($credit, $line['credit'] ?? 0);
        }

        if (Money::cmp($debit, $credit) !== 0) {
            throw new ApiException('Ledger batch is not balanced.', 'ledger_unbalanced', 500);
        }

        $batchId = (string) Str::uuid();
        $storeId = $this->currentStore->require()->id;

        foreach ($lines as $line) {
            $entry = FinancialLedgerEntry::query()->create([
                'store_id' => $storeId,
                'batch_id' => $batchId,
                'business_date' => $businessDate,
                'occurred_at' => now(),
                'account' => $line['account'],
                'customer_id' => $line['customer_id'] ?? null,
                'manufacturer_id' => $line['manufacturer_id'] ?? null,
                'cashbox_id' => $line['cashbox_id'] ?? null,
                'invoice_id' => $context['invoice_id'] ?? ($line['invoice_id'] ?? null),
                'payment_id' => $context['payment_id'] ?? ($line['payment_id'] ?? null),
                'expense_id' => $context['expense_id'] ?? ($line['expense_id'] ?? null),
                'shift_id' => $context['shift_id'] ?? ($line['shift_id'] ?? null),
                'debit' => Money::of($line['debit'] ?? 0),
                'credit' => Money::of($line['credit'] ?? 0),
                'memo' => $line['memo'] ?? null,
                'reverses_entry_id' => $line['reverses_entry_id'] ?? null,
                'created_by' => Auth::id(),
                'created_at' => now(),
            ]);

            $this->applyCache($entry);
        }

        return $batchId;
    }

    public function reverseBatchEntries(iterable $entries, string $businessDate, array $context = []): string
    {
        $lines = [];
        foreach ($entries as $entry) {
            $lines[] = [
                'account' => $entry->account,
                'customer_id' => $entry->customer_id,
                'manufacturer_id' => $entry->manufacturer_id,
                'cashbox_id' => $entry->cashbox_id,
                'invoice_id' => $entry->invoice_id,
                'payment_id' => $entry->payment_id,
                'expense_id' => $entry->expense_id,
                'shift_id' => $entry->shift_id,
                'debit' => $entry->credit,
                'credit' => $entry->debit,
                'memo' => 'Reversal of #'.$entry->id,
                'reverses_entry_id' => $entry->id,
            ];
        }

        return $this->post($lines, $businessDate, $context);
    }

    private function applyCache(FinancialLedgerEntry $entry): void
    {
        if ($entry->account === 'customer' && $entry->customer_id) {
            $customer = Customer::query()->whereKey($entry->customer_id)->lockForUpdate()->firstOrFail();
            $customer->current_balance = Money::add($customer->current_balance, Money::sub($entry->debit, $entry->credit));
            $customer->save();
        }

        if ($entry->account === 'manufacturer' && $entry->manufacturer_id) {
            $manufacturer = Manufacturer::query()->whereKey($entry->manufacturer_id)->lockForUpdate()->firstOrFail();
            $manufacturer->current_balance = Money::add($manufacturer->current_balance, Money::sub($entry->credit, $entry->debit));
            $manufacturer->save();
        }

        if ($entry->account === 'cashbox' && $entry->cashbox_id) {
            $cashbox = Cashbox::query()->whereKey($entry->cashbox_id)->lockForUpdate()->firstOrFail();
            $cashbox->current_balance = Money::add($cashbox->current_balance, Money::sub($entry->debit, $entry->credit));
            $cashbox->save();
        }
    }
}
