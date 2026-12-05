<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Audit;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\Models\AuditLog;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The audit log page (SPEC §24): what the group's officials did, newest first, for its officials.
 */
final class AuditLogController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('view-audit-log');

        $entries = AuditLog::query()
            ->with('user:id,name')
            ->latest('created_at')
            ->latest('id')
            ->cursorPaginate(50)
            ->through(fn (AuditLog $entry): array => [
                'id' => $entry->id,
                'at' => $entry->created_at->toIso8601String(),
                'who' => $entry->user?->name,
                'action' => AuditAction::label($entry->action),
                'channel' => $entry->channel,
                'outcome' => $entry->outcome,
                'ip' => $entry->ip,
            ]);

        return Inertia::render('groups/audit-log', ['entries' => $entries]);
    }
}
