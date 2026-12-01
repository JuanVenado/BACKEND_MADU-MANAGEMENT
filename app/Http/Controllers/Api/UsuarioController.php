<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveUsuarioRequest;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UsuarioController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => Usuario::query()->orderBy('nombre')->get(),
            'message' => 'Lista de usuarios',
        ]);
    }

    public function store(SaveUsuarioRequest $request): JsonResponse
    {
        $usuario = Usuario::create($request->validated());

        return response()->json([
            'success' => true,
            'data' => $usuario->refresh(),
            'message' => 'Usuario creado',
        ], 201);
    }

    public function update(SaveUsuarioRequest $request, Usuario $usuario): JsonResponse
    {
        $datos = $request->validated();
        $this->asegurarAdministradorActivo($usuario, $datos);
        $rolAnterior = $usuario->rol;
        $usuario->update($datos);

        if (
            $rolAnterior !== $usuario->rol
            || array_key_exists('password', $datos)
            || (array_key_exists('activo', $datos) && ! $usuario->activo)
        ) {
            $usuario->tokens()->delete();
        }

        return response()->json([
            'success' => true,
            'data' => $usuario->refresh(),
            'message' => 'Usuario actualizado',
        ]);
    }

    public function destroy(Usuario $usuario, Request $request): JsonResponse
    {
        $this->asegurarAdministradorActivo($usuario, ['activo' => false]);
        $usuario->update(['activo' => false]);
        $usuario->tokens()->delete();

        return response()->json([
            'success' => true,
            'data' => null,
            'message' => 'Usuario desactivado',
        ]);
    }

    private function asegurarAdministradorActivo(Usuario $usuario, array $cambios): void
    {
        $nuevoRol = $cambios['rol'] ?? $usuario->rol;
        $nuevoEstado = $cambios['activo'] ?? $usuario->activo;

        if (
            $usuario->isAdministrador()
            && $usuario->activo
            && ($nuevoRol !== 'administrador' || ! $nuevoEstado)
            && ! Usuario::query()
                ->where('rol', 'administrador')
                ->where('activo', true)
                ->where('id', '!=', $usuario->getKey())
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'rol' => ['No puedes desactivar o degradar al último administrador activo.'],
            ]);
        }
    }
}
