<?php

namespace App\Http\Controllers;

use App\Models\MockCharge;
use App\Models\MockSetting;
use App\Services\MockAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DebitController extends Controller
{
    public function debit(Request $request, MockAuth $auth): JsonResponse
    {
        if ($error = $auth->validate($request)) {
            return response()->json($error, 200);
        }

        $externalTrxId = (string) $request->input('externalTrxId', '');
        $subscriberId = (string) $request->input('subscriberId', '');
        $amount = (string) $request->input('amount', '');
        $currency = (string) $request->input('currency', '');

        if ($externalTrxId === '' || $subscriberId === '' || $amount === '' || $currency === '') {
            return response()->json([
                'statusCode' => 'E1308',
                'statusDetail' => 'Missing required debit fields',
            ]);
        }

        if (! preg_match('/^\d+\.\d{2}$/', $amount)) {
            return response()->json([
                'statusCode' => 'E1308',
                'statusDetail' => 'Amount must have exactly 2 decimal places',
            ]);
        }

        $result = DB::transaction(function () use ($request, $externalTrxId, $subscriberId, $amount, $currency) {
            $existing = MockCharge::query()
                ->where('external_trx_id', $externalTrxId)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->status_code === 'S1000') {
                return [
                    'duplicate' => true,
                    'payload' => [
                        'statusCode' => 'E1337',
                        'statusDetail' => 'Duplicate request',
                        'externalTrxId' => $existing->external_trx_id,
                        'internalTrxId' => $existing->internal_trx_id,
                        'referenceId' => $existing->reference_id,
                        'timeStamp' => $existing->timestamp,
                    ],
                ];
            }

            $forced = MockSetting::getValue('next_debit_status', 'S1000') ?? 'S1000';
            if (MockSetting::getValue('next_debit_sticky', '0') !== '1') {
                MockSetting::putValue('next_debit_status', 'S1000');
            }

            $timestamp = now()->toIso8601String();
            $internal = (string) Str::ulid();
            $reference = substr(preg_replace('/[^0-9]/', '', $internal) ?: $internal, -8);

            $detail = match ($forced) {
                'S1000' => 'Request was successfully processed',
                'E1326' => 'Insufficient balance',
                'E1308' => 'Permanent charging error',
                'E1318' => 'Per-second transaction limit exceeded',
                'E1337' => 'Duplicate request',
                default => 'Unknown status',
            };

            $attributes = [
                'subscriber_id' => $subscriberId,
                'amount' => $amount,
                'currency' => $currency,
                'status_code' => $forced,
                'status_detail' => $detail,
                'internal_trx_id' => $forced === 'S1000' ? $internal : null,
                'reference_id' => $forced === 'S1000' ? $reference : null,
                'timestamp' => $timestamp,
                'request_payload' => $request->except(['password']),
            ];

            if ($existing) {
                $existing->fill($attributes);
                $existing->save();
                $charge = $existing;
            } else {
                $charge = MockCharge::query()->create(array_merge($attributes, [
                    'external_trx_id' => $externalTrxId,
                ]));
            }

            $payload = [
                'statusCode' => $forced,
                'statusDetail' => $detail,
                'externalTrxId' => $externalTrxId,
                'timeStamp' => $timestamp,
            ];

            if ($forced === 'S1000') {
                $payload['internalTrxId'] = $charge->internal_trx_id;
                $payload['referenceId'] = $charge->reference_id;
            }

            return [
                'duplicate' => false,
                'payload' => $payload,
            ];
        });

        $delayMs = (int) (MockSetting::getValue('debit_delay_ms', '0') ?? '0');
        if ($delayMs > 0) {
            usleep($delayMs * 1000);
        }

        // Симуляция «оператор списал, HTTP-ответ потерян» ПОСЛЕ commit.
        if (! ($result['duplicate'] ?? false) && MockSetting::getValue('debit_drop_response', '0') === '1') {
            MockSetting::putValue('debit_drop_response', '0');
            abort(504);
        }

        return response()->json($result['payload']);
    }
}
