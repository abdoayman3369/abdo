<?php

namespace App\Http\Requests\Api\V1\Store;

use App\Http\Requests\Api\V1\ApiFormRequest;

class SwitchStoreRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return ['store_id' => ['required', 'integer']];
    }
}
