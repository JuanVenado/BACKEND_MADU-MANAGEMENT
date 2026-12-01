<?php

namespace Tests\Feature;

use App\Services\RecoveryDelivery;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mime\Address;
use Tests\TestCase;

class RecoveryResendTest extends TestCase
{
    public function test_recovery_email_uses_the_resend_https_api(): void
    {
        config([
            'recovery.mailer' => 'resend',
            'services.resend.key' => 're_test',
            'mail.from.address' => 'no-reply@madu.example',
            'mail.from.name' => 'MADU',
        ]);

        Http::preventStrayRequests();
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'test-email-id'])]);

        $this->assertTrue(app(RecoveryDelivery::class)->send('correo', 'persona@madu.example', '12345678'));

        Http::assertSent(fn ($request) => $request->url() === 'https://api.resend.com/emails'
            && $request->hasHeader('Authorization', 'Bearer re_test')
            && Address::create($request['from'])->getName() === 'MADU'
            && Address::create($request['from'])->getAddress() === 'no-reply@madu.example'
            && $request['to'] === ['persona@madu.example']
            && str_contains($request['text'], '12345678'));
    }

    public function test_recovery_send_fails_when_resend_rejects_the_recipient(): void
    {
        config(['recovery.mailer' => 'resend', 'services.resend.key' => 're_test']);
        Http::preventStrayRequests();
        Http::fake(['https://api.resend.com/emails' => Http::response(['message' => 'Forbidden'], 403)]);

        $this->assertFalse(app(RecoveryDelivery::class)->send('correo', 'persona@madu.example', '12345678'));
    }
}
