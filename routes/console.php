<?php

use App\Services\Settlement\SettlementService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('bookloop:release-settlements', function (SettlementService $settlements): void {
    $released = $settlements->releaseDue();

    $this->info("Released {$released} settlement(s) past their hold period.");
})->purpose('Release seller settlements whose hold period has elapsed');

Schedule::command('bookloop:release-settlements')->hourly();

Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping();
