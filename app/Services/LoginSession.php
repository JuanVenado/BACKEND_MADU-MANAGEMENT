<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Http\JsonResponse;

final class LoginSession
{
    public static function issue(Usuario $usuario, ?string $userAgent = null): JsonResponse
    {
        $token = $usuario->createToken('auth_token');
        $agent = $userAgent ?? '';
        $token->accessToken->forceFill([
            'dispositivo' => match (true) {
                (bool) preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $agent) => 'Tableta',
                (bool) preg_match('/Mobile|iPhone|Android/i', $agent) => 'Móvil',
                (bool) preg_match('/Windows|Macintosh|Linux|X11/i', $agent) => 'Escritorio',
                default => null,
            },
            'navegador' => match (true) {
                (bool) preg_match('/Edg(?:A|iOS)?\//i', $agent) => 'Edge',
                (bool) preg_match('/OPR\//i', $agent) => 'Opera',
                (bool) preg_match('/Firefox\/|FxiOS\//i', $agent) => 'Firefox',
                (bool) preg_match('/Chrome\/|CriOS\//i', $agent) => 'Chrome',
                (bool) preg_match('/Safari\//i', $agent) => 'Safari',
                default => null,
            },
        ])->save();

        return response()->json([
            'success' => true,
            'data' => [
                'usuario' => $usuario->load('rol:id,nombre'),
                'token' => $token->plainTextToken,
            ],
            'message' => 'Inicio de sesion exitoso',
        ])->header('Cache-Control', 'no-store');
    }
}
