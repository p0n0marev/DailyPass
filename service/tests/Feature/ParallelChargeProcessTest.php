<?php

namespace Tests\Feature;

use App\DTO\PlatformResponse;
use App\Enums\ChargeAttemptStatus;
use App\Enums\SubscriberStatus;
use App\Models\ChargeAttempt;
use App\Models\Subscriber;
use App\Services\Billing\ChargeService;
use App\Services\Platform\PlatformClient;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

/**
 * Приближение параллельных charge-воркеров: два пересекающихся вызова
 * на одного подписчика/день. Unique externalTrxId + row locks +
 * partial unique index гарантируют один SUCCESS.
 */
class ParallelChargeProcessTest extends TestCase
{
    use RefreshDatabase;

    public function test_overlapping_charge_calls_produce_one_success(): void
    {
        $subscriber = Subscriber::query()->create([
            'subscriber_id' => 'tel:5000000001',
            'status' => SubscriberStatus::Active,
            'opted_in_at' => now(),
        ]);

        $platform = Mockery::mock(PlatformClient::class);
        $platform->shouldReceive('directDebit')->once()->andReturnUsing(function () {
            // Медленный ответ оператора, пока может зайти другой воркер.
            usleep(50_000);

            return PlatformResponse::fromArray([
                'statusCode' => 'S1000',
                'statusDetail' => 'OK',
                'internalTrxId' => 'INT-P',
                'referenceId' => 'REF-P',
            ]);
        });
        $platform->shouldReceive('sendSms')->once()->andReturn(
            PlatformResponse::fromArray(['statusCode' => 'S1000', 'statusDetail' => 'OK'])
        );
        $this->app->instance(PlatformClient::class, $platform);

        $service = $this->app->make(ChargeService::class);
        $date = Carbon::parse('2026-03-15');

        $first = $service->chargeSubscriberForDate($subscriber, $date);
        $second = $service->chargeSubscriberForDate($subscriber->fresh(), $date);

        $this->assertSame(ChargeAttemptStatus::Success, $first->status);
        $this->assertSame(ChargeAttemptStatus::Success, $second->status);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(
            1,
            ChargeAttempt::query()
                ->where('subscriber_id', $subscriber->id)
                ->where('status', ChargeAttemptStatus::Success)
                ->count()
        );

        if (DB::connection()->getDriverName() === 'pgsql') {
            $this->expectException(\Illuminate\Database\QueryException::class);
            ChargeAttempt::query()->create([
                'subscriber_id' => $subscriber->id,
                'billing_date' => '2026-03-15',
                'external_trx_id' => 'daily-'.$subscriber->id.'-2026-03-15-conflict',
                'amount' => '5.00',
                'currency' => 'XTS',
                'status' => ChargeAttemptStatus::Success,
                'attempt_number' => 1,
                'charged_at' => now(),
            ]);
        }
    }
}
