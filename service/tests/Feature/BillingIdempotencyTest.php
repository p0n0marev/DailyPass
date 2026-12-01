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
use Mockery;
use Tests\TestCase;

class BillingIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_rerunning_daily_charge_does_not_double_charge(): void
    {
        $subscriber = Subscriber::query()->create([
            'subscriber_id' => 'tel:1000000001',
            'status' => SubscriberStatus::Active,
            'opted_in_at' => now(),
        ]);

        $platform = Mockery::mock(PlatformClient::class);
        $platform->shouldReceive('directDebit')
            ->once()
            ->andReturn(PlatformResponse::fromArray([
                'statusCode' => 'S1000',
                'statusDetail' => 'OK',
                'externalTrxId' => 'daily-'.$subscriber->id.'-'.now()->toDateString(),
                'internalTrxId' => 'INT1',
                'referenceId' => 'REF1',
            ]));
        $platform->shouldReceive('sendSms')->once()->andReturn(PlatformResponse::fromArray([
            'statusCode' => 'S1000',
            'statusDetail' => 'OK',
        ]));

        $this->app->instance(PlatformClient::class, $platform);

        /** @var ChargeService $service */
        $service = $this->app->make(ChargeService::class);
        $date = Carbon::parse('2026-03-15');

        $first = $service->chargeSubscriberForDate($subscriber, $date);
        $second = $service->chargeSubscriberForDate($subscriber->fresh(), $date);

        $this->assertSame(ChargeAttemptStatus::Success, $first->status);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, ChargeAttempt::query()->where('status', ChargeAttemptStatus::Success)->count());
        $this->assertSame('REF1', $second->reference_id);
    }

    public function test_external_trx_id_is_deterministic(): void
    {
        $subscriber = Subscriber::query()->create([
            'subscriber_id' => 'tel:1000000002',
            'status' => SubscriberStatus::Active,
            'opted_in_at' => now(),
        ]);

        $platform = Mockery::mock(PlatformClient::class);
        $platform->shouldReceive('directDebit')
            ->once()
            ->withArgs(function (string $msisdn, string $externalTrxId) use ($subscriber) {
                return $msisdn === 'tel:1000000002'
                    && $externalTrxId === 'daily-'.$subscriber->id.'-2026-03-15';
            })
            ->andReturn(PlatformResponse::fromArray([
                'statusCode' => 'S1000',
                'statusDetail' => 'OK',
                'referenceId' => 'R2',
                'internalTrxId' => 'I2',
            ]));
        $platform->shouldReceive('sendSms')->once()->andReturn(
            PlatformResponse::fromArray(['statusCode' => 'S1000', 'statusDetail' => 'OK'])
        );

        $this->app->instance(PlatformClient::class, $platform);

        $this->app->make(ChargeService::class)
            ->chargeSubscriberForDate($subscriber, Carbon::parse('2026-03-15'));

        $this->assertDatabaseHas('charge_attempts', [
            'external_trx_id' => 'daily-'.$subscriber->id.'-2026-03-15',
            'status' => ChargeAttemptStatus::Success->value,
        ]);
    }
}
