<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TokenResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'last_used_at' => optional($this->last_used_at)?->toIso8601String(),
            'created_at' => optional($this->created_at)?->toIso8601String(),
            'expires_at' => optional($this->expires_at)?->toIso8601String(),
        ];
    }
}
