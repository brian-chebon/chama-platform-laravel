<?php

use App\Demo\DemoMode;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Times are East Africa Time, where the groups are.
Schedule::command('contributions:generate-periods')->dailyAt('05:30')->timezone('Africa/Nairobi');
Schedule::command('ledger:verify')->dailyAt('03:30')->timezone('Africa/Nairobi');

// The public demo starts again from fresh fictional data every night (SPEC §25). It runs only with DEMO_MODE=true,
// before ledger:verify so the check never meets a half-built database.
Schedule::command('demo:reset', ['--force'])->dailyAt('03:00')->timezone('Africa/Nairobi')
    ->when(fn (): bool => resolve(DemoMode::class)->enabled());
