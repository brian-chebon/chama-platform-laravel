<?php

declare(strict_types=1);

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Group;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Payments\Enums\C2bReceiptStatus;
use App\Domain\Payments\Enums\C2bUnmatchedReason;
use App\Domain\Payments\Enums\MpesaKind;
use App\Domain\Payments\Enums\ReconciliationIssueStatus;
use App\Domain\Payments\Enums\ReconciliationIssueType;
use App\Domain\Payments\Jobs\ProcessC2bConfirmation;
use App\Domain\Payments\Models\MpesaC2bReceipt;
use App\Domain\Payments\Models\MpesaSetting;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Shared\Money;
use App\Models\MpesaCallback;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithPayments;

// C2B (SPEC §10, ADR 0010): members paying the group's paybill or till directly. Validation answers before the money
// moves; the confirmation is stored, then booked as a contribution or held in 2900 for allocation.

uses(InteractsWithPayments::class);

beforeEach(function (): void {
    $this->setUpPaymentGroup();
    $this->inGroup(fn () => MpesaSetting::query()->create([
        'kind' => MpesaKind::Paybill, 'shortcode' => '600977', 'passkey' => 'passkey', 'consumer_key' => 'key', 'consumer_secret' => 'secret',
    ]));
});

/**
 * Daraja's v2 confirmation body: member 0002 (Baraka) pays KES 1,000 to the group's paybill.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function c2bBody(array $overrides = []): array
{
    return [...[
        'TransactionType' => 'Pay Bill',
        'TransID' => 'TDC1A2B3C4',
        'TransTime' => '20260410091530',
        'TransAmount' => '1000.00',
        'BusinessShortCode' => '600977',
        'BillRefNumber' => '0002',
        'InvoiceNumber' => '',
        'OrgAccountBalance' => '49197.00',
        'ThirdPartyTransID' => '',
        'MSISDN' => '2547 ***** 002',
        'FirstName' => 'BARAKA',
        'MiddleName' => '',
        'LastName' => 'MFANO',
    ], ...$overrides];
}

function c2bPost(string $hook, array $body, ?string $secret = null): TestResponse
{
    return test()->postJson('/api/webhooks/c2b/'.($secret ?? config()->string('services.mpesa.callback_secret'))."/{$hook}", $body);
}

function c2bReceipt(string $transId = 'TDC1A2B3C4', ?Group $group = null): MpesaC2bReceipt
{
    return test()->inGroup(fn (): MpesaC2bReceipt => MpesaC2bReceipt::query()->where('trans_id', $transId)->firstOrFail(), $group);
}

/**
 * @return array<string, array{0: int, 1: int}>
 */
function c2bLines(string $entryId, ?Group $group = null): array
{
    $lines = test()->inGroup(fn () => JournalEntry::query()->findOrFail($entryId)->lines()->with('account')->get(), $group);

    return $lines->mapWithKeys(fn ($line): array => [$line->account->code => [$line->debit_minor, $line->credit_minor]])->sortKeys()->all();
}

function c2bHeld(string $transId, C2bUnmatchedReason $reason, ?Group $group = null): MpesaC2bReceipt
{
    $receipt = c2bReceipt($transId, $group);
    $issue = test()->inGroup(fn () => ReconciliationIssue::query()->sole(), $group);

    expect($receipt->status)->toBe(C2bReceiptStatus::Unallocated)
        ->and($receipt->unmatched_reason)->toBe($reason)
        ->and($receipt->contribution_id)->toBeNull()
        ->and(c2bLines((string) $receipt->journal_entry_id, $group))->toBe(['1000' => [100_000, 0], '2900' => [0, 100_000]])
        ->and($issue->type)->toBe(ReconciliationIssueType::UnallocatedReceipt)
        ->and($issue->status)->toBe(ReconciliationIssueStatus::Open)
        ->and($issue->subject_id)->toBe($receipt->id)
        ->and(test()->inGroup(fn () => resolve(LedgerVerifier::class)->drift(), $group))->toBe([]);

    return $receipt;
}

describe('validation', function (): void {
    it('accepts a member\'s number however it is typed, and stores nothing', function (string $typed): void {
        c2bPost('validation', c2bBody(['BillRefNumber' => $typed]))
            ->assertOk()
            ->assertExactJson(['ResultCode' => '0', 'ResultDesc' => 'Accepted']);

        expect(MpesaCallback::query()->count())->toBe(0)
            ->and($this->inGroup(fn () => MpesaC2bReceipt::query()->count()))->toBe(0);
    })->with(['0002', '2', ' 0002 ', '#2', 'm-0002', 'M2']);

    it('rejects an account number that is no member who can pay, so the payer can retype it', function (): void {
        $this->inGroup(fn () => $this->other->update(['status' => MembershipStatus::Exited]));

        foreach (['0099', 'ABC', '0003', '00'] as $typed) {
            c2bPost('validation', c2bBody(['BillRefNumber' => $typed]))
                ->assertOk()
                ->assertExactJson(['ResultCode' => 'C2B00012', 'ResultDesc' => 'Rejected']);
        }
    });

    it('accepts a suspended member, a till payment, and a shortcode it doesn\'t know', function (): void {
        $this->inGroup(fn () => $this->member->update(['status' => MembershipStatus::Suspended]));

        foreach ([c2bBody(), c2bBody(['TransactionType' => 'Buy Goods', 'BillRefNumber' => '']), c2bBody(['BusinessShortCode' => '999999', 'BillRefNumber' => 'ABC'])] as $body) {
            c2bPost('validation', $body)->assertExactJson(['ResultCode' => '0', 'ResultDesc' => 'Accepted']);
        }
    });

    it('rejects an amount that is not positive', function (): void {
        c2bPost('validation', c2bBody(['TransAmount' => '0.00']))->assertExactJson(['ResultCode' => 'C2B00013', 'ResultDesc' => 'Rejected']);
    });
});

it('answers a wrong secret with a plain 404 on both C2B URLs', function (): void {
    c2bPost('validation', c2bBody(), str_repeat('x', 36))->assertNotFound();
    c2bPost('confirmation', c2bBody(), str_repeat('x', 36))->assertNotFound();

    config(['services.mpesa.callback_ips' => ['196.201.214.200']]);
    c2bPost('confirmation', c2bBody())->assertNotFound();

    expect(MpesaCallback::query()->count())->toBe(0);
});

it('stores the confirmation encrypted and answers at once, before any work', function (): void {
    Bus::fake([ProcessC2bConfirmation::class]);

    c2bPost('confirmation', c2bBody())
        ->assertOk()
        ->assertExactJson(['ResultCode' => 0, 'ResultDesc' => 'Success']);

    $callback = MpesaCallback::query()->sole();
    expect($callback->kind)->toBe(MpesaCallback::KIND_C2B)
        ->and($callback->payload['TransID'])->toBe('TDC1A2B3C4')
        ->and($callback->processed_at)->toBeNull()
        ->and(DB::table('mpesa_callbacks')->value('payload'))->not->toContain('BARAKA');
    Bus::assertDispatched(ProcessC2bConfirmation::class, fn (ProcessC2bConfirmation $job): bool => $job->callbackId === $callback->id);
});

it('counts a payment to a member number as their M-Pesa contribution, posted Dr 1000 / Cr 2000', function (): void {
    c2bPost('confirmation', c2bBody(['BillRefNumber' => '2']))->assertOk();

    $receipt = c2bReceipt();
    $contribution = $this->inGroup(fn () => $receipt->contribution);

    expect($receipt->status)->toBe(C2bReceiptStatus::Matched)
        ->and($receipt->member_id)->toBe($this->member->id)
        ->and($receipt->schedule_id)->toBe($this->schedule->id)
        ->and($receipt->amount_minor->minor)->toBe(100_000)
        ->and($receipt->paid_at->equalTo(CarbonImmutable::parse('2026-04-10 09:15:30', 'Africa/Nairobi')))->toBeTrue()
        ->and($receipt->bill_ref)->toBe('2')
        ->and($receipt->msisdn_masked)->toBe('2547 ***** 002')
        ->and($receipt->payer_first_name)->toBe('BARAKA')
        ->and($contribution?->method)->toBe(PaymentMethod::Mpesa)
        ->and($contribution?->received_on->toDateString())->toBe('2026-04-10')
        ->and($contribution?->idempotency_key)->toBe('mpesa-c2b:TDC1A2B3C4')
        ->and($receipt->journal_entry_id)->toBe($contribution?->journal_entry_id)
        ->and(c2bLines((string) $receipt->journal_entry_id))->toBe(['1000' => [100_000, 0], '2000' => [0, 100_000]])
        ->and(MpesaCallback::query()->sole()->outcome)->toBe('matched')
        ->and($this->inGroup(fn () => ReconciliationIssue::query()->count()))->toBe(0);
});

it('counts a repeated confirmation once', function (): void {
    c2bPost('confirmation', c2bBody())->assertOk();
    c2bPost('confirmation', c2bBody())->assertOk();

    expect($this->inGroup(fn () => MpesaC2bReceipt::query()->count()))->toBe(1)
        ->and($this->inGroup(fn () => resolve(LedgerService::class)->balance(AccountCode::MemberSavings, $this->member)->equals(Money::parse('1000'))))->toBeTrue()
        ->and(MpesaCallback::query()->pluck('outcome')->all())->toBe(['matched', 'matched']);
});

describe('what it can\'t match goes to 2900 with a reconciliation issue', function (): void {
    it('an account number that is no member', function (): void {
        c2bPost('confirmation', c2bBody(['BillRefNumber' => 'INV-77']))->assertOk();

        c2bHeld('TDC1A2B3C4', C2bUnmatchedReason::UnknownAccount);
        expect(MpesaCallback::query()->sole()->outcome)->toBe('unallocated');
    });

    it('a till payment, which has no account number', function (): void {
        c2bPost('confirmation', c2bBody(['TransactionType' => 'Buy Goods', 'BillRefNumber' => '']))->assertOk();

        c2bHeld('TDC1A2B3C4', C2bUnmatchedReason::NoAccountNumber);
    });

    it('a member who can\'t contribute now, kept against their name', function (): void {
        $this->inGroup(fn () => $this->member->update(['status' => MembershipStatus::Suspended]));

        c2bPost('confirmation', c2bBody())->assertOk();

        expect(c2bHeld('TDC1A2B3C4', C2bUnmatchedReason::MemberCannotContribute)->member_id)->toBe($this->member->id);
    });

    it('a group with more than one open schedule, since there is no telling which', function (): void {
        $this->inGroup(fn () => resolve(CreateSchedule::class)->handle('Welfare', Money::parse('200'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01')));

        c2bPost('confirmation', c2bBody())->assertOk();

        c2bHeld('TDC1A2B3C4', C2bUnmatchedReason::ScheduleUnclear);
    });
});

it('finds the group by its till number as well as its store number', function (): void {
    $shop = $this->createGroupWithChart(['name' => 'Tumaini Traders']);
    $this->inGroup(fn () => MpesaSetting::query()->create([
        'kind' => MpesaKind::Till, 'shortcode' => '7000001', 'till_number' => '5123456', 'passkey' => 'p', 'consumer_key' => 'k', 'consumer_secret' => 's',
    ]), $shop);

    c2bPost('confirmation', c2bBody(['TransactionType' => 'Buy Goods', 'BusinessShortCode' => '5123456', 'BillRefNumber' => '']))->assertOk();

    expect(c2bReceipt(group: $shop)->group_id)->toBe($shop->id)
        ->and($this->inGroup(fn () => MpesaC2bReceipt::query()->count()))->toBe(0);
});

it('keeps a payment to a shortcode no group has set up, outside every group', function (): void {
    c2bPost('confirmation', c2bBody(['BusinessShortCode' => '174379']))->assertOk();

    expect(MpesaCallback::query()->sole()->outcome)->toBe('unknown_shortcode')
        ->and(MpesaC2bReceipt::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('sends the shared sandbox shortcode to MPESA_C2B_GROUP, never in production', function (): void {
    config(['services.mpesa.c2b_group' => $this->group->slug]);

    c2bPost('confirmation', c2bBody(['BusinessShortCode' => '174379']))->assertOk();
    expect(c2bReceipt()->status)->toBe(C2bReceiptStatus::Matched);

    config(['services.mpesa.env' => 'production', 'services.mpesa.driver' => 'daraja']);
    c2bPost('confirmation', c2bBody(['BusinessShortCode' => '174379', 'TransID' => 'TDC9Z8Y7X6']))->assertOk();

    expect(MpesaCallback::query()->latest('id')->first()?->outcome)->toBe('unknown_shortcode');
});

it('ignores a body that is not a C2B payment', function (): void {
    c2bPost('confirmation', ['Body' => ['stkCallback' => []]])->assertOk();

    expect(MpesaCallback::query()->sole()->outcome)->toBe('invalid');
});
