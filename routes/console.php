<?php

use App\Demo\DemoMode;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Times are East Africa Time, where the groups are.
// M-Pesa against the books, before anything else posts for the day (SPEC §10).
Schedule::command('payments:reconcile')->dailyAt('02:00')->timezone('Africa/Nairobi')->withoutOverlapping();
Schedule::command('contributions:generate-periods')->dailyAt('05:30')->timezone('Africa/Nairobi');
// After the periods exist, so a deadline that ended yesterday is fined this morning (SPEC §6).
Schedule::command('fines:apply')->dailyAt('06:00')->timezone('Africa/Nairobi');
// Contributions due in two days, in the morning before people go out (SPEC §11).
Schedule::command('notifications:reminders')->dailyAt('08:00')->timezone('Africa/Nairobi');
// Loan installments past their grace days get their one-time penalty (SPEC §7).
Schedule::command('loans:penalties')->dailyAt('06:15')->timezone('Africa/Nairobi');
Schedule::command('ledger:verify')->dailyAt('03:30')->timezone('Africa/Nairobi');

// Each member's note on last month, sent as one Message Batch on the 1st; results collected as batches end (SPEC §20c).
Schedule::command('ai:monthly-notes')->monthlyOn(1, '07:00')->timezone('Africa/Nairobi')->withoutOverlapping();
Schedule::command('ai:collect-batches')->everyTenMinutes()->withoutOverlapping();

// The public demo starts again from fresh fictional data every night (SPEC §25). It runs only with DEMO_MODE=true,
// before ledger:verify so the check never meets a half-built database.
Schedule::command('demo:reset', ['--force'])->dailyAt('03:00')->timezone('Africa/Nairobi')
    ->when(fn (): bool => resolve(DemoMode::class)->enabled());

// Housekeeping after the ledger check: expired app tokens and old sign-in codes.
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('04:00')->timezone('Africa/Nairobi');
Schedule::command('model:prune')->dailyAt('04:15')->timezone('Africa/Nairobi');
Schedule::command('reports:prune-exports')->dailyAt('04:20')->timezone('Africa/Nairobi');
Schedule::command('sync:prune')->dailyAt('04:30')->timezone('Africa/Nairobi');

// Horizon's throughput and wait-time graphs.
Schedule::command('horizon:snapshot')->everyFiveMinutes();
