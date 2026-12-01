<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domain\Groups\Actions\CreateGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CreateGroupRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * POST /groups: starts a group; the person who starts it becomes its chairperson (SPEC §1).
 */
final class GroupController extends Controller
{
    public function store(CreateGroupRequest $request, CreateGroup $createGroup): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $group = $createGroup->handle($user, $request->name(), $request->type(), $request->locale());

        return to_route('groups.show', ['group' => $group->id]);
    }
}
