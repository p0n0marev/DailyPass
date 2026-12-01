<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'service' => 'Daily Pass Subscription Service',
        'health' => '/up',
        'api' => [
            'POST /api/subscribers',
            'GET /api/subscribers/{subscriberId}',
            'GET /api/subscribers/{subscriberId}/payments',
            'POST /api/webhooks/subscription',
            'POST /api/mo/sms',
            'POST /api/billing/run-daily',
            'POST /api/billing/charge',
        ],
    ]);
});
