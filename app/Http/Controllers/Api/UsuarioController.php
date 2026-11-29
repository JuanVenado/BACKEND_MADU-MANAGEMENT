<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveUsuarioRequest;
use App\Http\Resources\UsuarioResource;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

class UsuarioController extends Controller
{
    public function index(): JsonResponse
    {
        return $this->response(UsuarioResource::collection(Usuario::query()->orderBy('id')->get()), 'Lista de usuarios');
    }

    public function store(SaveUsuarioRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $datos['password'] = Hash::make($datos['password']);
        $usuario = Usuario::create($datos);

        return $this->response(new UsuarioResource($usuario->refresh()), 'Usuario creado', 201);
    }

    public function show(Usuario $usuario): JsonResponse
    {
        return $this->response(new UsuarioResource($usuario), 'Usuario obtenido');
    }

    public function update(SaveUsuarioRequest $request, Usuario $usuario): JsonResponse
    {
        $datos = $request->validated();
        if (isset($datos['password'])) {
            $datos['password'] = Hash::make($datos['password']);
        }

        $usuario->actualizarDatos($datos);

        return $this->response(new UsuarioResource($usuario), 'Usuario actualizado');
    }

    public function destroy(Usuario $usuario): JsonResponse
    {
        $usuario->actualizarDatos(['activo' => false]);

        return $this->response(null, 'Usuario desactivado');
    }

    private function response(mixed $data, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'message' => $message], $status);
    }
}
