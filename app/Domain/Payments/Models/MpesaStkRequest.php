<?php

declare(strict_types=1);

namespace App\Domain\Payments\Models;

use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Loans\Models\Loan;
use App\Domain\Payments\Enums\ReconciliationIssueType;
use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\HeldInSuspense;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One M-Pesa Express (STK Push) prompt, from request to paid or failed (SPEC §10).
 *
 * Only a masked phone number is kept: the prompt went to the person's own phone, and support only needs to recognise it.
 *
 * @property string $id
 * @property string $group_id
 * @property string $member_id
 * @property string|null $schedule_id
 * @property string|null $fine_id
 * @property string|null $loan_id
 * @property Money $amount_minor
 * @property string $phone_masked
 * @property string $account_reference
 * @property StkStatus $status
 * @property string|null $merchant_request_id
 * @property string|null $checkout_request_id
 * @property string|null $result_code
 * @property string|null $result_desc
 * @property string|null $mpesa_receipt
 * @property Money|null $paid_amount_minor
 * @property Carbon|null $paid_at
 * @property string|null $contribution_id
 * @property string|null $journal_entry_id
 * @property Carbon|null $allocated_at
 * @property int|null $requested_by
 * @property string|null $idempotency_key
 * @property int $queries
 * @property Carbon|null $settled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Membership $member
 * @property-read ContributionSchedule|null $schedule
 * @property-read Fine|null $fine
 * @property-read Loan|null $loan
 * @property-read Contribution|null $contribution
 */
#[Fillable([
    'member_id', 'schedule_id', 'fine_id', 'loan_id', 'amount_minor', 'phone_masked', 'account_reference', 'status', 'merchant_request_id',
    'checkout_request_id', 'result_code', 'result_desc', 'mpesa_receipt', 'paid_amount_minor', 'paid_at',
    'contribution_id', 'journal_entry_id', 'allocated_at', 'requested_by', 'idempotency_key', 'queries', 'settled_at',
])]
class MpesaStkRequest extends Model implements HeldInSuspense
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_minor' => MoneyCast::class,
            'paid_amount_minor' => MoneyCast::class,
            'status' => StkStatus::class,
            'paid_at' => 'datetime',
            'settled_at' => 'datetime',
            'allocated_at' => 'datetime',
            'queries' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'member_id');
    }

    /**
     * @return BelongsTo<ContributionSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ContributionSchedule::class, 'schedule_id');
    }

    /**
     * @return BelongsTo<Fine, $this>
     */
    public function fine(): BelongsTo
    {
        return $this->belongsTo(Fine::class);
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /**
     * What the prompt pays for: `contribution`, `fine` or `loan` (StkTarget).
     */
    public function purpose(): string
    {
        return match (true) {
            $this->fine_id !== null => 'fine',
            $this->loan_id !== null => 'loan',
            default => 'contribution',
        };
    }

    /**
     * The words for what it pays, in the reader's language: the schedule's name, the fine's reason, or the loan.
     */
    public function purposeName(): string
    {
        return match ($this->purpose()) {
            'fine' => __('Fine: :reason', ['reason' => $this->fine->reason ?? '']),
            'loan' => __('Loan repayment'),
            default => $this->schedule->name ?? '',
        };
    }

    /**
     * @return BelongsTo<Contribution, $this>
     */
    public function contribution(): BelongsTo
    {
        return $this->belongsTo(Contribution::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isPending(): bool
    {
        return $this->status === StkStatus::Pending;
    }

    /**
     * Paid, but into 2900 rather than as a contribution, and not yet allocated.
     */
    public function isUnallocated(): bool
    {
        return $this->status === StkStatus::Paid && $this->contribution_id === null && $this->journal_entry_id !== null;
    }

    public function heldAmount(): Money
    {
        return $this->paid_amount_minor ?? $this->amount_minor;
    }

    public function receivedAt(): CarbonImmutable
    {
        return CarbonImmutable::instance($this->paid_at ?? $this->settled_at ?? $this->created_at ?? now());
    }

    public function suspenseIssue(): ReconciliationIssueType
    {
        return ReconciliationIssueType::UnmatchedPrompt;
    }

    public function allocationKey(): string
    {
        return "stk-allocation:{$this->getKey()}";
    }

    public function markAllocated(Membership $member, ContributionSchedule $schedule, Contribution $contribution): void
    {
        // The request keeps its own member and schedule (whom the prompt was for); the contribution says where it went.
        $this->forceFill(['contribution_id' => $contribution->getKey(), 'allocated_at' => now()])->save();
    }
}
