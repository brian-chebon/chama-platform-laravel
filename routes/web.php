<?php

use App\Http\Controllers\Api\V1\Reports\ExportDownloadController;
use App\Http\Controllers\Web\AssetLinksController;
use App\Http\Controllers\Web\ConfirmEmailController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\GroupController;
use App\Http\Controllers\Web\Groups\ApprovalInboxController;
use App\Http\Controllers\Web\Groups\AskController;
use App\Http\Controllers\Web\Groups\Audit\AuditLogController;
use App\Http\Controllers\Web\Groups\ContributionController;
use App\Http\Controllers\Web\Groups\ContributionImportController;
use App\Http\Controllers\Web\Groups\ContributionImportTemplateController;
use App\Http\Controllers\Web\Groups\ContributionScheduleController;
use App\Http\Controllers\Web\Groups\DocumentController;
use App\Http\Controllers\Web\Groups\DocumentDownloadController;
use App\Http\Controllers\Web\Groups\Fines\FineController;
use App\Http\Controllers\Web\Groups\Fines\FinePaymentController;
use App\Http\Controllers\Web\Groups\Fines\FineRuleController;
use App\Http\Controllers\Web\Groups\Fines\FineWaiverController;
use App\Http\Controllers\Web\Groups\GroupHomeController;
use App\Http\Controllers\Web\Groups\Loans\LoanCancellationController;
use App\Http\Controllers\Web\Groups\Loans\LoanController;
use App\Http\Controllers\Web\Groups\Loans\LoanDecisionController;
use App\Http\Controllers\Web\Groups\Loans\LoanDefaultController;
use App\Http\Controllers\Web\Groups\Loans\LoanDisbursementController;
use App\Http\Controllers\Web\Groups\Loans\LoanGuaranteeController;
use App\Http\Controllers\Web\Groups\Loans\LoanProductController;
use App\Http\Controllers\Web\Groups\Loans\LoanRecommendationController;
use App\Http\Controllers\Web\Groups\Loans\LoanRepaymentController;
use App\Http\Controllers\Web\Groups\Loans\LoanSubmissionController;
use App\Http\Controllers\Web\Groups\Loans\LoanWriteOffController;
use App\Http\Controllers\Web\Groups\Loans\LoanWriteOffDecisionController;
use App\Http\Controllers\Web\Groups\Meetings\MeetingAttendanceController;
use App\Http\Controllers\Web\Groups\Meetings\MeetingCancellationController;
use App\Http\Controllers\Web\Groups\Meetings\MeetingClosureController;
use App\Http\Controllers\Web\Groups\Meetings\MeetingController;
use App\Http\Controllers\Web\Groups\Meetings\MeetingMinutesController;
use App\Http\Controllers\Web\Groups\Meetings\MinutesPublicationController;
use App\Http\Controllers\Web\Groups\Meetings\MinutesReviewController;
use App\Http\Controllers\Web\Groups\Meetings\MinutesSummaryController;
use App\Http\Controllers\Web\Groups\MemberController;
use App\Http\Controllers\Web\Groups\MemberImportController;
use App\Http\Controllers\Web\Groups\MemberImportTemplateController;
use App\Http\Controllers\Web\Groups\MerryGoRound\MerryGoRoundController;
use App\Http\Controllers\Web\Groups\MerryGoRound\MgrPayoutController;
use App\Http\Controllers\Web\Groups\MerryGoRound\MgrSwapController;
use App\Http\Controllers\Web\Groups\Reconciliation\IssueAllocationController;
use App\Http\Controllers\Web\Groups\Reconciliation\IssueResolutionController;
use App\Http\Controllers\Web\Groups\Reconciliation\ReconciliationController;
use App\Http\Controllers\Web\Groups\Reconciliation\ReconciliationRunController;
use App\Http\Controllers\Web\Groups\Reports\OverviewController;
use App\Http\Controllers\Web\Groups\Reports\QueuedExportController;
use App\Http\Controllers\Web\Groups\Reports\ReportController;
use App\Http\Controllers\Web\Groups\Reports\ReportExportController;
use App\Http\Controllers\Web\JoinController;
use App\Http\Controllers\Web\LocaleController;
use App\Http\Controllers\Web\MemberStatementPdfController;
use App\Http\Controllers\Web\NotificationController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// Join links (app SPEC §3.11): the file that lets the Android app open them, and the page for everyone else.
Route::get('.well-known/assetlinks.json', AssetLinksController::class)->name('assetlinks');
Route::get('join/{invite}', JoinController::class)->whereUlid('invite')->middleware('throttle:60,1')->name('join');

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
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::put('notifications', [NotificationController::class, 'update'])->name('notifications.update');
    Route::post('groups', [GroupController::class, 'store'])->name('groups.store');

    // A group's pages sit under the same `group` middleware as the API: an active membership or a 404, the current
    // group set before anything else runs, and {member} resolved inside the group (SPEC §13, CLAUDE.md rule 1).
    Route::prefix('groups/{group}')->middleware('group')->name('groups.')->group(function (): void {
        Route::get('/', GroupHomeController::class)->name('show');
        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::post('members', [MemberController::class, 'store'])->middleware('throttle:invites')->name('members.store');
        Route::get('members/import', [MemberImportController::class, 'show'])->name('members.import');
        Route::get('members/import/template.csv', MemberImportTemplateController::class)->name('members.import.template');
        Route::post('members/import', [MemberImportController::class, 'store'])->middleware('throttle:6,1')->name('members.import.store');
        Route::get('members/{member}/statement.pdf', MemberStatementPdfController::class)->name('members.statement.pdf');
        Route::get('contributions', [ContributionController::class, 'index'])->name('contributions.index');
        Route::get('contributions/import', [ContributionImportController::class, 'show'])->name('contributions.import');
        Route::get('contributions/import/template.csv', ContributionImportTemplateController::class)->name('contributions.import.template');
        Route::post('contributions/import', [ContributionImportController::class, 'store'])->middleware('throttle:6,1')->name('contributions.import.store');
        Route::post('contributions', [ContributionController::class, 'store'])->name('contributions.store');
        Route::post('schedules', [ContributionScheduleController::class, 'store'])->name('schedules.store');

        // Loans (SPEC §7).
        Route::get('loans', [LoanController::class, 'index'])->name('loans.index');
        Route::post('loans', [LoanController::class, 'store'])->name('loans.store');
        Route::get('loans/{loan}', [LoanController::class, 'show'])->whereUlid('loan')->name('loans.show');
        Route::post('loans/{loan}/guarantee', LoanGuaranteeController::class)->whereUlid('loan')->name('loans.guarantee');
        Route::post('loans/{loan}/submit', LoanSubmissionController::class)->whereUlid('loan')->name('loans.submit');
        Route::post('loans/{loan}/cancel', LoanCancellationController::class)->whereUlid('loan')->name('loans.cancel');
        Route::post('loans/{loan}/recommend', LoanRecommendationController::class)->whereUlid('loan')->name('loans.recommend');
        Route::post('loans/{loan}/decision', LoanDecisionController::class)->whereUlid('loan')->name('loans.decision');
        Route::post('loans/{loan}/disburse', LoanDisbursementController::class)->whereUlid('loan')->name('loans.disburse');
        Route::post('loans/{loan}/repayments', [LoanRepaymentController::class, 'store'])->whereUlid('loan')->name('loans.repayments.store');
        Route::post('loans/{loan}/default', LoanDefaultController::class)->whereUlid('loan')->name('loans.default');
        Route::post('loans/{loan}/write-off', LoanWriteOffController::class)->whereUlid('loan')->name('loans.write-off.store');
        Route::post('loans/{loan}/write-off/decision', LoanWriteOffDecisionController::class)->whereUlid('loan')->name('loans.write-off.decision');
        // Merry-go-round (SPEC §8).
        Route::get('merry-go-round', [MerryGoRoundController::class, 'index'])->name('merry-go-round.index');
        Route::post('merry-go-round', [MerryGoRoundController::class, 'store'])->name('merry-go-round.store');
        Route::post('merry-go-round/slots/{slot}/payout', [MgrPayoutController::class, 'store'])->whereUlid('slot')->name('merry-go-round.payout.store');
        Route::put('merry-go-round/slots/{slot}/payout', [MgrPayoutController::class, 'update'])->whereUlid('slot')->name('merry-go-round.payout.update');
        Route::delete('merry-go-round/slots/{slot}', [MgrPayoutController::class, 'destroy'])->whereUlid('slot')->name('merry-go-round.slots.destroy');
        Route::post('merry-go-round/swaps', [MgrSwapController::class, 'store'])->name('merry-go-round.swaps.store');
        Route::put('merry-go-round/swaps/{swap}', [MgrSwapController::class, 'update'])->whereUlid('swap')->name('merry-go-round.swaps.update');
        Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
        Route::get('overview', OverviewController::class)->name('overview');
        Route::get('approvals', ApprovalInboxController::class)->name('approvals.index');
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/{report}.csv', ReportExportController::class)->whereIn('report', ['trial-balance', 'income-statement', 'balance-sheet'])->name('reports.export');
        Route::post('reports/exports', [QueuedExportController::class, 'store'])->middleware('throttle:10,1')->name('reports.exports.store');
        Route::get('reports/exports/{export}/download', ExportDownloadController::class)->whereUlid('export')->name('reports.exports.download');
        Route::get('fines', [FineController::class, 'index'])->name('fines.index');
        Route::post('fines', [FineController::class, 'store'])->name('fines.store');
        Route::post('fines/{fine}/payments', [FinePaymentController::class, 'store'])->whereUlid('fine')->name('fines.payments.store');
        Route::post('fines/{fine}/waiver', [FineWaiverController::class, 'store'])->whereUlid('fine')->name('fines.waiver.store');
        Route::put('fines/{fine}/waiver', [FineWaiverController::class, 'update'])->whereUlid('fine')->name('fines.waiver.update');
        Route::post('fine-rules', [FineRuleController::class, 'store'])->name('fine-rules.store');
        Route::put('fine-rules/{rule}', [FineRuleController::class, 'update'])->whereUlid('rule')->name('fine-rules.update');
        Route::get('meetings', [MeetingController::class, 'index'])->name('meetings.index');
        Route::post('meetings', [MeetingController::class, 'store'])->name('meetings.store');
        Route::get('meetings/{meeting}', [MeetingController::class, 'show'])->whereUlid('meeting')->name('meetings.show');
        Route::post('meetings/{meeting}/attendance', [MeetingAttendanceController::class, 'store'])->whereUlid('meeting')->name('meetings.attendance.store');
        Route::post('meetings/{meeting}/close', MeetingClosureController::class)->whereUlid('meeting')->name('meetings.close');
        Route::post('meetings/{meeting}/cancel', MeetingCancellationController::class)->whereUlid('meeting')->name('meetings.cancel');
        Route::put('meetings/{meeting}/minutes', [MeetingMinutesController::class, 'update'])->whereUlid('meeting')->name('meetings.minutes.update');
        Route::post('meetings/{meeting}/minutes/review', MinutesReviewController::class)->whereUlid('meeting')->name('meetings.minutes.review');
        Route::post('meetings/{meeting}/minutes/publish', MinutesPublicationController::class)->whereUlid('meeting')->name('meetings.minutes.publish');
        Route::post('meetings/{meeting}/minutes/summary', MinutesSummaryController::class)->whereUlid('meeting')->name('meetings.minutes.summary');
        // Ask the records (SPEC §20a).
        Route::get('ask', [AskController::class, 'index'])->name('ask.index');
        Route::post('ask', [AskController::class, 'store'])->middleware('throttle:ai-ask')->name('ask.store');
        // Documents (SPEC §9).
        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::post('documents', [DocumentController::class, 'store'])->middleware('throttle:20,1')->name('documents.store');
        Route::get('documents/{document}/download', DocumentDownloadController::class)->whereUlid('document')->name('documents.download');
        Route::get('reconciliation', [ReconciliationController::class, 'index'])->name('reconciliation.index');
        Route::post('reconciliation/runs', [ReconciliationRunController::class, 'store'])->middleware('throttle:6,1')->name('reconciliation.runs.store');
        Route::post('reconciliation/issues/{issue}/allocation', [IssueAllocationController::class, 'store'])->whereUlid('issue')->name('reconciliation.allocation.store');
        Route::put('reconciliation/issues/{issue}/allocation', [IssueAllocationController::class, 'update'])->whereUlid('issue')->name('reconciliation.allocation.update');
        Route::post('reconciliation/issues/{issue}/resolution', [IssueResolutionController::class, 'store'])->whereUlid('issue')->name('reconciliation.resolution.store');
        Route::put('reconciliation/issues/{issue}/resolution', [IssueResolutionController::class, 'update'])->whereUlid('issue')->name('reconciliation.resolution.update');
        Route::post('loan-products', [LoanProductController::class, 'store'])->name('loan-products.store');
        Route::put('loan-products/{product}', [LoanProductController::class, 'update'])->whereUlid('product')->name('loan-products.update');
    });
});

require __DIR__.'/settings.php';
