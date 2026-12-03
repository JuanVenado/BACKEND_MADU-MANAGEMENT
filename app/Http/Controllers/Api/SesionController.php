<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SesionResource;
use App\Models\Sesion;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SesionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->sesionActual($request);
        $sesiones = $request->user()->tokens()->vigentes(now())
            ->orderByRaw('coalesce(last_used_at, created_at) desc')->latest('id')
            ->get(['id', 'dispositivo', 'navegador', 'last_used_at', 'created_at']);

        return $this->response(SesionResource::collection($sesiones), 'Lista de sesiones activas.');
    }

    public function destroy(Request $request, string $sesion): JsonResponse
    {
        $this->sesionActual($request);
        abort_unless($request->user()->tokens()->whereKey($sesion)->delete(), 404);

        return $this->response(null, 'Sesión cerrada.');
    }

    public function destroyOthers(Request $request): JsonResponse
    {
        $actual = $this->sesionActual($request)->getKey();
        $request->user()->tokens()->whereKeyNot($actual)->delete();

        return $this->response(null, 'Las demás sesiones se cerraron.');
    }

    private function sesionActual(Request $request): Sesion
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof Usuario, 401);

        $sesion = $usuario->currentAccessToken();
        abort_unless($sesion instanceof Sesion && $sesion->exists, 401);

        return $sesion;
    }

    private function response(mixed $data, string $message): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'message' => $message])
            ->header('Cache-Control', 'no-store');
    }
}
