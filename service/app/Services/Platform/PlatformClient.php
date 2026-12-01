<?php

namespace App\Services\Platform;

use App\DTO\PlatformResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class PlatformClient
{
    public function sendSubscription(string $subscriberId, string $action): PlatformResponse
    {
        return $this->post('/subscription/send', [
            'applicationId' => config('platform.application_id'),
            'password' => config('platform.password'),
            'version' => config('platform.version'),
            'action' => $action,
            'subscriberId' => $subscriberId,
        ]);
    }

    public function sendSms(string $subscriberId, string $message): PlatformResponse
    {
        return $this->post('/sms/send', [
            'applicationId' => config('platform.application_id'),
            'password' => config('platform.password'),
            'version' => config('platform.version'),
            'message' => $message,
            'destinationAddresses' => [$subscriberId],
            'sourceAddress' => config('platform.source_address'),
            'encoding' => '0',
        ]);
    }

    public function directDebit(
        string $subscriberId,
        string $externalTrxId,
        string $amount,
        string $currency
    ): PlatformResponse {
        return $this->post('/caas/direct/debit', [
            'applicationId' => config('platform.application_id'),
            'password' => config('platform.password'),
            'externalTrxId' => $externalTrxId,
            'subscriberId' => $subscriberId,
            'paymentInstrumentName' => config('billing.payment_instrument'),
            'amount' => $amount,
            'currency' => $currency,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function post(string $path, array $payload): PlatformResponse
    {
        $url = config('platform.base_url').$path;
        $safePayload = $this->maskSecrets($payload);

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout(config('platform.timeout_seconds'))
                ->connectTimeout(config('platform.connect_timeout_seconds'))
                ->post($url, $payload);

            if (! $response->successful()) {
                Log::warning('Platform HTTP non-success', [
                    'path' => $path,
                    'http_status' => $response->status(),
                    'payload' => $safePayload,
                ]);

                // Неоднозначно: оператор мог уже обработать запрос.
                return PlatformResponse::transportFailure(
                    'HTTP '.$response->status().' from platform'
                );
            }

            /** @var array<string, mixed> $json */
            $json = $response->json() ?? [];

            return PlatformResponse::fromArray($json);
        } catch (ConnectionException|RequestException $e) {
            Log::warning('Platform transport failure', [
                'path' => $path,
                'payload' => $safePayload,
                'error' => $e->getMessage(),
            ]);

            return PlatformResponse::transportFailure($e->getMessage());
        } catch (Throwable $e) {
            Log::error('Unexpected platform client error', [
                'path' => $path,
                'payload' => $safePayload,
                'error' => $e->getMessage(),
            ]);

            return PlatformResponse::transportFailure($e->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function maskSecrets(array $payload): array
    {
        if (isset($payload['password'])) {
            $payload['password'] = '***';
        }

        return $payload;
    }
}
