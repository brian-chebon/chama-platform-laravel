<?php

use App\Http\Controllers\Web\ConfirmEmailController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\GroupController;
use App\Http\Controllers\Web\Groups\ContributionController;
use App\Http\Controllers\Web\Groups\ContributionScheduleController;
use App\Http\Controllers\Web\Groups\GroupHomeController;
use App\Http\Controllers\Web\Groups\MemberController;
use App\Http\Controllers\Web\LocaleController;
use App\Http\Controllers\Web\MemberStatementPdfController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// English or Kiswahili, for guests too (SPEC §16).
Route::put('locale', LocaleController::class)->middleware('throttle:30,1')->name('locale.update');

// The link mailed to an address someone wants to add (SPEC §12). Opening it only shows the page, so a mail scanner that
// follows links can't confirm anything; the button posts back to the same signed URL. No sign-in: members added by
// phone have no web login yet, and the link is what proves they own the address.
Route::middleware('throttle:20,1')->group(function (): void {
    Route::get('email/confirm/{user}/{hash}', [ConfirmEmailController::class, 'show'])->name('email-change.show');
    Route::post('email/confirm/{user}/{hash}', [ConfirmEmailController::class, 'store'])->name('email-change.confirm');
});

// The app's pages. Officials must turn on 2FA first (SPEC §12); the settings routes stay open so they can.
Route::middleware(['auth', 'verified', 'officials.2fa'])->group(function (): void {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::post('groups', [GroupController::class, 'store'])->name('groups.store');

    // A group's pages sit under the same `group` middleware as the API: an active membership or a 404, the current
    // group set before anything else runs, and {member} resolved inside the group (SPEC §13, CLAUDE.md rule 1).
    Route::prefix('groups/{group}')->middleware('group')->name('groups.')->group(function (): void {
        Route::get('/', GroupHomeController::class)->name('show');
        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::post('members', [MemberController::class, 'store'])->middleware('throttle:invites')->name('members.store');
        Route::get('members/{member}/statement.pdf', MemberStatementPdfController::class)->name('members.statement.pdf');
        Route::get('contributions', [ContributionController::class, 'index'])->name('contributions.index');
        Route::post('contributions', [ContributionController::class, 'store'])->name('contributions.store');
        Route::post('schedules', [ContributionScheduleController::class, 'store'])->name('schedules.store');
    });
});

require __DIR__.'/settings.php';
