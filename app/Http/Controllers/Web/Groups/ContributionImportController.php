<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups;

use App\Domain\Contributions\Models\Contribution;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Imports\ContributionImport;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Contributions → Import past contributions (SPEC §19), for the treasurer, who records money: a CSV or an Excel
 * workbook, checked whole first. One bad row and nothing is recorded; every problem is listed by line.
 */
final class ContributionImportController extends Controller
{
    public function show(): Response
    {
        Gate::authorize('record', Contribution::class);

        return Inertia::render('groups/contributions-import', ['maxRows' => ContributionImport::MAX_ROWS]);
    }

    public function store(Request $request, ContributionImport $import, CurrentGroup $currentGroup): RedirectResponse
    {
        Gate::authorize('record', Contribution::class);
        $request->validate(['file' => ['required', 'file', 'extensions:csv,txt,xlsx', 'max:2048']]);

        $file = $request->file('file');
        $check = $file instanceof UploadedFile && strtolower($file->getClientOriginalExtension()) === 'xlsx'
            ? $import->checkWorkbook($file->getRealPath())
            : $import->check((string) $file?->get());

        if (! $check->passed()) {
            $messages = [];
            foreach ($check->errors as $line => $error) {
                $messages[$line === 0 ? 'file' : "rows.{$line}"] = $line === 0 ? $error : __('Line :line: :error', ['line' => $line, 'error' => $error]);
            }

            throw ValidationException::withMessages($messages);
        }

        $result = $import->import($check, $currentGroup->membership());

        Inertia::flash('toast', ['type' => 'success', 'message' => $result['already'] === 0
            ? __('Recorded :count past contributions, :total in all.', ['count' => $result['imported'], 'total' => $check->total()->format()])
            : __('Recorded :count past contributions. :already were in already from this file.', ['count' => $result['imported'], 'already' => $result['already']])]);

        return to_route('groups.contributions.index', $currentGroup->get());
    }
}
