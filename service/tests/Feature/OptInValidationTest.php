<?php

namespace Tests\Feature;

use App\DTO\PlatformResponse;
use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use App\Services\Platform\PlatformClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class OptInValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejects_invalid_msisdn(): void
    {
        $this->postJson('/api/subscribers', ['subscriberId' => 'not-a-phone'])
            ->assertStatus(422);
    }

    public function test_accepts_masked_alias_style_msisdn(): void
    {
        $platform = Mockery::mock(PlatformClient::class);
        $platform->shouldReceive('sendSubscription')->once()->andReturn(PlatformResponse::fromArray([
            'statusCode' => 'S1000',
            'statusDetail' => 'SUCCESS',
            'subscriptionStatus' => 'REGISTERED',
        ]));
        $platform->shouldReceive('sendSms')->once()->andReturn(
            PlatformResponse::fromArray(['statusCode' => 'S1000', 'statusDetail' => 'OK'])
        );
        $this->app->instance(PlatformClient::class, $platform);

        $this->postJson('/api/subscribers', ['subscriberId' => 'tel:9990012345'])
            ->assertCreated()
            ->assertJsonPath('subscriber.status', 'ACTIVE');
    }

    public function test_prevents_double_opt_in(): void
    {
        Subscriber::query()->create([
            'subscriber_id' => 'tel:1000000099',
            'status' => SubscriberStatus::Active,
            'opted_in_at' => now(),
        ]);

        $this->postJson('/api/subscribers', ['subscriberId' => 'tel:1000000099'])
            ->assertStatus(422);
    }
}
