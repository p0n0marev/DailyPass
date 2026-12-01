<?php

namespace App\Jobs;

use App\Services\Platform\PlatformClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class CompleteOptOutJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $subscriberId,
    ) {}

    public function handle(PlatformClient $platform): void
    {
        $response = $platform->sendSubscription($this->subscriberId, '0');

        if (! $response->isSuccess() && ! $response->isDuplicate() && $response->transportSucceeded) {
            Log::warning('Platform opt-out returned non-success', [
                'subscriber_id' => $this->subscriberId,
                'status_code' => $response->statusCode,
            ]);
        }

        $platform->sendSms(
            $this->subscriberId,
            'You have been unsubscribed from Daily Pass. Goodbye.'
        );
    }
}
