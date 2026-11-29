<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveUsuarioRequest extends FormRequest
{
    public function rules(): array
    {
        $usuario = $this->route('usuario');
        $nombre = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];
        $password = $usuario ? ['sometimes', 'required'] : ['required'];

        return [
            'nombre' => [...$nombre, 'string', 'max:255', Rule::unique('usuarios')->ignore($usuario?->getKey())],
            'password' => [...$password, 'string', 'min:8', 'regex:/\A[^\x00]{1,72}\z/'],
            'rol_id' => ['sometimes', 'nullable', 'integer', Rule::exists('roles', 'id')],
            'activo' => ['sometimes', 'boolean'],
        ];
    }
}
