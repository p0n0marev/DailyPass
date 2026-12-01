<?php

namespace App\DTO;

readonly class PlatformResponse
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $statusCode,
        public string $statusDetail,
        public array $raw,
        public bool $transportSucceeded,
        public ?string $externalTrxId = null,
        public ?string $internalTrxId = null,
        public ?string $referenceId = null,
        public ?string $subscriptionStatus = null,
        public ?string $requestId = null,
        public ?string $errorMessage = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            statusCode: (string) ($payload['statusCode'] ?? ''),
            statusDetail: (string) ($payload['statusDetail'] ?? ''),
            raw: $payload,
            transportSucceeded: true,
            externalTrxId: isset($payload['externalTrxId']) ? (string) $payload['externalTrxId'] : null,
            internalTrxId: isset($payload['internalTrxId']) ? (string) $payload['internalTrxId'] : null,
            referenceId: isset($payload['referenceId']) ? (string) $payload['referenceId'] : null,
            subscriptionStatus: isset($payload['subscriptionStatus']) ? (string) $payload['subscriptionStatus'] : null,
            requestId: isset($payload['requestId']) ? (string) $payload['requestId'] : null,
        );
    }

    public static function transportFailure(string $message): self
    {
        return new self(
            statusCode: '',
            statusDetail: '',
            raw: [],
            transportSucceeded: false,
            errorMessage: $message,
        );
    }

    public function isSuccess(): bool
    {
        return $this->transportSucceeded && $this->statusCode === 'S1000';
    }

    public function isDuplicate(): bool
    {
        return $this->transportSucceeded && $this->statusCode === 'E1337';
    }
}
