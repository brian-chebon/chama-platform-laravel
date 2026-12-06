<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ai;

use App\Domain\Ai\Models\MemberNote;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MemberNoteResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;
use Knuckles\Scribe\Attributes\UrlParam;

/**
 * The member's own monthly notes (SPEC §20c). Nobody else's: not even an official's view shows them.
 */
#[Group('AI')]
final class MonthlyNoteController extends Controller
{
    public const int RECENT = 12;

    #[Endpoint('My monthly notes', 'Your notes on the last 12 months in this group, newest first. Written by the AI on the 1st from the figures in `facts`, which come from the group\'s books; `status` is `queued` until the note is back (usually within the hour), then `ready`, `refused` or `failed`.')]
    #[UrlParam('group', 'string', 'The group ULID.', example: '01je6q4m2z0000000000000001')]
    #[ResponseFromFile('docs/api/responses/monthly-notes.index.json')]
    public function index(CurrentGroup $currentGroup): AnonymousResourceCollection
    {
        return MemberNoteResource::collection(
            MemberNote::query()
                ->where('membership_id', $currentGroup->membership()->getKey())
                ->orderByDesc('month')
                ->limit(self::RECENT)
                ->get(),
        );
    }
}
