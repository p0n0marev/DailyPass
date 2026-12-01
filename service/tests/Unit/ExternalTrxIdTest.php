<?php

namespace Tests\Unit;

use App\Support\ExternalTrxId;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class ExternalTrxIdTest extends TestCase
{
    public function test_is_deterministic_for_subscriber_and_date(): void
    {
        $a = ExternalTrxId::forDailyCharge(42, Carbon::parse('2026-03-15'));
        $b = ExternalTrxId::forDailyCharge(42, Carbon::parse('2026-03-15'));
        $c = ExternalTrxId::forDailyCharge(42, Carbon::parse('2026-03-16'));

        $this->assertSame('daily-42-2026-03-15', $a);
        $this->assertSame($a, $b);
        $this->assertNotSame($a, $c);
    }
}
