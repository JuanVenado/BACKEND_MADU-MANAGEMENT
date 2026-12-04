<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Categoria;
use App\Models\Presentacion;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Unidad;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AuditoriaAutomaticaTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('catalogos')]
    public function test_create_and_update_capture_actor_and_record_without_request_data(string $catalogo, array $datos): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(11, 0));
        $admin = $this->administrador();

        if ($catalogo === 'productos') {
            $datos['categoria'] = Categoria::create(['nombre' => 'Bebidas'])->id;
            $datos['unidad'] = Unidad::create(['nombre' => 'Pieza', 'abreviatura' => 'pz'])->id;
        }

        $ruta = '/api/'.$catalogo;
        $id = $this->postJson($ruta, $datos)->assertCreated()->json('data.id');
        $this->patchJson($ruta.'/'.$id, ['nombre' => 'Nombre corregido'] + $datos)->assertOk();
        $this->patchJson($ruta.'/'.$id, ['nombre' => 'Nombre corregido'] + $datos)->assertOk();

        $this->getJson('/api/auditorias')->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonFragment([
                'operacion' => 'modificar', 'usuario' => $admin->id, 'registro_afectado' => $id,
                'tabla_afectada' => $catalogo, 'fecha' => '2026-12-02T11:00:00.000000Z',
            ])
            ->assertJsonPath('data.1.operacion', 'crear');

        if ($catalogo === 'productos') {
            $this->deleteJson($ruta.'/'.$id)->assertOk();
            $this->assertDatabaseHas('auditorias', ['operacion' => 'desactivar', 'tabla_afectada' => $catalogo, 'registro_afectado' => $id]);
        }
    }

    public static function catalogos(): array
    {
        return [
            'producto' => ['productos', ['nombre' => 'Agua', 'coding' => 'AGUA']],
            ...self::catalogosMaestros(),
        ];
    }

    public static function catalogosMaestros(): array
    {
        return [
            'categoría' => ['categorias', ['nombre' => 'Bebidas', 'descripcion' => 'Bebidas frías']],
            'unidad' => ['unidades', ['nombre' => 'Pieza', 'abreviatura' => 'pz']],
            'presentación' => ['presentaciones', ['nombre' => 'Caja', 'descripcion' => 'Doce piezas']],
            'proveedor' => ['proveedores', ['nombre' => 'Proveedor', 'rfc' => 'XAXX010101000', 'mail' => 'contacto@example.com']],
        ];
    }

    #[DataProvider('catalogosMaestros')]
    public function test_reactivates_a_disabled_catalog_record_with_a_single_audit_entry(string $catalogo, array $datos): void
    {
        $admin = $this->administrador();
        $listado = '/api/'.$catalogo;
        $id = $this->postJson($listado, $datos)->assertCreated()->json('data.id');
        $ruta = $listado.'/'.$id;
        $this->deleteJson($ruta)->assertOk();
        $this->getJson($listado)->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.activo', false);

        $this->patchJson($ruta, ['activo' => true])->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.activo', true);
        $this->patchJson($ruta, ['activo' => true])->assertOk();

        $this->assertDatabaseHas($catalogo, ['id' => $id, 'activo' => true] + $datos);
        $this->assertDatabaseHas('auditorias', [
            'operacion' => 'modificar',
            'usuario' => $admin->id,
            'registro_afectado' => $id,
            'tabla_afectada' => $catalogo,
        ]);
        $this->assertDatabaseCount('auditorias', 3);
    }

    public function test_records_role_and_status_changes_without_serializing_credentials(): void
    {
        $admin = $this->administrador();
        $otro = Usuario::create(['nombre' => 'segundo', 'password' => 'password', 'rol_id' => $admin->rol_id]);
        $rol = Rol::firstOrCreate(['nombre' => 'inventario']);
        $this->patchJson('/api/usuarios/'.$otro->id, [
            'rol_id' => $rol->id, 'activo' => false, 'password' => 'password-nuevo',
        ])->assertOk();

        $this->getJson('/api/auditorias')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonFragment(['operacion' => 'cambiar_rol', 'usuario' => $admin->id, 'tabla_afectada' => 'usuarios', 'registro_afectado' => $otro->id])
            ->assertJsonFragment(['operacion' => 'cambiar_estado'])
            ->assertJsonMissingPath('data.0.password')->assertDontSee('password-nuevo');
    }

    public function test_inventory_writes_and_audit_entries_commit_or_roll_back_together(): void
    {
        $admin = $this->administrador();
        $producto = Producto::create([
            'nombre' => 'Agua', 'coding' => 'AGUA',
            'categoria' => Categoria::create(['nombre' => 'Bebidas'])->id,
            'unidad' => Unidad::create(['nombre' => 'Pieza', 'abreviatura' => 'pz'])->id,
        ]);
        $presentacion = $producto->presentacionesAsignadas()->create([
            'presentacion' => Presentacion::create(['nombre' => 'Pieza'])->id,
            'factor_conversion' => 1,
        ]);
        $base = ['producto' => $producto->id, 'producto_presentacion' => $presentacion->id];
        foreach (['entrada', 'salida', 'ajuste'] as $tipo) {
            $id = $this->postJson('/api/movimientos', $base + ['tipo' => $tipo, 'cantidad' => 2, 'motivo' => 'Conteo'])
                ->assertCreated()->json('data.id');
            $this->assertDatabaseHas('auditorias', [
                'usuario' => $admin->id, 'tabla_afectada' => 'movimientos', 'registro_afectado' => $id, 'operacion' => $tipo,
            ]);
        }
        $this->postJson('/api/movimientos', $base + ['tipo' => 'salida', 'cantidad' => 5])->assertBadRequest();

        Auditoria::creating(static function (): never {
            throw new RuntimeException('Error al registrar auditoría');
        });
        $this->postJson('/api/movimientos', $base + ['tipo' => 'entrada', 'cantidad' => 1])->assertInternalServerError();
        $this->patchJson('/api/productos/'.$producto->id, ['nombre' => 'Cambio', 'coding' => 'AGUA',
            'categoria' => $producto->categoria, 'unidad' => $producto->unidad])->assertInternalServerError();

        $this->getJson('/api/productos/'.$producto->id)->assertOk()
            ->assertJsonPath('data.saldo_actual', '2.00')->assertJsonPath('data.nombre', 'Agua');
        $this->assertDatabaseCount('movimientos', 3);
        $this->assertDatabaseCount('auditorias', 3);
    }

    private function administrador(): Usuario
    {
        $admin = Usuario::create([
            'nombre' => 'administrador', 'password' => 'password', 'activo' => true,
            'rol_id' => Rol::firstOrCreate(['nombre' => 'administrador'])->id,
        ]);
        Sanctum::actingAs($admin);

        return $admin;
    }
}
