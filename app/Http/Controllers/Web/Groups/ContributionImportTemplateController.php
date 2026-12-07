<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups;

use App\Domain\Contributions\Models\Contribution;
use App\Domain\Imports\ContributionImport;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The CSV template on Contributions → Import past contributions (SPEC §19): the header and two example rows.
 */
final class ContributionImportTemplateController extends Controller
{
    public function __invoke(): Response
    {
        Gate::authorize('record', Contribution::class);

        return response(ContributionImport::template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="contributions.csv"',
        ]);
    }
}
