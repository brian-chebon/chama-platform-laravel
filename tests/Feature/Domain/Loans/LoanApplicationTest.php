<?php

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Loans\Actions\ApplyForLoan;
use App\Domain\Loans\Actions\CancelLoan;
use App\Domain\Loans\Actions\RespondToGuarantee;
use App\Domain\Loans\Actions\SaveLoanProduct;
use App\Domain\Loans\Actions\SubmitLoan;
use App\Domain\Loans\Enums\GuaranteeStatus;
use App\Domain\Loans\Enums\InterestMethod;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Exceptions\InvalidLoan;
use App\Domain\Loans\LoanEligibility;
use App\Domain\Loans\Models\Loan;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithGroups;
use Tests\Concerns\InteractsWithLoans;

uses(InteractsWithGroups::class, InteractsWithLoans::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->actingInGroup($this->createGroupWithChart());
    $this->treasurer = $this->createMember(MembershipRole::Treasurer);
    $this->borrower = $this->createMember();
    $this->guarantor = $this->createMember();
    $this->product = $this->loanProduct();
    $this->saveFor($this->borrower, 2_000_000);  // KES 20,000: a limit of 60,000
    $this->saveFor($this->guarantor, 3_000_000);
});

describe('products', function (): void {
    it('works out the fee as a fixed amount, a share of the principal, or nothing', function (): void {
        $share = $this->product;
        $fixed = $this->loanProduct(['name' => 'Emergency', 'fee_bp' => null, 'fee_minor' => Money::parse('200')]);
        $none = $this->loanProduct(['name' => 'Welfare', 'fee_bp' => null]);

        expect($share->feeFor(Money::parse('10000.50'))->minor)->toBe(10001) // 1% of 1,000,050 cents, half up
            ->and($fixed->feeFor(Money::parse('10000'))->minor)->toBe(20000)
            ->and($none->feeFor(Money::parse('10000'))->isZero())->toBeTrue();
    });

    it('refuses terms no chama means', function (array $overrides, string $message): void {
        expect(fn () => $this->loanProduct(['name' => 'Bad', ...$overrides]))->toThrow(InvalidLoan::class, $message);
    })->with([
        'no name' => [['name' => '  '], 'Give the product a name.'],
        'term of 0' => [['term_months' => 0], 'The term must be from 1 to 60 months.'],
        'term of 61' => [['term_months' => 61], 'The term must be from 1 to 60 months.'],
        'a percentage typed as basis points' => [['rate_bp' => 10_000], 'The interest rate must be from 0% to 10% a month.'],
        'both kinds of fee' => [['fee_minor' => Money::parse('100')], 'Give the processing fee as an amount or a percentage, not both.'],
        'a fee over 20%' => [['fee_bp' => 2_500], 'A processing fee must be more than zero, and at most 20% of the loan.'],
        'grace of 61 days' => [['grace_days' => 61], 'Grace days must be from 0 to 60.'],
        'six guarantors' => [['guarantors_required' => 6], 'A product can ask for 0 to 5 guarantors.'],
    ]);

    it('keeps the database from holding two kinds of fee', function (): void {
        expect(fn () => DB::table('loan_products')->where('id', $this->product->id)->update(['fee_minor' => 100]))
            ->toThrow(QueryException::class);
    })->skip(fn (): bool => DB::getDriverName() === 'sqlite', 'CHECK constraints are added on MySQL and PostgreSQL');
});

describe('applying', function (): void {
    it('copies the product terms onto a draft and asks the guarantors', function (): void {
        $loan = $this->draftLoan($this->product, $this->borrower, 3_000_000, [[$this->guarantor, 1_000_000]]);

        expect($loan->status)->toBe(LoanStatus::Draft)
            ->and($loan->principal_minor->minor)->toBe(3_000_000)
            ->and($loan->fee_minor->minor)->toBe(30_000)
            ->and($loan->rate_bp)->toBe(100)
            ->and($loan->interest_method)->toBe(InterestMethod::Flat)
            ->and($loan->applied_by)->toBe($this->borrower->id)
            ->and($loan->guarantors)->toHaveCount(1)
            ->and($loan->guarantors->first()->status)->toBe(GuaranteeStatus::Pending);

        // Changing the product later leaves the loan's terms alone.
        resolve(SaveLoanProduct::class)->handle([...$this->product->only(['name', 'term_months', 'savings_multiple_bp']), 'interest_method' => InterestMethod::Reducing, 'rate_bp' => 300], $this->product);

        expect($loan->refresh()->rate_bp)->toBe(100)->and($loan->interest_method)->toBe(InterestMethod::Flat);
    });

    it('refuses a guarantor who is the borrower, named twice, or not active', function (): void {
        $exited = $this->createMember();
        $exited->forceFill(['status' => MembershipStatus::Exited])->save();

        expect(fn () => $this->draftLoan($this->product, $this->borrower, 100_000, [[$this->borrower, 100]]))->toThrow(InvalidLoan::class, 'own loan')
            ->and(fn () => $this->draftLoan($this->product, $this->borrower, 100_000, [[$this->guarantor, 100], [$this->guarantor, 200]]))->toThrow(InvalidLoan::class, 'named once')
            ->and(fn () => $this->draftLoan($this->product, $this->borrower, 100_000, [[$exited, 100]]))->toThrow(InvalidLoan::class, "isn't an active member");
    });

    it('refuses a product that is switched off', function (): void {
        $off = $this->loanProduct(['name' => 'Old', 'active' => false]);

        expect(fn () => $this->draftLoan($off, $this->borrower, 100_000))->toThrow(InvalidLoan::class, 'no longer offered');
    });

    it('quotes the schedule, fee and limit before applying', function (): void {
        $quote = resolve(LoanEligibility::class)->quote($this->product, $this->borrower, Money::parse('30000'), CarbonImmutable::now());

        expect($quote->eligible())->toBeTrue()
            ->and($quote->limit->minor)->toBe(6_000_000)
            ->and($quote->fee->minor)->toBe(30_000)
            ->and($quote->net()->minor)->toBe(2_970_000)
            ->and($quote->schedule->rows)->toHaveCount(3)
            ->and($quote->schedule->totalInterest()->minor)->toBe(90_000); // 1% × 3 months on 30,000

        $tooMuch = resolve(LoanEligibility::class)->quote($this->product, $this->borrower, Money::parse('60000.01'), CarbonImmutable::now());

        expect($tooMuch->eligible())->toBeFalse()
            ->and($tooMuch->problems[0])->toContain('KES 60,000.00')->toContain('3×');
    });
});

describe('guarantors answering', function (): void {
    it('lets a guarantor accept within their free savings, once', function (): void {
        $loan = $this->draftLoan($this->product, $this->borrower, 3_000_000, [[$this->guarantor, 1_000_000]]);
        $pledge = resolve(RespondToGuarantee::class)->handle($loan, $this->guarantor, true);

        expect($pledge->status)->toBe(GuaranteeStatus::Accepted)
            ->and($pledge->responded_at)->not->toBeNull()
            ->and(fn () => resolve(RespondToGuarantee::class)->handle($loan, $this->guarantor, false))->toThrow(InvalidLoan::class, 'already answered');
    });

    it('refuses a pledge bigger than the guarantor\'s free savings', function (): void {
        $loan = $this->draftLoan($this->product, $this->borrower, 3_000_000, [[$this->guarantor, 3_000_001]]);

        expect(fn () => resolve(RespondToGuarantee::class)->handle($loan, $this->guarantor, true))
            ->toThrow(InvalidLoan::class, 'more than your free savings of KES 30,000.00');
    });

    it('only asks the people named', function (): void {
        $loan = $this->draftLoan($this->product, $this->borrower, 3_000_000, [[$this->guarantor, 1_000_000]]);

        expect(fn () => resolve(RespondToGuarantee::class)->handle($loan, $this->treasurer, true))->toThrow(InvalidLoan::class, "aren't a guarantor");
    });

    it('locks pledged savings while the loan is open, and frees them when it closes', function (): void {
        $eligibility = resolve(LoanEligibility::class);
        $loan = $this->submittedLoan($this->product, $this->borrower, 3_000_000, [[$this->guarantor, 1_000_000]]);

        expect($eligibility->freeSavings($this->guarantor)->minor)->toBe(2_000_000);

        resolve(CancelLoan::class)->handle($loan);

        expect($eligibility->freeSavings($this->guarantor)->minor)->toBe(3_000_000);
    });
});

describe('submitting', function (): void {
    it('submits a draft that meets every rule', function (): void {
        $loan = $this->submittedLoan($this->product, $this->borrower, 3_000_000, [[$this->guarantor, 1_000_000]]);

        expect($loan->status)->toBe(LoanStatus::Submitted)->and($loan->submitted_at)->not->toBeNull();
    });

    it('waits until every guarantor has answered', function (): void {
        $loan = $this->draftLoan($this->product, $this->borrower, 3_000_000, [[$this->guarantor, 1_000_000]]);

        expect(fn () => resolve(SubmitLoan::class)->handle($loan))->toThrow(InvalidLoan::class, 'Every guarantor has to answer first.');
    });

    it('needs the product\'s number of accepted guarantors', function (): void {
        $loan = $this->draftLoan($this->product, $this->borrower, 3_000_000, [[$this->guarantor, 1_000_000]]);
        resolve(RespondToGuarantee::class)->handle($loan, $this->guarantor, false);

        expect(fn () => resolve(SubmitLoan::class)->handle($loan))->toThrow(InvalidLoan::class, 'This loan needs 1 guarantor.');
    });

    it('holds a new member back until the minimum membership has passed', function (): void {
        $this->borrower->forceFill(['joined_at' => '2026-02-01'])->save();
        $loan = $this->draftLoan($this->product, $this->borrower, 100_000, [[$this->guarantor, 100_000]]);
        resolve(RespondToGuarantee::class)->handle($loan, $this->guarantor, true);

        expect(fn () => resolve(SubmitLoan::class)->handle($loan))->toThrow(InvalidLoan::class, 'at least 3 months');

        $this->travelTo(CarbonImmutable::parse('2026-05-01 09:00', 'Africa/Nairobi'));

        expect(resolve(SubmitLoan::class)->handle($loan)->status)->toBe(LoanStatus::Submitted);
    });

    it('counts other open loans against the limit', function (): void {
        $this->submittedLoan($this->product, $this->borrower, 4_000_000, [[$this->guarantor, 1_000_000]]);
        $second = $this->draftLoan($this->product, $this->borrower, 2_000_001, [[$this->guarantor, 1_000_000]]);
        resolve(RespondToGuarantee::class)->handle($second, $this->guarantor, true);

        expect(fn () => resolve(SubmitLoan::class)->handle($second))->toThrow(InvalidLoan::class, 'more than the limit of KES 60,000.00');
    });

    it('takes pledges the borrower has given off their own limit', function (): void {
        $other = $this->createMember();
        $this->saveFor($other, 5_000_000);
        // The borrower stands guarantor for KES 10,000 of someone else's loan: their free savings fall to 10,000.
        $this->submittedLoan($this->product, $other, 1_000_000, [[$this->borrower, 1_000_000]]);

        $loan = $this->draftLoan($this->product, $this->borrower, 3_000_001, [[$this->guarantor, 1_000_000]]);
        resolve(RespondToGuarantee::class)->handle($loan, $this->guarantor, true);

        expect(fn () => resolve(SubmitLoan::class)->handle($loan))->toThrow(InvalidLoan::class, 'limit of KES 30,000.00');
    });

    it('turns away a member with a defaulted loan', function (): void {
        $old = $this->submittedLoan($this->product, $this->borrower, 100_000, [[$this->guarantor, 100_000]]);
        $old->forceFill(['status' => LoanStatus::Defaulted])->save();
        $loan = $this->draftLoan($this->product, $this->borrower, 100_000, [[$this->guarantor, 100_000]]);
        resolve(RespondToGuarantee::class)->handle($loan, $this->guarantor, true);

        expect(fn () => resolve(SubmitLoan::class)->handle($loan))->toThrow(InvalidLoan::class, 'defaulted loan');
    });

    it('only submits a draft', function (): void {
        $loan = $this->submittedLoan($this->product, $this->borrower, 100_000, [[$this->guarantor, 100_000]]);

        expect(fn () => resolve(SubmitLoan::class)->handle($loan))->toThrow(InvalidLoan::class, "can't be submitted while it is submitted");
    });
});

describe('cancelling', function (): void {
    it('withdraws a loan before the money goes out, and not after', function (): void {
        $loan = $this->draftLoan($this->product, $this->borrower, 100_000);

        expect(resolve(CancelLoan::class)->handle($loan)->status)->toBe(LoanStatus::Cancelled)
            ->and(fn () => resolve(CancelLoan::class)->handle($loan))->toThrow(InvalidLoan::class, "can't be cancelled");
    });

    it('applies through an official on a member\'s behalf', function (): void {
        $loan = resolve(ApplyForLoan::class)->handle($this->product, $this->borrower, Money::parse('1000'), [], null, $this->treasurer);

        expect($loan->applied_by)->toBe($this->treasurer->id)->and($loan->member_id)->toBe($this->borrower->id)->and($loan->purpose)->toBeNull();
        expect(Loan::query()->count())->toBe(1);
    });
});
