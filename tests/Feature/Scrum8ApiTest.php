<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Presentacion;
use App\Models\Producto;
use App\Models\ProductoPresentacion;
use App\Models\Unidad;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class Scrum8ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_movimientos_update_the_balance_and_reject_invalid_stock_changes(): void
    {
        $this->authenticate();
        $producto = Producto::create([
            'nombre' => 'Agua',
            'coding' => 'AGUA',
            'categoria' => Categoria::create(['nombre' => 'Bebidas'])->id,
            'unidad' => Unidad::create(['nombre' => 'Pieza', 'abreviatura' => 'pz'])->id,
        ]);
        $presentacion = ProductoPresentacion::create([
            'producto' => $producto->id,
            'presentacion' => Presentacion::create(['nombre' => 'Individual'])->id,
        ]);
        $payload = ['producto' => $producto->id, 'producto_presentacion' => $presentacion->id];

        $entrada = $this->postJson('/api/movimientos', $payload + ['tipo' => 'entrada', 'cantidad' => 2.5])
            ->assertCreated()->assertJsonPath('data.saldo_posterior', '2.50')
            ->assertJsonPath('data.producto', 'Agua');
        $this->assertDatabaseHas('movimientos', [
            'id' => $entrada->json('data.id'),
            'cantidad_base' => 2.5,
            'saldo_anterior' => 0,
            'saldo_posterior' => 2.5,
        ]);
        $this->postJson('/api/movimientos', $payload + ['tipo' => 'salida', 'cantidad' => 3])
            ->assertBadRequest()->assertJsonStructure(['data' => ['errors' => ['cantidad']]]);
        $this->assertDatabaseCount('movimientos', 1);
        $this->getJson('/api/productos')->assertOk()->assertJsonPath('data.0.saldo_actual', '2.50');

        $this->postJson('/api/movimientos', $payload + ['tipo' => 'ajuste', 'cantidad' => -0.5, 'motivo' => 'Merma'])
            ->assertCreated()->assertJsonPath('data.saldo_anterior', '2.50')
            ->assertJsonPath('data.saldo_posterior', '2.00');
        $this->getJson('/api/movimientos/'.$entrada->json('data.id'))->assertOk()
            ->assertJsonPath('data.saldo_posterior', '2.50');
    }

    public function test_product_presentations_convert_movements_and_expose_the_current_balance(): void
    {
        $this->authenticate();
        $categoria = Categoria::create(['nombre' => 'Bebidas']);
        $unidad = Unidad::create(['nombre' => 'Pieza', 'abreviatura' => 'pz']);
        $presentacion = Presentacion::create(['nombre' => 'Caja']);

        $productoId = $this->postJson('/api/productos', [
            'nombre' => 'Agua',
            'coding' => 'AGUA',
            'categoria' => $categoria->id,
            'unidad' => $unidad->id,
            'stock_min' => 5,
        ])->assertCreated()->assertJsonPath('data.saldo_actual', '0.00')->json('data.id');

        $asignacionUrl = "/api/productos/{$productoId}/presentaciones/{$presentacion->id}";
        $this->putJson($asignacionUrl, ['factor_conversion' => 0])
            ->assertBadRequest()->assertJsonStructure(['data' => ['errors' => ['factor_conversion']]]);
        $asignacionId = $this->putJson($asignacionUrl, ['factor_conversion' => 12])
            ->assertOk()->json('data.id');
        $this->putJson($asignacionUrl, ['factor_conversion' => '10.5000'])
            ->assertOk()->assertJsonPath('data.id', $asignacionId);
        $this->assertDatabaseCount('producto_presentacion', 1);

        $productoUrl = "/api/productos/{$productoId}";
        $this->getJson($productoUrl)->assertOk()
            ->assertJsonPath('data.categoria_id', $categoria->id)
            ->assertJsonPath('data.unidad_id', $unidad->id)
            ->assertJsonPath('data.presentaciones.0.id', $asignacionId)
            ->assertJsonPath('data.presentaciones.0.presentacion_id', $presentacion->id)
            ->assertJsonPath('data.presentaciones.0.factor_conversion', '10.5000');

        $movimiento = ['producto' => $productoId, 'producto_presentacion' => $asignacionId];
        $this->postJson('/api/movimientos', $movimiento + ['tipo' => 'entrada', 'cantidad' => 2])
            ->assertCreated()->assertJsonPath('data.cantidad_base', '21.00');
        $this->postJson('/api/movimientos', $movimiento + ['tipo' => 'salida', 'cantidad' => 3])
            ->assertBadRequest()->assertJsonStructure(['data' => ['errors' => ['cantidad']]]);
        $ajusteId = $this->postJson('/api/movimientos', $movimiento + [
            'tipo' => 'ajuste',
            'cantidad' => -0.25,
            'motivo' => 'Merma',
            'referencia' => 'REV-01',
        ])->assertCreated()
            ->assertJsonPath('data.cantidad_base', '-2.63')
            ->assertJsonPath('data.saldo_posterior', '18.37')
            ->json('data.id');

        $this->getJson('/api/productos')->assertOk()
            ->assertJsonPath('data.0.saldo_actual', '18.37')
            ->assertJsonPath('data.0.stock_min', 5);
        $this->deleteJson($productoUrl)->assertOk();
        $this->postJson('/api/movimientos', $movimiento + ['tipo' => 'entrada', 'cantidad' => 1])
            ->assertBadRequest()->assertJsonPath('data.errors.producto.0', 'El producto está desactivado.');
        $this->getJson('/api/movimientos/'.$ajusteId)->assertOk()
            ->assertJsonPath('data.motivo', 'Merma')
            ->assertJsonPath('data.referencia', 'REV-01');
    }

    public function test_api_hides_internal_error_details_even_in_debug_mode(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/test-error', static function (): never {
            throw new RuntimeException('Detalle interno de prueba');
        });

        $this->get('/api/test-error')->assertInternalServerError()->assertExactJson([
            'success' => false,
            'data' => null,
            'message' => 'Error interno del servidor.',
        ]);
    }

    public function test_product_endpoints_and_logout_use_the_api_contract(): void
    {
        $this->postJson('/api/login', [])->assertBadRequest()
            ->assertJsonStructure(['data' => ['errors' => ['nombre', 'password']]]);
        $this->authenticate();

        $endpoint = '/api/productos';
        $payload = [
            'nombre' => 'Agua',
            'coding' => 'AGUA',
            'categoria' => Categoria::create(['nombre' => 'Bebidas'])->id,
            'unidad' => Unidad::create(['nombre' => 'Pieza', 'abreviatura' => 'pz'])->id,
        ];
        $id = $this->postJson($endpoint, $payload)->assertCreated()->json('data.id');
        $this->postJson($endpoint, $payload)->assertBadRequest()
            ->assertJsonStructure(['data' => ['errors' => ['coding']]]);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('data.0.id', $id);
        $this->putJson($endpoint.'/'.$id, ['stock_min' => 10] + $payload)->assertOk()
            ->assertJsonPath('data.stock_min', 10);
        $this->getJson($endpoint.'/'.$id)->assertOk()->assertJsonPath('data.nombre', 'Agua');
        $this->deleteJson($endpoint.'/'.$id)->assertOk()->assertJsonPath('data', null);
        $this->getJson($endpoint.'/'.$id)->assertOk()->assertJsonPath('data.activo', false);

        $this->postJson('/api/logout')->assertOk()->assertJsonPath('data', null);
        $this->app['auth']->forgetGuards();
        $this->getJson($endpoint)->assertUnauthorized();
    }

    public function test_administrators_can_create_and_read_catalog_records(): void
    {
        $this->authenticate();
        $categoriaId = $this->postJson('/api/categorias', ['nombre' => 'Bebidas'])
            ->assertCreated()->json('data.id');
        $unidadId = $this->postJson('/api/unidades', ['nombre' => 'Pieza', 'abreviatura' => 'pz'])
            ->assertCreated()->json('data.id');
        $proveedorId = $this->postJson('/api/proveedores', [
            'nombre' => 'Proveedor de prueba',
            'rfc' => 'XAXX010101000',
        ])->assertCreated()->json('data.id');
        $presentacionId = $this->postJson('/api/presentaciones', ['nombre' => 'Caja'])
            ->assertCreated()->json('data.id');

        $this->getJson('/api/categorias')->assertOk()->assertJsonPath('data.0.id', $categoriaId);
        $this->getJson('/api/unidades')->assertOk()->assertJsonPath('data.0.id', $unidadId);
        $this->getJson('/api/proveedores')->assertOk()->assertJsonPath('data.0.id', $proveedorId);
        $this->getJson('/api/presentaciones')->assertOk()->assertJsonPath('data.0.id', $presentacionId);
        $this->assertDatabaseHas('proveedores', ['id' => $proveedorId, 'rfc' => 'XAXX010101000']);
    }

    public function test_movimientos_only_expose_supported_actions(): void
    {
        $this->get('/api/productos')->assertUnauthorized()->assertJsonPath('success', false);
        $this->authenticate();

        $this->patchJson('/api/movimientos/1', [])->assertStatus(405)
            ->assertJsonPath('success', false);
        $this->deleteJson('/api/movimientos/1')->assertStatus(405)
            ->assertJsonPath('success', false);
    }

    public function test_administrators_manage_users_and_collaborators_receive_forbidden_responses(): void
    {
        $this->authenticate();
        $this->postJson('/api/usuarios', [
            'nombre' => 'colaborador',
            'password' => 'password-seguro',
            'rol' => 'colaborador',
        ])->assertCreated()
            ->assertJsonPath('data.rol', 'colaborador')
            ->assertJsonMissingPath('data.password');
        $this->getJson('/api/usuarios')->assertOk()
            ->assertJsonFragment(['nombre' => 'colaborador', 'rol' => 'colaborador']);

        $colaborador = Usuario::where('nombre', 'colaborador')->firstOrFail();
        $producto = Producto::create([
            'nombre' => 'Agua',
            'coding' => 'AGUA-COL',
            'categoria' => Categoria::create(['nombre' => 'Bebidas'])->id,
            'unidad' => Unidad::create(['nombre' => 'Pieza', 'abreviatura' => 'pz'])->id,
        ]);
        $asignacion = ProductoPresentacion::create([
            'producto' => $producto->id,
            'presentacion' => Presentacion::create(['nombre' => 'Individual'])->id,
        ]);
        $this->assertDatabaseHas('usuarios', [
            'id' => $colaborador->id,
            'rol' => 'colaborador',
            'activo' => true,
        ]);
        $this->app['auth']->forgetGuards();
        $this->withToken($colaborador->createToken('test')->plainTextToken);

        $this->getJson('/api/usuarios')->assertForbidden()
            ->assertJsonPath('message', 'Acceso denegado.');
        $this->postJson('/api/categorias', ['nombre' => 'Bebidas'])->assertForbidden();
        $this->postJson('/api/productos', [])->assertForbidden();
        $movimiento = ['producto' => $producto->id, 'producto_presentacion' => $asignacion->id];
        $this->postJson('/api/movimientos', $movimiento + ['tipo' => 'entrada', 'cantidad' => 3])
            ->assertCreated()->assertJsonPath('data.saldo_posterior', '3.00');
        $this->postJson('/api/movimientos', $movimiento + ['tipo' => 'salida', 'cantidad' => 1])
            ->assertCreated()->assertJsonPath('data.saldo_posterior', '2.00');
        $this->postJson('/api/movimientos', [
            ...$movimiento,
            'tipo' => 'ajuste',
            'cantidad' => 1,
            'motivo' => 'Conteo',
        ])->assertForbidden();
    }

    public function test_deactivating_a_user_revokes_their_existing_token(): void
    {
        $this->authenticate();
        $usuarioId = $this->postJson('/api/usuarios', [
            'nombre' => 'colaborador',
            'password' => 'password-seguro',
            'rol' => 'colaborador',
        ])->assertCreated()->json('data.id');
        $login = $this->postJson('/api/login', [
            'nombre' => 'colaborador',
            'password' => 'password-seguro',
        ])->assertOk()->assertJsonPath('data.usuario.rol', 'colaborador');
        $tokenColaborador = $login->json('data.token');

        $admin = Usuario::where('nombre', 'operador')->firstOrFail();
        $this->withToken($admin->createToken('admin-test')->plainTextToken);
        $this->deleteJson('/api/usuarios/'.$usuarioId)->assertOk();
        $this->assertDatabaseHas('usuarios', ['id' => $usuarioId, 'activo' => false]);

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenColaborador);
        $this->getJson('/api/productos')->assertUnauthorized();
    }

    public function test_only_active_administrators_can_remain_as_the_last_administrator(): void
    {
        $this->authenticate();
        $admin = Usuario::where('nombre', 'operador')->firstOrFail();

        $this->putJson('/api/usuarios/'.$admin->id, [
            'nombre' => $admin->nombre,
            'rol' => 'colaborador',
            'activo' => true,
        ])->assertBadRequest()
            ->assertJsonPath('data.errors.rol.0', 'No puedes desactivar o degradar al último administrador activo.');
        $this->assertDatabaseHas('usuarios', ['id' => $admin->id, 'rol' => 'administrador', 'activo' => true]);
    }

    private function authenticate(string $rol = 'administrador'): void
    {
        Usuario::create(['nombre' => 'operador', 'password' => 'password', 'rol' => $rol]);
        $login = $this->postJson('/api/login', ['nombre' => 'operador', 'password' => 'password'])
            ->assertOk()->assertJsonPath('success', true)
            ->assertJsonPath('data.usuario.rol', $rol);

        $this->withToken($login->json('data.token'));
    }
}
