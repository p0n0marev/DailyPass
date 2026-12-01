<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OptInRequest;
use App\Models\ChargeAttempt;
use App\Models\Subscriber;
use App\Services\Subscription\OptInService;
use App\Support\Msisdn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class SubscriberController extends Controller
{
    public function store(OptInRequest $request, OptInService $optInService): JsonResponse
    {
        $subscriber = $optInService->register($request->string('subscriberId')->toString());

        return response()->json([
            'statusCode' => 'S1000',
            'statusDetail' => 'SUCCESS',
            'subscriber' => $this->serializeSubscriber($subscriber),
        ], 201);
    }

    public function show(Request $request): JsonResponse
    {
        try {
            $normalized = Msisdn::normalize((string) $request->query('subscriberId', ''));
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'statusCode' => 'E400',
                'statusDetail' => $e->getMessage(),
            ], 422);
        }

        $subscriber = Subscriber::query()
            ->where('subscriber_id', $normalized)
            ->first();

        if (! $subscriber) {
            return response()->json([
                'statusCode' => 'E404',
                'statusDetail' => 'Subscriber not found',
            ], 404);
        }

        return response()->json([
            'statusCode' => 'S1000',
            'statusDetail' => 'SUCCESS',
            'subscriber' => $this->serializeSubscriber($subscriber),
        ]);
    }

    public function payments(Request $request): JsonResponse
    {
        try {
            $normalized = Msisdn::normalize((string) $request->query('subscriberId', ''));
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'statusCode' => 'E400',
                'statusDetail' => $e->getMessage(),
            ], 422);
        }

        $subscriber = Subscriber::query()
            ->where('subscriber_id', $normalized)
            ->first();

        if (! $subscriber) {
            return response()->json([
                'statusCode' => 'E404',
                'statusDetail' => 'Subscriber not found',
            ], 404);
        }

        $payments = ChargeAttempt::query()
            ->where('subscriber_id', $subscriber->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (ChargeAttempt $attempt) => [
                'billingDate' => $attempt->billing_date->toDateString(),
                'externalTrxId' => $attempt->external_trx_id,
                'amount' => (string) $attempt->amount,
                'currency' => $attempt->currency,
                'status' => $attempt->status->value,
                'platformStatusCode' => $attempt->platform_status_code,
                'referenceId' => $attempt->reference_id,
                'internalTrxId' => $attempt->internal_trx_id,
                'attemptNumber' => $attempt->attempt_number,
                'chargedAt' => optional($attempt->charged_at)?->toIso8601String(),
            ]);

        return response()->json([
            'statusCode' => 'S1000',
            'statusDetail' => 'SUCCESS',
            'subscriberId' => $subscriber->subscriber_id,
            'payments' => $payments,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSubscriber(Subscriber $subscriber): array
    {
        return [
            'subscriberId' => $subscriber->subscriber_id,
            'status' => $subscriber->status->value,
            'graceAttempts' => $subscriber->grace_attempts,
            'optedInAt' => optional($subscriber->opted_in_at)?->toIso8601String(),
            'optedOutAt' => optional($subscriber->opted_out_at)?->toIso8601String(),
            'suspendedAt' => optional($subscriber->suspended_at)?->toIso8601String(),
            'lastErrorCode' => $subscriber->last_error_code,
            'lastErrorDetail' => $subscriber->last_error_detail,
        ];
    }
}
