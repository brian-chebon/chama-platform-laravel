<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Groups\Models\Membership;

/**
 * Reads the account number a member typed when paying the paybill: their member number. People type it loosely
 * ("7", "0007", "#0007", "m 0007"), so spaces, punctuation and leading zeros don't matter. Run inside the group.
 */
final class MemberAccounts
{
    public function find(?string $billRef): ?Membership
    {
        $typed = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $billRef));

        if ($typed === '') {
            return null;
        }

        $exact = Membership::query()->where('member_no', $typed)->first();

        if ($exact instanceof Membership) {
            return $exact;
        }

        // "M7" or "7" for member 0007: compare the number, ignoring a letter prefix and leading zeros.
        if (preg_match('/^[A-Z]{0,3}0*(\d{1,10})$/', $typed, $match) !== 1) {
            return null;
        }

        $candidates = Membership::query()
            ->where('member_no', 'like', '%'.$match[1])
            ->get();

        $found = $candidates->filter(fn (Membership $member): bool => ltrim($member->member_no, '0') === $match[1]);

        return $found->count() === 1 ? $found->first() : null;
    }
}
