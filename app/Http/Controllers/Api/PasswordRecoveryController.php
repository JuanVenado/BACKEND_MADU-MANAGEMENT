<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\RequestPasswordRecovery;
use App\Services\PasswordRecovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PasswordRecoveryController extends Controller
{
    private const CODE = ['required', 'string', 'regex:/\A(?:[0-9]{6}|[0-9]{8})\z/'];

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate($this->identityRules());
        RequestPasswordRecovery::dispatch(mb_strtolower($data['correo']), $data['metodo'])
            ->onConnection('database');

        return $this->response(null, 'Si el método está habilitado para la cuenta, recibirás un código.', 202);
    }

    public function reset(Request $request, PasswordRecovery $recovery): JsonResponse
    {
        $data = $request->validate($this->identityRules() + [
            'codigo' => self::CODE,
            'respuesta' => ['required_if:metodo,pregunta', 'nullable', 'string', 'max:48', 'regex:/\A[^\x00]{1,72}\z/'],
            'password_nueva' => ['required', 'string', 'min:8', 'confirmed', 'regex:/\A[^\x00]{8,72}\z/'],
        ]);

        $recovery->reset(mb_strtolower($data['correo']), $data['metodo'], $data['codigo'], $data['respuesta'] ?? null, $data['password_nueva']);

        return $this->response(null, 'Contraseña actualizada. Inicia sesión con tu nueva contraseña.');
    }

    public function settings(Request $request, PasswordRecovery $recovery): JsonResponse
    {
        return $this->response($recovery->settings($request->user()));
    }

    public function startContact(Request $request, PasswordRecovery $recovery): JsonResponse
    {
        $data = $request->validate([
            'canal' => ['required', Rule::in(PasswordRecovery::CHANNELS)],
            'password' => ['required', 'string', 'regex:/\A[^\x00]{1,72}\z/'],
        ]);
        $recovery->startContact($request->user(), $data['canal'], $data['password']);

        return $this->response(null, 'Enviamos un código a tu contacto registrado.', 202);
    }

    public function confirmContact(Request $request, PasswordRecovery $recovery): JsonResponse
    {
        $data = $request->validate([
            'canal' => ['required', Rule::in(PasswordRecovery::CHANNELS)],
            'codigo' => self::CODE,
        ]);

        return $this->response($recovery->confirmContact($request->user(), $data['canal'], $data['codigo']));
    }

    public function saveQuestion(Request $request, PasswordRecovery $recovery): JsonResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'regex:/\A[^\x00]{1,72}\z/'],
            'respuesta' => ['required', 'string', 'min:8', 'max:48', 'regex:/\A[^\x00]{8,72}\z/'],
        ]);

        return $this->response($recovery->setAnswer($request->user(), $data['password'], $data['respuesta']));
    }

    private function identityRules(): array
    {
        return [
            'correo' => ['required', 'string', 'email', 'max:254'],
            'metodo' => ['required', Rule::in(PasswordRecovery::METHODS)],
        ];
    }

    private function response(?array $data, string $message = 'Operación completada.', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'message' => $message], $status)
            ->header('Cache-Control', 'no-store');
    }
}
