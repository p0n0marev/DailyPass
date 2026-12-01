<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'service' => 'Carrier Platform Mock',
        'health' => '/up',
        'platform' => [
            'POST /subscription/send',
            'POST /sms/send',
            'POST /caas/direct/debit',
        ],
        'control' => [
            'POST /control/next-debit',
            'POST /control/debit-behavior',
            'GET /control/charges',
            'GET /control/sms',
            'POST /control/push-webhook',
            'POST /control/simulate-mo',
            'POST /control/reset',
        ],
    ]);
});
