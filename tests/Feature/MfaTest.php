<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MfaTest extends TestCase
{
    use RefreshDatabase;

    // RFC 6238 SHA-1 test key.
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    }

    public function test_authenticator_must_be_confirmed_before_login_requires_mfa(): void
    {
        $this->travelTo(now()->setTimestamp(1111111109));
        $usuario = Usuario::create(['nombre' => 'operador', 'password' => 'password', 'activo' => true]);

        $token = $this->postJson('/api/login', ['nombre' => 'operador', 'password' => 'password'])
            ->assertOk()->json('data.token');

        $this->withToken($token)->getJson('/api/mfa')->assertOk()->assertJsonPath('data.activo', false);
        $this->postJson('/api/mfa/configurar', ['password' => 'incorrecta'])->assertBadRequest();
        $secret = $this->postJson('/api/mfa/configurar', ['password' => 'password'])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data.clave');
        $this->assertMatchesRegularExpression('/\A[A-Z2-7]{32}\z/', $secret);
        $this->assertSame($secret, $usuario->refresh()->mfa_secret);
        $this->assertNotSame($secret, $usuario->getRawOriginal('mfa_secret'));
        $this->assertArrayNotHasKey('mfa_secret', $usuario->toArray());
        $this->assertNull($usuario->mfa_confirmed_at);

        $this->postJson('/api/mfa/confirmar', ['codigo' => '000000'])->assertBadRequest();
        $this->assertNull($usuario->refresh()->mfa_confirmed_at);

        $usuario->forceFill(['mfa_secret' => self::SECRET])->save();
        $this->postJson('/api/mfa/confirmar', ['codigo' => '081804'])->assertOk()->assertJsonPath('data.activo', true);
        $this->assertNotNull($usuario->refresh()->mfa_confirmed_at);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/mfa')->assertUnauthorized();

        $this->startMfa()->assertAccepted()->assertJsonMissingPath('data.token');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_password_then_valid_code_issues_one_session_and_prevents_reuse(): void
    {
        $this->travelTo(now()->setTimestamp(1111111109));
        $this->createMfaUser();
        $this->postJson('/api/login', ['nombre' => 'operador', 'password' => 'incorrecta'])
            ->assertBadRequest()->assertJsonMissingPath('data.desafio');

        $challenge = $this->startMfa()->assertAccepted()->assertJsonMissingPath('data.token')->json('data.desafio');
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->verify($challenge, '000000')->assertBadRequest();
        $this->verify($challenge, '081804')->assertOk()
            ->assertJsonStructure(['data' => ['token', 'usuario']])
            ->assertJsonMissingPath('data.usuario.mfa_secret')
            ->assertJsonMissingPath('data.usuario.mfa_challenge_hash');
        $this->verify($challenge, '081804')->assertGone();

        $newChallenge = $this->startMfa()->assertAccepted()->json('data.desafio');
        $this->verify($newChallenge, '081804')->assertBadRequest();
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_expired_codes_and_challenges_are_rejected_without_a_session(): void
    {
        $this->travelTo(now()->setTimestamp(1111111109));
        $this->createMfaUser();
        $this->travel(90)->seconds();
        $challenge = $this->startMfa()->assertAccepted()->json('data.desafio');

        $this->verify($challenge, '081804')->assertBadRequest();
        $this->travel(5)->minutes();
        $this->verify($challenge, '081804')->assertGone();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_attempt_limit_cannot_be_reset_by_asking_for_a_new_challenge(): void
    {
        $this->travelTo(now()->setTimestamp(1111111109));
        $this->createMfaUser();
        $challenge = $this->startMfa()->assertAccepted()->json('data.desafio');
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->verify($challenge, '000000')->assertBadRequest();
        }

        $challenge = $this->startMfa()->assertAccepted()->json('data.desafio');
        $this->verify($challenge, '000000')->assertTooManyRequests();
        $this->verify($challenge, '081804')->assertTooManyRequests();
        $this->startMfa()->assertTooManyRequests();
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->travel(5)->minutes();
        $this->startMfa()->assertAccepted();
    }

    public function test_totp_matches_rfc_6238_sha1_vectors_at_six_digits(): void
    {
        $totp = new Totp;
        $this->assertSame(1, $totp->matchingStep(self::SECRET, '287082', 59));
        $this->assertSame(37037036, $totp->matchingStep(self::SECRET, '081804', 1111111109));
        $this->assertSame(666666666, $totp->matchingStep(self::SECRET, '353130', 20000000000));
        $this->assertNull($totp->matchingStep(self::SECRET, '081804', 1111111109, 37037036));
    }

    private function createMfaUser(): void
    {
        Usuario::create(['nombre' => 'operador', 'password' => 'password', 'activo' => true])
            ->forceFill(['mfa_secret' => self::SECRET, 'mfa_confirmed_at' => now()])->save();
    }

    private function startMfa(): TestResponse
    {
        return $this->postJson('/api/login', ['nombre' => 'operador', 'password' => 'password']);
    }

    private function verify(string $challenge, string $code): TestResponse
    {
        return $this->postJson('/api/mfa/verificar', ['desafio' => $challenge, 'codigo' => $code]);
    }
}
