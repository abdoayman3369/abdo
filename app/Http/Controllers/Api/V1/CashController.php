<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Cash\CloseShiftRequest;
use App\Http\Requests\Api\V1\Cash\OffsetSettlementRequest;
use App\Http\Requests\Api\V1\Cash\OpenShiftRequest;
use App\Http\Requests\Api\V1\Cash\StoreCashboxRequest;
use App\Http\Requests\Api\V1\Cash\StoreExpenseRequest;
use App\Http\Requests\Api\V1\Cash\StorePaymentRequest;
use App\Http\Requests\Api\V1\Cash\UpdateCashboxRequest;
use App\Http\Requests\Api\V1\Cash\VoidExpenseRequest;
use App\Http\Resources\Api\V1\CashboxResource;
use App\Http\Resources\Api\V1\ExpenseResource;
use App\Http\Resources\Api\V1\MessageResource;
use App\Http\Resources\Api\V1\PaymentResource;
use App\Http\Resources\Api\V1\SettlementResource;
use App\Http\Resources\Api\V1\ShiftResource;
use App\Models\Cashbox;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Settlement;
use App\Models\Shift;
use App\Services\Cash\ExpenseService;
use App\Services\Cash\ShiftService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SettlementService;

class CashController extends Controller
{
    public function cashboxes()
    {
        $this->authorize('viewAny', Cashbox::class);

        return CashboxResource::collection(Cashbox::query()->orderBy('name')->get());
    }

    public function storeCashbox(StoreCashboxRequest $request)
    {
        $this->authorize('create', Cashbox::class);

        return (new CashboxResource(Cashbox::query()->create($request->validated())))->response()->setStatusCode(201);
    }

    public function showCashbox(Cashbox $cashbox)
    {
        $this->authorize('view', $cashbox);

        return new CashboxResource($cashbox);
    }

    public function updateCashbox(UpdateCashboxRequest $request, Cashbox $cashbox)
    {
        $this->authorize('update', $cashbox);
        $cashbox->update($request->validated());

        return new CashboxResource($cashbox);
    }

    public function destroyCashbox(Cashbox $cashbox)
    {
        $this->authorize('delete', $cashbox);
        $cashbox->is_active = false;
        $cashbox->save();

        return new MessageResource(['message' => 'Cashbox deactivated.']);
    }

    public function payments()
    {
        $this->authorize('viewAny', Payment::class);

        return PaymentResource::collection(Payment::query()->with('allocations')->orderByDesc('id')->paginate(50));
    }

    public function storePayment(StorePaymentRequest $request, PaymentService $payments)
    {
        $this->authorize('create', Payment::class);

        return (new PaymentResource($payments->create($request->validated())))->response()->setStatusCode(201);
    }

    public function offset(OffsetSettlementRequest $request, SettlementService $settlements)
    {
        $this->authorize('create', Settlement::class);

        return (new SettlementResource($settlements->offset($request->validated())))->response()->setStatusCode(201);
    }

    public function expenses()
    {
        $this->authorize('viewAny', Expense::class);

        return ExpenseResource::collection(Expense::query()->orderByDesc('id')->paginate(50));
    }

    public function storeExpense(StoreExpenseRequest $request, ExpenseService $expenses)
    {
        $this->authorize('create', Expense::class);

        return (new ExpenseResource($expenses->create($request->validated())))->response()->setStatusCode(201);
    }

    public function showExpense(Expense $expense)
    {
        $this->authorize('view', $expense);

        return new ExpenseResource($expense);
    }

    public function updateExpense(VoidExpenseRequest $request, Expense $expense, ExpenseService $expenses)
    {
        $this->authorize('update', $expense);

        return new ExpenseResource($expenses->void($expense, $request->validated('reason') ?? 'voided'));
    }

    public function destroyExpense(VoidExpenseRequest $request, Expense $expense, ExpenseService $expenses)
    {
        $this->authorize('delete', $expense);

        return new ExpenseResource($expenses->void($expense, $request->validated('reason') ?? 'voided'));
    }

    public function shifts()
    {
        $this->authorize('viewAny', Shift::class);

        return ShiftResource::collection(Shift::query()->orderByDesc('id')->paginate(50));
    }

    public function storeShift(OpenShiftRequest $request, ShiftService $shifts)
    {
        $this->authorize('create', Shift::class);

        return (new ShiftResource($shifts->open($request->validated())))->response()->setStatusCode(201);
    }

    public function showShift(Shift $shift)
    {
        $this->authorize('view', $shift);

        return new ShiftResource($shift);
    }

    public function updateShift(CloseShiftRequest $request, Shift $shift, ShiftService $shifts)
    {
        $this->authorize('update', $shift);

        return new ShiftResource($shifts->close($shift, $request->validated()));
    }

    public function destroyShift(Shift $shift)
    {
        $this->authorize('delete', $shift);

        return (new MessageResource(['message' => 'Close the shift with PUT instead of deleting it.']))->response()->setStatusCode(422);
    }
}
