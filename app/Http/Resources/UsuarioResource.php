<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UsuarioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'correo_institucional' => $this->correo_institucional,
            'cargo' => $this->cargo,
            'telefono' => $this->telefono,
            'id_colaborador' => $this->id_colaborador,
            'rol_id' => $this->rol_id,
            'activo' => $this->activo,
        ];
    }
}
