<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Presentacion;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Unidad;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FiltrosInventarioApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_search_combines_text_category_supplier_and_presentation(): void
    {
        [$producto, $otro, $caja, $suelto, $proveedor] = $this->catalogo();

        $this->getJson('/api/productos?'.http_build_query([
            'q' => 'TORNILLO', 'codigo' => 'a_',
            'nombre' => 'tornillo', 'descripcion' => 'acero',
            'categoria_id' => $producto->categoria, 'proveedor_id' => $proveedor->id, 'presentacion_id' => $caja->id,
        ]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $producto->id);
        $this->getJson('/api/productos?q=acero')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/productos?codigo='.rawurlencode('%'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/productos?presentacion_id='.$suelto->id.'&codigo=BX')->assertOk()
            ->assertJsonPath('data.0.id', $otro->id);
        $this->getJson('/api/productos?categoria_id=99999&proveedor_id[]=1')->assertBadRequest()
            ->assertJsonStructure(['data' => ['errors' => ['categoria_id', 'proveedor_id']]]);
    }

    public function test_movement_filters_match_the_used_presentation_and_include_the_entire_final_day(): void
    {
        [$producto, $otro, $caja, $suelto, $proveedor] = $this->catalogo();
        $cajaAsignada = $producto->presentacionesAsignadas()->where('presentacion', $caja->id)->value('id');
        $sueltoAsignado = $producto->presentacionesAsignadas()->where('presentacion', $suelto->id)->value('id');

        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(23, 59, 59));
        $movimiento = $this->entrada($producto, $cajaAsignada);
        $this->entrada($producto, $sueltoAsignado);
        $this->entrada($otro, $otro->presentacionesAsignadas()->first()->id);
        $this->postJson('/api/movimientos', [
            'producto' => $producto->id, 'producto_presentacion' => $cajaAsignada, 'tipo' => 'salida', 'cantidad' => 1,
        ])->assertCreated();
        $this->travel(1)->second();
        $this->entrada($producto, $cajaAsignada);

        $this->getJson('/api/movimientos?'.http_build_query([
            'codigo' => 'A_', 'descripcion' => 'acero', 'categoria_id' => $producto->categoria,
            'proveedor_id' => $proveedor->id, 'presentacion_id' => $caja->id,
            'fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-01', 'tipo' => 'entrada',
        ]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $movimiento)
            ->assertJsonPath('data.0.producto_id', $producto->id)->assertJsonPath('data.0.unidad_id', $producto->unidad)
            ->assertJsonPath('data.0.presentacion_id', $caja->id)->assertJsonPath('data.0.presentacion', 'Caja');
        $this->getJson('/api/movimientos?fecha_fin=2026-12-01')->assertOk()->assertJsonCount(4, 'data');
        $this->getJson('/api/movimientos?fecha_inicio=2026-12-02')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/movimientos?fecha_inicio=2026-12-02&fecha_fin=2026-12-01&tipo=traslado')
            ->assertBadRequest()->assertJsonStructure(['data' => ['errors' => ['fecha_fin', 'tipo']]]);
    }

    private function entrada(Producto $producto, int $asignacion): int
    {
        return $this->postJson('/api/movimientos', [
            'producto' => $producto->id, 'producto_presentacion' => $asignacion, 'tipo' => 'entrada', 'cantidad' => 2,
        ])->assertCreated()->json('data.id');
    }

    /** @return array{Producto, Producto, Presentacion, Presentacion, Proveedor} */
    private function catalogo(): array
    {
        Sanctum::actingAs(Usuario::create(['nombre' => 'operador', 'password' => 'password', 'activo' => true]));
        $categoria = Categoria::create(['nombre' => 'Ferretería']);
        $unidad = Unidad::create(['nombre' => 'Pieza', 'abreviatura' => 'pz']);
        $caja = Presentacion::create(['nombre' => 'Caja']);
        $suelto = Presentacion::create(['nombre' => 'Suelto']);
        $proveedor = Proveedor::create(['nombre' => 'Proveedor', 'rfc' => 'XAXX010101000']);
        $base = ['categoria' => $categoria->id, 'unidad' => $unidad->id, 'descripcion' => 'Acero'];
        $producto = Producto::create($base + ['nombre' => 'Tornillo A', 'coding' => 'A_01']);
        $otro = Producto::create($base + ['nombre' => 'Tornillo B', 'coding' => 'BX01']);
        $producto->proveedores()->attach($proveedor->id);
        $producto->presentacionesAsignadas()->create(['presentacion' => $caja->id, 'factor_conversion' => 10]);
        $producto->presentacionesAsignadas()->create(['presentacion' => $suelto->id, 'factor_conversion' => 1]);
        $otro->presentacionesAsignadas()->create(['presentacion' => $suelto->id, 'factor_conversion' => 1]);

        return [$producto, $otro, $caja, $suelto, $proveedor];
    }
}
