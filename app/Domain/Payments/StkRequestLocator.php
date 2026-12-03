<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\GroupScope;
use App\Domain\Payments\Models\MpesaStkRequest;

/**
 * Finds which group a callback is for. Safaricom's callbacks name a CheckoutRequestID, not a group, so this is one of
 * the documented places that look past the tenant scope (BelongsToGroup). It reads only group_id; everything after
 * that runs inside the group with the scope back on.
 */
final readonly class StkRequestLocator
{
    public function groupFor(string $checkoutRequestId): ?Group
    {
        $groupId = MpesaStkRequest::query()
            ->withoutGlobalScope(GroupScope::class)
            ->where('checkout_request_id', $checkoutRequestId)
            ->value('group_id');

        return is_string($groupId) ? Group::query()->find($groupId) : null;
    }
}
