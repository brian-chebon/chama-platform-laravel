<?php

declare(strict_types=1);

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Actions\PayFine;
use App\Domain\Fines\Actions\RequestFineWaiver;
use App\Domain\Fines\Enums\FineStatus;
use App\Domain\Fines\Exceptions\InvalidFine;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FinePayment;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Tests\Concerns\InteractsWithGroups;

// Paying a fine (SPEC §4, §6): the treasurer records cash or M-Pesa against it, in parts if need be.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->actingInGroup($this->createGroupWithChart());
    $this->treasurer = $this->createMember(MembershipRole::Treasurer);
    $this->chair = $this->createMember(MembershipRole::Chairperson);
    $this->member = Membership::factory()->create(['joined_at' => '2026-01-01']);
    $this->fine = resolve(ChargeFine::class)->handle($this->member, Money::parse('500'), 'Late to the meeting', CarbonImmutable::parse('2026-04-05'), $this->chair);
});

function payFine(string $amount, PaymentMethod $method = PaymentMethod::Cash, ?Membership $by = null, ?string $key = null): FinePayment
{
    return resolve(PayFine::class)->handle(test()->fine, Money::parse($amount), $method, CarbonImmutable::parse('2026-04-10'), $by ?? test()->treasurer, $key);
}

function finesOwed(Membership $member): Money
{
    return resolve(LedgerService::class)->balance(AccountCode::FinesReceivable, $member);
}

it('takes a fine in parts, and marks it paid when nothing is left', function (): void {
    payFine('200');
    $fine = $this->fine->refresh();

    expect($fine->status)->toBe(FineStatus::Outstanding)
        ->and($fine->paid_minor->minor)->toBe(20_000)
        ->and($fine->remaining()->minor)->toBe(30_000)
        ->and(finesOwed($this->member)->equals(Money::parse('300')))->toBeTrue();

    payFine('300', PaymentMethod::Mpesa);
    $fine->refresh();

    expect($fine->status)->toBe(FineStatus::Paid)
        ->and(finesOwed($this->member)->isZero())->toBeTrue()
        ->and(resolve(LedgerService::class)->balance(AccountCode::CashWithTreasurer)->equals(Money::parse('200')))->toBeTrue()
        ->and(resolve(LedgerService::class)->balance(AccountCode::MpesaPaybill)->equals(Money::parse('300')))->toBeTrue()
        ->and(resolve(LedgerVerifier::class)->drift())->toBe([]);
});

it('refuses more than is owed, a paid fine, anyone but the treasurer, and a future date', function (): void {
    expect(fn (): FinePayment => payFine('600'))->toThrow(InvalidFine::class, 'Only KES 500.00 is still owed')
        ->and(fn (): FinePayment => payFine('100', by: $this->chair))->toThrow(InvalidFine::class, 'Only the treasurer')
        ->and(fn () => resolve(PayFine::class)->handle($this->fine, Money::parse('100'), PaymentMethod::Cash, CarbonImmutable::parse('2026-04-11'), $this->treasurer))->toThrow(InvalidFine::class);

    payFine('500');

    expect(fn (): FinePayment => payFine('1'))->toThrow(InvalidFine::class, 'not owed any more');
});

it('records a repeated submit once', function (): void {
    $first = payFine('100', key: 'web:abc');
    $again = payFine('100', key: 'web:abc');

    expect($again->is($first))->toBeTrue()
        ->and(FinePayment::query()->count())->toBe(1)
        ->and($this->fine->refresh()->paid_minor->minor)->toBe(10_000);
});

it('no longer lets a partly paid fine be waived, since waiving reverses the whole charge', function (): void {
    payFine('100');

    expect(fn () => resolve(RequestFineWaiver::class)->handle(Fine::query()->sole(), $this->chair, 'Hardship'))
        ->toThrow(InvalidFine::class, 'can no longer be waived');
});
