<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Movimiento;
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

    public function test_amounts_remain_separate_for_historical_movements_with_different_units(): void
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
        // Simula un historial legado que ya contiene dos unidades.
        $producto->update(['unidad' => $kilo->id]);
        $anterior = $producto->movimientos()->firstOrFail();
        $otro = $anterior->replicate();
        $otro->fill([
            'folio' => 'LEGADO-002', 'unidad_base' => $kilo->id, 'cantidad' => 2,
            'cantidad_base' => 2, 'saldo_anterior' => 0, 'saldo_posterior' => 2,
        ])->save();

        $this->getJson('/api/movimientos/'.$anterior->id)->assertOk()
            ->assertJsonPath('data.unidad_id', $pieza->id)
            ->assertJsonPath('data.unidad', 'pz');
        $this->getJson('/api/movimientos')->assertOk()
            ->assertJsonFragment(['id' => $anterior->id, 'unidad_id' => $pieza->id, 'unidad' => 'pz']);

        $this->getJson('/api/reportes/inventario?fecha_inicio=2026-12-02&fecha_fin=2026-12-02')->assertOk()
            ->assertJsonCount(2, 'data.cantidades_por_producto')
            ->assertJsonFragment(['producto_id' => $producto->id, 'unidad_id' => $pieza->id, 'cantidad_base' => '3.00'])
            ->assertJsonFragment(['producto_id' => $producto->id, 'unidad_id' => $kilo->id, 'cantidad_base' => '2.00']);
    }

    public function test_base_unit_can_change_before_movements_but_not_after_even_at_zero_stock(): void
    {
        $admin = Usuario::create([
            'nombre' => 'admin', 'password' => 'password', 'activo' => true,
            'rol_id' => Rol::firstOrCreate(['nombre' => 'administrador'])->id,
        ]);
        Sanctum::actingAs($admin);
        $pieza = Unidad::create(['nombre' => 'Pieza', 'abreviatura' => 'pz']);
        $kilo = Unidad::create(['nombre' => 'Kilo', 'abreviatura' => 'kg']);
        $categoria = Categoria::create(['nombre' => 'Abarrotes']);
        $producto = Producto::create([
            'nombre' => 'Jabón', 'coding' => 'JAB', 'unidad' => $pieza->id, 'categoria' => $categoria->id,
        ]);
        $datos = ['nombre' => 'Jabón', 'coding' => 'JAB', 'categoria' => $categoria->id];

        $this->putJson('/api/productos/'.$producto->id, $datos + ['unidad' => $kilo->id])->assertOk();
        $asignacion = $producto->presentacionesAsignadas()->create([
            'presentacion' => Presentacion::create(['nombre' => 'Individual'])->id, 'factor_conversion' => 1,
        ]);
        $this->movimiento($producto, $asignacion->id, 'entrada', 3);
        $this->movimiento($producto, $asignacion->id, 'salida', 3);

        $this->patchJson('/api/productos/'.$producto->id, $datos + ['unidad' => $pieza->id])
            ->assertBadRequest()->assertJsonStructure(['data' => ['errors' => ['unidad']]]);
        $this->putJson('/api/productos/'.$producto->id, $datos + ['unidad' => $kilo->id])->assertOk();
        $this->assertDatabaseHas('productos', ['id' => $producto->id, 'unidad' => $kilo->id]);
        $this->assertDatabaseCount('movimientos', 2);

        $historial = Movimiento::query()->where('producto', $producto->id)->orderBy('id')->get();
        $this->assertSame('0.00', $historial->last()->saldo_posterior);
        $this->assertEquals([$kilo->id, $kilo->id], $historial->pluck('unidad_base')->all());

        // Un cambio externo que contradiga la última unidad guardada tampoco permite sumar otro movimiento.
        $producto->refresh()->update(['unidad' => $pieza->id]);
        $this->postJson('/api/movimientos', [
            'producto' => $producto->id, 'producto_presentacion' => $asignacion->id,
            'tipo' => 'entrada', 'cantidad' => 1,
        ])->assertBadRequest()->assertJsonStructure(['data' => ['errors' => ['producto']]]);
        $this->assertDatabaseCount('movimientos', 2);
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
