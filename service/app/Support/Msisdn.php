<?php

namespace App\Support;

use InvalidArgumentException;

final class Msisdn
{
    /**
     * Принимает tel:+digits или tel:digits. Не пытается вытащить реальный
     * номер из masked alias — только проверяет форму с префиксом tel:.
     */
    public static function normalize(string $value): string
    {
        $value = trim($value);

        if (! preg_match('/^tel:\+?\d{5,20}$/', $value)) {
            throw new InvalidArgumentException(
                'MSISDN must match tel:+digits or tel:digits (5-20 digits).'
            );
        }

        return $value;
    }
}
