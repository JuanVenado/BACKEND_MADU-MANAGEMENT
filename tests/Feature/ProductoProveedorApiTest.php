<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\Unidad;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductoProveedorApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_associations_idempotently_and_resources_include_links(): void
    {
        $this->autenticar('administrador');
        [$producto, $proveedor] = $this->catalogo();
        $rutaProducto = '/api/productos/'.$producto->id;
        $rutaProveedor = '/api/proveedores/'.$proveedor->id;
        $ruta = $rutaProducto.'/proveedores/'.$proveedor->id;

        $this->putJson($ruta)->assertOk()->assertJsonPath('data.id', $proveedor->id);
        $this->putJson($ruta)->assertOk();
        $this->assertDatabaseCount('producto_proveedor', 1);
        $this->getJson($rutaProducto.'/proveedores')->assertOk()->assertJsonPath('data.0.id', $proveedor->id);
        $this->getJson($rutaProveedor.'/productos')->assertOk()->assertJsonPath('data.0.id', $producto->id);
        $this->getJson($rutaProducto)->assertOk()->assertJsonPath('data.proveedores.0.id', $proveedor->id);
        $this->getJson($rutaProveedor)->assertOk()->assertJsonPath('data.productos.0.id', $producto->id);
        $this->getJson('/api/productos')->assertOk()->assertJsonPath('data.0.proveedores.0.id', $proveedor->id);

        $proveedor->update(['activo' => false]);
        $this->deleteJson($ruta)->assertOk()->assertJsonPath('data', null);
        $this->deleteJson($ruta)->assertOk();
        $this->assertDatabaseCount('producto_proveedor', 0);
        $this->assertModelExists($producto);
        $this->assertModelExists($proveedor);
    }

    public function test_only_admin_can_change_associations_and_only_active_records_can_be_added(): void
    {
        [$producto, $proveedor] = $this->catalogo();
        $lista = '/api/productos/'.$producto->id.'/proveedores';
        $ruta = $lista.'/'.$proveedor->id;
        $this->getJson($lista)->assertUnauthorized();
        $this->autenticar('inventario');
        $this->getJson($lista)->assertOk()->assertJsonCount(0, 'data');
        $this->putJson($ruta)->assertForbidden();
        $this->deleteJson($ruta)->assertForbidden();
        $this->autenticar('administrador');
        $this->putJson($lista.'/99999')->assertNotFound();

        $producto->update(['activo' => false]);
        $this->putJson($ruta)->assertBadRequest()
            ->assertJsonPath('data.errors.producto.0', 'El producto está desactivado.');
        $producto->update(['activo' => true]);
        $proveedor->update(['activo' => false]);
        $this->putJson($ruta)->assertBadRequest()
            ->assertJsonPath('data.errors.proveedor.0', 'El proveedor está desactivado.');
        $this->assertDatabaseCount('producto_proveedor', 0);
    }

    private function autenticar(string $rol): void
    {
        Sanctum::actingAs(Usuario::create([
            'nombre' => $rol, 'password' => 'password', 'activo' => true,
            'rol_id' => Rol::firstOrCreate(['nombre' => $rol])->id,
        ]));
    }

    /** @return array{Producto, Proveedor} */
    private function catalogo(): array
    {
        $producto = Producto::create([
            'nombre' => 'Agua', 'coding' => 'AGUA',
            'categoria' => Categoria::create(['nombre' => 'Bebidas'])->id,
            'unidad' => Unidad::create(['nombre' => 'Pieza', 'abreviatura' => 'pz'])->id,
        ]);

        return [$producto, Proveedor::create(['nombre' => 'Proveedor', 'rfc' => 'XAXX010101000'])];
    }
}
