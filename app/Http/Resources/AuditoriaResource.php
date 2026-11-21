<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditoriaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'operacion' => $this->operacion,
            'usuario' => $this->usuario,
            'fecha' => $this->fecha?->toISOString(),
            'registro_afectado' => $this->registro_afectado,
            'tabla_afectada' => $this->tabla_afectada,
        ];
    }
}
