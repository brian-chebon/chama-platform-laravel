<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups;

use App\Domain\Contributions\Models\Contribution;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Imports\MemberImport;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Members → Import from a spreadsheet (SPEC §19), for officials: a CSV or an Excel workbook. The file is checked whole
 * first; one bad row and nothing is imported, and every problem is listed by line. Opening savings move money, so only
 * the treasurer may bring them in.
 */
final class MemberImportController extends Controller
{
    public function show(CurrentGroup $currentGroup): Response
    {
        Gate::authorize('invite', [Membership::class, MembershipRole::Member]);

        return Inertia::render('groups/members-import', [
            'maxRows' => MemberImport::MAX_ROWS,
            'canBringInSavings' => Gate::allows('record', Contribution::class),
            'today' => CarbonImmutable::now($currentGroup->get()->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request, MemberImport $import, CurrentGroup $currentGroup): RedirectResponse
    {
        Gate::authorize('invite', [Membership::class, MembershipRole::Member]);
        $group = $currentGroup->get();

        $request->validate([
            'file' => ['required', 'file', 'extensions:csv,txt,xlsx', 'max:512'],
            'as_of' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::now($group->timezone)->toDateString()],
        ]);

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

        if ($check->hasSavings() && Gate::denies('record', Contribution::class)) {
            throw ValidationException::withMessages([
                'file' => __('Only the treasurer can bring in savings. Leave opening_savings empty, or ask the treasurer to import the file.'),
            ]);
        }

        $count = $import->import($check, $currentGroup->membership(), CarbonImmutable::parse($request->string('as_of')->toString(), $group->timezone));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Imported :count members. Each gets a text inviting them to join.', ['count' => $count])]);

        return to_route('groups.members.index', $group);
    }
}
