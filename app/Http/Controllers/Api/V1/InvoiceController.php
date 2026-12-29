<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\InvoiceResource;
use App\Models\Invoice;
use App\Services\Invoices\InvoiceService;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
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

    public function store(Request $request, InvoiceService $invoices)
    {
        $invoice = $invoices->createDraft($this->payload($request));

        return (new InvoiceResource($invoice))->response()->setStatusCode(201);
    }

    public function show(Invoice $invoice)
    {
        return new InvoiceResource($invoice->load('items'));
    }

    public function update(Request $request, Invoice $invoice, InvoiceService $invoices)
    {
        return new InvoiceResource($invoices->updateDraft($invoice, $this->payload($request, false)));
    }

    public function destroy(Invoice $invoice, InvoiceService $invoices)
    {
        $invoices->deleteDraft($invoice);

        return response()->json(['message' => 'Deleted.']);
    }

    public function submit(Request $request, Invoice $invoice, InvoiceService $invoices)
    {
        return new InvoiceResource($invoices->submit($invoice, $request->all()));
    }

    public function approve(Request $request, Invoice $invoice, InvoiceService $invoices)
    {
        if ($request->boolean('reject')) {
            return new InvoiceResource($invoices->reject($invoice, $request->input('reason', 'rejected')));
        }

        return new InvoiceResource($invoices->approve($invoice, $request->all()));
    }

    public function void(Request $request, Invoice $invoice, InvoiceService $invoices)
    {
        $data = $request->validate(['reason' => ['required', 'string']]);

        return new InvoiceResource($invoices->void($invoice, $data['reason']));
    }

    public function payments(Request $request, Invoice $invoice, PaymentService $payments)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric'],
            'method' => ['required', 'string'],
            'cashbox_id' => ['nullable', 'integer'],
            'business_date' => ['nullable', 'date'],
            'reference' => ['nullable', 'string'],
        ]);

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

        return response()->json([
            'payment' => $payment,
            'invoice' => new InvoiceResource($invoice->fresh('items')),
        ], 201);
    }

    private function payload(Request $request, bool $creating = true): array
    {
        return $request->validate([
            'type' => [$creating ? 'required' : 'sometimes', 'in:sale,purchase,sales_return,purchase_return'],
            'counterparty_id' => ['nullable', 'integer'],
            'reference_invoice_id' => ['nullable', 'integer'],
            'cashbox_id' => ['nullable', 'integer'],
            'business_date' => ['nullable', 'date'],
            'day_reference' => ['nullable', 'date'],
            'discount' => ['nullable', 'numeric'],
            'shipping' => ['nullable', 'numeric'],
            'notes' => ['nullable', 'string'],
            'items' => [$creating ? 'required' : 'sometimes', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required_with:items', 'integer'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
            'items.*.unit_price' => ['nullable', 'numeric'],
            'items.*.discount' => ['nullable', 'numeric'],
            'items.*.manufacturer_id' => ['nullable', 'integer'],
        ]);
    }
}
