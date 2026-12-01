<?php

namespace App\Services\Subscription;

use App\Enums\SubscriberStatus;
use App\Jobs\CompleteOptOutJob;
use App\Models\Subscriber;
use App\Support\Msisdn;
use Illuminate\Support\Facades\DB;

class OptOutService
{
    public function stop(string $rawSubscriberId, bool $notifyPlatformAsync = true): ?Subscriber
    {
        $subscriberId = Msisdn::normalize($rawSubscriberId);

        $subscriber = DB::transaction(function () use ($subscriberId) {
            $subscriber = Subscriber::query()
                ->where('subscriber_id', $subscriberId)
                ->lockForUpdate()
                ->first();

            if (! $subscriber) {
                return null;
            }

            if ($subscriber->status === SubscriberStatus::Inactive) {
                return $subscriber;
            }

            // Сначала меняем локальный статус под row lock, чтобы charge job
            // в полёте при повторной проверке увидел INACTIVE и сделал skip.
            $subscriber->status = SubscriberStatus::Inactive;
            $subscriber->opted_out_at = now();
            $subscriber->grace_attempts = 0;
            $subscriber->save();

            return $subscriber->fresh();
        });

        if ($subscriber && $notifyPlatformAsync) {
            // Асинхронно, иначе deadlock: однопоточный Platform Mock ждёт ответ
            // на этот MO, а мы синхронно звонили бы ему обратно.
            CompleteOptOutJob::dispatch($subscriber->subscriber_id);
        }

        return $subscriber;
    }
}
