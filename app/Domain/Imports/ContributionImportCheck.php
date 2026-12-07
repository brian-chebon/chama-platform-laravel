<?php

declare(strict_types=1);

namespace App\Domain\Imports;

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;

/**
 * What {@see ContributionImport::check()} made of a file: the contributions to record, and what is wrong with the other
 * rows. [fingerprint] names the file's contents, so importing the same file again records nothing twice.
 */
final class ContributionImportCheck
{
    /** @var list<array{line: int, member: Membership, schedule: ContributionSchedule, amount: Money, method: PaymentMethod, received_on: CarbonImmutable}> */
    public array $rows = [];

    /** @var array<int, string> by line number; 0 is the file as a whole */
    public array $errors = [];

    public function __construct(public readonly string $fingerprint) {}

    public function add(int $line, Membership $member, ContributionSchedule $schedule, Money $amount, PaymentMethod $method, CarbonImmutable $receivedOn): void
    {
        $this->rows[] = ['line' => $line, 'member' => $member, 'schedule' => $schedule, 'amount' => $amount, 'method' => $method, 'received_on' => $receivedOn];
    }

    public function fail(int $line, string $error): void
    {
        $this->errors[$line] = $error;
    }

    public function passed(): bool
    {
        return $this->errors === [] && $this->rows !== [];
    }

    public function total(): Money
    {
        return array_reduce($this->rows, fn (Money $sum, array $row): Money => $sum->plus($row['amount']), Money::zero());
    }

    /**
     * The idempotency key of one row's contribution.
     */
    public function key(int $line): string
    {
        return "import:{$this->fingerprint}:{$line}";
    }
}
