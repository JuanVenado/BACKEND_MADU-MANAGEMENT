<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Http\JsonResponse;

final class MfaChallenge
{
    public function __construct(private readonly Totp $totp) {}

    public function issue(Usuario $usuario): JsonResponse
    {
        if ($usuario->mfa_failures >= 5 && $usuario->mfa_retry_until?->isFuture()) {
            return $this->locked();
        }

        $challenge = bin2hex(random_bytes(32));
        $usuario->forceFill([
            'mfa_challenge_hash' => hash('sha256', $challenge),
            'mfa_challenge_expires_at' => now()->addMinutes(5),
        ])->save();

        return response()->json([
            'success' => true,
            'data' => ['requiere_mfa' => true, 'desafio' => $challenge],
            'message' => 'Verifica el código de tu autenticador.',
        ], 202)->header('Cache-Control', 'no-store');
    }

    public function verify(string $challenge, string $code, ?string $userAgent = null): JsonResponse
    {
        return (new Usuario)->getConnection()->transaction(function () use ($challenge, $code, $userAgent): JsonResponse {
            $usuario = Usuario::where('mfa_challenge_hash', hash('sha256', $challenge))->lockForUpdate()->first();
            if (! $usuario || ! $usuario->activo || ! $usuario->mfa_confirmed_at
                || $usuario->password_temporal_expira_en !== null || ! $usuario->mfa_challenge_expires_at?->isFuture()) {
                return $this->error('La verificación venció o ya fue usada. Inicia sesión de nuevo.', 410);
            }

            $now = now();
            $failures = $usuario->mfa_retry_until?->isFuture() ? $usuario->mfa_failures : 0;
            if ($failures >= 5) {
                return $this->locked();
            }

            $step = $this->totp->matchingStep($usuario->mfa_secret, $code, $now->getTimestamp(), $usuario->mfa_last_step);
            if ($step === null) {
                $usuario->forceFill([
                    'mfa_failures' => $failures + 1,
                    'mfa_retry_until' => $failures === 0 || $failures === 4
                        ? $now->addMinutes(5) : $usuario->mfa_retry_until,
                ])->save();

                return $failures === 4 ? $this->locked() : $this->error('El código es incorrecto, venció o ya fue usado.', 400);
            }

            $usuario->forceFill([
                'mfa_last_step' => $step,
                'mfa_challenge_hash' => null,
                'mfa_challenge_expires_at' => null,
                'mfa_failures' => 0,
                'mfa_retry_until' => null,
            ])->save();

            return LoginSession::issue($usuario, $userAgent);
        }, 3);
    }

    private function locked(): JsonResponse
    {
        return $this->error('Demasiados intentos. Espera cinco minutos e inicia sesión de nuevo.', 429);
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'data' => null, 'message' => $message], $status)
            ->header('Cache-Control', 'no-store');
    }
}
