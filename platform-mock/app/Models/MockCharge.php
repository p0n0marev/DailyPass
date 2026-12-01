<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MockCharge extends Model
{
    protected $fillable = [
        'external_trx_id',
        'subscriber_id',
        'amount',
        'currency',
        'status_code',
        'status_detail',
        'internal_trx_id',
        'reference_id',
        'timestamp',
        'request_payload',
    ];

    protected function casts(): array
    {
        return [
            'request_payload' => 'array',
        ];
    }
}
