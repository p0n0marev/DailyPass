<?php

namespace Tests\Feature;

use App\DTO\PlatformResponse;
use App\Enums\ChargeAttemptStatus;
use App\Enums\SubscriberStatus;
use App\Jobs\CompleteOptOutJob;
use App\Models\ChargeAttempt;
use App\Models\Subscriber;
use App\Models\WebhookEvent;
use App\Services\Billing\ChargeService;
use App\Services\Platform\PlatformClient;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class WebhookAndOptOutTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_webhook_is_idempotent(): void
    {
        $payload = [
            'applicationId' => 'APP_000123',
            'subscriberId' => 'tel:3000000001',
            'frequency' => 'DAILY',
            'status' => 'REGISTERED',
            'version' => '1.0',
            'timeStamp' => '2026-03-15T10:00:00+00:00',
        ];

        $this->postJson('/api/webhooks/subscription', $payload)
            ->assertOk()
            ->assertJson(['statusCode' => 'S1000']);

        $this->postJson('/api/webhooks/subscription', $payload)
            ->assertOk()
            ->assertJson(['statusCode' => 'S1000']);

        $this->assertSame(1, WebhookEvent::query()->count());
        $this->assertSame(1, Subscriber::query()->where('subscriber_id', 'tel:3000000001')->count());
        $this->assertSame(SubscriberStatus::Active, Subscriber::query()->first()->status);
    }

    public function test_stop_then_charge_skips_subscriber(): void
    {
        Queue::fake();

        $subscriber = Subscriber::query()->create([
            'subscriber_id' => 'tel:3000000002',
            'status' => SubscriberStatus::Active,
            'opted_in_at' => now(),
        ]);

        $platform = Mockery::mock(PlatformClient::class);
        $platform->shouldReceive('directDebit')->never();
        $this->app->instance(PlatformClient::class, $platform);

        $this->postJson('/api/mo/sms', [
            'applicationId' => 'APP_000123',
            'sourceAddress' => 'tel:3000000002',
            'message' => 'STOP',
            'encoding' => '0',
            'version' => '1.0',
        ])->assertOk();

        Queue::assertPushed(CompleteOptOutJob::class, function (CompleteOptOutJob $job) {
            return $job->subscriberId === 'tel:3000000002';
        });

        $this->assertSame(SubscriberStatus::Inactive, $subscriber->fresh()->status);

        $attempt = $this->app->make(ChargeService::class)
            ->chargeSubscriberForDate($subscriber->fresh(), Carbon::parse('2026-03-15'));

        $this->assertSame(ChargeAttemptStatus::Skipped, $attempt->status);
        $this->assertSame(
            0,
            ChargeAttempt::query()
                ->where('subscriber_id', $subscriber->id)
                ->where('status', ChargeAttemptStatus::Success)
                ->count()
        );
    }

    public function test_complete_opt_out_job_notifies_platform(): void
    {
        $platform = Mockery::mock(PlatformClient::class);
        $platform->shouldReceive('sendSubscription')
            ->once()
            ->with('tel:3000000004', '0')
            ->andReturn(PlatformResponse::fromArray([
                'statusCode' => 'S1000',
                'statusDetail' => 'SUCCESS',
                'subscriptionStatus' => 'UNREGISTERED',
            ]));
        $platform->shouldReceive('sendSms')->once()->andReturn(
            PlatformResponse::fromArray(['statusCode' => 'S1000', 'statusDetail' => 'OK'])
        );
        $this->app->instance(PlatformClient::class, $platform);

        (new CompleteOptOutJob('tel:3000000004'))->handle($platform);
    }

    public function test_unregister_webhook_marks_inactive(): void
    {
        Subscriber::query()->create([
            'subscriber_id' => 'tel:3000000003',
            'status' => SubscriberStatus::Active,
            'opted_in_at' => now(),
        ]);

        $this->postJson('/api/webhooks/subscription', [
            'applicationId' => 'APP_000123',
            'subscriberId' => 'tel:3000000003',
            'frequency' => 'DAILY',
            'status' => 'UNREGISTERED',
            'version' => '1.0',
            'timeStamp' => '2026-03-15T11:00:00+00:00',
        ])->assertOk();

        $this->assertSame(
            SubscriberStatus::Inactive,
            Subscriber::query()->where('subscriber_id', 'tel:3000000003')->first()->status
        );
    }
}
