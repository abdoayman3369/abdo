<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Cashbox;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Shift;
use App\Services\Cash\ExpenseService;
use App\Services\Cash\ShiftService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SettlementService;
use Illuminate\Http\Request;

class CashController extends Controller
{
    public function cashboxes()
    {
        return Cashbox::query()->orderBy('name')->get();
    }

    public function storeCashbox(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string'],
            'kind' => ['required', 'in:cash,instapay,vodafone_cash,bank_transfer,card,cheque'],
        ]);

        return response()->json(Cashbox::query()->create($data), 201);
    }

    public function showCashbox(Cashbox $cashbox)
    {
        return $cashbox;
    }

    public function updateCashbox(Request $request, Cashbox $cashbox)
    {
        $cashbox->update($request->validate([
            'name' => ['sometimes', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]));

        return $cashbox;
    }

    public function destroyCashbox(Cashbox $cashbox)
    {
        $cashbox->is_active = false;
        $cashbox->save();

        return response()->json(['message' => 'Cashbox deactivated.']);
    }

    public function payments()
    {
        return Payment::query()->with('allocations')->orderByDesc('id')->paginate(50);
    }

    public function storePayment(Request $request, PaymentService $payments)
    {
        $data = $request->validate([
            'direction' => ['required', 'in:in,out'],
            'method' => ['required', 'in:cash,instapay,vodafone_cash,bank_transfer,card,cheque,offset'],
            'counterparty_type' => ['nullable', 'in:customer,manufacturer'],
            'counterparty_id' => ['nullable', 'integer'],
            'cashbox_id' => ['nullable', 'integer'],
            'amount' => ['required', 'numeric'],
            'business_date' => ['nullable', 'date'],
            'reference' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.invoice_id' => ['required_with:allocations', 'integer'],
            'allocations.*.amount' => ['required_with:allocations', 'numeric'],
        ]);

        return response()->json($payments->create($data), 201);
    }

    public function offset(Request $request, SettlementService $settlements)
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'manufacturer_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric'],
            'business_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.invoice_id' => ['required_with:allocations', 'integer'],
            'allocations.*.amount' => ['required_with:allocations', 'numeric'],
        ]);

        return response()->json($settlements->offset($data), 201);
    }

    public function expenses()
    {
        return Expense::query()->orderByDesc('id')->paginate(50);
    }

    public function storeExpense(Request $request, ExpenseService $expenses)
    {
        $data = $request->validate([
            'cashbox_id' => ['required', 'integer'],
            'category' => ['required', 'string'],
            'amount' => ['required', 'numeric'],
            'method' => ['nullable', 'string'],
            'business_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        return response()->json($expenses->create($data), 201);
    }

    public function showExpense(Expense $expense)
    {
        return $expense;
    }

    public function updateExpense(Request $request, Expense $expense, ExpenseService $expenses)
    {
        $data = $request->validate(['reason' => ['required', 'string']]);

        return $expenses->void($expense, $data['reason']);
    }

    public function destroyExpense(Request $request, Expense $expense, ExpenseService $expenses)
    {
        return $expenses->void($expense, $request->input('reason', 'voided'));
    }

    public function shifts()
    {
        return Shift::query()->orderByDesc('id')->paginate(50);
    }

    public function storeShift(Request $request, ShiftService $shifts)
    {
        $data = $request->validate([
            'cashbox_id' => ['required', 'integer'],
            'opening_cash' => ['nullable', 'numeric'],
            'notes' => ['nullable', 'string'],
        ]);

        return response()->json($shifts->open($data), 201);
    }

    public function showShift(Shift $shift)
    {
        return $shift;
    }

    public function updateShift(Request $request, Shift $shift, ShiftService $shifts)
    {
        $data = $request->validate([
            'actual_counted_cash' => ['required', 'numeric'],
            'notes' => ['nullable', 'string'],
        ]);

        return $shifts->close($shift, $data);
    }

    public function destroyShift(Shift $shift)
    {
        return response()->json(['message' => 'Close the shift with PUT instead of deleting it.'], 422);
    }
}
