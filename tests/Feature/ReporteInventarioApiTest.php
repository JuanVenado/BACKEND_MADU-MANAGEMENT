<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Presentacion;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Unidad;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReporteInventarioApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_counts_movements_and_totals_each_product_in_its_base_unit(): void
    {
        $admin = Usuario::create([
            'nombre' => 'admin', 'password' => 'password', 'activo' => true,
            'rol_id' => Rol::firstOrCreate(['nombre' => 'administrador'])->id,
        ]);
        Sanctum::actingAs($admin);
        $categoria = Categoria::create(['nombre' => 'Abarrotes']);
        $pieza = Unidad::create(['nombre' => 'Pieza', 'abreviatura' => 'pz']);
        $kilo = Unidad::create(['nombre' => 'Kilo', 'abreviatura' => 'kg']);
        $primero = Producto::create([
            'nombre' => 'Jabón', 'coding' => 'JAB', 'categoria' => $categoria->id, 'unidad' => $pieza->id, 'stock_min' => 3,
        ]);
        $segundo = Producto::create([
            'nombre' => 'Harina', 'coding' => 'HAR', 'categoria' => $categoria->id, 'unidad' => $kilo->id, 'stock_min' => 8,
        ]);
        $sinMovimientos = Producto::create([
            'nombre' => 'Arroz', 'coding' => 'ARR', 'categoria' => $categoria->id, 'unidad' => $kilo->id, 'stock_min' => 2,
        ]);
        $caja = Presentacion::create(['nombre' => 'Caja']);
        $esta = $primero->presentacionesAsignadas()->create(['presentacion' => $caja->id, 'factor_conversion' => 6]);
        $otra = $segundo->presentacionesAsignadas()->create(['presentacion' => $caja->id, 'factor_conversion' => 2]);

        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(23, 59, 59));
        $this->movimiento($primero, $esta->id, 'entrada', 1);
        $this->movimiento($segundo, $otra->id, 'entrada', 4);
        $this->movimiento($primero, $esta->id, 'salida', 0.5);
        $this->movimiento($primero, $esta->id, 'ajuste', -0.25);
        $this->travel(1)->second();
        $this->movimiento($primero, $esta->id, 'entrada', 2);

        $this->getJson('/api/reportes/inventario?fecha_inicio=2026-12-01&fecha_fin=2026-12-01')->assertOk()
            ->assertJsonPath('data.movimientos', ['entradas' => 2, 'salidas' => 1, 'ajustes' => 1])
            ->assertJsonCount(4, 'data.cantidades_por_producto')
            ->assertJsonFragment(['producto_id' => $primero->id, 'unidad_id' => $pieza->id, 'unidad' => 'pz', 'tipo' => 'entrada', 'cantidad_base' => '6.00'])
            ->assertJsonFragment(['producto_id' => $segundo->id, 'unidad_id' => $kilo->id, 'unidad' => 'kg', 'tipo' => 'entrada', 'cantidad_base' => '8.00'])
            ->assertJsonFragment(['tipo' => 'ajuste', 'cantidad_base' => '-1.50'])
            ->assertJsonFragment(['tipo' => 'salida', 'cantidad_base' => '3.00'])
            ->assertJsonPath('data.existencias.0.saldo_actual', '13.50')
            ->assertJsonPath('data.existencias.2.saldo_actual', '0.00')
            ->assertJsonPath('data.productos_en_minimo', [$segundo->id, $sinMovimientos->id]);

        $this->getJson('/api/reportes/inventario?fecha_inicio=2026-11-01&fecha_fin=2026-11-01')->assertOk()
            ->assertJsonPath('data.movimientos', ['entradas' => 0, 'salidas' => 0, 'ajustes' => 0])
            ->assertJsonPath('data.cantidades_por_producto', []);
    }

    public function test_amounts_remain_separate_if_a_products_base_unit_changes(): void
    {
        Sanctum::actingAs(Usuario::create(['nombre' => 'operador', 'password' => 'password']));
        $pieza = Unidad::create(['nombre' => 'Pieza', 'abreviatura' => 'pz']);
        $kilo = Unidad::create(['nombre' => 'Kilo', 'abreviatura' => 'kg']);
        $producto = Producto::create([
            'nombre' => 'Jabón', 'coding' => 'JAB', 'unidad' => $pieza->id,
            'categoria' => Categoria::create(['nombre' => 'Abarrotes'])->id,
        ]);
        $asignacion = $producto->presentacionesAsignadas()->create([
            'presentacion' => Presentacion::create(['nombre' => 'Individual'])->id, 'factor_conversion' => 1,
        ]);

        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(11, 0));
        $this->movimiento($producto, $asignacion->id, 'entrada', 3);
        $producto->update(['unidad' => $kilo->id]);
        $this->movimiento($producto, $asignacion->id, 'entrada', 2);

        $this->getJson('/api/reportes/inventario?fecha_inicio=2026-12-02&fecha_fin=2026-12-02')->assertOk()
            ->assertJsonCount(2, 'data.cantidades_por_producto')
            ->assertJsonFragment(['producto_id' => $producto->id, 'unidad_id' => $pieza->id, 'cantidad_base' => '3.00'])
            ->assertJsonFragment(['producto_id' => $producto->id, 'unidad_id' => $kilo->id, 'cantidad_base' => '2.00']);
    }

    public function test_report_requires_authentication_and_a_valid_period(): void
    {
        $this->getJson('/api/reportes/inventario')->assertUnauthorized();
        $usuario = Usuario::create(['nombre' => 'operador', 'password' => 'password', 'activo' => true]);
        Sanctum::actingAs($usuario);
        $this->getJson('/api/reportes/inventario')->assertBadRequest()
            ->assertJsonStructure(['data' => ['errors' => ['fecha_inicio', 'fecha_fin']]]);
        $this->getJson('/api/reportes/inventario?fecha_inicio=2026-12-02&fecha_fin=2026-12-01')->assertBadRequest()
            ->assertJsonStructure(['data' => ['errors' => ['fecha_fin']]]);
    }

    private function movimiento(Producto $producto, int $presentacion, string $tipo, float $cantidad): void
    {
        $this->postJson('/api/movimientos', [
            'producto' => $producto->id, 'producto_presentacion' => $presentacion,
            'tipo' => $tipo, 'cantidad' => $cantidad, 'motivo' => 'Conteo',
        ])->assertCreated();
    }
}
