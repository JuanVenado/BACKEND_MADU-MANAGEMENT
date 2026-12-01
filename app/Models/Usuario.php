<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        'password_temporal_expira_en' => 'datetime',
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

    public static function registrar(array $datos, bool $passwordTemporal = false): self
    {
        $usuario = new self($datos);
        if ($passwordTemporal) {
            $usuario->password_temporal_expira_en = now()->addDay();
        }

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
            if (isset($datos['password'])) {
                $this->password_temporal_expira_en = null;
            }

            $this->fill($datos)->save();

            if (! $this->activo || $this->wasChanged(['password', 'rol_id'])) {
                $this->tokens()->delete();
            }
        });
    }

    /**
     * @return HasMany<Movimiento, $this>
     */
    public function movimientos(): HasMany
    {
        return $this->hasMany(Movimiento::class, 'usuario');
    }

    /**
     * @return HasMany<Auditoria, $this>
     */
    public function auditorias(): HasMany
    {
        return $this->hasMany(Auditoria::class, 'usuario');
    }
}
