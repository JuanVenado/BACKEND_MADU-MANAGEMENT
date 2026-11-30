<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordTemporalTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_is_revealed_at_creation_and_must_be_replaced_before_login(): void
    {
        $rol = Rol::create(['nombre' => 'administrador']);
        $admin = Usuario::create([
            'nombre' => 'admin',
            'password' => 'clave-de-prueba',
            'rol_id' => $rol->id,
            'activo' => true,
        ]);
        $token = $admin->createToken('prueba')->plainTextToken;
        $correo = 'temporal@madu.example';
        $alta = $this->postJson('/api/usuarios', [
            'nombre' => 'Empleado de prueba',
            'correo_institucional' => $correo,
            'cargo' => 'Inventario',
            'rol_id' => $rol->id,
        ], ['Authorization' => 'Bearer '.$token])->assertCreated();

        $temporal = $alta->json('data.password_temporal');
        $this->assertIsString($temporal);
        $usuario = Usuario::findOrFail($alta->json('data.id'));
        $this->assertTrue(Hash::check($temporal, $usuario->password));
        $this->getJson('/api/usuarios/'.$usuario->id, ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertJsonMissingPath('data.password_temporal')->assertDontSee($temporal);

        $credenciales = ['correo_institucional' => $correo, 'password' => $temporal];
        $this->postJson('/api/login', $credenciales)->assertForbidden()
            ->assertJsonPath('data.requiere_cambio_password', true)
            ->assertJsonMissingPath('data.token');
        $this->assertSame(0, $usuario->tokens()->count());

        $cambio = $credenciales + [
            'password_nueva' => 'definitiva-de-prueba',
            'password_nueva_confirmation' => 'definitiva-de-prueba',
        ];
        $this->postJson('/api/cambiar-password-temporal', $cambio)->assertOk();
        $this->postJson('/api/cambiar-password-temporal', $cambio)->assertBadRequest();
        $this->postJson('/api/login', $credenciales)->assertBadRequest();
        $this->postJson('/api/login', array_replace($credenciales, [
            'password' => 'definitiva-de-prueba',
        ]))->assertOk()->assertJsonStructure(['data' => ['token']]);
    }

    public function test_expired_password_cannot_be_used_to_log_in_or_change_password(): void
    {
        $usuario = Usuario::registrar([
            'nombre' => 'Cuenta temporal',
            'password' => 'temporal-de-prueba',
            'activo' => true,
        ], passwordTemporal: true);
        $this->travel(25)->hours();
        $credenciales = ['nombre' => $usuario->nombre, 'password' => 'temporal-de-prueba'];

        $this->postJson('/api/login', $credenciales)->assertBadRequest();
        $this->postJson('/api/cambiar-password-temporal', $credenciales + [
            'password_nueva' => 'definitiva-de-prueba',
            'password_nueva_confirmation' => 'definitiva-de-prueba',
        ])->assertBadRequest();
        $this->assertSame(0, $usuario->tokens()->count());
    }
}
