<?php

return [
    'daily_amount' => env('BILLING_DAILY_AMOUNT', '5.00'),
    'currency' => env('BILLING_CURRENCY', 'XTS'),
    'grace_max_attempts' => (int) env('BILLING_GRACE_MAX_ATTEMPTS', 3),
    'e1318_max_attempts' => (int) env('BILLING_E1318_MAX_ATTEMPTS', 5),
    'e1318_base_delay_seconds' => (int) env('BILLING_E1318_BASE_DELAY_SECONDS', 2),
    'payment_instrument' => env('BILLING_PAYMENT_INSTRUMENT', 'Mobile Account'),
];
