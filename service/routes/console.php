<?php

use App\Jobs\DispatchDailyChargesJob;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new DispatchDailyChargesJob)
    ->dailyAt('01:00')
    ->withoutOverlapping()
    ->name('daily-pass-charges');
