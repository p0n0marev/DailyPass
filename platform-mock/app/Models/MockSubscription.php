<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MockSubscription extends Model
{
    protected $fillable = [
        'subscriber_id',
        'status',
    ];
}
