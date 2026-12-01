<?php

namespace App\Http\Controllers\Api;

use App\Enums\SubscriberStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ChargeSubscriberJob;
use App\Jobs\DispatchDailyChargesJob;
use App\Models\Subscriber;
use App\Services\Billing\ChargeService;
use App\Support\Msisdn;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class ChargeController extends Controller
{
    public function runDaily(Request $request, ChargeService $chargeService): JsonResponse
    {
        $date = Carbon::parse($request->input('billingDate', now()->toDateString()));

        if ($request->boolean('sync', true)) {
            $results = [];

            Subscriber::query()
                ->whereIn('status', [
                    SubscriberStatus::Active->value,
                    SubscriberStatus::Grace->value,
                ])
                ->orderBy('id')
                ->each(function (Subscriber $subscriber) use ($chargeService, $date, &$results) {
                    $attempt = $chargeService->chargeSubscriberForDate($subscriber, $date);
                    $results[] = [
                        'subscriberId' => $subscriber->subscriber_id,
                        'externalTrxId' => $attempt->external_trx_id,
                        'status' => $attempt->status->value,
                        'platformStatusCode' => $attempt->platform_status_code,
                        'referenceId' => $attempt->reference_id,
                    ];
                });

            return response()->json([
                'statusCode' => 'S1000',
                'statusDetail' => 'Daily charges processed synchronously',
                'billingDate' => $date->toDateString(),
                'results' => $results,
            ]);
        }

        DispatchDailyChargesJob::dispatch($date->toDateString());

        return response()->json([
            'statusCode' => 'S1000',
            'statusDetail' => 'Daily charges dispatched to queue',
            'billingDate' => $date->toDateString(),
        ]);
    }

    public function runOne(Request $request, ChargeService $chargeService): JsonResponse
    {
        try {
            $subscriberId = Msisdn::normalize((string) $request->input('subscriberId'));
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'statusCode' => 'E400',
                'statusDetail' => $e->getMessage(),
            ], 422);
        }

        $date = Carbon::parse($request->input('billingDate', now()->toDateString()));

        $subscriber = Subscriber::query()
            ->where('subscriber_id', $subscriberId)
            ->first();

        if (! $subscriber) {
            return response()->json([
                'statusCode' => 'E404',
                'statusDetail' => 'Subscriber not found',
            ], 404);
        }

        $sync = $request->boolean('sync', true);

        if ($sync) {
            $attempt = $chargeService->chargeSubscriberForDate($subscriber, $date);

            return response()->json([
                'statusCode' => 'S1000',
                'statusDetail' => 'Charge processed',
                'charge' => [
                    'externalTrxId' => $attempt->external_trx_id,
                    'status' => $attempt->status->value,
                    'platformStatusCode' => $attempt->platform_status_code,
                    'referenceId' => $attempt->reference_id,
                    'billingDate' => $attempt->billing_date->toDateString(),
                ],
            ]);
        }

        ChargeSubscriberJob::dispatch($subscriber->id, $date->toDateString());

        return response()->json([
            'statusCode' => 'S1000',
            'statusDetail' => 'Charge job queued',
            'billingDate' => $date->toDateString(),
        ]);
    }
}
