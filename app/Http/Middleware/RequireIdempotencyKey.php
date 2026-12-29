<?php

namespace App\Http\Middleware;

use App\Models\IdempotencyKey;
use App\Services\Tenancy\CurrentStore;
use App\Support\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireIdempotencyKey
{
    public function __construct(private CurrentStore $currentStore) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');
        if (! $key) {
            throw new ApiException('Idempotency-Key header is required.', 'idempotency_key_required', 400);
        }

        $storeId = $this->currentStore->require()->id;
        $userId = $request->user()->id;
        $hash = hash('sha256', $request->method().'|'.$request->path().'|'.$request->getContent());

        $existing = IdempotencyKey::query()
            ->where('store_id', $storeId)
            ->where('user_id', $userId)
            ->where('key', $key)
            ->first();

        if ($existing) {
            if ($existing->request_hash !== $hash) {
                throw new ApiException('Idempotency-Key was reused with a different payload.', 'idempotency_conflict', 409);
            }
            if ($existing->completed_at) {
                return response($existing->response_body, $existing->response_code)
                    ->header('Content-Type', 'application/json')
                    ->header('Idempotent-Replay', 'true');
            }
            throw new ApiException('A request with this Idempotency-Key is already in progress.', 'idempotency_in_progress', 409);
        }

        $record = IdempotencyKey::query()->create([
            'store_id' => $storeId,
            'user_id' => $userId,
            'key' => $key,
            'request_method' => $request->method(),
            'request_path' => $request->path(),
            'request_hash' => $hash,
            'locked_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        $response = $next($request);

        $record->response_code = $response->getStatusCode();
        $record->response_body = $response->getContent();
        $record->completed_at = now();
        $record->save();

        return $response;
    }
}
