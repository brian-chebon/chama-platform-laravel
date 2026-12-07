<?php

declare(strict_types=1);

namespace App\Domain\Loans\Models;

use App\Domain\Approvals\Models\Approval;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use App\Domain\Loans\Enums\GuaranteeStatus;
use App\Domain\Loans\Enums\InterestMethod;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * One member's loan (SPEC §7). Its terms are copied from the product when it is applied for and never change after.
 *
 * @property string $id
 * @property string $group_id
 * @property string $product_id
 * @property string $member_id
 * @property Money $principal_minor
 * @property InterestMethod $interest_method
 * @property int $rate_bp
 * @property int $term_months
 * @property Money $fee_minor
 * @property int $penalty_bp
 * @property int $grace_days
 * @property string|null $purpose
 * @property LoanStatus $status
 * @property string $applied_by
 * @property Carbon|null $submitted_at
 * @property Carbon|null $decided_at
 * @property Carbon|null $disbursed_on
 * @property PaymentMethod|null $disbursement_method
 * @property string|null $disbursement_entry_id
 * @property string|null $fee_entry_id
 * @property Carbon|null $repaid_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $defaulted_on
 * @property Carbon|null $written_off_on
 * @property Money|null $recovered_minor
 * @property Money|null $written_off_minor
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read LoanProduct $product
 * @property-read Membership $member
 * @property-read Collection<int, LoanGuarantor> $guarantors
 * @property-read Collection<int, LoanInstallment> $installments
 * @property-read Collection<int, LoanRepayment> $repayments
 */
#[Fillable(['group_id', 'product_id', 'member_id', 'principal_minor', 'interest_method', 'rate_bp', 'term_months', 'fee_minor', 'penalty_bp', 'grace_days', 'purpose', 'status', 'applied_by'])]
class Loan extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'principal_minor' => MoneyCast::class,
            'interest_method' => InterestMethod::class,
            'rate_bp' => 'integer',
            'term_months' => 'integer',
            'fee_minor' => MoneyCast::class,
            'penalty_bp' => 'integer',
            'grace_days' => 'integer',
            'status' => LoanStatus::class,
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'disbursed_on' => 'date',
            'disbursement_method' => PaymentMethod::class,
            'repaid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'defaulted_on' => 'date',
            'written_off_on' => 'date',
            'recovered_minor' => MoneyCast::class,
            'written_off_minor' => MoneyCast::class,
        ];
    }

    /**
     * @return BelongsTo<LoanProduct, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(LoanProduct::class, 'product_id');
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'member_id');
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'applied_by');
    }

    /**
     * @return HasMany<LoanGuarantor, $this>
     */
    public function guarantors(): HasMany
    {
        return $this->hasMany(LoanGuarantor::class);
    }

    /**
     * @return HasMany<LoanInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(LoanInstallment::class)->orderBy('number');
    }

    /**
     * @return HasMany<LoanRepayment, $this>
     */
    public function repayments(): HasMany
    {
        return $this->hasMany(LoanRepayment::class);
    }

    /**
     * @return MorphMany<Approval, $this>
     */
    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'subject');
    }

    public function isStatus(LoanStatus ...$statuses): bool
    {
        return in_array($this->status, $statuses, true);
    }

    /**
     * What the borrower receives: the principal less the processing fee.
     */
    public function netDisbursement(): Money
    {
        return $this->principal_minor->minus($this->fee_minor);
    }

    /**
     * The sum the accepted guarantors have pledged.
     */
    public function guaranteed(): Money
    {
        return $this->guarantors
            ->where('status', GuaranteeStatus::Accepted)
            ->reduce(fn (Money $sum, LoanGuarantor $g): Money => $sum->plus($g->amount_minor), Money::zero());
    }

    /**
     * Penalties, interest and principal still owed across the schedule; zero before disbursement.
     */
    public function outstanding(): Money
    {
        return $this->installments->reduce(fn (Money $sum, LoanInstallment $i): Money => $sum->plus($i->owed()), Money::zero());
    }

    /**
     * How many days the oldest unpaid installment is late on $today; 0 when none is.
     */
    public function daysLate(CarbonImmutable $today): int
    {
        $oldest = $this->installments
            ->filter(fn (LoanInstallment $i): bool => $i->paid_on === null)
            ->min(fn (LoanInstallment $i): string => $i->due_on->toDateString());

        // Calendar days in $today's timezone: a due date read as UTC midnight would be a few hours off in Nairobi.
        return $oldest === null ? 0 : max(0, (int) CarbonImmutable::parse($oldest, $today->getTimezone())->diffInDays($today->startOfDay(), false));
    }

    /**
     * Principal still owed: what Loans receivable (1100) holds for this loan.
     */
    public function principalOutstanding(): Money
    {
        return $this->installments->reduce(
            fn (Money $sum, LoanInstallment $i): Money => $sum->plus($i->principal_minor->minus($i->principal_paid_minor)),
            Money::zero(),
        );
    }
}
