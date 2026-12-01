<?php

declare(strict_types=1);

namespace App\Domain\Groups\Enums;

/**
 * A person's role in one group (SPEC §1). The same person can hold different roles in different groups.
 */
enum MembershipRole: string
{
    case Member = 'member';
    case Treasurer = 'treasurer';
    case Secretary = 'secretary';
    case Chairperson = 'chairperson';

    /**
     * Officials can act for the group; they must use 2FA and are the only ones who can make or check approvals.
     */
    public function isOfficial(): bool
    {
        return $this !== self::Member;
    }

    /**
     * @return list<self>
     */
    public static function officials(): array
    {
        return [self::Treasurer, self::Secretary, self::Chairperson];
    }

    /**
     * Sanctum token abilities for this role (SPEC §12). Every member can read and pay.
     *
     * @return list<string>
     */
    public function abilities(): array
    {
        return match ($this) {
            self::Member => ['read', 'pay'],
            self::Treasurer => ['read', 'pay', 'treasurer'],
            self::Secretary => ['read', 'pay', 'secretary'],
            self::Chairperson => ['read', 'pay', 'chair'],
        };
    }
}
