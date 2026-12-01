<?php

namespace Tests\Feature;

use App\Enums\ChargeAttemptStatus;
use App\Enums\SubscriberStatus;
use App\Models\ChargeAttempt;
use App\Models\Subscriber;
use App\Services\Billing\ChargeService;
use App\Services\Platform\PlatformClient;
use App\DTO\PlatformResponse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class ConcurrentChargeTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_unique_index_allows_only_one_success_per_day_on_pgsql(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires PostgreSQL partial unique index');
        }

        $subscriber = Subscriber::query()->create([
            'subscriber_id' => 'tel:4000000001',
            'status' => SubscriberStatus::Active,
            'opted_in_at' => now(),
        ]);

        ChargeAttempt::query()->create([
            'subscriber_id' => $subscriber->id,
            'billing_date' => '2026-03-15',
            'external_trx_id' => 'daily-'.$subscriber->id.'-2026-03-15',
            'amount' => '5.00',
            'currency' => 'XTS',
            'status' => ChargeAttemptStatus::Success,
            'reference_id' => 'REF-A',
            'attempt_number' => 1,
            'charged_at' => now(),
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        ChargeAttempt::query()->create([
            'subscriber_id' => $subscriber->id,
            'billing_date' => '2026-03-15',
            'external_trx_id' => 'daily-'.$subscriber->id.'-2026-03-15-other',
            'amount' => '5.00',
            'currency' => 'XTS',
            'status' => ChargeAttemptStatus::Success,
            'reference_id' => 'REF-B',
            'attempt_number' => 1,
            'charged_at' => now(),
        ]);
    }

    public function test_two_sequential_workers_still_charge_once(): void
    {
        $subscriber = Subscriber::query()->create([
            'subscriber_id' => 'tel:4000000002',
            'status' => SubscriberStatus::Active,
            'opted_in_at' => now(),
        ]);

        $platform = Mockery::mock(PlatformClient::class);
        $platform->shouldReceive('directDebit')->once()->andReturn(PlatformResponse::fromArray([
            'statusCode' => 'S1000',
            'statusDetail' => 'OK',
            'internalTrxId' => 'INT-C',
            'referenceId' => 'REF-C',
        ]));
        $platform->shouldReceive('sendSms')->once()->andReturn(
            PlatformResponse::fromArray(['statusCode' => 'S1000', 'statusDetail' => 'OK'])
        );
        $this->app->instance(PlatformClient::class, $platform);

        $service = $this->app->make(ChargeService::class);
        $date = Carbon::parse('2026-03-15');

        $a = $service->chargeSubscriberForDate($subscriber, $date);
        $b = $service->chargeSubscriberForDate($subscriber->fresh(), $date);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, ChargeAttempt::query()->where('status', 'SUCCESS')->count());
    }

    public function test_state_survives_rehydrate_after_restart_simulation(): void
    {
        $subscriber = Subscriber::query()->create([
            'subscriber_id' => 'tel:4000000003',
            'status' => SubscriberStatus::Active,
            'opted_in_at' => now(),
        ]);

        $platform = Mockery::mock(PlatformClient::class);
        $platform->shouldReceive('directDebit')->once()->andReturn(PlatformResponse::fromArray([
            'statusCode' => 'S1000',
            'statusDetail' => 'OK',
            'internalTrxId' => 'INT-R',
            'referenceId' => 'REF-R',
        ]));
        $platform->shouldReceive('sendSms')->once()->andReturn(
            PlatformResponse::fromArray(['statusCode' => 'S1000', 'statusDetail' => 'OK'])
        );
        $this->app->instance(PlatformClient::class, $platform);

        $this->app->make(ChargeService::class)
            ->chargeSubscriberForDate($subscriber, Carbon::parse('2026-03-15'));

        // Симуляция рестарта процесса: новый binding контейнера, модели из БД.
        $this->app->forgetInstance(ChargeService::class);
        $this->app->forgetInstance(PlatformClient::class);

        $platform2 = Mockery::mock(PlatformClient::class);
        $platform2->shouldReceive('directDebit')->never();
        $this->app->instance(PlatformClient::class, $platform2);

        $reloaded = Subscriber::query()->findOrFail($subscriber->id);
        $again = $this->app->make(ChargeService::class)
            ->chargeSubscriberForDate($reloaded, Carbon::parse('2026-03-15'));

        $this->assertSame(ChargeAttemptStatus::Success, $again->status);
        $this->assertSame('REF-R', $again->reference_id);
        $this->assertSame(1, ChargeAttempt::query()->count());
    }
}
