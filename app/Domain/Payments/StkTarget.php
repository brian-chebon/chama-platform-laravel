<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Fines\Models\Fine;
use App\Domain\Loans\Models\Loan;
use App\Domain\Payments\Models\MpesaStkRequest;

/**
 * What an M-Pesa prompt pays for (SPEC §10): a contribution to a schedule, a fine, or a loan repayment. Exactly one of
 * the three columns is set on the request row; a database CHECK holds that too.
 */
final readonly class StkTarget
{
    private function __construct(
        public ?ContributionSchedule $schedule = null,
        public ?Fine $fine = null,
        public ?Loan $loan = null,
    ) {}

    public static function contribution(ContributionSchedule $schedule): self
    {
        return new self(schedule: $schedule);
    }

    public static function fine(Fine $fine): self
    {
        return new self(fine: $fine);
    }

    public static function loan(Loan $loan): self
    {
        return new self(loan: $loan);
    }

    /**
     * The request row's columns for this target.
     *
     * @return array{schedule_id: string|null, fine_id: string|null, loan_id: string|null}
     */
    public function columns(): array
    {
        return [
            'schedule_id' => $this->schedule?->getKey(),
            'fine_id' => $this->fine?->getKey(),
            'loan_id' => $this->loan?->getKey(),
        ];
    }

    /**
     * Whether an earlier request was for the same thing.
     */
    public function matches(MpesaStkRequest $request): bool
    {
        return $request->only(['schedule_id', 'fine_id', 'loan_id']) === $this->columns();
    }

    /**
     * The words on the person's M-Pesa prompt (TransactionDesc, at most 13 characters).
     */
    public function description(): string
    {
        return mb_substr(match (true) {
            $this->schedule instanceof ContributionSchedule => $this->schedule->name,
            $this->fine instanceof Fine => 'Fine',
            default => 'Loan',
        }, 0, 13);
    }
}
