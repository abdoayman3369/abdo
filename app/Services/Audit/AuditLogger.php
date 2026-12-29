<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Services\Tenancy\CurrentStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class AuditLogger
{
    public function __construct(private CurrentStore $currentStore) {}

    public function record(string $action, Model|string $entity, ?array $before = null, ?array $after = null, ?int $entityId = null): void
    {
        $type = is_string($entity) ? $entity : $entity::class;
        $id = $entityId ?? (is_string($entity) ? null : $entity->getKey());

        AuditLog::query()->create([
            'store_id' => $this->currentStore->id(),
            'actor_id' => Auth::id(),
            'action' => $action,
            'entity_type' => $type,
            'entity_id' => $id,
            'before' => $before,
            'after' => $after,
            'ip' => Request::ip(),
            'user_agent' => Request::userAgent(),
            'created_at' => now(),
        ]);
    }
}
