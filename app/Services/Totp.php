<?php

namespace App\Services;

final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function generateSecret(): string
    {
        $secret = '';
        foreach (str_split(random_bytes(32)) as $byte) {
            $secret .= self::ALPHABET[ord($byte) & 31];
        }

        return $secret;
    }

    public function matchingStep(string $secret, string $code, int $unixTime, ?int $lastStep = null): ?int
    {
        $step = intdiv($unixTime, 30);

        foreach ([$step, $step - 1, $step + 1] as $candidate) {
            if ($candidate >= 0 && $candidate > ($lastStep ?? -1)
                && hash_equals($this->codeAtStep($secret, $candidate), $code)) {
                return $candidate;
            }
        }

        return null;
    }

    private function codeAtStep(string $secret, int $step): string
    {
        $key = '';
        $buffer = 0;
        $bits = 0;
        foreach (str_split($secret) as $symbol) {
            $buffer = ($buffer << 5) | strpos(self::ALPHABET, $symbol);
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $key .= chr($buffer >> $bits);
                $buffer &= (1 << $bits) - 1;
            }
        }

        $hash = hash_hmac('sha1', pack('N2', $step >> 32, $step & 0xFFFFFFFF), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = unpack('Nvalue', $hash, $offset)['value'] & 0x7FFFFFFF;

        return str_pad((string) ($value % 1_000_000), 6, '0', STR_PAD_LEFT);
    }
}
