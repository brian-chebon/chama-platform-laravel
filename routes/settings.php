<?php

use App\Http\Controllers\Settings\BrowserSessionController;
use App\Http\Controllers\Settings\DataExportController;
use App\Http\Controllers\Settings\DeviceController;
use App\Http\Controllers\Settings\NotificationPreferenceController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\ResendEmailLinkController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function (): void {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('settings/profile/email/resend', ResendEmailLinkController::class)->name('profile.email.resend');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
    Route::get('settings/notifications', [NotificationPreferenceController::class, 'edit'])->name('notification-preferences.edit');
    Route::put('settings/notifications', [NotificationPreferenceController::class, 'update'])->name('notification-preferences.update');

    // Phones signed in with the app, and a copy of everything held about the person (SPEC §24).
    Route::get('settings/devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::delete('settings/devices/{token}', [DeviceController::class, 'destroy'])->whereNumber('token')->name('devices.destroy');
    Route::delete('settings/browsers', [BrowserSessionController::class, 'destroy'])->middleware('throttle:6,1')->name('browsers.destroy');
    Route::get('settings/data-export', DataExportController::class)->middleware('throttle:5,1')->name('data-export');
});

Route::get('.well-known/passkey-endpoints', fn () => response()->json([
    'enroll' => route('security.edit'),
    'manage' => route('security.edit'),
]))->name('well-known.passkeys');
