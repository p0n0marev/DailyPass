<?php

namespace App\Services\Subscription;

use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;

class WebhookService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload): void
    {
        $subscriberId = (string) ($payload['subscriberId'] ?? '');
        $status = strtoupper((string) ($payload['status'] ?? ''));
        $timestamp = (string) ($payload['timeStamp'] ?? $payload['timestamp'] ?? '');
        $frequency = isset($payload['frequency']) ? (string) $payload['frequency'] : null;

        $idempotencyKey = hash('sha256', implode('|', [
            $subscriberId,
            $status,
            $timestamp,
            $frequency ?? '',
            (string) ($payload['applicationId'] ?? ''),
        ]));

        DB::transaction(function () use ($payload, $subscriberId, $status, $timestamp, $frequency, $idempotencyKey) {
            $existing = WebhookEvent::query()
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return;
            }

            WebhookEvent::query()->create([
                'subscriber_id' => $subscriberId,
                'status' => $status,
                'frequency' => $frequency,
                'event_timestamp' => $timestamp !== '' ? $timestamp : null,
                'idempotency_key' => $idempotencyKey,
                'payload' => $payload,
            ]);

            if ($subscriberId === '') {
                return;
            }

            $subscriber = Subscriber::query()
                ->where('subscriber_id', $subscriberId)
                ->lockForUpdate()
                ->first();

            if (! $subscriber) {
                if ($status === 'REGISTERED') {
                    Subscriber::query()->create([
                        'subscriber_id' => $subscriberId,
                        'status' => SubscriberStatus::Active,
                        'opted_in_at' => now(),
                    ]);
                }

                return;
            }

            match ($status) {
                'REGISTERED' => $this->applyRegistered($subscriber),
                'UNREGISTERED' => $this->applyUnregistered($subscriber),
                default => null,
            };
        });
    }

    private function applyRegistered(Subscriber $subscriber): void
    {
        if ($subscriber->status === SubscriberStatus::Inactive) {
            $subscriber->status = SubscriberStatus::Active;
            $subscriber->opted_in_at = now();
            $subscriber->opted_out_at = null;
            $subscriber->suspended_at = null;
            $subscriber->grace_attempts = 0;
            $subscriber->save();
        }
    }

    private function applyUnregistered(Subscriber $subscriber): void
    {
        if ($subscriber->status !== SubscriberStatus::Inactive) {
            $subscriber->status = SubscriberStatus::Inactive;
            $subscriber->opted_out_at = now();
            $subscriber->grace_attempts = 0;
            $subscriber->save();
        }
    }
}
