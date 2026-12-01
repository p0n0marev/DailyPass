<?php

return [
    'base_url' => rtrim(env('PLATFORM_BASE_URL', 'http://platform-mock:8081'), '/'),
    'application_id' => env('PLATFORM_APPLICATION_ID'),
    'password' => env('PLATFORM_PASSWORD'),
    'source_address' => env('PLATFORM_SOURCE_ADDRESS', 'tel:7788'),
    'version' => '1.0',
    'timeout_seconds' => (int) env('PLATFORM_TIMEOUT_SECONDS', 10),
    'connect_timeout_seconds' => (int) env('PLATFORM_CONNECT_TIMEOUT_SECONDS', 5),
];
