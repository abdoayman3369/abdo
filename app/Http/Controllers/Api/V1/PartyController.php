<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CustomerResource;
use App\Http\Resources\Api\V1\ManufacturerResource;
use App\Models\Customer;
use App\Models\Manufacturer;
use App\Services\Ledger\LedgerPoster;
use App\Services\Reports\ReportService;
use App\Services\Tenancy\CurrentStore;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PartyController extends Controller
{
    public function manufacturers()
    {
        return ManufacturerResource::collection(Manufacturer::query()->orderBy('name')->get());
    }

    public function storeManufacturer(Request $request, LedgerPoster $ledger, CurrentStore $currentStore)
    {
        $data = $request->validate([
            'name' => ['required', 'string'],
            'contact_name' => ['nullable', 'string'],
            'phone' => ['nullable', 'string'],
            'tax_id' => ['nullable', 'string'],
            'commercial_id' => ['nullable', 'string'],
            'opening_balance' => ['nullable', 'numeric'],
            'payment_terms' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $manufacturer = DB::transaction(function () use ($data, $ledger, $currentStore) {
            $opening = Money::of($data['opening_balance'] ?? 0);
            $manufacturer = Manufacturer::query()->create(array_merge($data, [
                'opening_balance' => $opening,
                'current_balance' => 0,
            ]));
            if (! Money::isZero($opening)) {
                $amount = Money::abs($opening);
                $lines = Money::cmp($opening, 0) > 0
                    ? [
                        ['account' => 'inventory', 'debit' => $amount, 'credit' => 0],
                        ['account' => 'manufacturer', 'manufacturer_id' => $manufacturer->id, 'debit' => 0, 'credit' => $amount],
                    ]
                    : [
                        ['account' => 'manufacturer', 'manufacturer_id' => $manufacturer->id, 'debit' => $amount, 'credit' => 0],
                        ['account' => 'inventory', 'debit' => 0, 'credit' => $amount],
                    ];
                $ledger->post($lines, now($currentStore->require()->timezone)->toDateString());
            }

            return $manufacturer->fresh();
        });

        return (new ManufacturerResource($manufacturer))->response()->setStatusCode(201);
    }

    public function showManufacturer(Manufacturer $manufacturer)
    {
        return new ManufacturerResource($manufacturer);
    }

    public function updateManufacturer(Request $request, Manufacturer $manufacturer)
    {
        $manufacturer->update($request->validate([
            'name' => ['sometimes', 'string'],
            'contact_name' => ['nullable', 'string'],
            'phone' => ['nullable', 'string'],
            'tax_id' => ['nullable', 'string'],
            'commercial_id' => ['nullable', 'string'],
            'payment_terms' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]));

        return new ManufacturerResource($manufacturer);
    }

    public function destroyManufacturer(Manufacturer $manufacturer)
    {
        $manufacturer->delete();

        return response()->json(['message' => 'Deleted.']);
    }

    public function manufacturerStatement(Manufacturer $manufacturer, ReportService $reports)
    {
        return $reports->statement('manufacturer', $manufacturer->id);
    }

    public function customers()
    {
        return CustomerResource::collection(Customer::query()->orderBy('name')->get());
    }

    public function storeCustomer(Request $request, LedgerPoster $ledger, CurrentStore $currentStore)
    {
        $data = $request->validate([
            'name' => ['required', 'string'],
            'phone' => ['nullable', 'string'],
            'address' => ['nullable', 'string'],
            'credit_limit' => ['nullable', 'numeric'],
            'opening_balance' => ['nullable', 'numeric'],
        ]);

        $customer = DB::transaction(function () use ($data, $ledger, $currentStore) {
            $opening = Money::of($data['opening_balance'] ?? 0);
            $customer = Customer::query()->create(array_merge($data, [
                'opening_balance' => $opening,
                'current_balance' => 0,
                'is_walk_in' => false,
            ]));
            if (! Money::isZero($opening)) {
                $amount = Money::abs($opening);
                $lines = Money::cmp($opening, 0) > 0
                    ? [
                        ['account' => 'customer', 'customer_id' => $customer->id, 'debit' => $amount, 'credit' => 0],
                        ['account' => 'sales', 'debit' => 0, 'credit' => $amount],
                    ]
                    : [
                        ['account' => 'sales', 'debit' => $amount, 'credit' => 0],
                        ['account' => 'customer', 'customer_id' => $customer->id, 'debit' => 0, 'credit' => $amount],
                    ];
                $ledger->post($lines, now($currentStore->require()->timezone)->toDateString());
            }

            return $customer->fresh();
        });

        return (new CustomerResource($customer))->response()->setStatusCode(201);
    }

    public function showCustomer(Customer $customer)
    {
        return new CustomerResource($customer);
    }

    public function updateCustomer(Request $request, Customer $customer)
    {
        $customer->update($request->validate([
            'name' => ['sometimes', 'string'],
            'phone' => ['nullable', 'string'],
            'address' => ['nullable', 'string'],
            'credit_limit' => ['nullable', 'numeric'],
            'is_active' => ['sometimes', 'boolean'],
        ]));

        return new CustomerResource($customer);
    }

    public function destroyCustomer(Customer $customer)
    {
        $customer->delete();

        return response()->json(['message' => 'Deleted.']);
    }

    public function customerStatement(Customer $customer, ReportService $reports)
    {
        return $reports->statement('customer', $customer->id);
    }
}
