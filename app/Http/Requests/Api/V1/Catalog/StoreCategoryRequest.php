<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Http\Requests\Api\V1\ApiFormRequest;

class StoreCategoryRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return ['name' => ['required', 'string'], 'parent_id' => ['nullable', 'integer'], 'slug' => ['nullable', 'string']];
    }
}
