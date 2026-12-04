<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\MerryGoRound;

use App\Domain\MerryGoRound\Enums\CycleStatus;
use App\Domain\MerryGoRound\Models\MgrCycle;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MgrCycleResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Merry-go-round')]
final class MerryGoRoundController extends Controller
{
    /**
     * Every member of the group sees the whole order: a merry-go-round is run in the open.
     */
    #[Endpoint('Show the merry-go-round', 'The running cycles, newest first, each with its order, payout days and who has been paid, and the swap requests still open. Officials run it on the web.')]
    #[ResponseFromFile('docs/api/responses/merry-go-round.json')]
    public function __invoke(): AnonymousResourceCollection
    {
        $cycles = MgrCycle::query()
            ->with(['schedule', 'slots.member.user'])
            ->where('status', CycleStatus::Active)
            ->latest()
            ->get();

        return MgrCycleResource::collection($cycles);
    }
}
