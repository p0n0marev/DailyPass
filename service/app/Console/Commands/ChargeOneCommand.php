<?php

namespace App\Console\Commands;

use App\Models\Subscriber;
use App\Services\Billing\ChargeService;
use App\Support\Msisdn;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ChargeOneCommand extends Command
{
    protected $signature = 'billing:charge-one
        {subscriberId : tel: MSISDN or masked alias}
        {--date= : Billing date Y-m-d (default: today)}';

    protected $description = 'Charge a single subscriber for a billing date (sync)';

    public function handle(ChargeService $chargeService): int
    {
        $subscriberId = Msisdn::normalize((string) $this->argument('subscriberId'));
        $date = Carbon::parse($this->option('date') ?: now()->toDateString());

        $subscriber = Subscriber::query()
            ->where('subscriber_id', $subscriberId)
            ->first();

        if (! $subscriber) {
            $this->error('Subscriber not found');

            return self::FAILURE;
        }

        $attempt = $chargeService->chargeSubscriberForDate($subscriber, $date);

        $this->info(json_encode([
            'externalTrxId' => $attempt->external_trx_id,
            'status' => $attempt->status->value,
            'platformStatusCode' => $attempt->platform_status_code,
            'referenceId' => $attempt->reference_id,
        ], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
