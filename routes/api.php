<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\ContributionController;
use App\Http\Controllers\Api\V1\GroupController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\MemberStatementController;
use Illuminate\Support\Facades\Route;

/*
| REST API v1 for the Flutter app (SPEC §13). Everything a group owns sits under /api/v1/groups/{group}: the `group`
| middleware checks the person is an active member (404 otherwise) and sets the current group before route-model
| binding, so {member} and other tenant records resolve inside that group.
*/

Route::prefix('v1')->name('api.v1.')->middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::get('me', MeController::class)->name('me');
    Route::get('groups', [GroupController::class, 'index'])->name('groups.index');

    Route::prefix('groups/{group}')->middleware('group')->name('groups.')->group(function (): void {
        Route::get('/', [GroupController::class, 'show'])->name('show');
        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::get('members/{member}', [MemberController::class, 'show'])->name('members.show');
        Route::get('members/{member}/statement', MemberStatementController::class)->name('members.statement');
        Route::get('contributions', [ContributionController::class, 'index'])->name('contributions.index');
    });
});
