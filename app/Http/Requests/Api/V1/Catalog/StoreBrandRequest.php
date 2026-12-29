<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Http\Requests\Api\V1\ApiFormRequest;

class StoreBrandRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return ['name' => ['required', 'string'], 'slug' => ['nullable', 'string']];
    }
}
