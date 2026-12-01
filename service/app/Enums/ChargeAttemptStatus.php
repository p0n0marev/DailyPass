<?php

namespace App\Enums;

enum ChargeAttemptStatus: string
{
    case Pending = 'PENDING';
    case Success = 'SUCCESS';
    case InsufficientFunds = 'INSUFFICIENT_FUNDS';
    case PermanentFailure = 'PERMANENT_FAILURE';
    case RateLimited = 'RATE_LIMITED';
    case Duplicate = 'DUPLICATE';
    case Indeterminate = 'INDETERMINATE';
    case Skipped = 'SKIPPED';
}
