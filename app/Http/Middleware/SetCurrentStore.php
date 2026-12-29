<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Models\StoreUserPermission;
use App\Services\Tenancy\CurrentStore;
use App\Support\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentStore
{
    public function __construct(private CurrentStore $currentStore) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $storeId = $request->header('X-Store-Id') ?: $user?->current_store_id;

        if (! $storeId) {
            throw new ApiException('X-Store-Id is required.', 'store_required', 400);
        }

        $membership = StoreUserPermission::query()
            ->withoutGlobalScopes()
            ->where('store_id', $storeId)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        if (! $membership) {
            throw new ApiException('Store not found.', 'store_not_found', 404);
        }

        $store = Store::query()->whereKey($storeId)->where('is_active', true)->first();
        if (! $store) {
            throw new ApiException('Store not found.', 'store_not_found', 404);
        }

        $this->currentStore->set($store, $membership);
        $request->attributes->set('membership', $membership);

        return $next($request);
    }
}
