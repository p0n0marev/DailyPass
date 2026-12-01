<?php

namespace App\Models;

use App\Enums\SubscriberStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscriber extends Model
{
    protected $fillable = [
        'subscriber_id',
        'status',
        'grace_attempts',
        'opted_in_at',
        'opted_out_at',
        'suspended_at',
        'last_error_code',
        'last_error_detail',
    ];

    protected function casts(): array
    {
        return [
            'status' => SubscriberStatus::class,
            'grace_attempts' => 'integer',
            'opted_in_at' => 'datetime',
            'opted_out_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    public function chargeAttempts(): HasMany
    {
        return $this->hasMany(ChargeAttempt::class);
    }

    public function isBillable(): bool
    {
        return in_array($this->status, [SubscriberStatus::Active, SubscriberStatus::Grace], true);
    }
}
