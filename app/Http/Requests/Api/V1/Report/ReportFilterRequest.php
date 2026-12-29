<?php

namespace App\Http\Requests\Api\V1\Report;

use App\Http\Requests\Api\V1\ApiFormRequest;

class ReportFilterRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'store_id' => ['nullable', 'integer'],
            'manufacturer_id' => ['nullable', 'integer'],
            'season' => ['nullable', 'in:SS,FW,All'],
            'category_id' => ['nullable', 'integer'],
        ];
    }
}
