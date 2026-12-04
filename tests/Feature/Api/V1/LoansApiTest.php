<?php

declare(strict_types=1);

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;
use Tests\Concerns\InteractsWithLoans;

uses(InteractsWithGroups::class, InteractsWithLoans::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);

    [$this->treasurer, $this->chair, $this->borrower, $this->guarantor, $this->bystander, $this->product] = resolve(CurrentGroup::class)->run($this->group, function (): array {
        $make = fn (MembershipRole $role, string $no) => Membership::factory()->role($role)
            ->for(User::factory()->create(['name' => "Person {$no}", 'phone' => "+2547000000{$no}"]))
            ->create(['member_no' => "00{$no}", 'joined_at' => '2025-12-01']);
        $members = [$make(MembershipRole::Treasurer, '01'), $make(MembershipRole::Chairperson, '02'), $make(MembershipRole::Member, '03'), $make(MembershipRole::Member, '04'), $make(MembershipRole::Member, '05')];
        $this->saveFor($members[2], 2_000_000);
        $this->saveFor($members[3], 3_000_000);

        return [...$members, $this->loanProduct()];
    });

    resolve(CurrentGroup::class)->forget();
    $this->url = fn (string $path): string => "/api/v1/groups/{$this->group->id}/".ltrim($path, '/');
    $this->as = function (Membership $member): void {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($member->user, ['read', 'pay']);
    };
});

it('lists the products and quotes a loan without saving anything', function (): void {
    ($this->as)($this->borrower);

    $this->getJson(($this->url)('loan-products'))->assertOk()->assertJsonPath('data.0.name', 'Development')->assertJsonPath('data.0.fee.rate_bp', 100);

    $this->postJson(($this->url)("loan-products/{$this->product->id}/quote"), ['principal_minor' => 3_000_000])
        ->assertOk()
        ->assertJsonPath('data.eligible', true)
        ->assertJsonPath('data.limit.minor', 6_000_000)
        ->assertJsonPath('data.net_disbursement.minor', 2_970_000)
        ->assertJsonCount(3, 'data.schedule.rows');

    $this->postJson(($this->url)("loan-products/{$this->product->id}/quote"), ['principal_minor' => 7_000_000])
        ->assertOk()->assertJsonPath('data.eligible', false);

    expect(resolve(CurrentGroup::class)->run($this->group, fn (): int => Loan::query()->count()))->toBe(0);
});

it('runs a loan from application to approval through the API', function (): void {
    ($this->as)($this->borrower);
    $loan = $this->postJson(($this->url)('loans'), [
        'product_id' => $this->product->id,
        'principal_minor' => 3_000_000,
        'purpose' => 'A dairy cow',
        'guarantors' => [['member_id' => $this->guarantor->id, 'amount_minor' => 1_000_000]],
    ])->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.guarantors.0.status', 'pending')->json('data.id');

    ($this->as)($this->guarantor);
    $this->getJson(($this->url)('loans'))->assertOk()->assertJsonPath('data.0.id', $loan);
    $this->postJson(($this->url)("loans/{$loan}/guarantee"), ['approve' => true])->assertOk()->assertJsonPath('data.guarantors.0.status', 'accepted');

    ($this->as)($this->borrower);
    $this->postJson(($this->url)("loans/{$loan}/submit"))->assertOk()->assertJsonPath('data.status', 'submitted');

    ($this->as)($this->treasurer);
    $this->getJson(($this->url)('loans?status=submitted'))->assertOk()->assertJsonCount(1, 'data');
    $this->postJson(($this->url)("loans/{$loan}/recommend"), ['reason' => 'Saves every month'])->assertOk()->assertJsonPath('data.approval.status', 'pending');
    $this->postJson(($this->url)("loans/{$loan}/decision"), ['approve' => true])->assertUnprocessable()->assertJsonPath('code', 'domain_rule');

    ($this->as)($this->chair);
    $this->postJson(($this->url)("loans/{$loan}/decision"), ['approve' => true, 'note' => 'Agreed'])
        ->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.approval.checker.name', 'Person 02');

    $this->postJson(($this->url)("loans/{$loan}/decision"), ['approve' => true])->assertNotFound();
});

it('keeps loans private to the borrower, their guarantors and the officials', function (): void {
    $loan = resolve(CurrentGroup::class)->run($this->group, fn (): Loan => $this->draftLoan($this->product, $this->borrower, 100_000, [[$this->guarantor, 100_000]]));

    ($this->as)($this->bystander);
    $this->getJson(($this->url)("loans/{$loan->id}"))->assertNotFound();
    $this->getJson(($this->url)('loans'))->assertOk()->assertJsonCount(0, 'data');
    $this->postJson(($this->url)("loans/{$loan->id}/cancel"))->assertNotFound();

    ($this->as)($this->treasurer);
    $this->getJson(($this->url)("loans/{$loan->id}"))->assertOk()->assertJsonPath('data.member.member_no', '0003');
});

it('lets only officials apply for someone else, or decide', function (): void {
    ($this->as)($this->bystander);
    $this->postJson(($this->url)('loans'), ['product_id' => $this->product->id, 'principal_minor' => 100_000, 'member_id' => $this->borrower->id])->assertForbidden();

    ($this->as)($this->treasurer);
    $this->postJson(($this->url)('loans'), ['product_id' => $this->product->id, 'principal_minor' => 100_000, 'member_id' => $this->borrower->id])
        ->assertCreated()->assertJsonPath('data.member.member_no', '0003');

    $loan = resolve(CurrentGroup::class)->run($this->group, fn (): Loan => $this->submittedLoan($this->product, $this->borrower, 100_000, [[$this->guarantor, 100_000]]));

    ($this->as)($this->guarantor);
    $this->postJson(($this->url)("loans/{$loan->id}/recommend"), ['reason' => 'Mine to say'])->assertForbidden();
});

it('treats another group\'s product or member as unknown', function (): void {
    $elsewhere = $this->createGroupWithChart(['name' => 'Elsewhere']);
    [$stranger, $foreignProduct] = resolve(CurrentGroup::class)->run($elsewhere, fn (): array => [$this->createMember(), $this->loanProduct()]);
    resolve(CurrentGroup::class)->forget();

    ($this->as)($this->borrower);
    $this->postJson(($this->url)('loans'), [
        'product_id' => $foreignProduct->id,
        'principal_minor' => 100_000,
    ])->assertUnprocessable()->assertJsonValidationErrors(['product_id']);
    $this->postJson(($this->url)('loans'), [
        'product_id' => $this->product->id,
        'principal_minor' => 100_000,
        'guarantors' => [['member_id' => $stranger->id, 'amount_minor' => 100]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['guarantors.0.member_id']);

    expect(resolve(CurrentGroup::class)->run($this->group, fn (): int => Loan::query()->where('status', LoanStatus::Draft)->count()))->toBe(0);
});

it('explains why a submission fails, as problem+json', function (): void {
    ($this->as)($this->borrower);
    $loan = $this->postJson(($this->url)('loans'), ['product_id' => $this->product->id, 'principal_minor' => 100_000])->json('data.id');

    $this->postJson(($this->url)("loans/{$loan}/submit"))
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'domain_rule')
        ->assertJsonPath('detail', "This loan can't go ahead: This loan needs 1 guarantor.");
});
