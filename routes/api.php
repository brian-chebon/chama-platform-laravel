<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\RequestOtpController;
use App\Http\Controllers\Api\V1\Auth\VerifyOtpController;
use App\Http\Controllers\Api\V1\ContributionController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\GroupController;
use App\Http\Controllers\Api\V1\Invites\AcceptInviteController;
use App\Http\Controllers\Api\V1\Invites\DeclineInviteController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\MemberStatementController;
use App\Http\Controllers\Api\V1\MyEmailController;
use App\Http\Controllers\Api\V1\Payments\PaymentController;
use App\Http\Controllers\Api\V1\Payments\StkPushController;
use App\Http\Controllers\Api\V1\Sync\SyncPullController;
use App\Http\Controllers\Api\V1\Sync\SyncPushController;
use App\Http\Controllers\Webhooks\MpesaStkCallbackController;
use Illuminate\Support\Facades\Route;

/*
| REST API v1 for the Flutter app (SPEC §13). Everything a group owns sits under /api/v1/groups/{group}: the `group`
| middleware checks the person is an active member (404 otherwise) and sets the current group before route-model
| binding, so {member} and other tenant records resolve inside that group.
*/

// Sign-in: per-IP limits here, per-phone limits in OtpBroker (SPEC §11).
Route::prefix('v1/auth/otp')->name('api.v1.auth.otp.')->middleware('throttle:otp')->group(function (): void {
    Route::post('request', RequestOtpController::class)->name('request');
    Route::post('verify', VerifyOtpController::class)->name('verify');
});

Route::prefix('v1')->name('api.v1.')->middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::post('auth/logout', LogoutController::class)->name('auth.logout');
    Route::get('me', MeController::class)->name('me');
    Route::put('me/email', MyEmailController::class)->name('me.email.update');

    Route::get('devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::post('devices', [DeviceController::class, 'store'])->name('devices.store');
    Route::delete('devices/{token}', [DeviceController::class, 'destroy'])->whereNumber('token')->name('devices.destroy');

    // Invites are answered before the person is an active member, so they sit outside groups/{group}.
    Route::post('invites/{invite}/accept', AcceptInviteController::class)->whereUlid('invite')->name('invites.accept');
    Route::post('invites/{invite}/decline', DeclineInviteController::class)->whereUlid('invite')->name('invites.decline');

    Route::get('groups', [GroupController::class, 'index'])->name('groups.index');

    Route::prefix('groups/{group}')->middleware('group')->name('groups.')->group(function (): void {
        Route::get('/', [GroupController::class, 'show'])->name('show');
        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::post('members', [MemberController::class, 'store'])->middleware('throttle:invites')->name('members.store');
        Route::get('members/{member}', [MemberController::class, 'show'])->name('members.show');
        Route::get('members/{member}/statement', MemberStatementController::class)->name('members.statement');
        Route::get('contributions', [ContributionController::class, 'index'])->name('contributions.index');

        // M-Pesa Express (SPEC §10).
        Route::post('payments/stk', StkPushController::class)->middleware('throttle:stk')->name('payments.stk');
        Route::get('payments/{payment}', [PaymentController::class, 'show'])->whereUlid('payment')->name('payments.show');

        // Offline sync for the app (SPEC §14).
        Route::post('sync/push', SyncPushController::class)->name('sync.push');
        Route::get('sync/pull', SyncPullController::class)->name('sync.pull');
    });
});

// Safaricom's callbacks (SPEC §10): no session or token, the secret path segment is the credential. Kept out of the
// API docs (config/scribe.php).
Route::post('webhooks/mpesa/{secret}/stk', MpesaStkCallbackController::class)
    ->middleware('throttle:mpesa-callbacks')
    ->name('webhooks.mpesa.stk');
