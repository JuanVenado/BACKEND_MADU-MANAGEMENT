<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ListProductosRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'required', 'string', 'max:255'],
            'codigo' => ['sometimes', 'required', 'string', 'max:255'],
            'nombre' => ['sometimes', 'required', 'string', 'max:255'],
            'descripcion' => ['sometimes', 'required', 'string', 'max:255'],
            'categoria_id' => ['sometimes', 'required', 'integer', 'exists:categorias,id'],
            'proveedor_id' => ['sometimes', 'required', 'integer', 'exists:proveedores,id'],
            'presentacion_id' => ['sometimes', 'required', 'integer', 'exists:presentaciones,id'],
        ];
    }
}
