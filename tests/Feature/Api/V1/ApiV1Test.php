<?php

declare(strict_types=1);

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Actions\VoidContribution;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);

    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);

    [$this->chair, $this->member, $this->other] = ($this->inGroup)(fn (): array => [
        Membership::factory()->role(MembershipRole::Chairperson)
            ->for(User::factory()->create(['name' => 'Chair Person', 'phone' => '+254700000001']))
            ->create(['member_no' => '0001', 'joined_at' => '2025-12-01']),
        Membership::factory()
            ->for(User::factory()->create(['name' => 'Wanjiku Test', 'phone' => '+254700000002']))
            ->create(['member_no' => '0002', 'joined_at' => '2025-12-01']),
        Membership::factory()
            ->for(User::factory()->create(['name' => 'Otieno Test', 'phone' => '+254700000003']))
            ->create(['member_no' => '0003', 'joined_at' => '2025-12-01']),
    ]);

    $this->schedule = ($this->inGroup)(function (): ContributionSchedule {
        $schedule = resolve(CreateSchedule::class)->handle(
            'Monthly savings', Money::parse('1000'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'),
        );
        resolve(GeneratePeriods::class)->handle($schedule, CarbonImmutable::now());

        foreach ([[$this->member, '1500', '2026-03-01'], [$this->other, '4000', '2026-03-02'], [$this->member, '700', '2026-04-01']] as [$m, $amount, $on]) {
            resolve(RecordContribution::class)->handle($m, $schedule, Money::parse($amount), PaymentMethod::Cash, CarbonImmutable::parse($on));
        }

        return $schedule;
    });

    // Group tenancy is per request in the app; clear what the setup left behind.
    resolve(CurrentGroup::class)->forget();
});

function api(string $path): string
{
    return '/api/v1/'.ltrim($path, '/');
}

describe('authentication and errors', function (): void {
    it('answers 401 as problem+json without a token', function (): void {
        $this->getJson(api('me'))
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJson(['status' => 401, 'code' => 'unauthenticated', 'instance' => '/api/v1/me']);
    });

    it('answers 404 as problem+json for an unknown route', function (): void {
        Sanctum::actingAs($this->member->user);

        $this->getJson(api('nope'))->assertNotFound()->assertJsonPath('code', 'not_found');
    });

    it('lists validation errors in the problem', function (): void {
        Sanctum::actingAs($this->member->user);

        $this->getJson(api("groups/{$this->group->id}/members/{$this->member->id}/statement?from=2026-05-01&to=2026-04-01"))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['to']]);
    });

    it('rate-limits per person', function (): void {
        RateLimiter::for('api', fn (): Limit => Limit::perMinute(2)->by('test'));
        Sanctum::actingAs($this->member->user);

        $this->getJson(api('me'))->assertOk();
        $this->getJson(api('me'))->assertOk();
        $this->getJson(api('me'))->assertTooManyRequests()->assertJsonPath('code', 'rate_limited')->assertHeader('Retry-After');
    });
});

describe('me and groups', function (): void {
    it('returns the person and their groups', function (): void {
        Sanctum::actingAs($this->member->user);

        $this->getJson(api('me'))
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Wanjiku Test')
            ->assertJsonPath('data.memberships.0.member_no', '0002')
            ->assertJsonPath('data.memberships.0.group.name', 'Umoja Women Group')
            ->assertJsonPath('data.memberships.0.abilities', ['read', 'pay']);
    });

    it('lists only groups with an active membership', function (): void {
        $other = Group::factory()->create();
        resolve(CurrentGroup::class)->run($other, fn () => Membership::factory()->for($this->member->user)
            ->status(MembershipStatus::Exited)->create());
        Sanctum::actingAs($this->member->user);

        $this->getJson(api('groups'))->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.group.id', $this->group->id);
    });

    it('summarises the group for a member, without group totals', function (): void {
        Sanctum::actingAs($this->member->user);

        $response = $this->getJson(api("groups/{$this->group->id}"))->assertOk();

        $response->assertJsonPath('data.my_balances.savings.formatted', 'KES 2,200.00')
            ->assertJsonPath('data.my_contributions.0.schedule.name', 'Monthly savings')
            ->assertJsonPath('data.my_contributions.0.expected.formatted', 'KES 4,000.00')
            ->assertJsonPath('data.my_contributions.0.arrears.formatted', 'KES 1,800.00')
            ->assertJsonPath('data.my_contributions.0.next_due.on', '2026-05-05')
            ->assertJsonPath('data.my_contributions.0.next_due.amount.formatted', 'KES 1,000.00')
            ->assertJsonMissingPath('data.totals')
            ->assertJsonMissingPath('data.approvals_waiting');
    });

    it('adds group totals for officials', function (): void {
        Sanctum::actingAs($this->chair->user);

        $response = $this->getJson(api("groups/{$this->group->id}"))
            ->assertOk()
            ->assertJsonPath('data.totals.active_members', 3)
            ->assertJsonPath('data.totals.cash_at_hand.formatted', 'KES 6,200.00')
            ->assertJsonPath('data.totals.savings.formatted', 'KES 6,200.00')
            ->assertJsonPath('data.approvals_waiting.total', 0);

        // An object even when empty (the documented example shows [] only because it is written from decoded JSON).
        expect($response->getContent())->toContain('"approvals_waiting":{"total":0,"by_action":{}}');
    });

    it('counts the requests waiting for this official, not their own', function (): void {
        $treasurer = ($this->inGroup)(fn (): Membership => Membership::factory()->role(MembershipRole::Treasurer)->create());
        ($this->inGroup)(function () use ($treasurer): void {
            $ask = fn (Membership $maker, ApprovalAction $action, ApprovalStatus $status = ApprovalStatus::Pending): Approval => Approval::query()->create([
                'action' => $action,
                'subject_type' => $this->schedule->getMorphClass(),
                'subject_id' => $this->schedule->id,
                'maker_id' => $maker->id,
                'reason' => 'Test',
                'status' => $status,
            ]);
            $ask($treasurer, ApprovalAction::LoanApproval);
            $ask($treasurer, ApprovalAction::ReceiptAllocation);
            $ask($treasurer, ApprovalAction::FineWaiver, ApprovalStatus::Approved);
            $ask($this->chair, ApprovalAction::MgrPayout);
        });

        Sanctum::actingAs($this->chair->user);
        $this->getJson(api("groups/{$this->group->id}"))
            ->assertJsonPath('data.approvals_waiting.total', 2)
            ->assertJsonPath('data.approvals_waiting.by_action', ['loan_approval' => 1, 'receipt_allocation' => 1]);

        Sanctum::actingAs($treasurer->user);
        $this->getJson(api("groups/{$this->group->id}"))
            ->assertJsonPath('data.approvals_waiting.by_action', ['mgr_payout' => 1]);
    });

    it('answers 404 to someone outside the group', function (): void {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson(api("groups/{$this->group->id}"))->assertNotFound()->assertJsonPath('code', 'not_found');
    });
});

describe('members', function (): void {
    it('lists members by number, with phones hidden from ordinary members', function (): void {
        Sanctum::actingAs($this->member->user);

        $response = $this->getJson(api("groups/{$this->group->id}/members"))->assertOk();

        expect(array_column($response->json('data'), 'member_no'))->toBe(['0001', '0002', '0003'])
            ->and($response->json('data.0'))->not->toHaveKey('phone')
            ->and($response->json('data.1.phone'))->toBe('+254700000002');
    });

    it('shows phones to officials', function (): void {
        Sanctum::actingAs($this->chair->user);

        $this->getJson(api("groups/{$this->group->id}/members/{$this->other->id}"))
            ->assertOk()
            ->assertJsonPath('data.phone', '+254700000003');
    });

    it('paginates with a cursor', function (): void {
        Sanctum::actingAs($this->member->user);

        $first = $this->getJson(api("groups/{$this->group->id}/members?per_page=2"))->assertOk();
        $next = $first->json('meta.next_cursor');

        expect($first->json('data'))->toHaveCount(2)->and($next)->toBeString();

        $this->getJson(api("groups/{$this->group->id}/members?per_page=2&cursor={$next}"))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.member_no', '0003');
    });

    it('answers 404 for a member of another group', function (): void {
        $outsider = resolve(CurrentGroup::class)->run(Group::factory()->create(), fn () => Membership::factory()->create());
        Sanctum::actingAs($this->chair->user);

        $this->getJson(api("groups/{$this->group->id}/members/{$outsider->id}"))->assertNotFound();
    });
});

describe('statements', function (): void {
    it('gives members their own statement', function (): void {
        Sanctum::actingAs($this->member->user);

        $this->getJson(api("groups/{$this->group->id}/members/{$this->member->id}/statement?from=2026-03-15&to=2026-04-10"))
            ->assertOk()
            ->assertJsonPath('data.member.member_no', '0002')
            ->assertJsonPath('data.accounts.0.code', '2000')
            ->assertJsonPath('data.accounts.0.opening.formatted', 'KES 1,500.00')
            ->assertJsonPath('data.accounts.0.closing.formatted', 'KES 2,200.00')
            ->assertJsonCount(1, 'data.accounts.0.lines');
    });

    it('defaults to the year so far', function (): void {
        Sanctum::actingAs($this->member->user);

        $this->getJson(api("groups/{$this->group->id}/members/{$this->member->id}/statement"))
            ->assertOk()
            ->assertJsonPath('data.from', '2026-01-01')
            ->assertJsonPath('data.to', '2026-04-10');
    });

    it('starts a statement with only an end date at the start of that year', function (): void {
        Sanctum::actingAs($this->member->user);

        $this->getJson(api("groups/{$this->group->id}/members/{$this->member->id}/statement?to=2025-06-30"))
            ->assertOk()
            ->assertJsonPath('data.from', '2025-01-01')
            ->assertJsonPath('data.to', '2025-06-30');
    });

    it('refuses a statement that would start after today', function (): void {
        Sanctum::actingAs($this->member->user);

        $this->getJson(api("groups/{$this->group->id}/members/{$this->member->id}/statement?from=2026-05-01"))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['to']]);
    });

    it('refuses another member\'s statement to an ordinary member', function (): void {
        Sanctum::actingAs($this->member->user);

        $this->getJson(api("groups/{$this->group->id}/members/{$this->other->id}/statement"))
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');
    });

    it('lets officials read any member\'s statement', function (): void {
        Sanctum::actingAs($this->chair->user);

        $this->getJson(api("groups/{$this->group->id}/members/{$this->other->id}/statement"))
            ->assertOk()
            ->assertJsonPath('data.accounts.0.closing.minor', 400_000);
    });

    it('offers the statement as a PDF too', function (): void {
        Sanctum::actingAs($this->member->user);

        // More PDF cases live in tests/Feature/Statements/StatementPdfTest.php.
        $this->get(api("groups/{$this->group->id}/members/{$this->member->id}/statement?format=pdf"))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    });
});

describe('contributions', function (): void {
    it('shows ordinary members only their own', function (): void {
        Sanctum::actingAs($this->member->user);

        $response = $this->getJson(api("groups/{$this->group->id}/contributions?member={$this->other->id}"))->assertOk();

        expect(array_unique(array_column(array_column($response->json('data'), 'member'), 'member_no')))->toBe(['0002'])
            ->and($response->json('data.0.received_on'))->toBe('2026-04-01')
            ->and($response->json('data.0.amount.formatted'))->toBe('KES 700.00');
    });

    it('shows officials everyone, filterable by member', function (): void {
        Sanctum::actingAs($this->chair->user);

        $this->getJson(api("groups/{$this->group->id}/contributions"))->assertOk()->assertJsonCount(3, 'data');
        $this->getJson(api("groups/{$this->group->id}/contributions?member={$this->other->id}"))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.member.name', 'Otieno Test');
    });

    it('filters voided contributions', function (): void {
        ($this->inGroup)(function (): void {
            $contribution = $this->schedule->contributions()->where('member_id', $this->other->id)->firstOrFail();
            resolve(VoidContribution::class)->handle($contribution, 'Recorded twice');
        });
        Sanctum::actingAs($this->chair->user);

        $this->getJson(api("groups/{$this->group->id}/contributions?status=voided"))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.voided', true)
            ->assertJsonPath('data.0.void_reason', 'Recorded twice');
        $this->getJson(api("groups/{$this->group->id}/contributions?status=counted"))->assertOk()->assertJsonCount(2, 'data');
    });
});
