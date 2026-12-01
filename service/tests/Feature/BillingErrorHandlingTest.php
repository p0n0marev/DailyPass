<?php

namespace Tests\Feature;

use App\DTO\PlatformResponse;
use App\Enums\ChargeAttemptStatus;
use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use App\Services\Billing\ChargeService;
use App\Services\Platform\PlatformClient;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class BillingErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_e1326_moves_subscriber_to_grace(): void
    {
        $subscriber = $this->activeSubscriber('tel:2000000001');
        $this->bindPlatformDebit('E1326', 'Insufficient balance');

        $attempt = $this->app->make(ChargeService::class)
            ->chargeSubscriberForDate($subscriber, Carbon::parse('2026-03-15'));

        $this->assertSame(ChargeAttemptStatus::InsufficientFunds, $attempt->status);
        $this->assertSame(SubscriberStatus::Grace, $subscriber->fresh()->status);
        $this->assertSame(1, $subscriber->fresh()->grace_attempts);
    }

    public function test_repeated_e1326_suspends_after_grace_limit(): void
    {
        config(['billing.grace_max_attempts' => 2]);

        $subscriber = $this->activeSubscriber('tel:2000000002');
        $platform = Mockery::mock(PlatformClient::class);
        $platform->shouldReceive('directDebit')->twice()->andReturn(
            PlatformResponse::fromArray(['statusCode' => 'E1326', 'statusDetail' => 'Insufficient balance'])
        );
        $this->app->instance(PlatformClient::class, $platform);

        $service = $this->app->make(ChargeService::class);
        $service->chargeSubscriberForDate($subscriber, Carbon::parse('2026-03-15'));
        $service->chargeSubscriberForDate($subscriber->fresh(), Carbon::parse('2026-03-15'));

        $this->assertSame(SubscriberStatus::Suspended, $subscriber->fresh()->status);
        $this->assertSame(2, $subscriber->fresh()->grace_attempts);
    }

    public function test_e1308_suspends_immediately(): void
    {
        $subscriber = $this->activeSubscriber('tel:2000000003');
        $this->bindPlatformDebit('E1308', 'Permanent charging error');

        $attempt = $this->app->make(ChargeService::class)
            ->chargeSubscriberForDate($subscriber, Carbon::parse('2026-03-15'));

        $this->assertSame(ChargeAttemptStatus::PermanentFailure, $attempt->status);
        $this->assertSame(SubscriberStatus::Suspended, $subscriber->fresh()->status);
    }

    public function test_e1318_is_rate_limited_and_retryable(): void
    {
        $subscriber = $this->activeSubscriber('tel:2000000004');
        $this->bindPlatformDebit('E1318', 'Per-second transaction limit exceeded');

        $attempt = $this->app->make(ChargeService::class)
            ->chargeSubscriberForDate($subscriber, Carbon::parse('2026-03-15'));

        $this->assertSame(ChargeAttemptStatus::RateLimited, $attempt->status);
        $this->assertSame(SubscriberStatus::Active, $subscriber->fresh()->status);
    }

    public function test_e1337_is_treated_as_successful_charge(): void
    {
        $subscriber = $this->activeSubscriber('tel:2000000005');

        $platform = Mockery::mock(PlatformClient::class);
        $platform->shouldReceive('directDebit')->once()->andReturn(PlatformResponse::fromArray([
            'statusCode' => 'E1337',
            'statusDetail' => 'Duplicate request',
            'externalTrxId' => 'daily-'.$subscriber->id.'-2026-03-15',
            'internalTrxId' => 'INT-DUP',
            'referenceId' => 'REF-DUP',
        ]));
        $platform->shouldReceive('sendSms')->once()->andReturn(
            PlatformResponse::fromArray(['statusCode' => 'S1000', 'statusDetail' => 'OK'])
        );
        $this->app->instance(PlatformClient::class, $platform);

        $attempt = $this->app->make(ChargeService::class)
            ->chargeSubscriberForDate($subscriber, Carbon::parse('2026-03-15'));

        $this->assertSame(ChargeAttemptStatus::Success, $attempt->status);
        $this->assertSame('E1337', $attempt->platform_status_code);
        $this->assertSame('REF-DUP', $attempt->reference_id);
    }

    public function test_indeterminate_transport_keeps_same_external_trx_id_on_retry(): void
    {
        $subscriber = $this->activeSubscriber('tel:2000000006');
        $date = Carbon::parse('2026-03-15');
        $expectedTrx = 'daily-'.$subscriber->id.'-2026-03-15';

        $platform = Mockery::mock(PlatformClient::class);
        $platform->shouldReceive('directDebit')
            ->once()
            ->andReturn(PlatformResponse::transportFailure('HTTP 504'));
        $platform->shouldReceive('directDebit')
            ->once()
            ->withArgs(fn ($id, $trx) => $trx === $expectedTrx)
            ->andReturn(PlatformResponse::fromArray([
                'statusCode' => 'E1337',
                'statusDetail' => 'Duplicate request',
                'externalTrxId' => $expectedTrx,
                'internalTrxId' => 'INT-X',
                'referenceId' => 'REF-X',
            ]));
        $platform->shouldReceive('sendSms')->once()->andReturn(
            PlatformResponse::fromArray(['statusCode' => 'S1000', 'statusDetail' => 'OK'])
        );
        $this->app->instance(PlatformClient::class, $platform);

        $service = $this->app->make(ChargeService::class);
        $first = $service->chargeSubscriberForDate($subscriber, $date);
        $second = $service->chargeSubscriberForDate($subscriber->fresh(), $date);

        $this->assertSame(ChargeAttemptStatus::Indeterminate, $first->status);
        $this->assertSame(ChargeAttemptStatus::Success, $second->status);
        $this->assertSame($expectedTrx, $first->external_trx_id);
        $this->assertSame($expectedTrx, $second->external_trx_id);
        $this->assertSame($first->id, $second->id);
    }

    private function activeSubscriber(string $id): Subscriber
    {
        return Subscriber::query()->create([
            'subscriber_id' => $id,
            'status' => SubscriberStatus::Active,
            'opted_in_at' => now(),
        ]);
    }

    private function bindPlatformDebit(string $code, string $detail): void
    {
        $platform = Mockery::mock(PlatformClient::class);
        $platform->shouldReceive('directDebit')->once()->andReturn(
            PlatformResponse::fromArray(['statusCode' => $code, 'statusDetail' => $detail])
        );
        $this->app->instance(PlatformClient::class, $platform);
    }
}
