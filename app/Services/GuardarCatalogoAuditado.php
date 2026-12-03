<?php

namespace App\Services;

use App\Models\Auditoria;
use Illuminate\Database\Eloquent\Model;

class GuardarCatalogoAuditado
{
    /**
     * @template T of Model
     *
     * @param  T  $registro
     * @return T
     */
    public function guardar(Model $registro, array $datos, int $usuarioId): Model
    {
        return $registro->getConnection()->transaction(function () use ($registro, $datos, $usuarioId): Model {
            $nuevo = ! $registro->exists;
            if (! $nuevo) {
                $registro = $registro->newQuery()->lockForUpdate()->findOrFail($registro->getKey());
            }

            $registro->fill($datos);
            if ($nuevo || $registro->isDirty()) {
                $operacion = match (true) {
                    $nuevo => 'crear',
                    $registro->isDirty('activo') && ! $registro->activo => 'desactivar',
                    default => 'modificar',
                };
                $registro->save();
                Auditoria::registrar($registro, $usuarioId, $operacion);
            }

            return $registro;
        }, 3);
    }
}
