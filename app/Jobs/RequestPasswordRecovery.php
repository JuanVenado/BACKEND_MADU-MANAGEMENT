<?php

namespace App\Jobs;

use App\Services\PasswordRecovery;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RequestPasswordRecovery implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    private int $requestedAt;

    public function __construct(public string $email, public string $method)
    {
        $this->requestedAt = now()->timestamp;
    }

    public function handle(PasswordRecovery $recovery): void
    {
        if ($this->requestedAt + 600 > now()->timestamp) {
            $recovery->issue($this->email, $this->method);
        }
    }
}
