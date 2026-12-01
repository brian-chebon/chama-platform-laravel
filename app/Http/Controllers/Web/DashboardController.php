<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domain\Groups\Enums\GroupType;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /dashboard: straight to the person's first group, or a page to start one if they have none yet.
 */
final class DashboardController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $first = $user->memberships()->where('status', MembershipStatus::Active)->oldest()->first();

        if ($first !== null) {
            return to_route('groups.show', ['group' => $first->group_id]);
        }

        return Inertia::render('dashboard', [
            'groupTypes' => array_map(fn (GroupType $type): string => $type->value, GroupType::cases()),
        ]);
    }
}
