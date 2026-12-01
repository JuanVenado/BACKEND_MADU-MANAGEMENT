<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UsuarioPerfilTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_preserves_legacy_users_and_assigns_only_a_collaborator_id(): void
    {
        $migration = require database_path('migrations/2026_11_29_210000_add_profile_to_usuarios_table.php');
        $migration->down();

        $rol = Rol::create(['nombre' => 'administrador']);
        $datos = [
            'nombre' => 'Cuenta anterior',
            'password' => Hash::make('anterior-clave'),
            'activo' => true,
            'rol_id' => $rol->id,
            'created_at' => '2024-07-03 00:00:00',
            'updated_at' => '2024-07-04 00:00:00',
        ];
        $id = DB::table('usuarios')->insertGetId($datos);
        $migration->up();

        $this->assertDatabaseHas('usuarios', $datos + [
            'id' => $id,
            'id_colaborador' => sprintf('USR-2024-%03d', $id),
            'correo_institucional' => null,
            'cargo' => null,
            'telefono' => null,
        ]);

        Sanctum::actingAs(Usuario::findOrFail($id));
        $this->patchJson('/api/usuarios/'.$id, ['telefono' => '+52 555 010 1000'])
            ->assertOk()
            ->assertJsonPath('data.correo_institucional', null)
            ->assertJsonPath('data.cargo', null);
    }

    public function test_registration_requires_profile_and_role_and_keeps_the_generated_id_on_update(): void
    {
        $rol = Rol::create(['nombre' => 'administrador']);
        $admin = Usuario::create([
            'nombre' => 'Admin',
            'password' => 'admin-pruebas',
            'rol_id' => $rol->id,
        ]);
        Sanctum::actingAs($admin);

        $this->postJson('/api/usuarios', ['password' => 'prueba-segura'])
            ->assertBadRequest()
            ->assertJsonStructure(['data' => ['errors' => ['nombre', 'cargo', 'correo_institucional', 'rol_id']]]);

        $datos = [
            'nombre' => 'Persona Prueba',
            'correo_institucional' => 'Persona@MADU.EXAMPLE',
            'cargo' => 'Inventario',
            'password' => 'prueba-segura',
            'rol_id' => $rol->id,
        ];
        $alta = $this->postJson('/api/usuarios', array_replace($datos, ['rol_id' => $rol->id + 100]))
            ->assertBadRequest();
        $alta->assertJsonStructure(['data' => ['errors' => ['rol_id']]]);

        $alta = $this->postJson('/api/usuarios', $datos)->assertCreated()
            ->assertJsonPath('data.telefono', null)
            ->assertJsonPath('data.correo_institucional', 'persona@madu.example')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.token');
        $id = $alta->json('data.id');
        $codigo = $alta->json('data.id_colaborador');
        $this->assertSame(sprintf('USR-%s-%03d', now()->format('Y'), $id), $codigo);

        $this->postJson('/api/usuarios', array_replace($datos, [
            'nombre' => 'Otra Persona', 'correo_institucional' => 'PERSONA@madu.example',
        ]))->assertBadRequest()->assertJsonStructure(['data' => ['errors' => ['correo_institucional']]]);

        $otra = $this->postJson('/api/usuarios', array_replace($datos, [
            'nombre' => 'Otra Persona', 'correo_institucional' => 'otra@madu.example',
        ]))->assertCreated();
        $this->assertNotSame($codigo, $otra->json('data.id_colaborador'));

        $this->patchJson('/api/usuarios/'.$id, ['cargo' => 'Compras', 'telefono' => '+52 555 010 1000'])
            ->assertOk()->assertJsonPath('data.id_colaborador', $codigo)
            ->assertJsonPath('data.nombre', 'Persona Prueba')
            ->assertJsonPath('data.cargo', 'Compras')
            ->assertJsonPath('data.telefono', '+52 555 010 1000');
        $this->patchJson('/api/usuarios/'.$id, ['telefono' => null])
            ->assertOk()->assertJsonPath('data.telefono', null);
        $this->patchJson('/api/usuarios/'.$id, ['id_colaborador' => null])->assertBadRequest();
    }

    public function test_login_supports_each_identifier_and_rejects_invalid_or_ambiguous_credentials(): void
    {
        $password = 'prueba-segura';
        $usuario = Usuario::registrar([
            'nombre' => 'Persona Prueba',
            'correo_institucional' => 'persona@madu.example',
            'password' => $password,
        ]);

        $identificadores = [
            'nombre' => $usuario->nombre,
            'correo_institucional' => strtoupper($usuario->correo_institucional),
            'id_colaborador' => strtolower($usuario->id_colaborador),
        ];

        foreach ($identificadores as $campo => $valor) {
            $this->postJson('/api/login', [$campo => $valor, 'password' => $password])
                ->assertOk()
                ->assertJsonPath('data.usuario.id', $usuario->id)
                ->assertJsonStructure(['data' => ['token']])
                ->assertJsonMissingPath('data.usuario.password')
                ->assertDontSee($usuario->password);
            $this->postJson('/api/login', [$campo => $valor, 'password' => 'incorrecta'])
                ->assertBadRequest()
                ->assertJsonStructure(['data' => ['errors' => [$campo]]]);
        }

        $this->postJson('/api/login', $identificadores + ['password' => $password])
            ->assertBadRequest()->assertJsonStructure(['data' => ['errors' => ['identificador']]]);
        $this->postJson('/api/login', ['nombre' => null, 'id_colaborador' => $usuario->id_colaborador, 'password' => $password])
            ->assertBadRequest()->assertJsonStructure(['data' => ['errors' => ['identificador']]]);

        Usuario::create(['nombre' => $usuario->nombre, 'password' => $password]);
        $this->postJson('/api/login', ['nombre' => $usuario->nombre, 'password' => $password])->assertBadRequest();
        $usuario->actualizarDatos(['activo' => false]);

        foreach ($identificadores as $campo => $valor) {
            $this->postJson('/api/login', [$campo => $valor, 'password' => $password])->assertBadRequest();
        }
        $this->assertSame(0, $usuario->tokens()->count());
    }
}
