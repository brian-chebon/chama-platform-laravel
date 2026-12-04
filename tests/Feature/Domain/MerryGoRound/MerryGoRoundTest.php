<?php

use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Domain\MerryGoRound\Actions\PayOutSlot;
use App\Domain\MerryGoRound\Actions\StartCycle;
use App\Domain\MerryGoRound\Actions\SwapPlaces;
use App\Domain\MerryGoRound\Enums\CycleStatus;
use App\Domain\MerryGoRound\Enums\OrderMethod;
use App\Domain\MerryGoRound\Enums\SlotStatus;
use App\Domain\MerryGoRound\Enums\SwapStatus;
use App\Domain\MerryGoRound\Exceptions\InvalidMerryGoRound;
use App\Domain\MerryGoRound\Models\MgrCycle;
use App\Domain\MerryGoRound\Models\MgrSlot;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Concerns\InteractsWithGroups;
use Tests\Concerns\InteractsWithLoans;

uses(InteractsWithGroups::class, InteractsWithLoans::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-01-10 09:00', 'Africa/Nairobi'));
    $this->actingInGroup($this->createGroupWithChart());
    $this->chair = $this->createMember(MembershipRole::Chairperson);
    $this->treasurer = $this->createMember(MembershipRole::Treasurer);
    $this->secretary = $this->createMember(MembershipRole::Secretary);
    $this->a = $this->createMember();
    $this->b = $this->createMember();
    $this->c = $this->createMember();
    // KES 1,000 a month into the pot, due on the 15th.
    $this->pot = resolve(CreateSchedule::class)->handle(
        'Merry-go-round', Money::parse('1000'), Frequency::Monthly, 15, CarbonImmutable::parse('2026-01-01'), AccountCode::MerryGoRoundPot,
    );
    $this->start = fn (array $members, OrderMethod $method = OrderMethod::Fixed): MgrCycle => resolve(StartCycle::class)->handle(
        $this->pot, $members, $method, '2026 rotation', $this->treasurer, CarbonImmutable::parse('2026-01-10'),
    );
    $this->slot = fn (MgrCycle $cycle, int $position): MgrSlot => $cycle->slots()->where('position', $position)->sole();
});

it('gives each member a round on the schedule\'s due dates, in the order given', function (): void {
    $cycle = ($this->start)([$this->a, $this->b, $this->c]);

    expect($cycle->status)->toBe(CycleStatus::Active)
        ->and($cycle->slots->map(fn (MgrSlot $s): array => [$s->position, $s->member_id, $s->payout_on->toDateString(), $s->amount_minor->minor])->all())
        ->toBe([
            [1, $this->a->id, '2026-01-15', 300_000],
            [2, $this->b->id, '2026-02-15', 300_000],
            [3, $this->c->id, '2026-03-15', 300_000],
        ]);
});

it('draws a random order once and keeps it', function (): void {
    $start = new StartCycle(new Randomizer(new Mt19937(7)));
    $cycle = $start->handle($this->pot, [$this->a, $this->b, $this->c], OrderMethod::Random, 'Draw', $this->chair, CarbonImmutable::parse('2026-01-10'));

    expect($cycle->order_method)->toBe(OrderMethod::Random)
        ->and($cycle->slots->pluck('member_id')->sort()->values()->all())->toEqualCanonicalizing([$this->a->id, $this->b->id, $this->c->id])
        ->and($cycle->slots->pluck('position')->all())->toBe([1, 2, 3]);
});

it('refuses what a cycle can\'t be', function (): void {
    $savings = resolve(CreateSchedule::class)->handle('Savings', Money::parse('500'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'));
    $gone = $this->createMember();
    $gone->forceFill(['status' => MembershipStatus::Exited])->save();
    $start = resolve(StartCycle::class);
    $on = CarbonImmutable::parse('2026-01-10');

    expect(fn () => $start->handle($savings, [$this->a, $this->b], OrderMethod::Fixed, 'X', $this->treasurer, $on))->toThrow(InvalidMerryGoRound::class, 'pays into the merry-go-round pot')
        ->and(fn () => $start->handle($this->pot, [$this->a], OrderMethod::Fixed, 'X', $this->treasurer, $on))->toThrow(InvalidMerryGoRound::class, 'at least two')
        ->and(fn () => $start->handle($this->pot, [$this->a, $this->a], OrderMethod::Fixed, 'X', $this->treasurer, $on))->toThrow(InvalidMerryGoRound::class, 'one place')
        ->and(fn () => $start->handle($this->pot, [$this->a, $gone], OrderMethod::Fixed, 'X', $this->treasurer, $on))->toThrow(InvalidMerryGoRound::class, "isn't active")
        ->and(fn () => $start->handle($this->pot, [$this->a, $this->b], OrderMethod::Fixed, 'X', $this->secretary, $on))->toThrow(InvalidMerryGoRound::class, 'chairperson or the treasurer');

    ($this->start)([$this->a, $this->b]);

    expect(fn () => ($this->start)([$this->c, $this->a]))->toThrow(InvalidMerryGoRound::class, 'already has a cycle');
});

describe('swapping places', function (): void {
    it('needs both members, then an official who is neither of them', function (): void {
        $cycle = ($this->start)([$this->a, $this->b, $this->c]);
        $swaps = resolve(SwapPlaces::class);
        $swap = $swaps->request(($this->slot)($cycle, 1), ($this->slot)($cycle, 3), $this->a);

        expect(fn () => $swaps->confirm($swap, $this->secretary))->toThrow(InvalidMerryGoRound::class, 'Both members have to agree')
            ->and(fn () => $swaps->answer($swap, $this->b, true))->toThrow(InvalidMerryGoRound::class, 'Only the member asked');

        $swaps->answer($swap, $this->c, true);
        $swaps->confirm($swap, $this->secretary);

        expect($swap->refresh()->status)->toBe(SwapStatus::Confirmed)
            ->and(($this->slot)($cycle, 1)->member_id)->toBe($this->c->id)
            ->and(($this->slot)($cycle, 1)->payout_on->toDateString())->toBe('2026-01-15')
            ->and(($this->slot)($cycle, 3)->member_id)->toBe($this->a->id)
            ->and(($this->slot)($cycle, 3)->swapped_at)->not->toBeNull();
    });

    it('lets the other member decline, and only offers your own place', function (): void {
        $cycle = ($this->start)([$this->a, $this->b, $this->c]);
        $swaps = resolve(SwapPlaces::class);

        expect(fn () => $swaps->request(($this->slot)($cycle, 2), ($this->slot)($cycle, 3), $this->a))->toThrow(InvalidMerryGoRound::class, 'your own place');

        $swap = $swaps->request(($this->slot)($cycle, 1), ($this->slot)($cycle, 2), $this->a);

        expect(fn () => $swaps->request(($this->slot)($cycle, 2), ($this->slot)($cycle, 3), $this->b))->toThrow(InvalidMerryGoRound::class, 'already has a swap waiting');

        $swaps->answer($swap, $this->b, false);

        expect($swap->refresh()->status)->toBe(SwapStatus::Declined);
    });

    it('keeps the two members from confirming their own swap', function (): void {
        $cycle = ($this->start)([$this->chair, $this->b]);
        $swaps = resolve(SwapPlaces::class);
        $swap = $swaps->request(($this->slot)($cycle, 1), ($this->slot)($cycle, 2), $this->chair);
        $swaps->answer($swap, $this->b, true);

        expect(fn () => $swaps->confirm($swap, $this->chair))->toThrow(InvalidMerryGoRound::class, "isn't one of the two members");
    });
});

describe('paying out', function (): void {
    beforeEach(function (): void {
        $this->cycle = ($this->start)([$this->a, $this->b, $this->c]);
        $this->contribute = function (string $on): void {
            foreach ([$this->a, $this->b, $this->c] as $member) {
                resolve(RecordContribution::class)->handle($member, $this->pot, Money::parse('1000'), PaymentMethod::Cash, CarbonImmutable::parse($on, 'Africa/Nairobi'), $this->treasurer);
            }
        };
        $this->ledger = resolve(LedgerService::class);
    });

    it('pays the round after two officials agree, from the recipient\'s line of the pot', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-01-15 17:00', 'Africa/Nairobi'));
        ($this->contribute)('2026-01-15');
        $payouts = resolve(PayOutSlot::class);
        $first = ($this->slot)($this->cycle, 1);

        $approval = $payouts->request($first, $this->treasurer, 'Round 1');

        expect(fn () => $payouts->decide($approval, $this->treasurer, true, PaymentMethod::Cash, CarbonImmutable::parse('2026-01-15')))->toThrow(ApprovalRefused::class);

        $payouts->decide($approval, $this->chair, true, PaymentMethod::Cash, CarbonImmutable::parse('2026-01-15'));

        expect($first->refresh()->status)->toBe(SlotStatus::PaidOut)
            ->and($first->paid_out_on->toDateString())->toBe('2026-01-15')
            ->and($this->ledger->balance(AccountCode::MerryGoRoundPot, $this->a)->minor)->toBe(100_000 - 300_000)
            ->and($this->ledger->balance(AccountCode::MerryGoRoundPot)->isZero())->toBeTrue();

        $this->expectSoundLedger();
    });

    it('waits for the round\'s day and for the pot to hold it', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-01-15 17:00', 'Africa/Nairobi'));
        $payouts = resolve(PayOutSlot::class);
        $approval = $payouts->request(($this->slot)($this->cycle, 1), $this->treasurer, 'Round 1');

        expect(fn () => $payouts->decide($approval, $this->chair, true, PaymentMethod::Cash, CarbonImmutable::parse('2026-01-14')))->toThrow(InvalidMerryGoRound::class, 'due on 2026-01-15')
            ->and(fn () => $payouts->decide($approval, $this->chair, true, PaymentMethod::Cash, CarbonImmutable::parse('2026-01-15')))->toThrow(InvalidMerryGoRound::class, 'The pot holds KES 0.00');
    });

    it('keeps the member being paid out of both steps', function (): void {
        $cycle = resolve(StartCycle::class)->handle(
            resolve(CreateSchedule::class)->handle('Officials\' pot', Money::parse('500'), Frequency::Monthly, 20, CarbonImmutable::parse('2026-01-01'), AccountCode::MerryGoRoundPot),
            [$this->chair, $this->a], OrderMethod::Fixed, 'Officials', $this->treasurer, CarbonImmutable::parse('2026-01-10'),
        );
        $payouts = resolve(PayOutSlot::class);

        expect(fn () => $payouts->request(($this->slot)($cycle, 1), $this->chair, 'Mine'))->toThrow(InvalidMerryGoRound::class, 'their own payout');

        $approval = $payouts->request(($this->slot)($cycle, 1), $this->treasurer, 'Round 1');

        expect(fn () => $payouts->decide($approval, $this->chair, true, PaymentMethod::Cash, CarbonImmutable::parse('2026-01-10')))->toThrow(InvalidMerryGoRound::class, 'approve their own payout');
    });

    it('completes the cycle when every place is paid or skipped', function (): void {
        $payouts = resolve(PayOutSlot::class);
        foreach (['2026-01-15', '2026-02-15'] as $i => $day) {
            $this->travelTo(CarbonImmutable::parse("{$day} 17:00", 'Africa/Nairobi'));
            ($this->contribute)($day);
            $approval = $payouts->request(($this->slot)($this->cycle, $i + 1), $this->treasurer, 'Round');
            $payouts->decide($approval, $this->chair, true, PaymentMethod::Mpesa, CarbonImmutable::parse($day));
        }

        expect($this->cycle->refresh()->status)->toBe(CycleStatus::Active);

        $payouts->skip(($this->slot)($this->cycle, 3), $this->secretary, 'Left the group in February');

        expect($this->cycle->refresh()->status)->toBe(CycleStatus::Completed)
            ->and(($this->slot)($this->cycle, 3)->skip_reason)->toBe('Left the group in February');
    });
});
