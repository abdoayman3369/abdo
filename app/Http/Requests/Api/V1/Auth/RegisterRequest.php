<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Http\Requests\Api\V1\ApiFormRequest;

class RegisterRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', \Illuminate\Validation\Rules\Password::min(8)],
            'store_name' => ['required', 'string', 'max:255'],
            'store_code' => ['required', 'string', 'max:32', 'unique:stores,code'],
            'store_phone' => ['nullable', 'string', 'max:32'],
            'store_address' => ['nullable', 'string', 'max:255'],
        ];
    }
}
