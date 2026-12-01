<?php

use App\Http\Controllers\Web\MemberStatementPdfController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// The app's pages. Officials must turn on 2FA first (SPEC §12); the settings routes stay open so they can.
Route::middleware(['auth', 'verified', 'officials.2fa'])->group(function (): void {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // A group's pages. The `group` middleware checks for an active membership (404 otherwise) and resolves {member}
    // inside the group.
    Route::prefix('groups/{group}')->middleware('group')->name('groups.')->group(function (): void {
        Route::get('members/{member}/statement.pdf', MemberStatementPdfController::class)->name('members.statement.pdf');
    });
});

require __DIR__.'/settings.php';
