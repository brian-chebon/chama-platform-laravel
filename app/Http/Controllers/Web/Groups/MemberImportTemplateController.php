<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups;

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Imports\MemberImport;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * The CSV template on Members → Import (SPEC §19): the header and two example rows.
 */
final class MemberImportTemplateController extends Controller
{
    public function __invoke(): Response
    {
        Gate::authorize('invite', [Membership::class, MembershipRole::Member]);

        return response(MemberImport::template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="members.csv"',
        ]);
    }
}
