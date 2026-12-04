<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Presentacion;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Unidad;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventarioPermisosApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_or_invalid_tokens_receive_401_before_record_binding(): void
    {
        $this->getJson('/api/productos/999999')->assertUnauthorized();
        $this->withToken('invalido')->getJson('/api/proveedores')->assertUnauthorized();
        $this->postJson('/api/movimientos', ['tipo' => 'ajuste'])->assertUnauthorized();
    }

    public function test_inactive_account_cannot_read_inventory_or_write_movements_with_an_existing_token(): void
    {
        $usuario = Usuario::create(['nombre' => 'inactivo', 'password' => 'password', 'activo' => false]);
        $this->withToken($usuario->createToken('auth_token')->plainTextToken);
        $this->getJson('/api/productos/999999')->assertForbidden()->assertJsonPath('error', 'inactive_account');
        $this->getJson('/api/proveedores')->assertForbidden();
        $this->getJson('/api/movimientos')->assertForbidden();
        $this->postJson('/api/movimientos', ['tipo' => 'entrada'])->assertForbidden();
        $this->postJson('/api/logout')->assertForbidden();
        $this->assertDatabaseCount('movimientos', 0);
    }

    public function test_catalog_reactivation_requires_an_administrator(): void
    {
        $categoria = Categoria::create(['nombre' => 'Bebidas', 'activo' => false]);
        $ruta = '/api/categorias/'.$categoria->id;
        $this->patchJson($ruta, ['activo' => true])->assertUnauthorized();

        $rol = Rol::firstOrCreate(['nombre' => 'inventario']);
        $usuario = Usuario::create(['nombre' => 'inventario', 'password' => 'password', 'rol_id' => $rol->id]);
        $this->withToken($usuario->createToken('auth_token')->plainTextToken);
        $this->patchJson($ruta, ['activo' => true])->assertForbidden();

        $this->assertDatabaseHas('categorias', ['id' => $categoria->id, 'activo' => false]);
        $this->assertDatabaseCount('auditorias', 0);
    }

    public function test_inventory_can_register_entries_but_a_rejected_adjustment_preserves_the_balance(): void
    {
        $rol = Rol::firstOrCreate(['nombre' => 'inventario']);
        $usuario = Usuario::create(['nombre' => 'inventario', 'password' => 'password', 'rol_id' => $rol->id]);
        $this->withToken($usuario->createToken('auth_token')->plainTextToken);

        $producto = Producto::create([
            'nombre' => 'Agua',
            'coding' => 'AGUA',
            'categoria' => Categoria::create(['nombre' => 'Bebidas'])->id,
            'unidad' => Unidad::create(['nombre' => 'Pieza', 'abreviatura' => 'pz'])->id,
        ]);
        $presentacion = $producto->presentacionesAsignadas()->create([
            'presentacion' => Presentacion::create(['nombre' => 'Pieza'])->id,
            'factor_conversion' => 1,
        ]);
        $payload = ['producto' => $producto->id, 'producto_presentacion' => $presentacion->id];

        $this->postJson('/api/movimientos', $payload + ['tipo' => 'entrada', 'cantidad' => 5])->assertCreated();
        $this->postJson('/api/movimientos', $payload + [
            'tipo' => 'ajuste', 'cantidad' => -2, 'motivo' => 'Merma',
        ])->assertForbidden();
        $this->patchJson('/api/productos/'.$producto->id, ['stock_min' => 10])->assertForbidden();
        $this->deleteJson('/api/productos/999999')->assertForbidden();
        $this->getJson('/api/productos/'.$producto->id)->assertOk()->assertJsonPath('data.saldo_actual', '5.00');
        $this->assertDatabaseCount('movimientos', 1);
    }
}
