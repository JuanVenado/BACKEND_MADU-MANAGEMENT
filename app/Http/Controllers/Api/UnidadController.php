<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveUnidadRequest;
use App\Models\Unidad;
use App\Services\GuardarCatalogoAuditado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UnidadController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => Unidad::all(),
            'message' => 'Listado de unidades',
        ]);
    }

    public function store(SaveUnidadRequest $request, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $unidad = $cambios->guardar(new Unidad, $request->validated(), $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => $unidad->refresh(),
            'message' => 'Registro de unidad creado',
        ], 201);
    }

    public function show(Unidad $unidad): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $unidad,
            'message' => 'Registro de unidad obtenido',
        ]);
    }

    public function update(SaveUnidadRequest $request, Unidad $unidad, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $unidad = $cambios->guardar($unidad, $request->validated(), $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => $unidad->refresh(),
            'message' => 'Registro de unidad actualizado',
        ]);
    }

    public function destroy(Request $request, Unidad $unidad, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $cambios->guardar($unidad, ['activo' => false], $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => null,
            'message' => 'Registro de unidad desactivado',
        ]);
    }
}
