<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// The app's pages. Officials must turn on 2FA first (SPEC §12); the settings routes stay open so they can.
Route::middleware(['auth', 'verified', 'officials.2fa'])->group(function (): void {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
