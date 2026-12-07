<?php

declare(strict_types=1);

use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Fines\Actions\PayFine;
use App\Domain\Fines\Enums\FineStatus;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FinePayment;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanRepayment;
use App\Domain\Payments\Enums\ReconciliationIssueType;
use App\Domain\Payments\Enums\StkStatus;
use App\Domain\Payments\Gateway\FakeGateway;
use App\Domain\Payments\Jobs\QueryStkStatus;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithLoans;
use Tests\Concerns\InteractsWithPayments;

// Paying a fine or a loan by M-Pesa from the app (SPEC §10): the same prompt and callback as contributions, counted as a
// fine payment or a loan repayment, and refused for anything the member doesn't owe.

uses(InteractsWithPayments::class, InteractsWithLoans::class);

beforeEach(function (): void {
    $this->setUpPaymentGroup();
    Bus::fake([QueryStkStatus::class]);
    $this->url = "/api/v1/groups/{$this->group->id}/payments/stk";

    [$this->chair, $this->fine, $this->othersFine] = $this->inGroup(fn (): array => [
        Membership::factory()->role(MembershipRole::Chairperson)->for(User::factory())->create(['joined_at' => '2026-01-01']),
        resolve(ChargeFine::class)->handle($this->member, Money::parse('500'), 'Late to the meeting', CarbonImmutable::parse('2026-04-01', 'Africa/Nairobi'), $this->treasurer),
        resolve(ChargeFine::class)->handle($this->other, Money::parse('300'), 'Absent', CarbonImmutable::parse('2026-04-01', 'Africa/Nairobi'), $this->treasurer),
    ]);
});

/**
 * @return array<string, array{int, int}> each account's debit and credit on the prompt's entry
 */
function promptLines(MpesaStkRequest $request): array
{
    return test()->inGroup(fn (): array => JournalEntry::query()->findOrFail($request->journal_entry_id)->lines()->with('account')->get()
        ->mapWithKeys(fn ($line): array => [$line->account->code => [$line->debit_minor, $line->credit_minor]])->sortKeys()->all());
}

function paidPrompt(string $id, string $amount, string $receipt): MpesaStkRequest
{
    $request = test()->inGroup(fn (): MpesaStkRequest => MpesaStkRequest::query()->findOrFail($id));
    test()->postCallback(FakeGateway::paidCallback((string) $request->checkout_request_id, Money::parse($amount), $receipt))->assertOk();

    return test()->inGroup(fn (): MpesaStkRequest => MpesaStkRequest::query()->findOrFail($id));
}

it('pays part of the member\'s own fine by M-Pesa: Dr 1000, Cr 1200', function (): void {
    Sanctum::actingAs($this->member->user);

    $response = $this->postJson($this->url, ['fine_id' => $this->fine->id, 'amount_minor' => 20_000])
        ->assertAccepted()
        ->assertJsonPath('data.for.type', 'fine')
        ->assertJsonPath('data.for.id', $this->fine->id)
        ->assertJsonPath('data.for.name', 'Fine: Late to the meeting')
        ->assertJsonPath('data.schedule', null);

    expect($this->gateway()->pushes[0]['push']->description)->toBe('Fine');

    $paid = paidPrompt($response->json('data.id'), '200', 'TFN1B2C3D4');
    $fine = $this->inGroup(fn (): Fine => Fine::query()->findOrFail($this->fine->id));
    $payment = $this->inGroup(fn (): FinePayment => FinePayment::query()->sole());

    expect($paid->status)->toBe(StkStatus::Paid)
        ->and($paid->contribution_id)->toBeNull()
        ->and($fine->paid_minor->minor)->toBe(20_000)
        ->and($fine->status)->toBe(FineStatus::Outstanding)
        ->and($payment->method)->toBe(PaymentMethod::Mpesa)
        ->and($payment->recorded_by)->toBeNull()
        ->and($payment->journal_entry_id)->toBe($paid->journal_entry_id)
        ->and(promptLines($paid))->toBe(['1000' => [20_000, 0], '1200' => [0, 20_000]]);
});

it('repays the member\'s own loan by M-Pesa, penalty and interest before principal', function (): void {
    $loan = $this->inGroup(function (): Loan {
        $this->saveFor($this->member, 1_000_000);

        return $this->activeLoan($this->loanProduct(['guarantors_required' => 0, 'min_membership_months' => 0]), $this->member, 300_000, [], $this->chair, $this->treasurer, $this->treasurer, '2026-04-10');
    });
    Sanctum::actingAs($this->member->user);

    $response = $this->postJson($this->url, ['loan_id' => $loan->id, 'amount_minor' => 50_000])
        ->assertAccepted()
        ->assertJsonPath('data.for.type', 'loan')
        ->assertJsonPath('data.for.name', 'Loan repayment');

    expect($this->gateway()->pushes[0]['push']->description)->toBe('Loan');

    $paid = paidPrompt($response->json('data.id'), '500', 'TLN1B2C3D4');
    $repayment = $this->inGroup(fn (): LoanRepayment => LoanRepayment::query()->sole());

    // Flat 1% a month on 3,000: the first installment owes 30 interest, so 470 goes to principal.
    expect($repayment->method)->toBe(PaymentMethod::Mpesa)
        ->and($repayment->amount_minor->minor)->toBe(50_000)
        ->and($repayment->interest_minor->minor)->toBe(3_000)
        ->and($repayment->principal_minor->minor)->toBe(47_000)
        ->and($repayment->journal_entry_id)->toBe($paid->journal_entry_id)
        ->and(promptLines($paid))->toBe(['1000' => [50_000, 0], '1100' => [0, 47_000], '4000' => [0, 3_000]]);
    $this->expectSoundLedger();
});

it('refuses another member\'s fine, more than is owed, and a fine or loan with nothing owed', function (): void {
    Sanctum::actingAs($this->member->user);

    $this->postJson($this->url, ['fine_id' => $this->othersFine->id, 'amount_minor' => 10_000])
        ->assertUnprocessable()
        ->assertJsonPath('detail', 'You can pay your own fines and loans by M-Pesa. The treasurer records other payments.');
    $this->postJson($this->url, ['fine_id' => $this->fine->id, 'amount_minor' => 60_000])
        ->assertUnprocessable()
        ->assertJsonPath('detail', 'That is more than is owed (KES 500.00).');

    $this->inGroup(fn () => resolve(PayFine::class)->handle($this->fine, Money::parse('500'), PaymentMethod::Cash, CarbonImmutable::now('Africa/Nairobi'), $this->treasurer));

    $this->postJson($this->url, ['fine_id' => $this->fine->id, 'amount_minor' => 10_000])
        ->assertUnprocessable()
        ->assertJsonPath('detail', 'Nothing is owed on this any more.');

    expect($this->gateway()->pushes)->toBe([]);
});

it('takes exactly one of schedule, fine and loan, each from this group', function (): void {
    Sanctum::actingAs($this->member->user);

    $this->postJson($this->url, ['schedule_id' => $this->schedule->id, 'fine_id' => $this->fine->id, 'amount_minor' => 10_000])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['schedule_id'], 'errors');
    $this->postJson($this->url, ['amount_minor' => 10_000])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['schedule_id', 'fine_id', 'loan_id'], 'errors');
    $this->postJson($this->url, ['loan_id' => '01je6q4m2z00000000000000zz', 'amount_minor' => 10_000])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['loan_id'], 'errors');
});

it('puts the money in 2900 when the fine was settled another way while the prompt was open', function (): void {
    Sanctum::actingAs($this->member->user);
    $id = $this->postJson($this->url, ['fine_id' => $this->fine->id, 'amount_minor' => 50_000])->assertAccepted()->json('data.id');

    $this->inGroup(fn () => resolve(PayFine::class)->handle($this->fine, Money::parse('500'), PaymentMethod::Cash, CarbonImmutable::now('Africa/Nairobi'), $this->treasurer));
    $paid = paidPrompt($id, '500', 'TFN9Z8Y7X6');

    expect($paid->status)->toBe(StkStatus::Paid)
        ->and(promptLines($paid))->toBe(['1000' => [50_000, 0], '2900' => [0, 50_000]])
        ->and($this->inGroup(fn (): bool => ReconciliationIssue::query()->where('type', ReconciliationIssueType::UnmatchedPrompt)->exists()))->toBeTrue();
});

it('keeps exactly one target per prompt in the database as well', function (): void {
    expect(fn () => $this->inGroup(fn () => DB::table('mpesa_stk_requests')->insert([
        'id' => '01je6q4m2z0000000000000aaa', 'group_id' => $this->group->id, 'member_id' => $this->member->id,
        'schedule_id' => $this->schedule->id, 'fine_id' => $this->fine->id, 'amount_minor' => 100, 'phone_masked' => 'x',
        'account_reference' => '0002', 'status' => 'pending', 'queries' => 0,
    ])))->toThrow(QueryException::class);
});
