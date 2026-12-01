<?php

namespace App\Services\Billing;

use App\Enums\ChargeAttemptStatus;
use App\Enums\PlatformStatusCode;
use App\Enums\SubscriberStatus;
use App\Models\ChargeAttempt;
use App\Models\Subscriber;
use App\Services\Platform\PlatformClient;
use App\Support\ExternalTrxId;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ChargeService
{
    public function __construct(
        private readonly PlatformClient $platform,
    ) {}

    public function chargeSubscriberForDate(Subscriber $subscriber, CarbonInterface $billingDate): ChargeAttempt
    {
        $billingDate = $billingDate->copy()->startOfDay();

        $prepared = DB::transaction(function () use ($subscriber, $billingDate) {
            /** @var Subscriber $locked */
            $locked = Subscriber::query()
                ->whereKey($subscriber->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isBillable()) {
                return [
                    'action' => 'skipped',
                    'attempt' => $this->recordSkipped($locked, $billingDate, 'Subscriber not billable: '.$locked->status->value),
                ];
            }

            $existingSuccess = ChargeAttempt::query()
                ->where('subscriber_id', $locked->id)
                ->whereDate('billing_date', $billingDate->toDateString())
                ->where('status', ChargeAttemptStatus::Success->value)
                ->lockForUpdate()
                ->first();

            if ($existingSuccess) {
                return ['action' => 'done', 'attempt' => $existingSuccess];
            }

            $externalTrxId = ExternalTrxId::forDailyCharge($locked->id, $billingDate);

            $attempt = ChargeAttempt::query()
                ->where('external_trx_id', $externalTrxId)
                ->lockForUpdate()
                ->first();

            if (! $attempt) {
                $attempt = ChargeAttempt::query()->create([
                    'subscriber_id' => $locked->id,
                    'billing_date' => $billingDate->toDateString(),
                    'external_trx_id' => $externalTrxId,
                    'amount' => config('billing.daily_amount'),
                    'currency' => config('billing.currency'),
                    'status' => ChargeAttemptStatus::Pending,
                    'attempt_number' => 1,
                ]);
            } elseif ($attempt->status === ChargeAttemptStatus::Success) {
                return ['action' => 'done', 'attempt' => $attempt];
            } else {
                $attempt->attempt_number = $attempt->attempt_number + 1;
                $attempt->status = ChargeAttemptStatus::Pending;
                $attempt->save();
            }

            return [
                'action' => 'debit',
                'subscriber' => $locked->withoutRelations(),
                'attempt' => $attempt->withoutRelations(),
            ];
        });

        if ($prepared['action'] !== 'debit') {
            return $prepared['attempt'];
        }

        return $this->performDebit($prepared['subscriber'], $prepared['attempt']);
    }

    private function performDebit(Subscriber $subscriber, ChargeAttempt $attempt): ChargeAttempt
    {
        $response = $this->platform->directDebit(
            $subscriber->subscriber_id,
            $attempt->external_trx_id,
            (string) $attempt->amount,
            $attempt->currency,
        );

        return DB::transaction(function () use ($subscriber, $attempt, $response) {
            /** @var Subscriber $locked */
            $locked = Subscriber::query()
                ->whereKey($subscriber->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var ChargeAttempt $lockedAttempt */
            $lockedAttempt = ChargeAttempt::query()
                ->whereKey($attempt->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedAttempt->status === ChargeAttemptStatus::Success) {
                return $lockedAttempt;
            }

            // STOP мог победить, пока HTTP был в полёте.
            $stopped = ! $locked->isBillable();

            if (! $response->transportSucceeded) {
                $lockedAttempt->fill([
                    'status' => ChargeAttemptStatus::Indeterminate,
                    'platform_status_code' => null,
                    'platform_status_detail' => $response->errorMessage,
                    'raw_response' => ['error' => $response->errorMessage],
                ]);
                $lockedAttempt->save();

                $locked->last_error_code = 'INDETERMINATE';
                $locked->last_error_detail = $response->errorMessage;
                $locked->save();

                Log::warning('Indeterminate debit outcome; will retry with same externalTrxId', [
                    'external_trx_id' => $lockedAttempt->external_trx_id,
                    'subscriber_id' => $locked->subscriber_id,
                ]);

                return $lockedAttempt->fresh();
            }

            $code = PlatformStatusCode::tryFrom($response->statusCode);

            // S1000 и E1337 оба значат: деньги по этому externalTrxId уже сняты.
            if ($response->isSuccess() || $response->isDuplicate()) {
                try {
                    $lockedAttempt->fill([
                        'status' => ChargeAttemptStatus::Success,
                        'platform_status_code' => $response->statusCode,
                        'platform_status_detail' => $response->statusDetail,
                        'reference_id' => $response->referenceId ?? $lockedAttempt->reference_id,
                        'internal_trx_id' => $response->internalTrxId ?? $lockedAttempt->internal_trx_id,
                        'charged_at' => now(),
                        'raw_response' => $response->raw,
                    ]);
                    $lockedAttempt->save();
                } catch (QueryException $e) {
                    Log::info('Concurrent success prevented by DB unique index', [
                        'external_trx_id' => $lockedAttempt->external_trx_id,
                        'error' => $e->getMessage(),
                    ]);

                    return ChargeAttempt::query()
                        ->where('subscriber_id', $locked->id)
                        ->whereDate('billing_date', $lockedAttempt->billing_date->toDateString())
                        ->where('status', ChargeAttemptStatus::Success->value)
                        ->firstOrFail();
                }

                if (! $stopped) {
                    $locked->status = SubscriberStatus::Active;
                    $locked->grace_attempts = 0;
                    $locked->last_error_code = null;
                    $locked->last_error_detail = null;
                    $locked->save();

                    $ref = $lockedAttempt->reference_id ?? 'n/a';
                    $this->platform->sendSms(
                        $locked->subscriber_id,
                        'Daily Pass charged '.$lockedAttempt->amount.' '.$lockedAttempt->currency
                        .'. Ref: '.$ref
                    );
                }

                return $lockedAttempt->fresh();
            }

            if ($code === PlatformStatusCode::InsufficientBalance) {
                $lockedAttempt->fill([
                    'status' => ChargeAttemptStatus::InsufficientFunds,
                    'platform_status_code' => $response->statusCode,
                    'platform_status_detail' => $response->statusDetail,
                    'raw_response' => $response->raw,
                ]);
                $lockedAttempt->save();

                if (! $stopped) {
                    $locked->grace_attempts = $locked->grace_attempts + 1;
                    $locked->last_error_code = $response->statusCode;
                    $locked->last_error_detail = $response->statusDetail;

                    if ($locked->grace_attempts >= (int) config('billing.grace_max_attempts')) {
                        $locked->status = SubscriberStatus::Suspended;
                        $locked->suspended_at = now();
                    } else {
                        $locked->status = SubscriberStatus::Grace;
                    }
                    $locked->save();
                }

                return $lockedAttempt->fresh();
            }

            if ($code === PlatformStatusCode::RateLimit) {
                $lockedAttempt->fill([
                    'status' => ChargeAttemptStatus::RateLimited,
                    'platform_status_code' => $response->statusCode,
                    'platform_status_detail' => $response->statusDetail,
                    'raw_response' => $response->raw,
                ]);
                $lockedAttempt->save();

                if (! $stopped) {
                    $locked->last_error_code = $response->statusCode;
                    $locked->last_error_detail = $response->statusDetail;
                    $locked->save();
                }

                return $lockedAttempt->fresh();
            }

            $lockedAttempt->fill([
                'status' => ChargeAttemptStatus::PermanentFailure,
                'platform_status_code' => $response->statusCode,
                'platform_status_detail' => $response->statusDetail,
                'raw_response' => $response->raw,
            ]);
            $lockedAttempt->save();

            if (! $stopped) {
                $locked->status = SubscriberStatus::Suspended;
                $locked->suspended_at = now();
                $locked->last_error_code = $response->statusCode;
                $locked->last_error_detail = $response->statusDetail;
                $locked->save();
            }

            return $lockedAttempt->fresh();
        });
    }

    private function recordSkipped(Subscriber $subscriber, CarbonInterface $billingDate, string $reason): ChargeAttempt
    {
        $externalTrxId = ExternalTrxId::forDailyCharge($subscriber->id, $billingDate);

        $existing = ChargeAttempt::query()
            ->where('external_trx_id', $externalTrxId)
            ->first();

        if ($existing) {
            return $existing;
        }

        return ChargeAttempt::query()->create([
            'subscriber_id' => $subscriber->id,
            'billing_date' => $billingDate->toDateString(),
            'external_trx_id' => $externalTrxId,
            'amount' => config('billing.daily_amount'),
            'currency' => config('billing.currency'),
            'status' => ChargeAttemptStatus::Skipped,
            'platform_status_detail' => $reason,
            'attempt_number' => 0,
        ]);
    }
}
