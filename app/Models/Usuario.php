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
        'mfa_secret',
        'recuperacion',
        'mfa_confirmed_at',
        'mfa_enrollment_expires_at',
        'mfa_last_step',
        'mfa_challenge_hash',
        'mfa_challenge_expires_at',
        'mfa_failures',
        'mfa_retry_until',
    ];

    protected $casts = [
        'password_temporal_expira_en' => 'datetime',
        'activo' => 'boolean',
        'password' => 'hashed',
        'mfa_secret' => 'encrypted',
        'recuperacion' => 'encrypted:array',
        'mfa_confirmed_at' => 'datetime',
        'mfa_enrollment_expires_at' => 'datetime',
        'mfa_last_step' => 'integer',
        'mfa_challenge_expires_at' => 'datetime',
        'mfa_retry_until' => 'datetime',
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

            $this->fill($datos);
            if ($this->isDirty(['correo_institucional', 'telefono'])) {
                $this->invalidarContactosDeRecuperacion();
            }
            $this->save();

            if (! $this->activo || $this->wasChanged(['password', 'rol_id'])) {
                $this->forceFill([
                    'mfa_challenge_hash' => null,
                    'mfa_challenge_expires_at' => null,
                ]);
                if ($this->mfa_confirmed_at === null) {
                    $this->forceFill(['mfa_secret' => null, 'mfa_enrollment_expires_at' => null]);
                }
                $this->save();
                $this->tokens()->delete();
            }
        });
    }

    private function invalidarContactosDeRecuperacion(): void
    {
        // Read under the same user lock held by contact verification and recovery.
        $state = $this->newQuery()->lockForUpdate()->findOrFail($this->getKey())->recuperacion;
        if ($state === null) {
            return;
        }
        if ($this->isDirty('correo_institucional')) {
            unset($state['verified']['correo'], $state['contact']['correo'], $state['answer']);
        }
        if ($this->isDirty('telefono')) {
            unset($state['verified']['telefono'], $state['contact']['telefono']);
        }
        unset($state['reset']);
        $this->forceFill(['recuperacion' => $state]);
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
