<?php

namespace App\Http\Controllers;

use App\Models\MockSubscription;
use App\Services\MockAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function send(Request $request, MockAuth $auth): JsonResponse
    {
        if ($error = $auth->validate($request)) {
            return response()->json($error, 200);
        }

        $action = (string) $request->input('action');
        $subscriberId = (string) $request->input('subscriberId');

        if (! in_array($action, ['0', '1'], true) || $subscriberId === '') {
            return response()->json([
                'version' => '1.0',
                'requestId' => (string) now()->getTimestampMs(),
                'statusCode' => 'E1308',
                'statusDetail' => 'Invalid subscription request',
            ]);
        }

        $status = $action === '1' ? 'REGISTERED' : 'UNREGISTERED';

        MockSubscription::query()->updateOrCreate(
            ['subscriber_id' => $subscriberId],
            ['status' => $status]
        );

        return response()->json([
            'version' => '1.0',
            'requestId' => (string) now()->getTimestampMs(),
            'statusCode' => 'S1000',
            'statusDetail' => 'SUCCESS',
            'subscriptionStatus' => $status,
        ]);
    }
}
