<?php

declare(strict_types=1);

namespace App\Domain\Identity\Email;

/**
 * What a valid, unexpired confirmation link would do if it were opened now.
 */
enum EmailLinkState: string
{
    /** The link is for the address waiting to be confirmed. */
    case Ready = 'ready';

    /** The address is already the person's confirmed email (the link was used before). */
    case Confirmed = 'confirmed';

    /** The person has asked for a different address since. */
    case Outdated = 'outdated';

    /** Someone else confirmed this address first. */
    case Taken = 'taken';
}
