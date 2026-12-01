<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveUsuarioRequest extends FormRequest
{
    public function rules(): array
    {
        $usuario = $this->route('usuario');
        $required = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];

        return [
            'nombre' => [...$required, 'string', 'max:255', Rule::unique('usuarios')->ignore($usuario?->getKey())],
            'password' => ['sometimes', 'required', 'string', 'min:8', 'max:255'],
            'rol' => [...$required, Rule::in(['administrador', 'colaborador'])],
            'activo' => ['sometimes', 'boolean'],
        ];
    }
}
