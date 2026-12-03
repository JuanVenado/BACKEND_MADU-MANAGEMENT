<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductoResource;
use App\Http\Resources\ProveedorResource;
use App\Models\Producto;
use App\Models\ProductoProveedor;
use App\Models\Proveedor;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class ProductoProveedorController extends Controller
{
    public function proveedores(Producto $producto): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => ProveedorResource::collection($producto->proveedores()->orderBy('proveedores.id')->get()),
            'message' => 'Proveedores asociados al producto.',
        ]);
    }

    public function productos(Proveedor $proveedor): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => ProductoResource::collection($proveedor->productos()
                ->with(['categoriaRel', 'unidadRel', 'ultimoMovimiento'])->orderBy('productos.id')->get()),
            'message' => 'Productos asociados al proveedor.',
        ]);
    }

    public function store(Producto $producto, Proveedor $proveedor): JsonResponse
    {
        $producto->getConnection()->transaction(function () use ($producto, $proveedor): void {
            $producto = Producto::query()->lockForUpdate()->findOrFail($producto->getKey());
            $proveedor = Proveedor::query()->lockForUpdate()->findOrFail($proveedor->getKey());

            if (! $producto->activo) {
                throw ValidationException::withMessages(['producto' => ['El producto está desactivado.']]);
            }

            if (! $proveedor->activo) {
                throw ValidationException::withMessages(['proveedor' => ['El proveedor está desactivado.']]);
            }

            ProductoProveedor::query()->upsert(
                [['producto' => $producto->id, 'proveedor' => $proveedor->id]],
                ['producto', 'proveedor'],
                ['proveedor'],
            );
        }, 3);

        return response()->json([
            'success' => true,
            'data' => new ProveedorResource($proveedor),
            'message' => 'Proveedor asociado al producto.',
        ]);
    }

    public function destroy(Producto $producto, Proveedor $proveedor): JsonResponse
    {
        $producto->proveedores()->detach($proveedor->getKey());

        return response()->json(['success' => true, 'data' => null, 'message' => 'Asociación eliminada.']);
    }
}
