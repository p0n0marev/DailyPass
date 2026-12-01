<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Детерминированный ключ идемпотентности одного логического дневного списания.
 *
 * Один и тот же подписчик + billing day всегда дают один externalTrxId,
 * поэтому ретраи / рестарты / дубликаты job не создают второй ключ списания.
 */
final class ExternalTrxId
{
    public static function forDailyCharge(int $subscriberPk, CarbonInterface $billingDate): string
    {
        return sprintf(
            'daily-%d-%s',
            $subscriberPk,
            $billingDate->toDateString()
        );
    }
}
