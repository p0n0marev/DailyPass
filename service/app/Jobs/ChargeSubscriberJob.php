<?php

namespace App\Jobs;

use App\Enums\ChargeAttemptStatus;
use App\Models\Subscriber;
use App\Services\Billing\ChargeService;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ChargeSubscriberJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(
        public readonly int $subscriberId,
        public readonly string $billingDate,
    ) {}

    public function uniqueId(): string
    {
        return 'charge-'.$this->subscriberId.'-'.$this->billingDate;
    }

    public function uniqueFor(): int
    {
        return 3600;
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        $base = (int) config('billing.e1318_base_delay_seconds', 2);

        return [$base, $base * 2, $base * 4, $base * 8];
    }

    public function handle(ChargeService $chargeService): void
    {
        $subscriber = Subscriber::query()->find($this->subscriberId);

        if (! $subscriber) {
            return;
        }

        $attempt = $chargeService->chargeSubscriberForDate(
            $subscriber,
            Carbon::parse($this->billingDate)
        );

        if ($attempt->status === ChargeAttemptStatus::RateLimited
            && $attempt->attempt_number < config('billing.e1318_max_attempts')
        ) {
            $this->release($this->backoff()[min($attempt->attempt_number - 1, 3)]);

            return;
        }

        if ($attempt->status === ChargeAttemptStatus::Indeterminate
            && $this->attempts() < $this->tries
        ) {
            Log::info('Releasing job for indeterminate debit retry', [
                'subscriber_id' => $subscriber->subscriber_id,
                'external_trx_id' => $attempt->external_trx_id,
            ]);
            $this->release($this->backoff()[min($this->attempts() - 1, 3)]);
        }
    }
}
