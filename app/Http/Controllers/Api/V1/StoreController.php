<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreUserPermission;
use App\Services\Tenancy\CurrentStore;
use App\Support\ApiException;
use Illuminate\Http\Request;

class StoreController extends Controller
{
    public function index(Request $request)
    {
        $ids = StoreUserPermission::query()
            ->withoutGlobalScopes()
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->pluck('store_id');

        return Store::query()->whereIn('id', $ids)->get();
    }

    public function switch(Request $request)
    {
        $data = $request->validate(['store_id' => ['required', 'integer']]);
        $membership = StoreUserPermission::query()
            ->withoutGlobalScopes()
            ->where('user_id', $request->user()->id)
            ->where('store_id', $data['store_id'])
            ->where('status', 'active')
            ->first();

        if (! $membership) {
            throw new ApiException('Store not found.', 'store_not_found', 404);
        }

        $request->user()->current_store_id = $data['store_id'];
        $request->user()->save();

        return Store::query()->findOrFail($data['store_id']);
    }

    public function show(CurrentStore $currentStore)
    {
        return $currentStore->require();
    }

    public function update(Request $request, CurrentStore $currentStore)
    {
        $store = $currentStore->require();
        $data = $request->validate([
            'name' => ['sometimes', 'string'],
            'phone' => ['nullable', 'string'],
            'address' => ['nullable', 'string'],
            'receipt_header' => ['nullable', 'array'],
            'fiscal_lock_date' => ['nullable', 'date'],
            'allow_negative_stock' => ['sometimes', 'boolean'],
            'default_tax_rate' => ['sometimes', 'numeric'],
        ]);
        $store->update($data);

        return $store->fresh();
    }
}
