<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveProveedorRequest;
use App\Http\Resources\ProveedorResource;
use App\Models\Proveedor;
use App\Services\GuardarCatalogoAuditado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProveedorController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => Proveedor::all(),
            'message' => 'Listado de proveedores',
        ]);
    }

    public function store(SaveProveedorRequest $request, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $proveedor = $cambios->guardar(new Proveedor, $request->validated(), $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => $proveedor->refresh(),
            'message' => 'Registro de proveedor creado',
        ], 201);
    }

    public function show(Proveedor $proveedor): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => new ProveedorResource($proveedor->load('productos.categoriaRel', 'productos.unidadRel', 'productos.ultimoMovimiento')),
            'message' => 'Registro de proveedor obtenido',
        ]);
    }

    public function update(SaveProveedorRequest $request, Proveedor $proveedor, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $proveedor = $cambios->guardar($proveedor, $request->validated(), $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => $proveedor->refresh(),
            'message' => 'Registro de proveedor actualizado',
        ]);
    }

    public function destroy(Request $request, Proveedor $proveedor, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $cambios->guardar($proveedor, ['activo' => false], $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => null,
            'message' => 'Registro de proveedor desactivado',
        ]);
    }
}
