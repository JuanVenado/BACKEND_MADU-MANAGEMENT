<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Usuario extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['nombre', 'password', 'rol', 'activo'];

    protected $hidden = ['password'];

    protected $attributes = ['rol' => 'colaborador'];

    protected $casts = ['activo' => 'boolean', 'password' => 'hashed'];

    public function isAdministrador(): bool
    {
        return $this->rol === 'administrador';
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(Movimiento::class, 'usuario');
    }

    public function auditorias(): HasMany
    {
        return $this->hasMany(Auditoria::class, 'usuario');
    }
}
