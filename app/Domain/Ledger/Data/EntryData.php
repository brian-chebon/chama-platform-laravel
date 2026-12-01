<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Data;

use App\Domain\Ledger\Enums\EntryType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A posting to hand to LedgerService::post().
 *
 * The idempotency key makes retries safe: posting the same key twice in a group returns the first entry instead of
 * writing a second one. Callers derive it from the thing being recorded, such as "mpesa:{receipt}".
 */
final readonly class EntryData
{
    /**
     * @param  list<LineData>  $lines
     */
    public function __construct(
        public EntryType $type,
        public string $description,
        public array $lines,
        public ?CarbonImmutable $effectiveDate = null,
        public ?string $idempotencyKey = null,
        public ?Model $source = null,
        public ?int $createdBy = null,
        public ?string $reversalOfId = null,
    ) {}
}
