<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CambiarPasswordTemporalRequest;
use App\Http\Requests\LoginRequest;
use App\Models\Usuario;
use App\Services\LoginSession;
use App\Services\MfaChallenge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(LoginRequest $request, MfaChallenge $mfa): JsonResponse
    {
        return (new Usuario)->getConnection()->transaction(function () use ($request, $mfa): JsonResponse {
            $usuario = $this->verificarCredenciales($request->validated(), bloquear: true);

            if ($usuario->password_temporal_expira_en !== null) {
                $this->validarVigenciaTemporal($usuario);

                return response()->json([
                    'success' => false,
                    'data' => ['requiere_cambio_password' => true],
                    'message' => 'Cambia la contraseña temporal para iniciar sesión.',
                ], 403)->header('Cache-Control', 'no-store');
            }

            if ($usuario->mfa_confirmed_at !== null) {
                return $mfa->issue($usuario);
            }

            return LoginSession::issue($usuario, $request->userAgent());
        }, 3);
    }

    public function cambiarPasswordTemporal(CambiarPasswordTemporalRequest $request): JsonResponse
    {
        $credenciales = $request->validated();

        (new Usuario)->getConnection()->transaction(function () use ($credenciales): void {
            $usuario = $this->verificarCredenciales($credenciales, bloquear: true);

            if ($usuario->password_temporal_expira_en === null) {
                throw ValidationException::withMessages([
                    'password' => ['La cuenta no tiene una contraseña temporal.'],
                ]);
            }

            $this->validarVigenciaTemporal($usuario);
            $usuario->actualizarDatos(['password' => Hash::make($credenciales['password_nueva'])]);
        });

        return response()->json([
            'success' => true,
            'data' => null,
            'message' => 'Contraseña actualizada. Inicia sesión con la nueva contraseña.',
        ])->header('Cache-Control', 'no-store');
    }

    private function validarVigenciaTemporal(Usuario $usuario): void
    {
        if ($usuario->password_temporal_expira_en->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages([
                'password' => ['La contraseña temporal caducó. Contacta al administrador.'],
            ]);
        }
    }

    private function verificarCredenciales(array $credenciales, bool $bloquear = false): Usuario
    {
        $campo = array_key_first(array_intersect_key($credenciales, array_flip(LoginRequest::IDENTIFICADORES)));
        $identificador = match ($campo) {
            'correo_institucional' => mb_strtolower($credenciales[$campo]),
            'id_colaborador' => strtoupper($credenciales[$campo]),
            default => $credenciales[$campo],
        };

        $candidatos = Usuario::where($campo, $identificador)->when($bloquear, fn ($query) => $query->lockForUpdate())->limit(2)->get();
        $usuario = $candidatos->count() === 1 ? $candidatos->first() : null;

        if (! $usuario || ! Hash::check($credenciales['password'], $usuario->password)) {
            throw ValidationException::withMessages([
                $campo => ['Las credenciales proporcionadas son incorrectas.'],
            ]);
        }

        if (! $usuario->activo) {
            throw ValidationException::withMessages([
                $campo => ['El usuario se encuentra inactivo.'],
            ]);
        }

        return $usuario;
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['success' => true, 'data' => null, 'message' => 'Sesion cerrada'], 200);
    }
}
