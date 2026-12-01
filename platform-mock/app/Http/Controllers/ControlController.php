<?php

namespace App\Http\Controllers;

use App\Models\MockCharge;
use App\Models\MockSetting;
use App\Models\MockSmsMessage;
use App\Models\MockSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class ControlController extends Controller
{
    public function setNextDebit(Request $request): JsonResponse
    {
        $status = (string) $request->input('statusCode', 'S1000');
        $allowed = ['S1000', 'E1326', 'E1308', 'E1318', 'E1337'];

        if (! in_array($status, $allowed, true)) {
            return response()->json([
                'statusCode' => 'E400',
                'statusDetail' => 'Unsupported statusCode',
            ], 422);
        }

        MockSetting::putValue('next_debit_status', $status);
        MockSetting::putValue(
            'next_debit_sticky',
            $request->boolean('sticky') ? '1' : '0'
        );

        return response()->json([
            'statusCode' => 'S1000',
            'statusDetail' => 'Next debit status configured',
            'nextStatusCode' => $status,
            'sticky' => $request->boolean('sticky'),
        ]);
    }

    public function setDebitBehavior(Request $request): JsonResponse
    {
        if ($request->has('delayMs')) {
            MockSetting::putValue('debit_delay_ms', (string) (int) $request->input('delayMs'));
        }

        if ($request->has('dropResponse')) {
            MockSetting::putValue(
                'debit_drop_response',
                $request->boolean('dropResponse') ? '1' : '0'
            );
        }

        return response()->json([
            'statusCode' => 'S1000',
            'statusDetail' => 'Debit behavior updated',
            'delayMs' => (int) (MockSetting::getValue('debit_delay_ms', '0') ?? '0'),
            'dropResponse' => MockSetting::getValue('debit_drop_response', '0') === '1',
        ]);
    }

    public function charges(): JsonResponse
    {
        $charges = MockCharge::query()->orderByDesc('id')->get()->map(fn (MockCharge $c) => [
            'externalTrxId' => $c->external_trx_id,
            'subscriberId' => $c->subscriber_id,
            'amount' => $c->amount,
            'currency' => $c->currency,
            'statusCode' => $c->status_code,
            'referenceId' => $c->reference_id,
            'internalTrxId' => $c->internal_trx_id,
            'timeStamp' => $c->timestamp,
            'createdAt' => $c->created_at?->toIso8601String(),
        ]);

        return response()->json([
            'statusCode' => 'S1000',
            'charges' => $charges,
        ]);
    }

    public function sms(): JsonResponse
    {
        $messages = MockSmsMessage::query()->orderByDesc('id')->get()->map(fn (MockSmsMessage $m) => [
            'direction' => $m->direction,
            'sourceAddress' => $m->source_address,
            'destinationAddress' => $m->destination_address,
            'message' => $m->message,
            'createdAt' => $m->created_at?->toIso8601String(),
        ]);

        return response()->json([
            'statusCode' => 'S1000',
            'messages' => $messages,
        ]);
    }

    public function subscriptions(): JsonResponse
    {
        return response()->json([
            'statusCode' => 'S1000',
            'subscriptions' => MockSubscription::query()->orderByDesc('id')->get(),
        ]);
    }

    public function pushWebhook(Request $request): JsonResponse
    {
        $payload = [
            'applicationId' => env('PLATFORM_APPLICATION_ID', 'APP_000123'),
            'subscriberId' => (string) $request->input('subscriberId'),
            'frequency' => (string) $request->input('frequency', 'DAILY'),
            'status' => strtoupper((string) $request->input('status', 'REGISTERED')),
            'version' => '1.0',
            'timeStamp' => (string) $request->input('timeStamp', now()->toIso8601String()),
        ];

        $base = rtrim((string) env('SERVICE_WEBHOOK_BASE_URL', 'http://service:8080'), '/');

        try {
            $response = Http::acceptJson()->asJson()->timeout(15)->post($base.'/api/webhooks/subscription', $payload);

            return response()->json([
                'statusCode' => 'S1000',
                'statusDetail' => 'Webhook forwarded',
                'request' => $payload,
                'serviceHttpStatus' => $response->status(),
                'serviceBody' => $response->json(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'statusCode' => 'E500',
                'statusDetail' => 'Failed to reach service webhook: '.$e->getMessage(),
                'request' => $payload,
            ], 502);
        }
    }

    public function simulateMoStop(Request $request): JsonResponse
    {
        $subscriberId = (string) $request->input('subscriberId');
        $message = (string) $request->input('message', 'STOP');

        MockSmsMessage::query()->create([
            'direction' => 'MO',
            'source_address' => $subscriberId,
            'destination_address' => 'tel:7788',
            'message' => $message,
            'payload' => $request->all(),
        ]);

        $payload = [
            'applicationId' => env('PLATFORM_APPLICATION_ID', 'APP_000123'),
            'sourceAddress' => $subscriberId,
            'message' => $message,
            'encoding' => '0',
            'version' => '1.0',
        ];

        $base = rtrim((string) env('SERVICE_WEBHOOK_BASE_URL', 'http://service:8080'), '/');

        try {
            $response = Http::acceptJson()->asJson()->timeout(15)->post($base.'/api/mo/sms', $payload);

            return response()->json([
                'statusCode' => 'S1000',
                'statusDetail' => 'MO SMS forwarded',
                'request' => $payload,
                'serviceHttpStatus' => $response->status(),
                'serviceBody' => $response->json(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'statusCode' => 'E500',
                'statusDetail' => 'Failed to reach service MO endpoint: '.$e->getMessage(),
                'request' => $payload,
            ], 502);
        }
    }

    public function reset(): JsonResponse
    {
        MockCharge::query()->delete();
        MockSmsMessage::query()->delete();
        MockSubscription::query()->delete();
        MockSetting::query()->delete();

        return response()->json([
            'statusCode' => 'S1000',
            'statusDetail' => 'Mock state cleared',
        ]);
    }
}
