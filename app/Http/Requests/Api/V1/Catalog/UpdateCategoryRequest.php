<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Http\Requests\Api\V1\ApiFormRequest;

class UpdateCategoryRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return ['name' => ['sometimes', 'string'], 'parent_id' => ['nullable', 'integer'], 'slug' => ['sometimes', 'string']];
    }
}
