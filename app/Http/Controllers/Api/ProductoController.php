<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListProductosRequest;
use App\Http\Requests\StoreProductoPresentacionRequest;
use App\Http\Requests\StoreProductoRequest;
use App\Http\Resources\ProductoPresentacionResource;
use App\Http\Resources\ProductoResource;
use App\Models\Presentacion;
use App\Models\Producto;
use App\Services\GuardarCatalogoAuditado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductoController extends Controller
{
    private const array RELACIONES = ['categoriaRel', 'unidadRel', 'ultimoMovimiento', 'proveedores'];

    public function index(ListProductosRequest $request): JsonResponse
    {
        $productos = Producto::with([...self::RELACIONES, 'presentacionesAsignadas.presentacion'])
            ->filtrarCatalogo($request->validated())->get();

        return response()->json([
            'success' => true,
            'data' => ProductoResource::collection($productos),
            'message' => 'Lista de productos',
        ], 200);
    }

    public function store(StoreProductoRequest $request, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $producto = $cambios->guardar(new Producto, $request->validated(), $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => new ProductoResource($producto->refresh()->load(self::RELACIONES)),
            'message' => 'Producto creado',
        ], 201);
    }

    public function show(Producto $producto): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => new ProductoResource($producto->load([...self::RELACIONES, 'presentacionesAsignadas.presentacion'])),
            'message' => 'Producto obtenido',
        ], 200);
    }

    public function update(StoreProductoRequest $request, Producto $producto, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $producto = $cambios->guardar($producto, $request->validated(), $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => new ProductoResource($producto->load(self::RELACIONES)),
            'message' => 'Producto actualizado',
        ], 200);
    }

    public function destroy(Request $request, Producto $producto, GuardarCatalogoAuditado $cambios): JsonResponse
    {
        $cambios->guardar($producto, ['activo' => false], $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => null,
            'message' => 'Producto desactivado',
        ], 200);
    }

    public function guardarPresentacion(
        StoreProductoPresentacionRequest $request,
        Producto $producto,
        Presentacion $presentacion,
    ): JsonResponse {
        $asignacion = $producto->presentacionesAsignadas()->updateOrCreate(
            ['presentacion' => $presentacion->id],
            $request->validated(),
        );

        return response()->json([
            'success' => true,
            'data' => new ProductoPresentacionResource($asignacion->setRelation('presentacion', $presentacion)),
            'message' => 'Presentación del producto guardada',
        ]);
    }
}
