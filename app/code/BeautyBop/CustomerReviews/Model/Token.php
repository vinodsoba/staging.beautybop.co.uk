<?php

declare(strict_types=1);

namespace BeautyBop\CustomerReviews\Model;

class Token
{
    private const TOKEN_BYTES = 32;
    private const EXPIRY_DAYS = 30;

    public function generate(): string
    {
        return bin2hex(random_bytes(self::TOKEN_BYTES));
    }

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function isValidFormat(string $token): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/', $token) === 1;
    }

    public function verify(string $token, string $storedHash): bool
    {
        if (!$this->isValidFormat($token)) {
            return false;
        }

        return hash_equals($storedHash, $this->hash($token));
    }

    public function getExpiryDate(): string
    {
        return (new \DateTimeImmutable(
            'now',
            new \DateTimeZone('UTC')
        ))
            ->modify('+' . self::EXPIRY_DAYS . ' days')
            ->format('Y-m-d H:i:s');
    }
}
