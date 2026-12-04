<?php

declare(strict_types=1);

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanProduct;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithGroups;
use Tests\Concerns\InteractsWithLoans;

// The loans pages (SPEC §7, §16): a member applies, a guarantor answers, two officials decide, the treasurer pays out
// and records repayments.

uses(InteractsWithGroups::class, InteractsWithLoans::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart();
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);

    [$this->chair, $this->treasurer, $this->borrower, $this->guarantor, $this->bystander, $this->product] = ($this->inGroup)(function (): array {
        $official = fn (MembershipRole $role) => Membership::factory()->role($role)->for(User::factory()->withTwoFactor())->create(['joined_at' => '2025-12-01']);
        $members = [
            $official(MembershipRole::Chairperson),
            $official(MembershipRole::Treasurer),
            Membership::factory()->create(['joined_at' => '2025-12-01']),
            Membership::factory()->create(['joined_at' => '2025-12-01']),
            Membership::factory()->create(['joined_at' => '2025-12-01']),
        ];
        $this->saveFor($members[2], 2_000_000);
        $this->saveFor($members[3], 3_000_000);

        return [...$members, $this->loanProduct()];
    });

    resolve(CurrentGroup::class)->forget();
});

it('shows a member the products, their limit and their free savings', function (): void {
    $this->actingAs($this->borrower->user)
        ->get(route('groups.loans.index', $this->group->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page): AssertableInertia => $page
            ->component('groups/loans')
            ->where('freeSavings.formatted', 'KES 20,000.00')
            ->where('products.0.name', 'Development')
            ->where('products.0.my_limit.formatted', 'KES 60,000.00')
            ->where('canApply', true)
            ->where('canApplyForOthers', false)
            ->where('canManageProducts', false));
});

it('takes a loan from application to repayment through the pages', function (): void {
    $this->actingAs($this->borrower->user)
        ->post(route('groups.loans.store', $this->group->id), [
            'product_id' => $this->product->id,
            'amount' => '30,000',
            'purpose' => 'A dairy cow',
            'guarantors' => [['member_id' => $this->guarantor->id, 'amount' => '10,000'], ['member_id' => '', 'amount' => '']],
        ])
        ->assertSessionHasNoErrors();

    $loan = ($this->inGroup)(fn (): Loan => Loan::query()->sole());
    $args = ['group' => $this->group->id, 'loan' => $loan->id];

    expect($loan->principal_minor->minor)->toBe(3_000_000)->and($loan->status)->toBe(LoanStatus::Draft);

    $this->actingAs($this->guarantor->user)
        ->get(route('groups.loans.show', $args))
        ->assertInertia(fn (Assert $page): AssertableInertia => $page->component('groups/loan')->where('can.answer', true)->where('can.submit', false));
    $this->post(route('groups.loans.guarantee', $args), ['approve' => '1'])->assertSessionHasNoErrors();

    $this->actingAs($this->borrower->user)->post(route('groups.loans.submit', $args))->assertSessionHasNoErrors();

    $this->actingAs($this->treasurer->user)
        ->get(route('groups.loans.show', $args))
        ->assertInertia(fn (Assert $page): AssertableInertia => $page->where('can.recommend', true)->where('can.decide', false));
    $this->post(route('groups.loans.recommend', $args), ['reason' => 'Saves every month'])->assertSessionHasNoErrors();
    $this->get(route('groups.loans.show', $args))->assertInertia(fn (Assert $page): AssertableInertia => $page->where('can.decide', false));

    $this->actingAs($this->chair->user)->post(route('groups.loans.decision', $args), ['approve' => '1', 'note' => 'Agreed'])->assertSessionHasNoErrors();

    $this->actingAs($this->treasurer->user)
        ->post(route('groups.loans.disburse', $args), ['method' => 'cash', 'disbursed_on' => '2026-04-10'])
        ->assertSessionHasNoErrors();
    $this->post(route('groups.loans.repayments.store', $args), ['amount' => 'KES 10,300', 'method' => 'mpesa', 'received_on' => '2026-04-10'])
        ->assertSessionHasNoErrors();

    ($this->inGroup)(function () use ($loan): void {
        $loan->refresh()->load('installments');

        expect($loan->status)->toBe(LoanStatus::Active)
            ->and($loan->outstanding()->minor)->toBe(2_060_000)
            ->and(resolve(LedgerService::class)->balance(AccountCode::LoansReceivable, $this->borrower)->minor)->toBe(2_000_000);
    });

    $this->actingAs($this->borrower->user)
        ->get(route('groups.loans.show', $args))
        ->assertInertia(fn (Assert $page): AssertableInertia => $page
            ->where('loan.status', 'active')
            ->has('loan.installments', 3)
            ->has('loan.repayments', 1)
            ->where('loan.approval.checker.name', $this->chair->user->name)
            ->where('can.repay', false));
});

it('shows a refused rule as a form error', function (): void {
    $loan = ($this->inGroup)(fn (): Loan => $this->draftLoan($this->product, $this->borrower, 100_000));

    $this->actingAs($this->borrower->user)
        ->from(route('groups.loans.show', ['group' => $this->group->id, 'loan' => $loan->id]))
        ->post(route('groups.loans.submit', ['group' => $this->group->id, 'loan' => $loan->id]))
        ->assertSessionHasErrors(['loan' => "This loan can't go ahead: This loan needs 1 guarantor."]);
});

it('keeps loans private and money with the treasurer', function (): void {
    $loan = ($this->inGroup)(fn (): Loan => $this->approvedLoan($this->product, $this->borrower, 100_000, [[$this->guarantor, 100_000]], $this->treasurer, $this->chair));
    $args = ['group' => $this->group->id, 'loan' => $loan->id];

    $this->actingAs($this->bystander->user)->get(route('groups.loans.show', $args))->assertNotFound();
    $this->actingAs($this->chair->user)->post(route('groups.loans.disburse', $args), ['method' => 'cash', 'disbursed_on' => '2026-04-10'])->assertForbidden();
    $this->actingAs($this->borrower->user)->post(route('groups.loans.recommend', $args), ['reason' => 'Me'])->assertForbidden();
});

it('lets the chairperson add a product in plain percentages', function (): void {
    $this->actingAs($this->chair->user)
        ->post(route('groups.loan-products.store', $this->group->id), [
            'name' => 'Emergency', 'interest_method' => 'flat', 'rate_percent' => '1.5', 'term_months' => '3',
            'savings_multiple' => '2', 'fee_type' => 'fixed', 'fee_amount' => '200', 'penalty_percent' => '5',
            'grace_days' => '3', 'guarantors_required' => '0', 'min_membership_months' => '0',
        ])
        ->assertSessionHasNoErrors();

    ($this->inGroup)(function (): void {
        $product = LoanProduct::query()->where('name', 'Emergency')->sole();

        expect($product->rate_bp)->toBe(150)
            ->and($product->savings_multiple_bp)->toBe(20_000)
            ->and($product->fee_minor?->minor)->toBe(20_000)
            ->and($product->fee_bp)->toBeNull()
            ->and($product->penalty_bp)->toBe(500);
    });

    $this->actingAs($this->borrower->user)
        ->post(route('groups.loan-products.store', $this->group->id), ['name' => 'Mine'])
        ->assertForbidden();
});
