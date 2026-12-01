<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LoginRequest extends FormRequest
{
    public const array IDENTIFICADORES = ['nombre', 'correo_institucional', 'id_colaborador'];

    public function rules(): array
    {
        return [
            'nombre' => ['required_without_all:correo_institucional,id_colaborador', 'string', 'max:255'],
            'correo_institucional' => ['sometimes', 'required', 'string', 'email', 'max:254'],
            'id_colaborador' => ['sometimes', 'required', 'string', 'max:32', 'regex:/\AUSR-[0-9]{4}-[0-9]{3,}\z/i'],
            'password' => ['required', 'string'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (count(array_intersect(self::IDENTIFICADORES, array_keys($this->all()))) > 1) {
                    $validator->errors()->add('identificador', 'Envía un solo campo de identificación.');
                }
            },
        ];
    }
}
