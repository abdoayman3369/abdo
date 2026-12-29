<?php

namespace App\Http\Middleware;

use App\Services\Access\IssuingPolicyResolver;
use App\Services\Tenancy\CurrentStore;
use App\Support\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function __construct(
        private CurrentStore $currentStore,
        private IssuingPolicyResolver $policies,
    ) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $membership = $this->currentStore->membership();
        if (! $membership || ! $this->policies->can($membership, $permission)) {
            throw new ApiException('This action is not allowed.', 'forbidden', 403);
        }

        return $next($request);
    }
}
