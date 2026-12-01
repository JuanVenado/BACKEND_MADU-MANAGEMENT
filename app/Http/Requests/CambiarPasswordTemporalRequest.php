<?php

namespace App\Http\Requests;

class CambiarPasswordTemporalRequest extends LoginRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'password_nueva' => ['required', 'string', 'min:8', 'confirmed', 'different:password', 'regex:/\A[^\x00]{1,72}\z/'],
        ];
    }
}
