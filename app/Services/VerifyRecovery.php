<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class VerifyRecovery
{
    public function enabled(string $channel): bool
    {
        return $channel !== 'correo' && filled(config('recovery.twilio.verify_service_sid'));
    }

    public function start(string $channel, string $phone, string $scope): ?string
    {
        $key = $this->key($phone);
        // Verify can reuse a pending OTP for the same number. Keep it bound to one MADU operation.
        $reserved = Cache::lock("{$key}:lock", 15)->get(
            fn (): bool => Cache::add($key, $scope, 630) || Cache::get($key) === $scope,
        );
        if ($reserved !== true) {
            return null;
        }

        $response = $this->post('Verifications', [
            'To' => $phone,
            'Channel' => $channel === 'llamada' ? 'call' : 'sms',
        ]);
        $sid = $response['sid'] ?? null;

        return ($response['status'] ?? null) === 'pending' && is_string($sid)
            && preg_match('/\AVE[a-f0-9]{32}\z/i', $sid) === 1 ? $sid : null;
    }

    public function check(string $phone, string $scope, string $sid, string $code): bool
    {
        $key = $this->key($phone);
        if (Cache::get($key) !== $scope || preg_match('/\A[0-9]{6}\z/', $code) !== 1) {
            return false;
        }

        $response = $this->post('VerificationCheck', ['VerificationSid' => $sid, 'Code' => $code]);
        if (($response['status'] ?? null) !== 'approved' || ($response['sid'] ?? null) !== $sid) {
            return false;
        }

        // Release only this reservation. An expired reservation may already belong to another operation.
        return Cache::lock("{$key}:lock", 15)->get(function () use ($key, $scope): bool {
            if (Cache::get($key) !== $scope) {
                return false;
            }

            Cache::forget($key);

            return true;
        }) === true;
    }

    private function key(string $phone): string
    {
        return 'recovery:verify:'.hash('sha256', config('recovery.twilio.verify_service_sid').':'.$phone);
    }

    private function post(string $resource, array $fields): ?array
    {
        $config = config('recovery.twilio');
        if (! $config['sid'] || ! $config['token'] ||
            preg_match('/\AVA[a-f0-9]{32}\z/i', $config['verify_service_sid'] ?? '') !== 1) {
            return null;
        }

        try {
            $response = Http::withBasicAuth($config['sid'], $config['token'])
                ->asForm()->timeout(10)
                ->post("https://verify.twilio.com/v2/Services/{$config['verify_service_sid']}/{$resource}", $fields);

            return $response->successful() ? $response->json() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
