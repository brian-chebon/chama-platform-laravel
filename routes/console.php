<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Times are East Africa Time, where the groups are.
Schedule::command('contributions:generate-periods')->dailyAt('05:30')->timezone('Africa/Nairobi');
Schedule::command('ledger:verify')->dailyAt('03:00')->timezone('Africa/Nairobi');
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('03:30')->timezone('Africa/Nairobi');
Schedule::command('model:prune')->dailyAt('03:45')->timezone('Africa/Nairobi');
