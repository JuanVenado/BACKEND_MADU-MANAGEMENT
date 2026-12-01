<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class PasswordRecovery
{
    public const CHANNELS = ['correo', 'sms', 'llamada'];

    public const METHODS = [...self::CHANNELS, 'pregunta'];

    public const QUESTION = '¿Cuál es el nombre de un lugar que solo tú recuerdas?';

    private const LIFETIME = 600;

    private const ATTEMPTS = 5;

    public function __construct(private RecoveryDelivery $delivery, private VerifyRecovery $verify) {}

    public function settings(Usuario $user): array
    {
        $state = $user->recuperacion ?? [];

        return [
            'correo_disponible' => $this->destination($user, 'correo') !== null,
            'telefono_disponible' => $this->destination($user, 'sms') !== null,
            'correo_verificado' => $this->verified($user, 'correo', $state) !== null,
            'telefono_verificado' => $this->verified($user, 'sms', $state) !== null,
            'pregunta_configurada' => isset($state['answer']),
            'pregunta' => self::QUESTION,
        ];
    }

    public function startContact(Usuario $user, string $channel, string $password): void
    {
        $code = $this->newCode();
        $destination = $this->withUser($user, function (Usuario $locked) use ($channel, $password, $code): ?string {
            $this->requirePassword($locked, $password);
            $destination = $this->destination($locked, $channel);
            if ($destination === null) {
                throw ValidationException::withMessages(['canal' => 'Solicita la actualización del contacto a un administrador.']);
            }

            $state = $locked->recuperacion ?? [];
            $type = $this->type($channel);
            $purpose = "contact.{$type}";
            $challenge = $this->newChallenge($locked, $channel, $purpose, $destination, $code, $state['contact'][$type] ?? []);
            if ($challenge === null) {
                throw ValidationException::withMessages(['canal' => 'Espera antes de solicitar otro código de verificación.']);
            }

            $state['contact'][$type] = $challenge;
            $locked->forceFill(['recuperacion' => $state])->save();

            return isset($challenge['verify_sid']) ? null : $destination;
        });

        if ($destination !== null && ! $this->delivery->send($channel, $destination, $code)) {
            throw ValidationException::withMessages(['canal' => 'No se pudo enviar el código. Intenta más tarde.']);
        }
    }

    public function confirmContact(Usuario $user, string $channel, string $code): array
    {
        $settings = $this->withUser($user, function (Usuario $locked) use ($channel, $code): ?array {
            $state = $locked->recuperacion ?? [];
            $type = $this->type($channel);
            $destination = $this->destination($locked, $channel);
            if ($destination === null || ! isset($state['contact'][$type])) {
                return null;
            }

            $valid = $this->checkCode($locked, "contact.{$type}", $destination, $code, $state['contact'][$type]);
            if ($valid) {
                $state['verified'][$type] = $destination;
                unset($state['contact'][$type]);
            }

            $locked->forceFill(['recuperacion' => $state])->save();

            return $valid ? $this->settings($locked) : null;
        });

        return $settings ?? throw $this->invalidCode();
    }

    public function setAnswer(Usuario $user, string $password, string $answer): array
    {
        return $this->withUser($user, function (Usuario $locked) use ($password, $answer): array {
            $this->requirePassword($locked, $password);
            $state = $locked->recuperacion ?? [];
            if ($this->verified($locked, 'correo', $state) === null) {
                throw ValidationException::withMessages(['respuesta' => 'Verifica tu correo antes de configurar la pregunta.']);
            }

            $state['answer'] = Hash::make($this->normalizedAnswer($answer));
            if (isset($state['reset'])) {
                $state['reset']['digest'] = '';
            }
            $locked->forceFill(['recuperacion' => $state])->save();

            return $this->settings($locked);
        });
    }

    public function issue(string $email, string $method): void
    {
        $code = $this->newCode();
        $channel = $this->channel($method);
        $destination = (new Usuario)->getConnection()->transaction(function () use ($email, $method, $channel, $code): ?string {
            $user = $this->lockedByEmail($email);
            if ($user === null) {
                return null;
            }

            $state = $user->recuperacion ?? [];
            $destination = $this->verified($user, $channel, $state);
            if ($destination === null || ($method === 'pregunta' && ! isset($state['answer']))) {
                return null;
            }

            $challenge = $this->newChallenge($user, $channel, "reset.{$method}", $destination, $code, $state['reset'] ?? []);
            if ($challenge === null) {
                return null;
            }

            $state['reset'] = $challenge;
            $user->forceFill(['recuperacion' => $state])->save();

            return isset($challenge['verify_sid']) ? null : $destination;
        }, 3);

        if ($destination !== null) {
            $this->delivery->send($channel, $destination, $code);
        }
    }

    public function reset(string $email, string $method, string $code, ?string $answer, string $newPassword): void
    {
        $result = (new Usuario)->getConnection()->transaction(function () use ($email, $method, $code, $answer, $newPassword): string {
            $user = $this->lockedByEmail($email);
            $state = $user?->recuperacion ?? [];
            $destination = $user ? $this->verified($user, $this->channel($method), $state) : null;
            if ($destination === null || ! isset($state['reset']['expires'])) {
                return 'invalid';
            }

            $valid = $this->checkCode($user, "reset.{$method}", $destination, $code, $state['reset']);
            if ($valid && $method === 'pregunta') {
                $valid = isset($state['answer']) && Hash::check($this->normalizedAnswer($answer ?? ''), $state['answer']);
            }

            if (! $valid) {
                $user->forceFill(['recuperacion' => $state])->save();

                return 'invalid';
            }

            if (Hash::check($newPassword, $user->password)) {
                if (isset($state['reset']['verify_sid'])) {
                    unset($state['reset']);
                    $user->forceFill(['recuperacion' => $state])->save();
                }

                return 'same';
            }

            unset($state['reset'], $state['contact']);
            $user->forceFill(['recuperacion' => $state])->save();
            $user->actualizarDatos(['password' => Hash::make($newPassword)]);

            return 'ok';
        }, 3);

        if ($result === 'same') {
            throw ValidationException::withMessages(['password_nueva' => 'Elige una contraseña distinta a la anterior.']);
        }

        if ($result !== 'ok') {
            throw $this->invalidCode();
        }
    }

    private function withUser(Usuario $user, callable $operation): mixed
    {
        return $user->getConnection()->transaction(function () use ($user, $operation): mixed {
            $locked = $user->newQuery()->lockForUpdate()->findOrFail($user->getKey());
            if (! $locked->activo) {
                abort(403);
            }

            return $operation($locked);
        }, 3);
    }

    private function lockedByEmail(string $email): ?Usuario
    {
        return Usuario::query()->where('correo_institucional', $email)->where('activo', true)->lockForUpdate()->first();
    }

    private function destination(Usuario $user, string $channel): ?string
    {
        if ($channel === 'correo') {
            return filter_var($user->correo_institucional, FILTER_VALIDATE_EMAIL) ?: null;
        }

        return preg_match('/\A\+[1-9][0-9]{7,14}\z/', $user->telefono ?? '') === 1 ? $user->telefono : null;
    }

    private function verified(Usuario $user, string $channel, array $state): ?string
    {
        $destination = $this->destination($user, $channel);

        return $destination === ($state['verified'][$this->type($channel)] ?? null) ? $destination : null;
    }

    private function type(string $channel): string
    {
        return $channel === 'correo' ? 'correo' : 'telefono';
    }

    private function channel(string $method): string
    {
        return $method === 'pregunta' ? 'correo' : $method;
    }

    private function newCode(): string
    {
        return (string) random_int(10000000, 99999999);
    }

    private function newChallenge(Usuario $user, string $channel, string $purpose, string $destination, string $code, array $current): ?array
    {
        $now = now()->timestamp;
        $inProgress = ($current['expires'] ?? 0) > $now;
        if ($inProgress && ($now < $current['issued'] + 60 || $current['attempts'] >= self::ATTEMPTS)) {
            return null;
        }

        $challenge = [
            'digest' => $this->digest($user, $purpose, $destination, $code),
            'issued' => $now,
            'expires' => $inProgress ? $current['expires'] : $now + self::LIFETIME,
            'attempts' => $inProgress ? $current['attempts'] : 0,
        ];

        if ($this->verify->enabled($channel)) {
            $scope = $this->digest($user, $purpose, $destination, 'verify');
            $sid = $this->verify->start($channel, $destination, $scope);
            if ($sid === null) {
                return null;
            }
            $challenge['verify_sid'] = $sid;
            $challenge['digest'] = $scope;
        }

        return $challenge;
    }

    private function checkCode(Usuario $user, string $purpose, string $destination, string $code, array &$challenge): bool
    {
        if ($challenge['expires'] <= now()->timestamp || $challenge['attempts'] >= self::ATTEMPTS || $challenge['digest'] === '') {
            return false;
        }

        $challenge['attempts']++;

        if (isset($challenge['verify_sid'])) {
            $scope = $this->digest($user, $purpose, $destination, 'verify');

            return hash_equals($challenge['digest'], $scope)
                && $this->verify->check($destination, $scope, $challenge['verify_sid'], $code);
        }

        return hash_equals($challenge['digest'], $this->digest($user, $purpose, $destination, $code));
    }

    private function digest(Usuario $user, string $purpose, string $destination, string $code): string
    {
        return hash_hmac('sha256', json_encode([$user->getKey(), $user->password, $purpose, $destination, $code], JSON_THROW_ON_ERROR), config('app.key'));
    }

    private function requirePassword(Usuario $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => 'La contraseña actual no es correcta.']);
        }
    }

    private function normalizedAnswer(string $answer): string
    {
        return mb_strtolower(trim($answer));
    }

    private function invalidCode(): ValidationException
    {
        return ValidationException::withMessages(['codigo' => 'Código o respuesta inválidos, vencidos o sin intentos disponibles.']);
    }
}
