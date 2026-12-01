<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use Throwable;

/**
 * Marks an exception that means "the request breaks a business rule", as opposed to a bug. The API answers these with
 * 422 and the code `domain_rule`, and shows the exception's message, so messages must be safe for the person to read.
 */
interface DomainRuleViolation extends Throwable {}
