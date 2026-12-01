<?php

namespace Tests\Feature;

use App\Jobs\RequestPasswordRecovery;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\PasswordRecovery;
use App\Services\RecoveryDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'persona@madu.example';

    private const PHONE = '+525512345678';

    private const CODE = '12345678';

    private const PASSWORD = 'contrasena-de-pruebas';

    private const NEW_PASSWORD = 'contrasena-nueva';

    private const ANSWER = 'Patio de pruebas';

    private array $deliveries = [];

    public function test_start_enqueues_the_same_job_and_returns_the_same_response_for_every_valid_email(): void
    {
        Queue::fake();
        $this->user();
        $body = $this->postJson('/api/recuperacion/solicitar', ['correo' => self::EMAIL, 'metodo' => 'correo'])
            ->assertAccepted()->assertHeader('Cache-Control', 'no-store, private')->json();
        $this->postJson('/api/recuperacion/solicitar', ['correo' => 'otro@madu.example', 'metodo' => 'correo'])
            ->assertAccepted()->assertExactJson($body);
        Queue::assertPushed(RequestPasswordRecovery::class, 2);
    }

    public static function methods(): array
    {
        return [
            'email' => ['correo', 'correo', self::EMAIL],
            'SMS' => ['sms', 'sms', self::PHONE],
            'voice' => ['llamada', 'llamada', self::PHONE],
            'secret question with email' => ['pregunta', 'correo', self::EMAIL],
        ];
    }

    #[DataProvider('methods')]
    public function test_every_method_resets_with_the_verified_channel_and_revokes_tokens(string $method, string $channel, string $destination): void
    {
        $user = $this->user();
        $this->fakeDelivery();

        $this->issue($method);
        $this->assertSame([], $this->deliveries);
        $this->verifyContact($user, $channel, $destination);

        if ($method === 'pregunta') {
            $this->withToken($user->createToken('prepare')->plainTextToken)->putJson('/api/recuperacion/pregunta', [
                'password' => self::PASSWORD,
                'respuesta' => self::ANSWER,
            ])->assertOk()->assertJsonPath('data.pregunta_configurada', true);
            $user->refresh();
            $this->assertTrue(Hash::check(mb_strtolower(self::ANSWER), $user->recuperacion['answer']));
            $this->assertStringNotContainsString(self::ANSWER, $user->getRawOriginal('recuperacion'));
            $this->assertArrayNotHasKey('recuperacion', $user->toArray());
        }

        $user->createToken('other-session');
        $user->forceFill(['mfa_confirmed_at' => now(), 'mfa_secret' => 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'])->save();
        $this->issue($method);
        [$sentChannel, $sentDestination, $code] = $this->deliveries[1];
        $this->assertSame([$channel, $destination], [$sentChannel, $sentDestination]);

        if ($method === 'pregunta') {
            $this->reset($method, $code, ['respuesta' => 'respuesta equivocada'])->assertBadRequest();
            $this->reset('correo', $code)->assertBadRequest();
        }

        $this->reset($method, $code, ['password_nueva' => 'corta'])->assertBadRequest();
        $this->reset($method, $code, ['password_nueva_confirmation' => 'distinta'])->assertBadRequest();
        $this->reset($method, $code)->assertOk()->assertJsonPath('data', null);
        $this->reset($method, $code)->assertBadRequest();
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->postJson('/api/login', ['correo_institucional' => self::EMAIL, 'password' => self::PASSWORD])->assertBadRequest();
        $this->postJson('/api/login', ['correo_institucional' => self::EMAIL, 'password' => self::NEW_PASSWORD])
            ->assertAccepted()->assertJsonPath('data.requiere_mfa', true)->assertJsonMissingPath('data.token');
    }

    public function test_resending_preserves_attempts_and_the_original_expiration(): void
    {
        $user = $this->user();
        $this->fakeDelivery();
        $this->verifyContact($user, 'correo', self::EMAIL);
        $this->issue('correo');

        $this->issue('correo');
        $this->assertCount(2, $this->deliveries);
        for ($i = 0; $i < 4; $i++) {
            $this->reset('correo', '00000000')->assertBadRequest();
        }

        $this->travel(2)->minutes();
        $this->issue('correo');
        $newCode = $this->deliveries[2][2];
        $this->reset('correo', '00000000')->assertBadRequest();
        $this->reset('correo', $newCode)->assertBadRequest();
        $this->issue('correo');
        $this->assertCount(3, $this->deliveries);

        $this->travel(8)->minutes();
        $this->issue('correo');
        $this->assertCount(4, $this->deliveries);
        $this->travel(10)->minutes();
        $this->reset('correo', $this->deliveries[3][2])->assertBadRequest();
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
    }

    public function test_changing_a_contact_invalidates_verification_and_its_codes(): void
    {
        $user = $this->user();
        $this->fakeDelivery();
        $this->verifyContact($user, 'correo', self::EMAIL);
        $this->issue('correo');
        $user->refresh()->actualizarDatos(['correo_institucional' => 'otro@madu.example']);
        $user->actualizarDatos(['correo_institucional' => self::EMAIL]);
        $this->issue('correo');
        $this->assertCount(2, $this->deliveries);
        $this->reset('correo', $this->deliveries[1][2])->assertBadRequest();
    }

    public function test_twilio_adapters_use_the_correct_destinations_and_resources(): void
    {
        config(['recovery.twilio' => [
            'sid' => 'ACfake',
            'token' => 'token-de-prueba',
            'sms_from' => '+15005550006',
            'voice_from' => '+15005550007',
        ]]);
        Http::preventStrayRequests();
        Http::fake(['https://api.twilio.com/*' => Http::response([], 201)]);

        $delivery = new RecoveryDelivery;
        $this->assertTrue($delivery->send('sms', self::PHONE, self::CODE));
        $this->assertTrue($delivery->send('llamada', self::PHONE, self::CODE));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/Messages.json') &&
            $request['To'] === self::PHONE && str_contains($request['Body'], self::CODE));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/Calls.json') &&
            $request['To'] === self::PHONE && str_contains($request['Twiml'], '1 2 3 4 5 6 7 8'));
    }

    public function test_email_adapter_uses_smtp_and_refuses_a_logging_transport(): void
    {
        config(['recovery.mailer' => 'log']);
        Mail::shouldReceive('mailer')->with('log')->never();
        $delivery = new RecoveryDelivery;
        $this->assertFalse($delivery->send('correo', self::EMAIL, self::CODE));

        config(['recovery.mailer' => 'smtp']);
        $message = Mockery::mock(Message::class);
        $message->shouldReceive('to')->with(self::EMAIL)->once()->andReturnSelf();
        $message->shouldReceive('subject')->with('Código de verificación MADU')->once()->andReturnSelf();
        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive('raw')->once()->withArgs(function (string $body, callable $configure) use ($message): bool {
            $configure($message);

            return str_contains($body, self::CODE);
        });
        Mail::shouldReceive('mailer')->with('smtp')->once()->andReturn($mailer);

        $this->assertTrue($delivery->send('correo', self::EMAIL, self::CODE));
    }

    public function test_verify_sms_binds_the_provider_challenge_and_preserves_password_until_approved(): void
    {
        $user = $this->user();
        $service = 'VA'.str_repeat('a', 32);
        $contact = 'VE'.str_repeat('b', 32);
        $reset = 'VE'.str_repeat('c', 32);
        config([
            'recovery.twilio.verify_service_sid' => $service,
            'recovery.twilio.sid' => 'test-account',
            'recovery.twilio.token' => 'test-token',
        ]);
        $startCount = 0;
        Http::preventStrayRequests();
        Http::fake(function ($request) use (&$startCount, $service, $contact, $reset) {
            $base = "https://verify.twilio.com/v2/Services/{$service}";
            if ($request->url() === "{$base}/Verifications") {
                $this->assertSame(self::PHONE, $request['To']);
                $this->assertSame('sms', $request['Channel']);
                $this->assertNull($request->data()['CustomCode'] ?? null);

                return Http::response(['status' => 'pending', 'sid' => $startCount++ === 0 ? $contact : $reset], 201);
            }

            $this->assertSame("{$base}/VerificationCheck", $request->url());
            $this->assertSame($startCount === 1 ? $contact : $reset, $request['VerificationSid']);

            return Http::response([
                'status' => $request['Code'] === '081804' ? 'approved' : 'pending',
                'sid' => $request['VerificationSid'],
            ]);
        });

        $this->withToken($user->createToken('contact')->plainTextToken);
        $this->postJson('/api/recuperacion/contactos', ['canal' => 'sms', 'password' => self::PASSWORD])
            ->assertAccepted()->assertJsonPath('data', null);
        $this->postJson('/api/recuperacion/contactos/confirmar', ['canal' => 'sms', 'codigo' => '081804'])
            ->assertOk()->assertJsonPath('data.telefono_verificado', true);

        $this->issue('sms');
        $this->reset('sms', '000000')->assertBadRequest();
        $this->reset('llamada', '081804')->assertBadRequest();
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
        $this->reset('sms', '081804')->assertOk()->assertJsonPath('data', null);
        $this->reset('sms', '081804')->assertBadRequest();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Http::assertSentCount(5);
    }

    private function user(): Usuario
    {
        return Usuario::create([
            'nombre' => 'Persona de prueba',
            'correo_institucional' => self::EMAIL,
            'telefono' => self::PHONE,
            'activo' => true,
            'rol_id' => Rol::create(['nombre' => 'inventario'])->id,
            'password' => self::PASSWORD,
        ]);
    }

    private function issue(string $method): void
    {
        (new RequestPasswordRecovery(self::EMAIL, $method))->handle(app(PasswordRecovery::class));
    }

    private function verifyContact(Usuario $user, string $channel, string $destination): void
    {
        $token = $user->createToken('contact')->plainTextToken;
        $this->withToken($token)->postJson('/api/recuperacion/contactos', ['canal' => $channel, 'password' => self::PASSWORD])
            ->assertAccepted()->assertJsonPath('data', null);
        [$sentChannel, $sentDestination, $code] = $this->deliveries[0];
        $this->assertSame([$channel, $destination], [$sentChannel, $sentDestination]);
        $this->postJson('/api/recuperacion/contactos/confirmar', ['canal' => $channel, 'codigo' => $code])
            ->assertOk()->assertJsonPath($channel === 'correo' ? 'data.correo_verificado' : 'data.telefono_verificado', true);
    }

    private function reset(string $method, string $code, array $overrides = [])
    {
        return $this->postJson('/api/recuperacion/restablecer', $overrides + [
            'correo' => self::EMAIL,
            'metodo' => $method,
            'codigo' => $code,
            'respuesta' => $method === 'pregunta' ? self::ANSWER : null,
            'password_nueva' => self::NEW_PASSWORD,
            'password_nueva_confirmation' => self::NEW_PASSWORD,
        ]);
    }

    private function fakeDelivery(): void
    {
        $this->mock(RecoveryDelivery::class)->shouldReceive('send')->andReturnUsing(function (string $channel, string $destination, string $code): bool {
            $this->deliveries[] = [$channel, $destination, $code];

            return true;
        });
    }
}
