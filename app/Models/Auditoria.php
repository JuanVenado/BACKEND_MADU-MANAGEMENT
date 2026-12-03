<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Auditoria extends Model
{
    use HasFactory;

    protected $fillable = [
        'operacion',
        'usuario',
        'fecha',
        'registro_afectado',
        'tabla_afectada',
    ];

    protected $casts = [
        'fecha' => 'datetime',
    ];

    public static function registrar(Model $registro, int $usuarioId, string $operacion): void
    {
        (new self)->setConnection($registro->getConnectionName())->newQuery()->create([
            'operacion' => $operacion,
            'usuario' => $usuarioId,
            'fecha' => now(),
            'registro_afectado' => $registro->getKey(),
            'tabla_afectada' => $registro->getTable(),
        ]);
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'usuario');
    }
}
