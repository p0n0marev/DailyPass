<?php

namespace App\Models;

use App\Enums\ChargeAttemptStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChargeAttempt extends Model
{
    protected $fillable = [
        'subscriber_id',
        'billing_date',
        'external_trx_id',
        'amount',
        'currency',
        'status',
        'platform_status_code',
        'platform_status_detail',
        'reference_id',
        'internal_trx_id',
        'attempt_number',
        'charged_at',
        'raw_response',
    ];

    protected function casts(): array
    {
        return [
            'billing_date' => 'date',
            'amount' => 'decimal:2',
            'status' => ChargeAttemptStatus::class,
            'attempt_number' => 'integer',
            'charged_at' => 'datetime',
            'raw_response' => 'array',
        ];
    }

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    public function isSuccessful(): bool
    {
        return $this->status === ChargeAttemptStatus::Success
            || $this->status === ChargeAttemptStatus::Duplicate;
    }
}
