<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\AdminLocalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AdminLocalSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_admin_can_log_in_and_be_restored_without_duplicates(): void
    {
        $this->seed(AdminLocalSeeder::class);
        $admin = Usuario::where('correo_institucional', 'admin-prueba@madu.example')->firstOrFail();
        $this->postJson('/api/login', [
            'correo_institucional' => $admin->correo_institucional,
            'password' => 'madu-local-2026',
        ])->assertOk()->assertJsonPath('data.usuario.rol.nombre', 'administrador');
        $admin->forceFill([
            'password' => 'otra-clave',
            'activo' => false,
            'rol_id' => Rol::firstOrCreate(['nombre' => 'inventario'])->id,
            'password_temporal_expira_en' => now()->addDay(),
            'mfa_confirmed_at' => now(),
        ])->save();
        $otro = Usuario::registrar(['nombre' => 'otro', 'password' => 'otra-clave', 'activo' => true]);

        $this->seed(AdminLocalSeeder::class);
        $this->seed(AdminLocalSeeder::class);

        $admin->refresh();
        $this->assertSame('administrador', $admin->rol->nombre);
        $this->assertTrue($admin->activo);
        $this->assertTrue(Hash::check('madu-local-2026', $admin->password));
        $this->assertNull($admin->password_temporal_expira_en);
        $this->assertNull($admin->mfa_confirmed_at);
        $this->assertSame(0, $admin->tokens()->count());
        $this->assertDatabaseCount('usuarios', 2);
        $this->assertTrue(Hash::check('otra-clave', $otro->refresh()->password));
        $this->postJson('/api/login', [
            'nombre' => 'admin-prueba', 'password' => 'madu-local-2026',
        ])->assertOk()->assertJsonStructure(['data' => ['token']]);
    }

    public function test_seeder_refuses_non_sqlite_database(): void
    {
        config(['database.default' => 'mysql']);
        $this->expectException(RuntimeException::class);
        try {
            (new AdminLocalSeeder)->run();
        } finally {
            config(['database.default' => 'sqlite']);
        }
    }
}
