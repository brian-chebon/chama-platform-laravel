<?php

declare(strict_types=1);

namespace App\Domain\Approvals\Exceptions;

use App\Domain\Shared\DomainRuleViolation;
use DomainException;

/**
 * A request or decision that breaks the two-official rule (SPEC §1, CLAUDE.md rule 5).
 */
final class ApprovalRefused extends DomainException implements DomainRuleViolation
{
    public static function notOfficial(): self
    {
        return new self('Only officials can ask for or give an approval.');
    }

    public static function ownRequest(): self
    {
        return new self('Another official has to approve this: you asked for it.');
    }

    public static function alreadyDecided(): self
    {
        return new self('This request has already been decided.');
    }

    public static function alreadyRequested(): self
    {
        return new self('A request for this is already waiting for approval.');
    }

    public static function reasonMissing(): self
    {
        return new self('Give a reason, so the other officials know why.');
    }
}
