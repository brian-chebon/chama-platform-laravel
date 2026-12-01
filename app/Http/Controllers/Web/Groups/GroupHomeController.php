<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups;

use App\Domain\Groups\GroupSummary;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\GroupResource;
use App\Http\Resources\V1\MyMembershipResource;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /groups/{group}: the group's home page, with the same numbers as the app's home screen (GroupSummary).
 */
final class GroupHomeController extends Controller
{
    public function __invoke(CurrentGroup $currentGroup, GroupSummary $summary): Response
    {
        return Inertia::render('groups/show', [
            'group' => new GroupResource($currentGroup->get())->resolve(),
            'membership' => new MyMembershipResource($currentGroup->membership())->resolve(),
            ...$summary->forActingMember(),
        ]);
    }
}
