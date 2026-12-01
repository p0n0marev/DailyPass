<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MockSmsMessage extends Model
{
    protected $fillable = [
        'direction',
        'source_address',
        'destination_address',
        'message',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
