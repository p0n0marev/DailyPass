<?php

namespace Tests\Unit;

use App\Enums\PlatformStatusCode;
use PHPUnit\Framework\TestCase;

class PlatformStatusCodeTest extends TestCase
{
    public function test_retry_classification(): void
    {
        $this->assertTrue(PlatformStatusCode::InsufficientBalance->isRetryable());
        $this->assertTrue(PlatformStatusCode::RateLimit->isRetryable());
        $this->assertFalse(PlatformStatusCode::PermanentError->isRetryable());
        $this->assertFalse(PlatformStatusCode::Duplicate->isRetryable());
        $this->assertTrue(PlatformStatusCode::PermanentError->isTerminalFailure());
    }
}
