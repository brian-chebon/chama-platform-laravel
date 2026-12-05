<?php

declare(strict_types=1);

namespace App\Domain\Payments\Exceptions;

use DomainException;

/**
 * An Idempotency-Key already used for a different payment (SPEC §13): the API answers 422 `idempotency_conflict`, so
 * the app knows to make a new key rather than show the person a rule they broke.
 */
final class IdempotencyKeyReused extends DomainException
{
    public static function forDifferentPayment(): self
    {
        return new self(__('This Idempotency-Key was already used for a different payment. Send a new key.'));
    }
}
