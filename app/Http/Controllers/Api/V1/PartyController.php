<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Party\StoreCustomerRequest;
use App\Http\Requests\Api\V1\Party\StoreManufacturerRequest;
use App\Http\Requests\Api\V1\Party\UpdateCustomerRequest;
use App\Http\Requests\Api\V1\Party\UpdateManufacturerRequest;
use App\Http\Resources\Api\V1\CustomerResource;
use App\Http\Resources\Api\V1\ManufacturerResource;
use App\Http\Resources\Api\V1\MessageResource;
use App\Http\Resources\Api\V1\StatementResource;
use App\Models\Customer;
use App\Models\Manufacturer;
use App\Services\Ledger\LedgerPoster;
use App\Services\Reports\ReportService;
use App\Services\Tenancy\CurrentStore;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class PartyController extends Controller
{
    public function manufacturers()
    {
        $this->authorize('viewAny', Manufacturer::class);

        return ManufacturerResource::collection(Manufacturer::query()->orderBy('name')->get());
    }

    public function storeManufacturer(StoreManufacturerRequest $request, LedgerPoster $ledger, CurrentStore $currentStore)
    {
        $this->authorize('create', Manufacturer::class);
        $data = $request->validated();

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
        $this->authorize('view', $manufacturer);

        return new ManufacturerResource($manufacturer);
    }

    public function updateManufacturer(UpdateManufacturerRequest $request, Manufacturer $manufacturer)
    {
        $this->authorize('update', $manufacturer);
        $manufacturer->update($request->validated());

        return new ManufacturerResource($manufacturer);
    }

    public function destroyManufacturer(Manufacturer $manufacturer)
    {
        $this->authorize('delete', $manufacturer);
        $manufacturer->delete();

        return new MessageResource(['message' => 'Deleted.']);
    }

    public function manufacturerStatement(Manufacturer $manufacturer, ReportService $reports)
    {
        $this->authorize('view', $manufacturer);
        $statement = $reports->statement('manufacturer', $manufacturer->id);
        $statement['party'] = (new ManufacturerResource($statement['party']))->resolve();

        return new StatementResource($statement);
    }

    public function customers()
    {
        $this->authorize('viewAny', Customer::class);

        return CustomerResource::collection(Customer::query()->orderBy('name')->get());
    }

    public function storeCustomer(StoreCustomerRequest $request, LedgerPoster $ledger, CurrentStore $currentStore)
    {
        $this->authorize('create', Customer::class);
        $data = $request->validated();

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
        $this->authorize('view', $customer);

        return new CustomerResource($customer);
    }

    public function updateCustomer(UpdateCustomerRequest $request, Customer $customer)
    {
        $this->authorize('update', $customer);
        $customer->update($request->validated());

        return new CustomerResource($customer);
    }

    public function destroyCustomer(Customer $customer)
    {
        $this->authorize('delete', $customer);
        $customer->delete();

        return new MessageResource(['message' => 'Deleted.']);
    }

    public function customerStatement(Customer $customer, ReportService $reports)
    {
        $this->authorize('view', $customer);
        $statement = $reports->statement('customer', $customer->id);
        $statement['party'] = (new CustomerResource($statement['party']))->resolve();

        return new StatementResource($statement);
    }
}
