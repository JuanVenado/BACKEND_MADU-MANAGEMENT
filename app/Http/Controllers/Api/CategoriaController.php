<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveCategoriaRequest;
use App\Models\Categoria;
use App\Services\GuardarCatalogoAuditado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoriaController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => Categoria::all(),
            'message' => 'Listado de categorias',
        ]);
    }

    public function store(SaveCategoriaRequest $request, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $categoria = $cambios->guardar(new Categoria, $request->validated(), $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => $categoria->refresh(),
            'message' => 'Registro de categoría creado',
        ], 201);
    }

    public function show(Categoria $categoria): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $categoria,
            'message' => 'Registro de categoría obtenido',
        ]);
    }

    public function update(SaveCategoriaRequest $request, Categoria $categoria, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $categoria = $cambios->guardar($categoria, $request->validated(), $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => $categoria->refresh(),
            'message' => 'Registro de categoría actualizado',
        ]);
    }

    public function destroy(Request $request, Categoria $categoria, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $cambios->guardar($categoria, ['activo' => false], $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => null,
            'message' => 'Registro de categoría desactivado',
        ]);
    }
}
