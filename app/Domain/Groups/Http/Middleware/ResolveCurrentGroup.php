<?php

declare(strict_types=1);

namespace App\Domain\Groups\Http\Middleware;

use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the current group from the {group} route parameter, for routes like /groups/{group}/members.
 *
 * The user must hold an active membership in that group. Otherwise the response is 404, not 403, so a URL never
 * confirms that another group exists (CLAUDE.md rule 1). The membership is stored on the request as "membership".
 */
final readonly class ResolveCurrentGroup
{
    public function __construct(private CurrentGroup $currentGroup) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $parameter = $request->route('group');

        $group = $parameter instanceof Group ? $parameter : Group::query()->find($parameter);

        abort_unless($user instanceof User && $group instanceof Group, 404);

        $membership = $this->currentGroup->run($group, fn () => Membership::query()
            ->where('user_id', $user->getKey())
            ->where('status', MembershipStatus::Active)
            ->first());

        abort_unless($membership instanceof Membership, 404);

        $this->currentGroup->set($group, $membership);
        $request->attributes->set('membership', $membership);

        // Controllers read the group from CurrentGroup. Removing the parameter keeps {member} and the other bound
        // models in the right argument positions.
        $request->route()?->forgetParameter('group');

        return $next($request);
    }
}
