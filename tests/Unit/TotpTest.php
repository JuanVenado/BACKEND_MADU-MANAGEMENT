<?php

namespace Tests\Unit;

use App\Services\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    public function test_secret_uses_base32_alphabet(): void
    {
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', (new Totp)->generateSecret());
    }

    public function test_valid_code_and_replay(): void
    {
        $totp = new Totp;
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame(1, $totp->matchingStep($secret, '287082', 59));
        $this->assertNull($totp->matchingStep($secret, '287082', 59, 1));
        $this->assertNull($totp->matchingStep($secret, '000000', 59));
        $this->assertNull($totp->matchingStep($secret, '287082', 180));
    }
}
