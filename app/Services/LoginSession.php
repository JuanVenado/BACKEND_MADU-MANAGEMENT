<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Http\JsonResponse;

final class LoginSession
{
    public static function issue(Usuario $usuario): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'usuario' => $usuario->load('rol:id,nombre'),
                'token' => $usuario->createToken('auth_token')->plainTextToken,
            ],
            'message' => 'Inicio de sesion exitoso',
        ])->header('Cache-Control', 'no-store');
    }
}
