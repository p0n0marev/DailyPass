<?php

namespace App\Enums;

enum SubscriberStatus: string
{
    case Active = 'ACTIVE';
    case Inactive = 'INACTIVE';
    case Suspended = 'SUSPENDED';
    case Grace = 'GRACE';
}
