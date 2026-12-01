<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Subscription\OptOutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class MoSmsController extends Controller
{
    public function receive(Request $request, OptOutService $optOutService): JsonResponse
    {
        $message = trim((string) $request->input('message', ''));
        $source = (string) $request->input('sourceAddress', '');

        if (strcasecmp($message, 'STOP') === 0 && $source !== '') {
            try {
                $optOutService->stop($source);
            } catch (Throwable $e) {
                Log::warning('STOP processing completed with warning', [
                    'sourceAddress' => $source,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return response()->json([
            'statusCode' => 'S1000',
            'statusDetail' => 'Success',
        ]);
    }
}
