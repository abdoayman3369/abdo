<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Http\Requests\Api\V1\ApiFormRequest;

class UpdateBrandRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return ['name' => ['sometimes', 'string'], 'slug' => ['sometimes', 'string']];
    }
}
