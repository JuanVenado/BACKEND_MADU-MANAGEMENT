<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MovimientoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $producto = $this->resource->getRelation('producto');
        $unidad = $this->unidad_base === null ? $producto?->unidadRel : $this->resource->getRelation('unidadBase');
        $asignacion = $this->resource->getRelation('productoPresentacion');

        return [
            'id' => $this->id,
            'folio' => $this->folio,
            'tipo' => $this->tipo,
            'cantidad' => $this->cantidad,
            'cantidad_base' => $this->cantidad_base,
            'saldo_anterior' => $this->saldo_anterior,
            'saldo_posterior' => $this->saldo_posterior,
            'motivo' => $this->motivo,
            'referencia' => $this->referencia,
            'producto' => $producto?->nombre,
            'producto_id' => $producto?->id,
            'coding' => $producto?->coding,
            'unidad_id' => $this->unidad_base ?? $producto?->unidad,
            'unidad' => $unidad?->abreviatura,
            'producto_presentacion_id' => $asignacion?->id,
            'presentacion_id' => $asignacion?->presentacion,
            'presentacion' => $asignacion?->getRelation('presentacion')?->nombre,
            'usuario' => $this->resource->getRelation('usuario')?->nombre,
            'fecha' => $this->created_at?->toDateTimeString(),
        ];
    }
}
