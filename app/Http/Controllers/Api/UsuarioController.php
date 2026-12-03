<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveUsuarioRequest;
use App\Http\Resources\UsuarioResource;
use App\Models\Auditoria;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UsuarioController extends Controller
{
    public function index(): JsonResponse
    {
        return $this->response(UsuarioResource::collection(Usuario::query()->orderBy('id')->get()), 'Lista de usuarios');
    }

    public function roles(): JsonResponse
    {
        return $this->response(Rol::query()->orderBy('nombre')->get(['id', 'nombre']), 'Lista de roles');
    }

    public function store(SaveUsuarioRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $temporal = isset($datos['password']) ? null : Str::random(32);
        $datos['password'] = Hash::make($datos['password'] ?? $temporal);
        $usuario = Usuario::registrar($datos, $temporal !== null);
        $recurso = new UsuarioResource($usuario);

        if ($temporal === null) {
            return $this->response($recurso, 'Usuario creado', 201);
        }

        return $this->response(
            $recurso->resolve($request) + ['password_temporal' => $temporal],
            'Usuario creado',
            201,
        )->header('Cache-Control', 'no-store');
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

        $usuario = $this->actualizarUsuario($usuario, $datos, $request->user()->id);

        return $this->response(new UsuarioResource($usuario), 'Usuario actualizado');
    }

    public function destroy(Request $request, Usuario $usuario): JsonResponse
    {
        $this->actualizarUsuario($usuario, ['activo' => false], $request->user()->id);

        return $this->response(null, 'Usuario desactivado');
    }

    private function actualizarUsuario(Usuario $usuario, array $datos, int $usuarioId): Usuario
    {
        return $usuario->getConnection()->transaction(function () use ($usuario, $datos, $usuarioId): Usuario {
            $usuario = Usuario::query()->lockForUpdate()->findOrFail($usuario->getKey());
            $this->asegurarAdministradorActivo($usuario, $datos);
            $rolAnterior = $usuario->rol_id;
            $estadoAnterior = $usuario->activo;

            $usuario->actualizarDatos($datos);

            if ((int) $usuario->rol_id !== (int) $rolAnterior) {
                Auditoria::registrar($usuario, $usuarioId, 'cambiar_rol');
            }

            if ($usuario->activo !== $estadoAnterior) {
                Auditoria::registrar($usuario, $usuarioId, 'cambiar_estado');
            }

            return $usuario;
        }, 3);
    }

    private function asegurarAdministradorActivo(Usuario $usuario, array $cambios): void
    {
        $administradorId = Rol::query()->where('nombre', 'administrador')->value('id');
        $nuevoRolId = $cambios['rol_id'] ?? $usuario->rol_id;
        $nuevoEstado = $cambios['activo'] ?? $usuario->activo;

        if (
            $administradorId !== null
            && (int) $usuario->rol_id === (int) $administradorId
            && $usuario->activo
            && ((int) $nuevoRolId !== (int) $administradorId || ! $nuevoEstado)
            && ! Usuario::query()
                ->where('rol_id', $administradorId)
                ->where('activo', true)
                ->where('id', '!=', $usuario->getKey())
                ->exists()
        ) {
            $campo = isset($cambios['activo']) && ! $cambios['activo'] ? 'activo' : 'rol_id';

            throw ValidationException::withMessages([
                $campo => ['No puedes desactivar o degradar al último administrador activo.'],
            ]);
        }
    }

    private function response(mixed $data, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'message' => $message], $status);
    }
}
