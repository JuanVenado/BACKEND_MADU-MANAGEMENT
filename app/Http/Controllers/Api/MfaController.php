<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\MfaChallenge;
use App\Services\Totp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class MfaController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        return $this->response(['activo' => $request->user()->mfa_confirmed_at !== null], 'Estado de MFA.');
    }

    public function setup(Request $request, Totp $totp): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);

        return (new Usuario)->getConnection()->transaction(function () use ($request, $data, $totp): JsonResponse {
            $usuario = $this->lockUser($request);

            if ($usuario->password_temporal_expira_en || ! Hash::check($data['password'], $usuario->password)) {
                throw ValidationException::withMessages(['password' => ['Confirma tu contraseña actual.']]);
            }

            $secret = $totp->generateSecret();
            $usuario->forceFill([
                'mfa_secret' => $secret,
                'mfa_enrollment_expires_at' => now()->addMinutes(10),
            ])->save();

            return $this->response(['clave' => $secret], 'Agrega la clave a tu app de autenticación.');
        }, 3);
    }

    public function confirm(Request $request, Totp $totp): JsonResponse
    {
        $data = $request->validate(['codigo' => ['required', 'string', 'regex:/\A[0-9]{6}\z/']]);

        return (new Usuario)->getConnection()->transaction(function () use ($request, $data, $totp): JsonResponse {
            $usuario = $this->lockUser($request);
            if (! $usuario->mfa_secret || ! $usuario->mfa_enrollment_expires_at?->isFuture()) {
                return response()->json([
                    'success' => false, 'data' => null, 'message' => 'Vuelve a iniciar la configuración de MFA.',
                ], 410)->header('Cache-Control', 'no-store');
            }

            $step = $totp->matchingStep($usuario->mfa_secret, $data['codigo'], now()->getTimestamp());
            if ($step === null) {
                throw ValidationException::withMessages(['codigo' => ['El código es incorrecto o venció.']]);
            }

            $usuario->forceFill([
                'mfa_confirmed_at' => now(),
                'mfa_last_step' => $step,
                'mfa_enrollment_expires_at' => null,
            ])->save();
            $usuario->tokens()->delete();

            return $this->response(['activo' => true], 'MFA activado. Inicia sesión de nuevo.');
        }, 3);
    }

    public function verify(Request $request, MfaChallenge $mfa): JsonResponse
    {
        $data = $request->validate([
            'desafio' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'codigo' => ['required', 'string', 'regex:/\A[0-9]{6}\z/'],
        ]);

        return $mfa->verify($data['desafio'], $data['codigo'], $request->userAgent());
    }

    private function lockUser(Request $request): Usuario
    {
        $usuario = Usuario::lockForUpdate()->findOrFail($request->user()->id);
        abort_unless($usuario->activo, 403);

        // The session may have been revoked while this request waited on the account lock.
        $token = $request->user()->currentAccessToken();
        abort_unless($token && $usuario->tokens()->whereKey($token->getKey())->exists(), 401);
        abort_if($usuario->mfa_confirmed_at !== null, 409);

        return $usuario;
    }

    private function response(array $data, string $message): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'message' => $message])
            ->header('Cache-Control', 'no-store');
    }
}
