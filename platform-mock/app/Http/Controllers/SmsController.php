<?php

namespace App\Http\Controllers;

use App\Models\MockSmsMessage;
use App\Services\MockAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SmsController extends Controller
{
    public function send(Request $request, MockAuth $auth): JsonResponse
    {
        if ($error = $auth->validate($request)) {
            return response()->json($error, 200);
        }

        $destinations = $request->input('destinationAddresses', []);
        if (! is_array($destinations) || $destinations === []) {
            return response()->json([
                'version' => '1.0',
                'statusCode' => 'E1308',
                'statusDetail' => 'destinationAddresses required',
            ]);
        }

        $message = (string) $request->input('message', '');
        $source = (string) $request->input('sourceAddress', '');

        foreach ($destinations as $destination) {
            MockSmsMessage::query()->create([
                'direction' => 'MT',
                'source_address' => $source,
                'destination_address' => (string) $destination,
                'message' => $message,
                'payload' => $request->except(['password']),
            ]);
        }

        return response()->json([
            'version' => '1.0',
            'statusCode' => 'S1000',
            'statusDetail' => 'SUCCESS',
        ]);
    }
}
