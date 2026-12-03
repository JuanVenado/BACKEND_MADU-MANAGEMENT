<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListMovimientosRequest;
use App\Http\Requests\StoreMovimientoRequest;
use App\Http\Resources\MovimientoResource;
use App\Models\Movimiento;
use App\Services\RegistrarMovimiento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

class MovimientoController extends Controller
{
    private const array RELACIONES = ['producto.unidadRel', 'unidadBase', 'productoPresentacion.presentacion', 'usuario'];

    public function index(ListMovimientosRequest $request): JsonResponse
    {
        $filtros = $request->validated();
        $catalogo = Arr::only($filtros, ['q', 'codigo', 'nombre', 'descripcion', 'categoria_id', 'proveedor_id']);

        $movimientos = Movimiento::with(self::RELACIONES)
            ->when($catalogo, fn (Builder $query) => $query->whereHas(
                'producto', fn (Builder $productos) => $productos->filtrarCatalogo($catalogo),
            ))
            ->when(isset($filtros['producto_id']), fn (Builder $query) => $query->where('producto', $filtros['producto_id']))
            ->when(isset($filtros['presentacion_id']), fn (Builder $query) => $query->whereRelation(
                'productoPresentacion', 'presentacion', $filtros['presentacion_id'],
            ))
            ->when(isset($filtros['tipo']), fn (Builder $query) => $query->where('tipo', $filtros['tipo']))
            ->when(isset($filtros['fecha_inicio']), fn (Builder $query) => $query->whereDate('created_at', '>=', $filtros['fecha_inicio']))
            ->when(isset($filtros['fecha_fin']), fn (Builder $query) => $query->whereDate('created_at', '<=', $filtros['fecha_fin']))
            ->latest()->latest('id')->get();

        return response()->json(['success' => true, 'data' => MovimientoResource::collection($movimientos), 'message' => 'Lista de movimientos'], 200);
    }

    public function store(StoreMovimientoRequest $request, RegistrarMovimiento $registrador): JsonResponse
    {
        $movimiento = $registrador->registrar($request->validated(), $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => new MovimientoResource($movimiento->load(self::RELACIONES)),
            'message' => 'Movimiento registrado',
        ], 201);
    }

    public function show(Movimiento $movimiento): JsonResponse
    {
        return response()->json(['success' => true, 'data' => new MovimientoResource($movimiento->load(self::RELACIONES)), 'message' => 'Movimiento obtenido'], 200);
    }
}
