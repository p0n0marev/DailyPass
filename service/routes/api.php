<?php

use App\Http\Controllers\Api\ChargeController;
use App\Http\Controllers\Api\MoSmsController;
use App\Http\Controllers\Api\SubscriberController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/subscribers', [SubscriberController::class, 'store']);
Route::get('/subscribers/status', [SubscriberController::class, 'show']);
Route::get('/subscribers/payments', [SubscriberController::class, 'payments']);

Route::post('/webhooks/subscription', [WebhookController::class, 'subscriptionNotification']);
Route::post('/mo/sms', [MoSmsController::class, 'receive']);

Route::post('/billing/run-daily', [ChargeController::class, 'runDaily']);
Route::post('/billing/charge', [ChargeController::class, 'runOne']);
