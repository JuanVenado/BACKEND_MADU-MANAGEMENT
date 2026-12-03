<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdministracionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_administration_requires_authentication_and_denies_access_without_the_administrator_role(): void
    {
        $this->getJson('/api/usuarios')->assertUnauthorized();
        $this->getJson('/api/auditorias')->assertUnauthorized();

        Sanctum::actingAs($this->usuario('inventario'));
        $this->getJson('/api/usuarios')->assertForbidden();
        $this->getJson('/api/auditorias')->assertForbidden();
    }

    public function test_users_can_be_managed_by_an_active_administrator_without_exposing_credentials(): void
    {
        $admin = $this->usuario('administrador');
        Sanctum::actingAs($admin);
        $password = 'secreto-inicial';
        $datos = [
            'nombre' => 'nuevo',
            'password' => $password,
            'cargo' => 'Pruebas',
            'correo_institucional' => 'nuevo@madu.example',
            'rol_id' => $admin->rol_id,
        ];
        $alta = $this->postJson('/api/usuarios', $datos)->assertCreated();
        $id = $alta->json('data.id');
        $usuario = Usuario::findOrFail($id);
        $this->assertNotSame($password, $usuario->password);
        $this->assertTrue(Hash::check($password, $usuario->password));
        $alta->assertJsonPath('data.activo', true)
            ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.token')
            ->assertDontSee($password)->assertDontSee($usuario->password);

        $this->getJson('/api/usuarios')->assertOk()
            ->assertJsonMissingPath('data.0.password')->assertJsonMissingPath('data.0.token');
        $this->getJson('/api/usuarios/'.$id)->assertOk()
            ->assertJsonPath('data.nombre', 'nuevo')->assertJsonMissingPath('data.password');
        $this->getJson('/api/usuarios/99999')->assertNotFound();
        $this->postJson('/api/usuarios', ['nombre' => $admin->nombre] + $datos)->assertBadRequest();
        $this->patchJson('/api/usuarios/'.$id, ['nombre' => 'nuevo'])->assertOk();
        $this->assertSame($usuario->password, $usuario->fresh()->password);

        $usuario->createToken('anterior');
        $this->patchJson('/api/usuarios/'.$id, ['password' => 'secreto-modificado'])->assertOk()
            ->assertJsonMissingPath('data.password')->assertDontSee('secreto-modificado');
        $this->assertTrue(Hash::check('secreto-modificado', $usuario->fresh()->password));
        $this->assertSame(0, $usuario->tokens()->count());

        $inventario = Rol::create(['nombre' => 'inventario']);
        $this->patchJson('/api/usuarios/'.$id, ['rol_id' => $inventario->id + 100])->assertBadRequest();
        $usuario->createToken('antes-del-cambio-de-rol');
        $this->patchJson('/api/usuarios/'.$id, ['rol_id' => $inventario->id])->assertOk()
            ->assertJsonPath('data.rol_id', $inventario->id);
        $this->assertTrue($usuario->fresh()->rol->is($inventario));
        $this->assertSame(0, $usuario->tokens()->count());

        $usuario->createToken('antes-de-desactivar');
        $this->deleteJson('/api/usuarios/'.$id)->assertOk()->assertJsonPath('data', null);
        $this->assertDatabaseHas('usuarios', ['id' => $id, 'activo' => false]);
        $this->assertSame(0, $usuario->tokens()->count());
    }

    public function test_audit_read_access_is_paginated_and_read_only(): void
    {
        $admin = $this->usuario('administrador');
        Sanctum::actingAs($admin);
        foreach (range(1, 3) as $numero) {
            Auditoria::create([
                'operacion' => 'alta',
                'usuario' => $admin->id,
                'fecha' => '2026-11-21 10:00:00',
                'registro_afectado' => $numero,
                'tabla_afectada' => 'productos',
            ]);
        }

        $this->getJson('/api/auditorias?per_page=2&page=2')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.registro_afectado', 1)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('links.next', null)
            ->assertJsonMissingPath('data.0.password');
        $primera = Auditoria::query()->where('registro_afectado', 1)->firstOrFail();
        $detalle = '/api/auditorias/'.$primera->id;
        $this->getJson($detalle)->assertOk()->assertJsonPath('data.usuario', $admin->id);
        $this->getJson('/api/auditorias/99999')->assertNotFound();
        $this->getJson('/api/auditorias?per_page=101')->assertBadRequest();
        $this->postJson('/api/auditorias', [])->assertStatus(405);
        $this->patchJson($detalle, [])->assertStatus(405);
        $this->deleteJson($detalle)->assertStatus(405);
    }

    public function test_inactive_administrators_cannot_access_either_resource(): void
    {
        Sanctum::actingAs($this->usuario('administrador', false));

        $this->getJson('/api/usuarios')->assertForbidden();
        $this->getJson('/api/auditorias')->assertForbidden();
    }

    public function test_the_last_active_administrator_cannot_be_demoted_or_deactivated(): void
    {
        $admin = $this->usuario('administrador');
        $inventario = Rol::create(['nombre' => 'inventario']);
        Sanctum::actingAs($admin);

        $mensaje = 'No puedes desactivar o degradar al último administrador activo.';
        $this->patchJson('/api/usuarios/'.$admin->id, ['rol_id' => $inventario->id])
            ->assertBadRequest()
            ->assertJsonPath('data.errors.rol_id.0', $mensaje);
        $this->deleteJson('/api/usuarios/'.$admin->id)
            ->assertBadRequest()
            ->assertJsonPath('data.errors.activo.0', $mensaje);

        $this->assertDatabaseHas('usuarios', [
            'id' => $admin->id,
            'rol_id' => $admin->rol_id,
            'activo' => true,
        ]);
    }

    private function usuario(string $rol, bool $activo = true): Usuario
    {
        return Usuario::create([
            'nombre' => $rol,
            'password' => 'clave-de-prueba',
            'rol_id' => Rol::firstOrCreate(['nombre' => $rol])->id,
            'activo' => $activo,
        ]);
    }
}
