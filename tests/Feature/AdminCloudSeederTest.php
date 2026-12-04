<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Database\Seeders\AdminCloudSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AdminCloudSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_seed_creates_only_initial_admin_and_preserves_existing_password(): void
    {
        config(['bootstrap_admin.password' => 'demonstration-only-7!53']);
        $this->app->instance('env', 'production');
        try {
            $this->artisan("db:seed", ["--class" => DatabaseSeeder::class, "--force" => true])->assertSuccessful();
            $admin = Usuario::where('nombre', 'admin-nube')->firstOrFail();
            $this->assertSame('administrador', $admin->rol->nombre);
            $this->assertTrue(Hash::check('demonstration-only-7!53', $admin->password));
            $this->assertNull($admin->password_temporal_expira_en);
            $admin->forceFill(['password' => 'changed-password-22!'])->save();
            $this->artisan("db:seed", ["--class" => DatabaseSeeder::class, "--force" => true])->assertSuccessful();
            $this->assertTrue(Hash::check('changed-password-22!', $admin->refresh()->password));
            $this->assertDatabaseCount('usuarios', 1);
            $this->assertDatabaseCount('productos', 0);
            $this->assertDatabaseCount('roles', 2);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_missing_password_refuses_to_create_account(): void
    {
        config(['bootstrap_admin.password' => null]);
        $this->expectException(RuntimeException::class);
        $this->seed(AdminCloudSeeder::class);
    }
}
