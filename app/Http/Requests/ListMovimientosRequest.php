<?php

namespace App\Http\Requests;

class ListMovimientosRequest extends ListProductosRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'producto_id' => ['sometimes', 'required', 'integer', 'exists:productos,id'],
            'tipo' => ['sometimes', 'required', 'in:entrada,salida,ajuste'],
            'fecha_inicio' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'fecha_fin' => [
                'sometimes', 'required', 'date_format:Y-m-d',
                ...($this->has('fecha_inicio') ? ['after_or_equal:fecha_inicio'] : []),
            ],
        ];
    }
}
