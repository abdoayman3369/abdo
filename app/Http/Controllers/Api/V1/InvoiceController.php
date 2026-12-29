<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Invoice\ApproveInvoiceRequest;
use App\Http\Requests\Api\V1\Invoice\InvoicePaymentRequest;
use App\Http\Requests\Api\V1\Invoice\StoreInvoiceRequest;
use App\Http\Requests\Api\V1\Invoice\SubmitInvoiceRequest;
use App\Http\Requests\Api\V1\Invoice\UpdateInvoiceRequest;
use App\Http\Requests\Api\V1\Invoice\VoidInvoiceRequest;
use App\Http\Resources\Api\V1\InvoicePaymentResource;
use App\Http\Resources\Api\V1\InvoiceResource;
use App\Http\Resources\Api\V1\MessageResource;
use App\Http\Resources\Api\V1\PaymentResource;
use App\Models\Invoice;
use App\Services\Invoices\InvoiceService;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Invoice::class);

        $invoices = Invoice::query()
            ->with('items')
            ->when($request->query('type'), fn ($q, $type) => $q->where('type', $type))
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('from'), fn ($q, $from) => $q->whereDate('business_date', '>=', $from))
            ->when($request->query('to'), fn ($q, $to) => $q->whereDate('business_date', '<=', $to))
            ->orderByDesc('id')
            ->paginate(50);

        return InvoiceResource::collection($invoices);
    }

    public function store(StoreInvoiceRequest $request, InvoiceService $invoices)
    {
        $this->authorize('create', Invoice::class);
        $invoice = $invoices->createDraft($request->validated());

        return (new InvoiceResource($invoice))->response()->setStatusCode(201);
    }

    public function show(Invoice $invoice)
    {
        $this->authorize('view', $invoice);

        return new InvoiceResource($invoice->load('items'));
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice, InvoiceService $invoices)
    {
        $this->authorize('update', $invoice);

        return new InvoiceResource($invoices->updateDraft($invoice, $request->validated()));
    }

    public function destroy(Invoice $invoice, InvoiceService $invoices)
    {
        $this->authorize('delete', $invoice);
        $invoices->deleteDraft($invoice);

        return new MessageResource(['message' => 'Deleted.']);
    }

    public function submit(SubmitInvoiceRequest $request, Invoice $invoice, InvoiceService $invoices)
    {
        $this->authorize('submit', $invoice);

        return new InvoiceResource($invoices->submit($invoice, $request->validated()));
    }

    public function approve(ApproveInvoiceRequest $request, Invoice $invoice, InvoiceService $invoices)
    {
        $this->authorize('approve', $invoice);
        $data = $request->validated();
        if ($request->boolean('reject')) {
            return new InvoiceResource($invoices->reject($invoice, $data['reason'] ?? 'rejected'));
        }

        return new InvoiceResource($invoices->approve($invoice, $data));
    }

    public function void(VoidInvoiceRequest $request, Invoice $invoice, InvoiceService $invoices)
    {
        $this->authorize('void', $invoice);

        return new InvoiceResource($invoices->void($invoice, $request->validated('reason')));
    }

    public function payments(InvoicePaymentRequest $request, Invoice $invoice, PaymentService $payments)
    {
        $this->authorize('pay', $invoice);
        $data = $request->validated();

        $direction = in_array($invoice->type->value, ['sale', 'purchase_return'], true) ? 'in' : 'out';
        $payment = $payments->create([
            'direction' => $direction,
            'method' => $data['method'],
            'counterparty_type' => $invoice->counterparty_type,
            'counterparty_id' => $invoice->counterparty_id,
            'cashbox_id' => $data['cashbox_id'] ?? $invoice->cashbox_id,
            'amount' => $data['amount'],
            'business_date' => $data['business_date'] ?? $invoice->business_date->toDateString(),
            'reference' => $data['reference'] ?? null,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => $data['amount']],
            ],
        ]);

        return (new InvoicePaymentResource([
            'payment' => (new PaymentResource($payment))->resolve(),
            'invoice' => (new InvoiceResource($invoice->fresh('items')))->resolve(),
        ]))->response()->setStatusCode(201);
    }
}
