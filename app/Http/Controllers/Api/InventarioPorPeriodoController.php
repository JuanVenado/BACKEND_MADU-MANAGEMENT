<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReporteInventarioRequest;
use App\Http\Resources\ProductoResource;
use App\Models\Movimiento;
use App\Models\Producto;
use Illuminate\Http\JsonResponse;

class InventarioPorPeriodoController extends Controller
{
    public function __invoke(ReporteInventarioRequest $request): JsonResponse
    {
        $periodo = $request->validated();
        $unidad = 'coalesce(movimientos.unidad_base, productos.unidad)';
        $cantidades = Movimiento::query()->with(['producto', 'unidadBase'])
            ->join('productos', 'productos.id', '=', 'movimientos.producto')
            ->whereDate('movimientos.created_at', '>=', $periodo['fecha_inicio'])
            ->whereDate('movimientos.created_at', '<=', $periodo['fecha_fin'])
            ->whereIn('movimientos.tipo', ['entrada', 'salida', 'ajuste'])
            ->select(['movimientos.producto', 'movimientos.tipo'])
            ->selectRaw("{$unidad} as unidad_base, count(*) as movimientos, sum(movimientos.cantidad_base) as cantidad_total")
            ->groupBy('movimientos.producto', 'movimientos.tipo')->groupByRaw($unidad)
            ->orderBy('movimientos.producto')->orderByRaw($unidad)->orderBy('movimientos.tipo')
            ->withCasts(['movimientos' => 'integer', 'cantidad_total' => 'decimal:2'])->get();

        $totales = ['entradas' => 0, 'salidas' => 0, 'ajustes' => 0];
        foreach ($cantidades as $grupo) {
            $totales[$grupo->tipo.'s'] += $grupo->movimientos;
        }

        $existencias = Producto::query()->with(['categoriaRel', 'unidadRel', 'ultimoMovimiento'])
            ->where('activo', true)->orderBy('id')->get();
        $enMinimo = $existencias->filter(fn (Producto $producto): bool => (
            $producto->ultimoMovimiento?->saldo_posterior ?? '0.00'
        ) <= $producto->stock_min);

        return response()->json([
            'success' => true,
            'data' => [
                'periodo' => $periodo,
                'movimientos' => $totales,
                'cantidades_por_producto' => $cantidades->map(function (Movimiento $grupo): array {
                    $producto = $grupo->getRelation('producto');

                    return [
                        'producto_id' => $producto->id,
                        'coding' => $producto->coding,
                        'producto' => $producto->nombre,
                        'unidad_id' => $grupo->unidad_base,
                        'unidad' => $grupo->unidadBase?->abreviatura,
                        'tipo' => $grupo->tipo,
                        'movimientos' => $grupo->movimientos,
                        'cantidad_base' => $grupo->cantidad_total,
                    ];
                }),
                'existencias' => ProductoResource::collection($existencias),
                'productos_en_minimo' => $enMinimo->values()->modelKeys(),
            ],
            'message' => 'Reporte de inventario.',
        ]);
    }
}
