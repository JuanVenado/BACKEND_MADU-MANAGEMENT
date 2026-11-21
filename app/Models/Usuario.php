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
