<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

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
            if (! $nuevo && $registro instanceof Producto && $registro->isDirty('unidad')
                && $registro->movimientos()->exists()) {
                throw ValidationException::withMessages([
                    'unidad' => ['No se puede cambiar la unidad base de un producto con movimientos registrados.'],
                ]);
            }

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
