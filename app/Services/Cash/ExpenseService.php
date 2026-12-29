<?php

namespace App\Services\Cash;

use App\Models\Expense;
use App\Services\Audit\AuditLogger;
use App\Services\Ledger\LedgerPoster;
use App\Services\Payments\PaymentService;
use App\Services\Reports\DailySummaryService;
use App\Services\Tenancy\CurrentStore;
use App\Support\ApiException;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ExpenseService
{
    public function __construct(
        private CurrentStore $currentStore,
        private PaymentService $payments,
        private LedgerPoster $ledger,
        private DailySummaryService $summaries,
        private AuditLogger $audit,
    ) {}

    public function create(array $data): Expense
    {
        return DB::transaction(function () use ($data) {
            $store = $this->currentStore->require();
            $businessDate = $data['business_date'] ?? now($store->timezone)->toDateString();
            $payment = $this->payments->createWithinTransaction([
                'direction' => 'out',
                'method' => $data['method'] ?? 'cash',
                'cashbox_id' => $data['cashbox_id'],
                'amount' => $data['amount'],
                'business_date' => $businessDate,
                'notes' => $data['notes'] ?? $data['category'],
            ]);

            $expense = Expense::query()->create([
                'cashbox_id' => $data['cashbox_id'],
                'shift_id' => $payment->shift_id,
                'payment_id' => $payment->id,
                'category' => $data['category'],
                'amount' => Money::of($data['amount']),
                'business_date' => $businessDate,
                'paid_at' => now(),
                'notes' => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $this->summaries->bump($businessDate, ['expense_total' => $expense->amount]);
            $this->audit->record('expense.created', $expense, null, $expense->toArray());

            return $expense;
        });
    }

    public function void(Expense $expense, string $reason): Expense
    {
        return DB::transaction(function () use ($expense, $reason) {
            $expense = Expense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            if ($expense->voided_at) {
                throw new ApiException('Expense is already voided.', 'expense_voided');
            }

            $businessDate = now($this->currentStore->require()->timezone)->toDateString();
            $this->payments->createWithinTransaction([
                'direction' => 'in',
                'method' => 'cash',
                'cashbox_id' => $expense->cashbox_id,
                'amount' => $expense->amount,
                'business_date' => $businessDate,
                'notes' => 'Expense void',
            ]);

            $expense->voided_at = now();
            $expense->void_reason = $reason;
            $expense->save();
            $this->summaries->bump($businessDate, ['expense_total' => Money::mul($expense->amount, -1)]);
            $this->audit->record('expense.voided', $expense, null, ['reason' => $reason]);

            return $expense;
        });
    }
}
