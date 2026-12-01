<?php

declare(strict_types=1);

namespace App\Domain\Groups\Enums;

enum MembershipStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Suspended = 'suspended';
    case Exited = 'exited';
}
