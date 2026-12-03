<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

class Sesion extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    public static function continuar(self $token, bool $valido): bool
    {
        return $token->getConnection()->transaction(function () use ($token, $valido): bool {
            $sesion = self::query()->whereKey($token->getKey())->lockForUpdate()->first();

            if ($sesion === null) {
                return false;
            }

            $ahora = now();
            $actividad = $sesion->last_used_at ?? $sesion->created_at;
            $expiracionSanctum = config('sanctum.expiration');

            if ($actividad->lte(self::limiteInactividad($ahora))
                || $sesion->expires_at?->lte($ahora)
                || ($expiracionSanctum && $sesion->created_at->lte($ahora->copy()->subMinutes($expiracionSanctum)))) {
                $sesion->delete();

                return false;
            }

            if ($valido) {
                $sesion->forceFill(['last_used_at' => $ahora])->save();
            }

            return $valido;
        }, 3);
    }

    #[Scope]
    protected function vigentes(Builder $query, Carbon $ahora): void
    {
        $expiracionSanctum = config('sanctum.expiration');

        $query->whereRaw('coalesce(last_used_at, created_at) > ?', [self::limiteInactividad($ahora)])
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', $ahora))
            ->when($expiracionSanctum, fn (Builder $query) => $query->where(
                'created_at', '>', $ahora->copy()->subMinutes($expiracionSanctum),
            ));
    }

    private static function limiteInactividad(Carbon $ahora): Carbon
    {
        return $ahora->copy()->subMinutes(max(1, (int) config('sanctum.inactivity_minutes')));
    }
}
