<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SesionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_only_own_sessions_and_revokes_one_device(): void
    {
        $usuario = Usuario::create(['nombre' => 'operador', 'password' => 'password']);
        $ajena = Usuario::create(['nombre' => 'otra cuenta', 'password' => 'password'])->createToken('auth_token');
        $escritorio = $this->login($usuario, 'Mozilla/5.0 (Windows NT 10.0) Chrome/144.0 Safari/537.36');
        $movil = $this->login($usuario, 'Mozilla/5.0 (iPhone) Mobile/15E148 Safari/604.1');
        $idMovil = (int) explode('|', $movil)[0];

        $sesiones = $this->withToken($escritorio)->getJson('/api/sesiones')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonMissing(['id' => $ajena->accessToken->id])->json('data');
        $porId = collect($sesiones)->keyBy('id');
        $this->assertSame([
            'id', 'actual', 'dispositivo', 'navegador', 'ultima_actividad', 'creada_en',
        ], array_keys($porId[$idMovil]));
        $this->assertSame('Safari', $porId[$idMovil]['navegador']);
        $this->assertSame('Móvil', $porId[$idMovil]['dispositivo']);
        $this->assertFalse($porId[$idMovil]['actual']);
        $this->assertTrue($porId[(int) explode('|', $escritorio)[0]]['actual']);
        $this->assertSame('Escritorio', $porId[(int) explode('|', $escritorio)[0]]['dispositivo']);

        $this->deleteJson('/api/sesiones/'.$ajena->accessToken->id)->assertNotFound();
        $this->assertModelExists($ajena->accessToken);
        $this->deleteJson('/api/sesiones/'.$idMovil)->assertOk()->assertJsonPath('data', null);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $idMovil]);

        $this->app['auth']->forgetGuards();
        $this->withToken($movil)->getJson('/api/productos')->assertUnauthorized();
        $this->withToken($escritorio)->getJson('/api/productos')->assertOk();
    }

    public function test_revokes_all_other_sessions_and_keeps_current_and_foreign_tokens(): void
    {
        $usuario = Usuario::create(['nombre' => 'operador', 'password' => 'password']);
        $actual = $usuario->createToken('auth_token');
        $otra = $usuario->createToken('auth_token');
        $ajena = Usuario::create(['nombre' => 'otro', 'password' => 'password'])->createToken('auth_token');

        $this->deleteJson('/api/sesiones/otras')->assertUnauthorized();
        $this->withToken($actual->plainTextToken)->deleteJson('/api/sesiones/otras')->assertOk();
        $this->assertModelExists($actual->accessToken);
        $this->assertModelExists($ajena->accessToken);
        $this->assertModelMissing($otra->accessToken);
    }

    public function test_activity_refreshes_legacy_tokens_until_the_idle_limit_is_reached(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(12, 0));
        $usuario = Usuario::create(['nombre' => 'operador', 'password' => 'password']);
        $token = $usuario->createToken('auth_token');
        $sinActividad = $usuario->createToken('auth_token');

        $this->withToken($token->plainTextToken);
        $this->travel(29)->minutes();
        $this->getJson('/api/sesiones')->assertOk()
            ->assertJsonFragment(['ultima_actividad' => '2026-12-02T12:29:00.000000Z']);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->accessToken->id, 'last_used_at' => '2026-12-02 12:29:00']);

        $this->travel(30)->minutes();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/logout')->assertUnauthorized();
        $this->assertModelMissing($token->accessToken);

        $this->artisan('sesiones:depurar')->assertSuccessful();
        $this->assertModelMissing($sinActividad->accessToken);
    }

    public function test_custom_idle_limit_excludes_expired_sessions_from_the_list(): void
    {
        config(['sanctum.inactivity_minutes' => 5]);
        $this->freezeSecond();
        $usuario = Usuario::create(['nombre' => 'operador', 'password' => 'password']);
        $vencido = $usuario->createToken('auth_token');
        $this->travel(5)->minutes();
        $vigente = $usuario->createToken('auth_token');

        $this->withToken($vigente->plainTextToken)->getJson('/api/sesiones')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $vigente->accessToken->id);
        $this->app['auth']->forgetGuards();
        $this->withToken($vencido->plainTextToken)->getJson('/api/mfa')->assertUnauthorized();
        $this->assertModelMissing($vencido->accessToken);
    }

    public function test_mfa_verification_records_the_client_only_for_the_completed_login(): void
    {
        $this->travelTo(now()->setTimestamp(1111111109));
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $usuario = Usuario::create(['nombre' => 'operador', 'password' => 'password']);
        $usuario->forceFill([
            'mfa_secret' => 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ',
            'mfa_confirmed_at' => now(),
        ])->save();
        $desafio = $this->postJson('/api/login', ['nombre' => 'operador', 'password' => 'password'])
            ->assertAccepted()->json('data.desafio');
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $token = $this->postJson('/api/mfa/verificar', [
            'desafio' => $desafio, 'codigo' => '081804',
        ], ['User-Agent' => 'Mozilla/5.0 (Android 15; Mobile) Firefox/144.0'])->assertOk()->json('data.token');
        $this->withToken($token)->getJson('/api/sesiones')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.dispositivo', 'Móvil')->assertJsonPath('data.0.navegador', 'Firefox');
    }

    private function login(Usuario $usuario, string $agent): string
    {
        return $this->postJson('/api/login', [
            'nombre' => $usuario->nombre,
            'password' => 'password',
        ], ['User-Agent' => $agent])->assertOk()->json('data.token');
    }
}
