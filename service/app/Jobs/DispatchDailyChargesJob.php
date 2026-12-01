<?php

namespace App\Jobs;

use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchDailyChargesJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly ?string $billingDate = null,
    ) {}

    public function handle(): void
    {
        $date = $this->billingDate
            ? Carbon::parse($this->billingDate)->toDateString()
            : now()->toDateString();

        Subscriber::query()
            ->whereIn('status', [
                SubscriberStatus::Active->value,
                SubscriberStatus::Grace->value,
            ])
            ->orderBy('id')
            ->chunkById(100, function ($subscribers) use ($date) {
                foreach ($subscribers as $subscriber) {
                    ChargeSubscriberJob::dispatch($subscriber->id, $date);
                }
            });
    }
}
