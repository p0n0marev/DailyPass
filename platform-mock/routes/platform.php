<?php

use App\Http\Controllers\ControlController;
use App\Http\Controllers\DebitController;
use App\Http\Controllers\SmsController;
use App\Http\Controllers\SubscriptionController;
use Illuminate\Support\Facades\Route;

Route::post('/subscription/send', [SubscriptionController::class, 'send']);
Route::post('/sms/send', [SmsController::class, 'send']);
Route::post('/caas/direct/debit', [DebitController::class, 'debit']);

Route::post('/control/next-debit', [ControlController::class, 'setNextDebit']);
Route::post('/control/debit-behavior', [ControlController::class, 'setDebitBehavior']);
Route::get('/control/charges', [ControlController::class, 'charges']);
Route::get('/control/sms', [ControlController::class, 'sms']);
Route::get('/control/subscriptions', [ControlController::class, 'subscriptions']);
Route::post('/control/push-webhook', [ControlController::class, 'pushWebhook']);
Route::post('/control/simulate-mo', [ControlController::class, 'simulateMoStop']);
Route::post('/control/reset', [ControlController::class, 'reset']);
