<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SesionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'actual' => $this->id === $request->user()->currentAccessToken()->getKey(),
            'dispositivo' => $this->dispositivo,
            'navegador' => $this->navegador,
            'ultima_actividad' => ($this->last_used_at ?? $this->created_at)->toISOString(),
            'creada_en' => $this->created_at->toISOString(),
        ];
    }
}
