<?php

namespace App\Enums;

enum PlatformStatusCode: string
{
    case Success = 'S1000';
    case PermanentError = 'E1308';
    case RateLimit = 'E1318';
    case InsufficientBalance = 'E1326';
    case Duplicate = 'E1337';

    public function isRetryable(): bool
    {
        return match ($this) {
            self::InsufficientBalance, self::RateLimit => true,
            default => false,
        };
    }

    public function isTerminalFailure(): bool
    {
        return $this === self::PermanentError;
    }
}
