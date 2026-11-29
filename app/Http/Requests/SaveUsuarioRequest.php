<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveUsuarioRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $correo = $this->input('correo_institucional');

        if (is_string($correo)) {
            $this->merge(['correo_institucional' => mb_strtolower(trim($correo))]);
        }
    }

    public function rules(): array
    {
        $usuario = $this->route('usuario');
        $nombre = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];
        $password = $usuario ? ['sometimes', 'required'] : ['required'];
        $perfil = $usuario ? ['sometimes', 'required'] : ['required'];

        return [
            'nombre' => [...$nombre, 'string', 'max:255', Rule::unique('usuarios')->ignore($usuario?->getKey())],
            'password' => [...$password, 'string', 'min:8', 'regex:/\A[^\x00]{1,72}\z/'],
            'rol_id' => [...$perfil, 'integer', Rule::exists('roles', 'id')],
            'correo_institucional' => [...$perfil, 'string', 'email', 'max:254', Rule::unique('usuarios')->ignore($usuario?->getKey())],
            'cargo' => [...$perfil, 'string', 'max:255'],
            'telefono' => ['sometimes', 'nullable', 'string', 'max:32'],
            'id_colaborador' => ['missing'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }
}
