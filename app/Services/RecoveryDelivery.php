<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Address;
use Throwable;

class RecoveryDelivery
{
    public function send(string $channel, string $destination, string $code): bool
    {
        try {
            if ($channel === 'correo') {
                $mailer = config('recovery.mailer');
                $subject = 'Código de verificación MADU';
                $body = "Tu código de MADU es {$code}. Úsalo dentro de los próximos diez minutos. No lo compartas.";
                if ($mailer === 'resend') {
                    return $this->sendResend($destination, $subject, $body);
                }

                $transport = config("mail.mailers.{$mailer}.transport");

                // A mail transport that logs messages would expose the code.
                if (! in_array($transport, ['smtp', 'ses', 'ses-v2', 'postmark'], true)) {
                    return false;
                }

                Mail::mailer($mailer)->raw(
                    $body,
                    fn ($message) => $message->to($destination)->subject($subject),
                );

                return true;
            }

            $config = config('recovery.twilio');
            $sms = $channel === 'sms';
            $sender = $config[$sms ? 'sms_from' : 'voice_from'];
            if (! $config['sid'] || ! $config['token'] || ! $sender) {
                return false;
            }

            $digits = implode(' ', str_split($code));
            $content = $sms
                ? ['Body' => "MADU: tu código es {$code}. Úsalo dentro de los próximos diez minutos. No lo compartas."]
                : ['Twiml' => "<Response><Say language=\"es-US\" voice=\"Google.es-US-Wavenet-A\">Tu código de MADU es {$digits}. Repito: {$digits}.</Say></Response>"];
            $resource = $sms ? 'Messages' : 'Calls';

            return Http::withBasicAuth($config['sid'], $config['token'])
                ->asForm()->timeout(10)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$config['sid']}/{$resource}.json", [
                    'From' => $sender,
                    'To' => $destination,
                ] + $content)->successful();
        } catch (Throwable) {
            // Provider exceptions can contain destinations and message bodies.
            Log::warning('No se pudo enviar un código de MADU.', ['canal' => $channel]);

            return false;
        }
    }

    private function sendResend(string $destination, string $subject, string $body): bool
    {
        $key = config('services.resend.key');
        $sender = config('mail.from.address');
        if (blank($key) || blank($sender)) {
            return false;
        }

        $from = new Address($sender, config('mail.from.name') ?? '');
        $response = Http::withToken($key)->acceptJson()->timeout(10)
            ->post('https://api.resend.com/emails', [
                'from' => $from->toString(),
                'to' => [$destination],
                'subject' => $subject,
                'text' => $body,
            ]);

        return $response->successful() && filled($response->json('id'));
    }
}
