<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_limits_repeated_attempts_before_authentication(): void
    {
        Usuario::create(['nombre' => 'qa', 'password' => 'correcta', 'activo' => true]);
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/login', ['nombre' => 'qa', 'password' => 'incorrecta'])->assertBadRequest();
        }
        $this->postJson('/api/login', ['nombre' => 'qa', 'password' => 'correcta'])->assertTooManyRequests();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->travel(61)->seconds();
        $this->postJson('/api/login', ['nombre' => 'qa', 'password' => 'correcta'])->assertOk();
    }

    public function test_sql_injection_does_not_authenticate(): void
    {
        Usuario::create(['nombre' => 'qa', 'password' => 'correcta', 'activo' => true]);
        $this->postJson('/api/login', ['nombre' => "qa' OR 1=1 --", 'password' => 'incorrecta'])
            ->assertBadRequest();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
