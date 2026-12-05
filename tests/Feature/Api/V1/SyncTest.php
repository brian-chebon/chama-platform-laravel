<?php

declare(strict_types=1);

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Actions\VoidContribution;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\Money;
use App\Domain\Sync\Models\SyncChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;

// Offline sync: push with an idempotency log, pull from the change log (SPEC §14).

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);

    [$this->treasurer, $this->member, $this->other, $this->schedule] = ($this->inGroup)(function (): array {
        $treasurer = Membership::factory()->role(MembershipRole::Treasurer)
            ->for(User::factory()->create(['name' => 'Treasurer Test']))->create(['member_no' => '0001']);
        $member = Membership::factory()->for(User::factory()->create(['name' => 'Wanjiku Test']))->create(['member_no' => '0002']);
        $other = Membership::factory()->for(User::factory()->create(['name' => 'Otieno Test']))->create(['member_no' => '0003']);
        $schedule = resolve(CreateSchedule::class)->handle(
            'Monthly savings', Money::parse('1000'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'),
        );
        resolve(GeneratePeriods::class)->handle($schedule, CarbonImmutable::now());

        return [$treasurer, $member, $other, $schedule];
    });

    resolve(CurrentGroup::class)->forget();

    $this->cash = fn (Membership $member, int $minor = 50_000, ?string $key = null, string $at = '2026-04-10T06:30:00Z'): array => [
        'id' => $id = (string) Str::ulid(),
        'idempotency_key' => $key ?? $id,
        'type' => 'contribution.cash_recorded',
        'payload' => ['member_id' => $member->id, 'schedule_id' => $this->schedule->id, 'amount_minor' => $minor, 'received_on' => '2026-04-10'],
        'recorded_at' => $at,
    ];

    $this->push = fn (array ...$mutations) => $this->postJson("/api/v1/groups/{$this->group->id}/sync/push", ['mutations' => $mutations]);
    $this->pull = fn (?string $cursor = null, ?int $limit = null) => $this->getJson("/api/v1/groups/{$this->group->id}/sync/pull?".http_build_query(array_filter(['cursor' => $cursor, 'limit' => $limit])));
    $this->contributions = fn (): int => ($this->inGroup)(fn (): int => Contribution::query()->count());
});

describe('push', function (): void {
    it('records a treasurer\'s cash contribution', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        $mutation = ($this->cash)($this->member);

        ($this->push)($mutation)
            ->assertOk()
            ->assertExactJson(['results' => [['id' => $mutation['id'], 'status' => 'applied']]]);

        $contribution = ($this->inGroup)(fn (): Contribution => Contribution::query()->sole());

        expect($contribution->member_id)->toBe($this->member->id)
            ->and($contribution->amount_minor->minor)->toBe(50_000)
            ->and($contribution->method)->toBe(PaymentMethod::Cash)
            ->and($contribution->recorded_by)->toBe($this->treasurer->id)
            ->and($contribution->received_on->toDateString())->toBe('2026-04-10');
    });

    it('answers duplicate for a repeated key and records the payment once', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        $mutation = ($this->cash)($this->member);

        ($this->push)($mutation)->assertJsonPath('results.0.status', 'applied');
        ($this->push)($mutation)->assertJsonPath('results.0.status', 'duplicate');
        ($this->push)([...($this->cash)($this->member), 'idempotency_key' => $mutation['idempotency_key']])
            ->assertJsonPath('results.0.status', 'duplicate');

        expect(($this->contributions)())->toBe(1);
    });

    it('refuses a repeated key that carries a different change, instead of dropping it as a duplicate', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        $first = ($this->cash)($this->member, 50_000);
        $reused = [...($this->cash)($this->member, 70_000), 'idempotency_key' => $first['idempotency_key']];

        ($this->push)($first)->assertJsonPath('results.0.status', 'applied');
        ($this->push)($reused)
            ->assertJsonPath('results.0.id', $reused['id'])
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.0.code', 'idempotency_conflict');

        expect(($this->contributions)())->toBe(1);
    });

    it('treats the same change with its keys in another order as a duplicate', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        $first = ($this->cash)($this->member);
        $reordered = [...$first, 'payload' => array_reverse($first['payload'], preserve_keys: true)];

        ($this->push)($first)->assertJsonPath('results.0.status', 'applied');
        ($this->push)($reordered)->assertJsonPath('results.0.status', 'duplicate');
    });

    it('answers in the order sent while applying oldest first', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        $later = ($this->cash)($this->member, 10_000, at: '2026-04-10T07:00:00Z');
        $earlier = ($this->cash)($this->other, 20_000, at: '2026-04-10T06:00:00Z');

        $results = ($this->push)($later, $earlier)->assertOk()->json('results');

        expect(array_column($results, 'id'))->toBe([$later['id'], $earlier['id']]);

        // The change log's sequence is the order they were written (a contribution is logged on create and again
        // when its ledger entry is attached).
        $created = ($this->inGroup)(fn (): array => SyncChange::query()->where('model', 'contribution')->orderBy('seq')->pluck('model_id')
            ->unique()->map(fn (string $id): string => Contribution::query()->findOrFail($id)->member_id)->values()->all());
        expect($created)->toBe([$this->other->id, $this->member->id]);
    });

    it('rejects cash from anyone but the treasurer, and replays the rejection', function (): void {
        Sanctum::actingAs($this->member->user);
        $mutation = ($this->cash)($this->member);

        ($this->push)($mutation)
            ->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.0.code', 'forbidden');
        ($this->push)($mutation)->assertJsonPath('results.0.code', 'forbidden');

        expect(($this->contributions)())->toBe(0);
    });

    it('rejects one bad mutation without blocking the rest of the batch', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        $good = ($this->cash)($this->member);
        $unknown = [...($this->cash)($this->member), 'type' => 'loan.disbursed'];
        $emptyMark = [...($this->cash)($this->member), 'type' => 'attendance.marked', 'payload' => []];
        $zero = ($this->cash)($this->member, 0);

        ($this->push)($good, $unknown, $emptyMark, $zero)
            ->assertOk()
            ->assertJsonPath('results.0.status', 'applied')
            ->assertJsonPath('results.1.code', 'unknown_type')
            ->assertJsonPath('results.2.code', 'invalid_payload')
            ->assertJsonPath('results.3.code', 'invalid_payload');

        expect(($this->contributions)())->toBe(1);
    });

    it('rejects a member or schedule from another group', function (): void {
        $elsewhere = $this->createGroupWithChart();
        $stranger = resolve(CurrentGroup::class)->run($elsewhere, fn (): Membership => Membership::factory()->create());
        Sanctum::actingAs($this->treasurer->user);

        ($this->push)(($this->cash)($stranger))
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.0.code', 'not_found');
    });

    it('refuses a malformed batch outright', function (array $mutations): void {
        Sanctum::actingAs($this->treasurer->user);

        $this->postJson("/api/v1/groups/{$this->group->id}/sync/push", ['mutations' => $mutations])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed');
    })->with([
        'empty' => [[]],
        'no recorded_at' => [[['id' => '01JE6Q4M2Z0000000000000001', 'idempotency_key' => 'k', 'type' => 'x', 'payload' => []]]],
        'not a ULID' => [[['id' => 'nope', 'idempotency_key' => 'k', 'type' => 'x', 'payload' => [], 'recorded_at' => '2026-04-10T06:00:00Z']]],
    ]);

    it('takes at most fifty mutations a batch', function (): void {
        Sanctum::actingAs($this->treasurer->user);

        ($this->push)(...array_map(fn (): array => ($this->cash)($this->member), range(1, 51)))->assertUnprocessable();
    });

    it('answers 404 to someone outside the group', function (): void {
        Sanctum::actingAs(User::factory()->create());

        ($this->push)(($this->cash)($this->member))->assertNotFound();
    });
});

describe('pull', function (): void {
    it('gives a first pull everything in the group', function (): void {
        Sanctum::actingAs($this->treasurer->user);

        $response = ($this->pull)()->assertOk()->assertJsonPath('has_more', false)->assertJsonPath('tombstones', []);
        $models = collect($response->json('changes'))->countBy('model')->all();

        expect($models)->toBe(['member' => 3, 'contribution_schedule' => 1])
            ->and($response->json('next_cursor'))->toBe((string) Group::query()->find($this->group->id)?->sync_seq);
    });

    it('returns only what changed after the cursor, once each, in its current state', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        $cursor = ($this->pull)()->json('next_cursor');

        $mutation = ($this->cash)($this->member);
        ($this->push)($mutation)->assertOk();
        ($this->inGroup)(fn () => resolve(VoidContribution::class)->handle(Contribution::query()->sole(), 'Entered twice', $this->treasurer));

        ($this->pull)($cursor)
            ->assertOk()
            ->assertJsonCount(1, 'changes')
            ->assertJsonPath('changes.0.model', 'contribution')
            ->assertJsonPath('changes.0.data.voided', true)
            ->assertJsonPath('changes.0.data.member.name', 'Wanjiku Test');
    });

    it('pages with has_more until the log is read', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        $seen = [];
        $cursor = null;

        do {
            $page = ($this->pull)($cursor, 2)->assertOk();
            array_push($seen, ...array_column($page->json('changes'), 'id'));
            $cursor = $page->json('next_cursor');
        } while ($page->json('has_more'));

        expect(array_unique($seen))->toHaveCount(4);
    });

    it('gives ordinary members only their own contributions', function (): void {
        ($this->inGroup)(function (): void {
            foreach ([$this->member, $this->other] as $who) {
                resolve(RecordContribution::class)->handle($who, $this->schedule, Money::parse('500'), PaymentMethod::Cash, CarbonImmutable::parse('2026-04-09'));
            }
        });
        Sanctum::actingAs($this->member->user);

        $contributions = collect(($this->pull)()->json('changes'))->where('model', 'contribution');

        expect($contributions)->toHaveCount(1)
            ->and($contributions->first()['data']['member']['id'])->toBe($this->member->id);
    });

    it('sends a tombstone when a synced object is deleted', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        $spare = ($this->inGroup)(fn (): ContributionSchedule => resolve(CreateSchedule::class)->handle(
            'Welfare', Money::parse('200'), Frequency::Monthly, 1, CarbonImmutable::parse('2026-05-01'),
        ));
        $cursor = ($this->pull)()->json('next_cursor');

        ($this->inGroup)(fn () => $spare->delete());

        ($this->pull)($cursor)
            ->assertJsonCount(0, 'changes')
            ->assertJsonPath('tombstones.0.model', 'contribution_schedule')
            ->assertJsonPath('tombstones.0.id', $spare->id);
    });

    it('logs a change to every membership when a person\'s name changes', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        $cursor = ($this->pull)()->json('next_cursor');

        $this->member->user->update(['name' => 'Wanjiku Renamed']);

        ($this->pull)($cursor)
            ->assertJsonCount(1, 'changes')
            ->assertJsonPath('changes.0.data.name', 'Wanjiku Renamed');
    });

    it('asks an app whose cursor was pruned to start again', function (): void {
        Sanctum::actingAs($this->treasurer->user);
        Group::query()->whereKey($this->group->id)->update(['sync_floor' => 3]);

        ($this->pull)('2')->assertStatus(410)->assertJsonPath('code', 'sync_reset_required');
        ($this->pull)('3')->assertOk();
        ($this->pull)()->assertOk();
    });

    it('refuses a cursor that is not a number', function (): void {
        Sanctum::actingAs($this->treasurer->user);

        ($this->pull)('abc')->assertUnprocessable();
    });
});

describe('sync:prune', function (): void {
    it('drops superseded entries and old tombstones, and raises the floor', function (): void {
        $spare = ($this->inGroup)(fn (): ContributionSchedule => resolve(CreateSchedule::class)->handle(
            'Welfare', Money::parse('200'), Frequency::Monthly, 1, CarbonImmutable::parse('2026-05-01'),
        ));
        ($this->inGroup)(fn () => $this->member->update(['member_no' => '0009']));
        ($this->inGroup)(fn () => $spare->delete());
        $tombstoneSeq = ($this->inGroup)(fn (): int => (int) SyncChange::query()->where('deleted', true)->value('seq'));

        $this->travel(91)->days();
        $this->artisan('sync:prune')->assertSuccessful();

        ($this->inGroup)(function () use ($spare): void {
            expect(SyncChange::query()->where('model_id', $this->member->id)->count())->toBe(1)
                ->and(SyncChange::query()->where('model_id', $spare->id)->count())->toBe(0);
        });

        expect(Group::query()->find($this->group->id)?->sync_floor)->toBe($tombstoneSeq);
    });
});
