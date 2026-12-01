<?php

namespace App\Services\Subscription;

use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use App\Services\Platform\PlatformClient;
use App\Support\Msisdn;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OptInService
{
    public function __construct(
        private readonly PlatformClient $platform,
    ) {}

    public function register(string $rawSubscriberId): Subscriber
    {
        $subscriberId = Msisdn::normalize($rawSubscriberId);

        return DB::transaction(function () use ($subscriberId) {
            $existing = Subscriber::query()
                ->where('subscriber_id', $subscriberId)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->status === SubscriberStatus::Active) {
                throw ValidationException::withMessages([
                    'subscriberId' => ['Subscriber is already active.'],
                ]);
            }

            if ($existing && $existing->status === SubscriberStatus::Grace) {
                throw ValidationException::withMessages([
                    'subscriberId' => ['Subscriber already has an active subscription in grace.'],
                ]);
            }

            $response = $this->platform->sendSubscription($subscriberId, '1');

            if (! $response->isSuccess()) {
                throw new RuntimeException(
                    'Platform opt-in failed: '.($response->statusCode ?: $response->errorMessage)
                );
            }

            $subscriber = $existing ?? new Subscriber(['subscriber_id' => $subscriberId]);
            $subscriber->fill([
                'status' => SubscriberStatus::Active,
                'grace_attempts' => 0,
                'opted_in_at' => now(),
                'opted_out_at' => null,
                'suspended_at' => null,
                'last_error_code' => null,
                'last_error_detail' => null,
            ]);
            $subscriber->save();

            $this->platform->sendSms(
                $subscriberId,
                'Welcome to Daily Pass. You will be charged '
                .config('billing.daily_amount').' '
                .config('billing.currency')
                .' per day. Reply STOP to cancel.'
            );

            return $subscriber->fresh();
        });
    }
}
