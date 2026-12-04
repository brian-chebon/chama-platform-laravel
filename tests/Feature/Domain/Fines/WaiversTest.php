<?php

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Exceptions\ApprovalRefused;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Actions\DecideFineWaiver;
use App\Domain\Fines\Actions\RequestFineWaiver;
use App\Domain\Fines\Enums\FineStatus;
use App\Domain\Fines\Exceptions\InvalidFine;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithGroups;

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->actingInGroup($this->createGroupWithChart());
    $this->treasurer = $this->createMember(MembershipRole::Treasurer);
    $this->chair = $this->createMember(MembershipRole::Chairperson);
    $this->secretary = $this->createMember(MembershipRole::Secretary);
    $this->member = $this->createMember();
    $this->fine = resolve(ChargeFine::class)->handle(
        $this->member, Money::parse('500'), 'Missed the March meeting without apology', CarbonImmutable::parse('2026-04-01'), $this->treasurer,
    );
});

function askToWaive(Membership $maker, string $reason = 'Was in hospital, with a letter'): Approval
{
    return resolve(RequestFineWaiver::class)->handle(test()->fine, $maker, $reason);
}

function decide(Approval $approval, Membership $checker, bool $approve = true, ?string $note = null): Approval
{
    return resolve(DecideFineWaiver::class)->handle($approval, $checker, $approve, $note);
}

it('waits for a second official before anything changes', function (): void {
    $approval = askToWaive($this->treasurer);

    expect($approval->status)->toBe(ApprovalStatus::Pending)
        ->and($approval->action)->toBe(ApprovalAction::FineWaiver)
        ->and($approval->maker_id)->toBe($this->treasurer->getKey())
        ->and($approval->subject->is($this->fine))->toBeTrue()
        ->and($this->fine->refresh()->status)->toBe(FineStatus::Outstanding)
        ->and(resolve(LedgerService::class)->balance(AccountCode::FinesReceivable, $this->member)->equals(Money::parse('500')))->toBeTrue();
});

it('waives the fine when another official approves, by reversing its charge', function (): void {
    $approval = decide(askToWaive($this->treasurer), $this->chair, note: 'Letter seen');

    $fine = $this->fine->refresh();
    $reversal = JournalEntry::query()->whereKey($fine->waiver_entry_id)->sole();
    $ledger = resolve(LedgerService::class);

    expect($approval->status)->toBe(ApprovalStatus::Approved)
        ->and($approval->checker_id)->toBe($this->chair->getKey())
        ->and($approval->decision_note)->toBe('Letter seen')
        ->and($approval->decided_at)->not->toBeNull()
        ->and($fine->status)->toBe(FineStatus::Waived)
        ->and($fine->waived_at)->not->toBeNull()
        ->and($reversal->type)->toBe(EntryType::Reversal)
        ->and($reversal->reversal_of_id)->toBe($fine->journal_entry_id)
        ->and($reversal->created_by)->toBe($this->chair->user_id)
        ->and($ledger->balance(AccountCode::FinesReceivable, $this->member)->isZero())->toBeTrue()
        ->and($ledger->balance(AccountCode::FinesIncome)->isZero())->toBeTrue()
        ->and(resolve(LedgerVerifier::class)->drift())->toBe([]);
});

it('never lets the official who asked approve it', function (): void {
    $approval = askToWaive($this->treasurer);

    expect(fn (): Approval => decide($approval, $this->treasurer))->toThrow(ApprovalRefused::class, 'Another official has to approve this')
        ->and($approval->refresh()->status)->toBe(ApprovalStatus::Pending)
        ->and($this->fine->refresh()->status)->toBe(FineStatus::Outstanding);
});

it('holds maker ≠ checker in the database too', function (): void {
    $approval = askToWaive($this->treasurer);

    expect(fn () => DB::table('approvals')->where('id', $approval->getKey())->update(['checker_id' => $this->treasurer->getKey()]))
        ->toThrow(QueryException::class);
})->skip(fn (): bool => DB::getDriverName() === 'sqlite', 'SQLite tables here have no CHECK constraints');

it('only lets active officials ask or decide', function (): void {
    $suspendedChair = Membership::factory()->role(MembershipRole::Chairperson)->status(MembershipStatus::Suspended)->create();

    expect(fn (): Approval => askToWaive($this->member))->toThrow(ApprovalRefused::class, 'Only officials')
        ->and(fn (): Approval => decide(askToWaive($this->treasurer), $this->member))->toThrow(ApprovalRefused::class, 'Only officials')
        ->and(fn (): Approval => decide(Approval::query()->sole(), $suspendedChair))->toThrow(ApprovalRefused::class, 'Only officials');
});

it('keeps one open request per fine, and allows a new one after a rejection', function (): void {
    $first = askToWaive($this->treasurer);

    expect(fn (): Approval => askToWaive($this->secretary))->toThrow(ApprovalRefused::class, 'already waiting');

    $rejected = decide($first, $this->chair, approve: false, note: 'No letter');

    expect($rejected->status)->toBe(ApprovalStatus::Rejected)
        ->and($this->fine->refresh()->status)->toBe(FineStatus::Outstanding)
        ->and(resolve(LedgerService::class)->balance(AccountCode::FinesReceivable, $this->member)->equals(Money::parse('500')))->toBeTrue()
        ->and(askToWaive($this->secretary, 'Letter arrived')->status)->toBe(ApprovalStatus::Pending);
});

it('decides each request once', function (): void {
    $approval = decide(askToWaive($this->treasurer), $this->chair);

    expect(fn (): Approval => decide($approval, $this->secretary, approve: false))->toThrow(ApprovalRefused::class, 'already been decided');
});

it('needs a reason, and only waives a fine that is still owed', function (): void {
    expect(fn (): Approval => askToWaive($this->treasurer, '   '))->toThrow(ApprovalRefused::class, 'Give a reason');

    decide(askToWaive($this->treasurer), $this->chair);

    expect(fn (): Approval => askToWaive($this->secretary))->toThrow(InvalidFine::class, 'still owed');
});
