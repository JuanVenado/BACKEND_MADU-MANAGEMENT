<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SavePresentacionRequest;
use App\Models\Presentacion;
use App\Services\GuardarCatalogoAuditado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PresentacionController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => Presentacion::all(),
            'message' => 'Listado de presentaciones',
        ]);
    }

    public function store(SavePresentacionRequest $request, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $presentacion = $cambios->guardar(new Presentacion, $request->validated(), $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => $presentacion->refresh(),
            'message' => 'Registro de presentación creado',
        ], 201);
    }

    public function show(Presentacion $presentacion): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $presentacion,
            'message' => 'Registro de presentación obtenido',
        ]);
    }

    public function update(SavePresentacionRequest $request, Presentacion $presentacion, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $presentacion = $cambios->guardar($presentacion, $request->validated(), $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => $presentacion->refresh(),
            'message' => 'Registro de presentación actualizado',
        ]);
    }

    public function destroy(Request $request, Presentacion $presentacion, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $cambios->guardar($presentacion, ['activo' => false], $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => null,
            'message' => 'Registro de presentación desactivado',
        ]);
    }
}
