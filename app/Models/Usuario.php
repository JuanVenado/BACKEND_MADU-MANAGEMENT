<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Usuario extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'nombre',
        'password',
        'activo',
        'rol_id',
        'correo_institucional',
        'cargo',
        'telefono',
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'activo' => 'boolean',
        'password' => 'hashed',
    ];

    /**
     * @return BelongsTo<Rol, $this>
     */
    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'rol_id');
    }

    public static function registrar(array $datos): self
    {
        $usuario = new self($datos);

        return $usuario->getConnection()->transaction(function () use ($usuario): self {
            $usuario->save();

            // La PK asignada por la base distingue incluso las altas simultáneas.
            $usuario->id_colaborador = sprintf(
                'USR-%s-%03d',
                $usuario->created_at->format('Y'),
                $usuario->getKey(),
            );
            $usuario->save();

            return $usuario->refresh();
        });
    }

    public function actualizarDatos(array $datos): void
    {
        $this->getConnection()->transaction(function () use ($datos): void {
            $this->update($datos);

            if (! $this->activo || $this->wasChanged(['password', 'rol_id'])) {
                $this->tokens()->delete();
            }
        });
    }

    public function movimientos()
    {
        return $this->hasMany(Movimiento::class, 'usuario');
    }

    public function auditorias()
    {
        return $this->hasMany(Auditoria::class, 'usuario');
    }
}
