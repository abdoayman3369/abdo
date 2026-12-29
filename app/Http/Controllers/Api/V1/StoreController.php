<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Store\SwitchStoreRequest;
use App\Http\Requests\Api\V1\Store\UpdateStoreRequest;
use App\Http\Resources\Api\V1\StoreResource;
use App\Models\Store;
use App\Models\StoreUserPermission;
use App\Services\Tenancy\CurrentStore;
use App\Support\ApiException;
use Illuminate\Http\Request;

class StoreController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Store::class);

        $ids = StoreUserPermission::query()
            ->withoutGlobalScopes()
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->pluck('store_id');

        return StoreResource::collection(Store::query()->whereIn('id', $ids)->get());
    }

    public function switch(SwitchStoreRequest $request)
    {
        $this->authorize('switch', Store::class);

        $data = $request->validated();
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

        return new StoreResource(Store::query()->findOrFail($data['store_id']));
    }

    public function show(CurrentStore $currentStore)
    {
        $store = $currentStore->require();
        $this->authorize('view', $store);

        return new StoreResource($store);
    }

    public function update(UpdateStoreRequest $request, CurrentStore $currentStore)
    {
        $store = $currentStore->require();
        $this->authorize('update', $store);
        $store->update($request->validated());

        return new StoreResource($store->fresh());
    }
}
