<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Http\Requests\Api\V1\ApiFormRequest;

class LookupVariantRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return ['barcode' => ['required', 'string']];
    }
}
