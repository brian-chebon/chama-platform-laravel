<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Ai\AiRequestController;
use App\Http\Controllers\Api\V1\Ai\AskController;
use App\Http\Controllers\Api\V1\Ai\MonthlyNoteController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\RequestOtpController;
use App\Http\Controllers\Api\V1\Auth\VerifyOtpController;
use App\Http\Controllers\Api\V1\CloseMyAccountController;
use App\Http\Controllers\Api\V1\ContributionController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\Documents\DocumentController;
use App\Http\Controllers\Api\V1\Documents\DocumentDownloadController;
use App\Http\Controllers\Api\V1\Fines\FineController;
use App\Http\Controllers\Api\V1\Fines\FinePaymentController;
use App\Http\Controllers\Api\V1\Fines\FineRuleController;
use App\Http\Controllers\Api\V1\Fines\FineWaiverController;
use App\Http\Controllers\Api\V1\GroupController;
use App\Http\Controllers\Api\V1\Invites\AcceptInviteController;
use App\Http\Controllers\Api\V1\Invites\DeclineInviteController;
use App\Http\Controllers\Api\V1\Loans\LoanApprovalDecisionController;
use App\Http\Controllers\Api\V1\Loans\LoanCancellationController;
use App\Http\Controllers\Api\V1\Loans\LoanController;
use App\Http\Controllers\Api\V1\Loans\LoanGuaranteeController;
use App\Http\Controllers\Api\V1\Loans\LoanProductController;
use App\Http\Controllers\Api\V1\Loans\LoanQuoteController;
use App\Http\Controllers\Api\V1\Loans\LoanRecommendationController;
use App\Http\Controllers\Api\V1\Loans\LoanSubmissionController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\Meetings\MeetingAttendanceController;
use App\Http\Controllers\Api\V1\Meetings\MeetingCancellationController;
use App\Http\Controllers\Api\V1\Meetings\MeetingClosureController;
use App\Http\Controllers\Api\V1\Meetings\MeetingController;
use App\Http\Controllers\Api\V1\Meetings\MeetingMinutesController;
use App\Http\Controllers\Api\V1\Meetings\MinutesPublicationController;
use App\Http\Controllers\Api\V1\Meetings\MinutesReviewController;
use App\Http\Controllers\Api\V1\Meetings\MinutesSummaryController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\MemberStatementController;
use App\Http\Controllers\Api\V1\MerryGoRound\MerryGoRoundController;
use App\Http\Controllers\Api\V1\MyEmailController;
use App\Http\Controllers\Api\V1\MyLocaleController;
use App\Http\Controllers\Api\V1\Notifications\NotificationController;
use App\Http\Controllers\Api\V1\Notifications\NotificationPreferenceController;
use App\Http\Controllers\Api\V1\Notifications\NotificationReadController;
use App\Http\Controllers\Api\V1\Payments\PaymentController;
use App\Http\Controllers\Api\V1\Payments\StkPushController;
use App\Http\Controllers\Api\V1\Realtime\BroadcastAuthController;
use App\Http\Controllers\Api\V1\Realtime\RealtimeController;
use App\Http\Controllers\Api\V1\Reports\BalanceSheetController;
use App\Http\Controllers\Api\V1\Reports\ExportController;
use App\Http\Controllers\Api\V1\Reports\ExportDownloadController;
use App\Http\Controllers\Api\V1\Reports\IncomeStatementController;
use App\Http\Controllers\Api\V1\Reports\LoanPortfolioController;
use App\Http\Controllers\Api\V1\Reports\TrialBalanceController;
use App\Http\Controllers\Api\V1\Sync\SyncPullController;
use App\Http\Controllers\Api\V1\Sync\SyncPushController;
use App\Http\Controllers\Webhooks\C2bConfirmationController;
use App\Http\Controllers\Webhooks\C2bValidationController;
use App\Http\Controllers\Webhooks\MpesaStkCallbackController;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\VerifyMpesaWebhook;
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

// SetLocale after sign-in, so refusals and messages come back in the person's language (SPEC §16).
Route::prefix('v1')->name('api.v1.')->middleware(['auth:sanctum', SetLocale::class, 'throttle:api'])->group(function (): void {
    Route::post('auth/logout', LogoutController::class)->name('auth.logout');
    Route::get('me', MeController::class)->name('me');
    Route::get('realtime', RealtimeController::class)->name('realtime');
    Route::post('broadcasting/auth', BroadcastAuthController::class)->name('broadcasting.auth');
    Route::delete('me', CloseMyAccountController::class)->middleware('throttle:otp')->name('me.destroy');
    Route::put('me/email', MyEmailController::class)->name('me.email.update');
    Route::put('me/locale', MyLocaleController::class)->name('me.locale.update');

    Route::get('me/notifications', [NotificationController::class, 'index'])->name('me.notifications.index');
    Route::post('me/notifications/read', NotificationReadController::class)->name('me.notifications.read');
    Route::get('me/notification-preferences', [NotificationPreferenceController::class, 'show'])->name('me.notification-preferences.show');
    Route::put('me/notification-preferences', [NotificationPreferenceController::class, 'update'])->name('me.notification-preferences.update');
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

        // Loans (SPEC §7). Deciding is online only (SPEC §14).
        Route::get('loan-products', [LoanProductController::class, 'index'])->name('loan-products.index');
        Route::post('loan-products/{product}/quote', LoanQuoteController::class)->whereUlid('product')->name('loan-products.quote');
        Route::get('loans', [LoanController::class, 'index'])->name('loans.index');
        Route::post('loans', [LoanController::class, 'store'])->name('loans.store');
        Route::get('loans/{loan}', [LoanController::class, 'show'])->whereUlid('loan')->name('loans.show');
        Route::post('loans/{loan}/guarantee', LoanGuaranteeController::class)->whereUlid('loan')->name('loans.guarantee');
        Route::post('loans/{loan}/submit', LoanSubmissionController::class)->whereUlid('loan')->name('loans.submit');
        Route::post('loans/{loan}/cancel', LoanCancellationController::class)->whereUlid('loan')->name('loans.cancel');
        Route::post('loans/{loan}/recommend', LoanRecommendationController::class)->whereUlid('loan')->name('loans.recommend');
        Route::post('loans/{loan}/decision', LoanApprovalDecisionController::class)->whereUlid('loan')->name('loans.decision');

        // Merry-go-round (SPEC §8), read only in the app.
        Route::get('merry-go-round', MerryGoRoundController::class)->name('merry-go-round');

        // Reports for officials (SPEC §19).
        Route::get('reports/trial-balance', TrialBalanceController::class)->name('reports.trial-balance');
        Route::get('reports/income-statement', IncomeStatementController::class)->name('reports.income-statement');
        Route::get('reports/balance-sheet', BalanceSheetController::class)->name('reports.balance-sheet');
        Route::get('reports/loan-portfolio', LoanPortfolioController::class)->name('reports.loan-portfolio');
        Route::get('reports/exports', [ExportController::class, 'index'])->name('reports.exports.index');
        Route::post('reports/exports', [ExportController::class, 'store'])->middleware('throttle:10,1')->name('reports.exports.store');
        Route::get('reports/exports/{export}/download', ExportDownloadController::class)->whereUlid('export')->name('reports.exports.download');

        // Fines (SPEC §6). Waivers take two officials.
        Route::get('fines', [FineController::class, 'index'])->name('fines.index');
        Route::post('fines', [FineController::class, 'store'])->name('fines.store');
        Route::post('fines/{fine}/payments', [FinePaymentController::class, 'store'])->whereUlid('fine')->name('fines.payments.store');
        Route::post('fines/{fine}/waiver', [FineWaiverController::class, 'store'])->whereUlid('fine')->name('fines.waiver.store');
        Route::put('fines/{fine}/waiver', [FineWaiverController::class, 'update'])->whereUlid('fine')->name('fines.waiver.update');
        Route::get('fine-rules', [FineRuleController::class, 'index'])->name('fine-rules.index');
        Route::post('fine-rules', [FineRuleController::class, 'store'])->name('fine-rules.store');
        Route::put('fine-rules/{rule}', [FineRuleController::class, 'update'])->whereUlid('rule')->name('fine-rules.update');

        // Meetings, attendance and minutes (SPEC §9).
        Route::post('ask', [AskController::class, 'store'])->middleware('throttle:ai-ask')->name('ask.store');
        Route::get('ai-requests', [AiRequestController::class, 'index'])->name('ai-requests.index');
        Route::get('monthly-notes', [MonthlyNoteController::class, 'index'])->name('monthly-notes.index');
        Route::get('ai-requests/{question}', [AiRequestController::class, 'show'])->whereUlid('question')->name('ai-requests.show');
        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::get('documents/{document}/download', DocumentDownloadController::class)->whereUlid('document')->name('documents.download');
        Route::get('meetings', [MeetingController::class, 'index'])->name('meetings.index');
        Route::post('meetings', [MeetingController::class, 'store'])->name('meetings.store');
        Route::get('meetings/{meeting}', [MeetingController::class, 'show'])->whereUlid('meeting')->name('meetings.show');
        Route::post('meetings/{meeting}/attendance', [MeetingAttendanceController::class, 'store'])->whereUlid('meeting')->name('meetings.attendance');
        Route::post('meetings/{meeting}/close', MeetingClosureController::class)->whereUlid('meeting')->name('meetings.close');
        Route::post('meetings/{meeting}/cancel', MeetingCancellationController::class)->whereUlid('meeting')->name('meetings.cancel');
        Route::put('meetings/{meeting}/minutes', [MeetingMinutesController::class, 'update'])->whereUlid('meeting')->name('meetings.minutes');
        Route::post('meetings/{meeting}/minutes/review', MinutesReviewController::class)->whereUlid('meeting')->name('meetings.minutes.review');
        Route::post('meetings/{meeting}/minutes/publish', MinutesPublicationController::class)->whereUlid('meeting')->name('meetings.minutes.publish');
        // The AI summary of the notes, for officials (SPEC §20b).
        Route::get('meetings/{meeting}/minutes/summary', [MinutesSummaryController::class, 'show'])->whereUlid('meeting')->name('meetings.minutes.summary');
        Route::post('meetings/{meeting}/minutes/summary', [MinutesSummaryController::class, 'store'])->whereUlid('meeting')->name('meetings.minutes.summary.store');

        // M-Pesa Express (SPEC §10).
        Route::post('payments/stk', StkPushController::class)->middleware('throttle:stk')->name('payments.stk');
        Route::get('payments/{payment}', [PaymentController::class, 'show'])->whereUlid('payment')->name('payments.show');

        // Offline sync for the app (SPEC §14).
        Route::post('sync/push', SyncPushController::class)->name('sync.push');
        Route::get('sync/pull', SyncPullController::class)->name('sync.pull');
    });
});

// Safaricom's callbacks (SPEC §10): no session or token, the secret path segment is the credential (VerifyMpesaWebhook).
// Kept out of the API docs (config/scribe.php). Daraja refuses C2B URLs containing "mpesa", so those say "c2b".
Route::middleware(['throttle:mpesa-callbacks', VerifyMpesaWebhook::class])->group(function (): void {
    Route::post('webhooks/mpesa/{secret}/stk', MpesaStkCallbackController::class)->name('webhooks.mpesa.stk');
    Route::post('webhooks/c2b/{secret}/validation', C2bValidationController::class)->name('webhooks.c2b.validation');
    Route::post('webhooks/c2b/{secret}/confirmation', C2bConfirmationController::class)->name('webhooks.c2b.confirmation');
});
