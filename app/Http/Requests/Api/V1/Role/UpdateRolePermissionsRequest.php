<?php

namespace App\Http\Requests\Api\V1\Role;

use App\Http\Requests\Api\V1\ApiFormRequest;

class UpdateRolePermissionsRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string'],
        ];
    }
}
