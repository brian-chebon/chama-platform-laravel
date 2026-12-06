<?php

declare(strict_types=1);

use App\Domain\Ai\AiBatches;
use App\Domain\Ai\AiBudget;
use App\Domain\Ai\AiModel;
use App\Domain\Ai\Data\AiReply;
use App\Domain\Ai\Data\AiUsageData;
use App\Domain\Ai\Data\BatchResult;
use App\Domain\Ai\Data\MonthlyNoteInput;
use App\Domain\Ai\Enums\AiFeature;
use App\Domain\Ai\Enums\AiOutcome;
use App\Domain\Ai\Enums\BatchStatus;
use App\Domain\Ai\Enums\SummaryStatus;
use App\Domain\Ai\MemberMonthFacts;
use App\Domain\Ai\Models\AiUsage;
use App\Domain\Ai\Models\MemberNote;
use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Notifications\Messages\MonthlyNoteReady;
use App\Domain\Shared\Money;
use App\Features\Ai;
use App\Models\AiBatch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;

// The monthly note per member (SPEC §20c, ADR 0016): on the 1st, each active member's figures for last month are
// worked out from the books and sent, one request per member, as a Message Batch (the fake driver here). The results
// come back in any order and are matched to their notes by id; the member reads theirs with the figures under it.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-01 07:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart(['name' => 'Tumaini Women Group']);
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);
    [$this->chair, $this->member, $this->other] = ($this->inGroup)(function (): array {
        $joined = ['joined_at' => '2026-01-01'];
        $chair = Membership::factory()->role(MembershipRole::Chairperson)->for(User::factory()->withTwoFactor()->create(['name' => 'Neema Mfano']))->create($joined);
        $member = Membership::factory()->for(User::factory()->create(['name' => 'Baraka Mfano', 'locale' => 'sw']))->create($joined);
        $other = Membership::factory()->for(User::factory()->create(['name' => 'Zawadi Mfano']))->create($joined);
        // Neither of these gets a note on March: one has left, the other joined in April.
        Membership::factory()->for(User::factory())->create([...$joined, 'status' => MembershipStatus::Exited]);
        Membership::factory()->for(User::factory())->create(['joined_at' => '2026-04-01']);

        $schedule = resolve(CreateSchedule::class)->handle('Monthly savings', Money::parse('1000'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'));
        resolve(GeneratePeriods::class)->handle($schedule, CarbonImmutable::now());
        resolve(RecordContribution::class)->handle($member, $schedule, Money::parse('1500'), PaymentMethod::Cash, CarbonImmutable::parse('2026-03-05'));
        resolve(RecordContribution::class)->handle($other, $schedule, Money::parse('1000'), PaymentMethod::Cash, CarbonImmutable::parse('2026-02-05'));
        resolve(RecordContribution::class)->handle($other, $schedule, Money::parse('2500'), PaymentMethod::Cash, CarbonImmutable::parse('2026-03-06'));

        return [$chair, $member, $other];
    });
    resolve(CurrentGroup::class)->forget();
    Feature::for($this->group)->activate(Ai::class);
    $this->fake = resolve(AiModel::class);
});

/**
 * A stand-in for the batch API whose results the test chooses, for a note at a time.
 *
 * @param  Closure(list<string>): (array<string, BatchResult>|null)  $results  given the ids sent, in order
 */
function scriptedBatches(Closure $results, bool $failToSend = false): object
{
    $batches = new class($results, $failToSend) implements AiBatches
    {
        /** @var list<string> */
        public array $sent = [];

        public function __construct(private readonly Closure $results, private readonly bool $failToSend) {}

        public function submitMonthlyNotes(array $notes): string
        {
            if ($this->failToSend) {
                throw new RuntimeException('Connection refused');
            }

            $this->sent = array_keys($notes);

            return 'msgbatch_test';
        }

        public function monthlyNoteResults(string $batchId): ?array
        {
            return ($this->results)($this->sent);
        }
    };

    app()->instance(AiBatches::class, $batches);

    return $batches;
}

function usage(): AiUsageData
{
    return new AiUsageData('claude-opus-5-5', 900, 140, 0, 700, 'end_turn', 'msg_01TEST');
}

it("works out a member's month from the books, one formatted figure a line", function (): void {
    $facts = ($this->inGroup)(fn (): array => resolve(MemberMonthFacts::class)->for($this->member, CarbonImmutable::parse('2026-03-01', 'Africa/Nairobi')));

    expect($facts)->toBe([
        'Savings: KES 0.00 at the start of March 2026, KES 1,500.00 paid in, KES 0.00 taken out, KES 1,500.00 at the end.',
        'Monthly savings: behind by KES 1,500.00 at the end of March 2026.',
    ]);

    $others = ($this->inGroup)(fn (): array => resolve(MemberMonthFacts::class)->for($this->other, CarbonImmutable::parse('2026-03-01', 'Africa/Nairobi')));
    $chairs = ($this->inGroup)(fn (): array => resolve(MemberMonthFacts::class)->for($this->chair, CarbonImmutable::parse('2026-03-01', 'Africa/Nairobi')));

    expect($others)->toBe([
        'Savings: KES 1,000.00 at the start of March 2026, KES 2,500.00 paid in, KES 0.00 taken out, KES 3,500.00 at the end.',
        'Monthly savings: paid KES 500.00 ahead at the end of March 2026.',
    ])->and($chairs)->toBe([
        "No money moved in the member's accounts in March 2026.",
        'Monthly savings: behind by KES 3,000.00 at the end of March 2026.',
    ]);
});

it('makes one note per active member, sends them as one batch, and makes none twice', function (): void {
    $this->artisan('ai:monthly-notes')->expectsOutputToContain('Made 3 note(s); sent 3 to be written.')->assertSuccessful();

    $notes = MemberNote::query()->withoutGlobalScopes()->get();
    $batch = AiBatch::query()->sole();

    expect($notes)->toHaveCount(3)
        ->and($notes->pluck('membership_id')->sort()->values()->all())->toBe(collect([$this->chair->id, $this->member->id, $this->other->id])->sort()->values()->all())
        ->and($notes->every(fn (MemberNote $note): bool => $note->month === '2026-03' && $note->status === SummaryStatus::Queued && $note->ai_batch_id === $batch->id))->toBeTrue()
        ->and($batch->status)->toBe(BatchStatus::Submitted)
        ->and($batch->requests)->toBe(3)
        ->and($batch->feature)->toBe(AiFeature::MonthlySummary);

    $sent = $this->fake->notesAsked[$notes->firstWhere('membership_id', $this->member->id)->id];
    expect($sent)->toBeInstanceOf(MonthlyNoteInput::class)
        ->and($sent->firstName)->toBe('Baraka')
        ->and($sent->groupName)->toBe('Tumaini Women Group')
        ->and($sent->month)->toBe('March 2026')
        ->and($sent->locale)->toBe('sw')
        ->and($sent->facts)->toContain('Monthly savings: behind by KES 1,500.00 at the end of March 2026.');

    $this->artisan('ai:monthly-notes')->expectsOutputToContain('Made 0 note(s); sent 0 to be written.')->assertSuccessful();
    expect(AiBatch::query()->count())->toBe(1);
});

it('leaves out groups with AI off or this month\'s allowance used', function (): void {
    $quiet = $this->createGroupWithChart(['name' => 'Upendo Group']);
    resolve(CurrentGroup::class)->run($quiet, fn () => Membership::factory()->for(User::factory())->create(['joined_at' => '2026-01-01']));

    ($this->inGroup)(fn () => resolve(AiBudget::class)->record(null, AiFeature::Ask, new AiUsageData('fake', resolve(AiBudget::class)->cap(), 0)));

    $this->artisan('ai:monthly-notes')->expectsOutputToContain('Made 0 note(s)')->assertSuccessful();
    expect(MemberNote::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('takes a month to write, and refuses one that is not a month', function (): void {
    $this->artisan('ai:monthly-notes', ['--month' => '2026-02'])->assertSuccessful();

    expect(MemberNote::query()->withoutGlobalScopes()->pluck('month')->unique()->all())->toBe(['2026-02']);

    $this->artisan('ai:monthly-notes', ['--month' => 'March'])->expectsOutputToContain('--month must be a month like 2026-11.')->assertFailed();
});

it('collects the notes once the batch has ended, logs the tokens per member and tells them', function (): void {
    Notification::fake();
    $this->artisan('ai:monthly-notes')->assertSuccessful();

    $this->artisan('ai:collect-batches')->expectsOutputToContain('Collected 3 note(s).')->assertSuccessful();

    $note = MemberNote::query()->withoutGlobalScopes()->where('membership_id', $this->member->id)->sole();

    expect($note->status)->toBe(SummaryStatus::Ready)
        ->and($note->note)->toStartWith('Demo note, made without AI. Hello Baraka, here is your March 2026 with Tumaini Women Group.')
        ->and($note->model)->toBe('fake')
        ->and($note->prompt_version)->toBe(1)
        ->and(AiBatch::query()->sole()->status)->toBe(BatchStatus::Ended)
        ->and(AiUsage::query()->withoutGlobalScopes()->where('feature', AiFeature::MonthlySummary)->pluck('membership_id')->sort()->values()->all())
        ->toBe(collect([$this->chair->id, $this->member->id, $this->other->id])->sort()->values()->all());

    Notification::assertSentTo($this->member->user, MonthlyNoteReady::class, fn (MonthlyNoteReady $m): bool => $m->month === '2026-03' && $m->groupId === $this->group->id);

    $this->artisan('ai:collect-batches')->expectsOutputToContain('Collected 0 note(s).')->assertSuccessful();
});

it('matches results to notes by id, whatever the order, and keeps a refusal, an error and a missing result apart', function (): void {
    Notification::fake();
    scriptedBatches(fn (array $sent): array => [
        // Back to front, as a batch may return them.
        $sent[2] => new BatchResult(null, 'expired'),
        $sent[0] => new BatchResult(new AiReply(AiOutcome::Answered, 'Habari Neema, mwezi wa Machi…', usage())),
        $sent[1] => new BatchResult(new AiReply(AiOutcome::Refused, null, usage(), 'cyber')),
    ]);
    $this->artisan('ai:monthly-notes')->assertSuccessful();
    $sent = resolve(AiBatches::class)->sent;
    // A fourth note in the batch with no result at all.
    $missing = ($this->inGroup)(fn () => MemberNote::query()->create([
        'membership_id' => Membership::factory()->for(User::factory())->create(['joined_at' => '2026-01-01'])->id,
        'month' => '2026-03', 'locale' => 'en', 'status' => SummaryStatus::Queued, 'facts' => [], 'ai_batch_id' => AiBatch::query()->sole()->id,
    ]));

    $this->artisan('ai:collect-batches')->expectsOutputToContain('Collected 4 note(s).')->assertSuccessful();

    $notes = MemberNote::query()->withoutGlobalScopes()->get()->keyBy('id');

    expect($notes[$sent[0]]->status)->toBe(SummaryStatus::Ready)
        ->and($notes[$sent[0]]->note)->toBe('Habari Neema, mwezi wa Machi…')
        ->and($notes[$sent[1]]->status)->toBe(SummaryStatus::Refused)
        ->and($notes[$sent[1]]->problem)->toBe('The AI declined to write this note.')
        ->and($notes[$sent[2]]->status)->toBe(SummaryStatus::Failed)
        ->and($notes[$sent[2]]->problem)->toBe('The note could not be written this month.')
        ->and($notes[$missing->id]->status)->toBe(SummaryStatus::Failed)
        // Billed only where a request ran: the answer and the refusal.
        ->and(AiUsage::query()->withoutGlobalScopes()->where('feature', AiFeature::MonthlySummary)->count())->toBe(2);

    Notification::assertSentTimes(MonthlyNoteReady::class, 1);
});

it('leaves a batch that is still processing for the next run', function (): void {
    scriptedBatches(fn (): ?array => null);
    $this->artisan('ai:monthly-notes')->assertSuccessful();

    $this->artisan('ai:collect-batches')->expectsOutputToContain('Collected 0 note(s).')->assertSuccessful();

    expect(AiBatch::query()->sole()->status)->toBe(BatchStatus::Submitted)
        ->and(MemberNote::query()->withoutGlobalScopes()->where('status', SummaryStatus::Queued)->count())->toBe(3);
});

it('keeps the notes of a batch that could not be sent, and sends them on the next run', function (): void {
    scriptedBatches(fn (): ?array => null, failToSend: true);
    $this->artisan('ai:monthly-notes')->expectsOutputToContain("couldn't be sent")->assertSuccessful();

    expect(AiBatch::query()->count())->toBe(0)
        ->and(MemberNote::query()->withoutGlobalScopes()->whereNull('ai_batch_id')->count())->toBe(3);

    scriptedBatches(fn (): ?array => null);
    $this->artisan('ai:monthly-notes')->expectsOutputToContain('Made 0 note(s); sent 3 to be written.')->assertSuccessful();

    expect(MemberNote::query()->withoutGlobalScopes()->whereNull('ai_batch_id')->count())->toBe(0);
});

it('shows each member only their own notes, with the figures, in their language', function (): void {
    $this->artisan('ai:monthly-notes')->assertSuccessful();
    $this->artisan('ai:collect-batches')->assertSuccessful();
    ($this->inGroup)(fn () => MemberNote::query()->where('membership_id', $this->other->id)->update(['status' => SummaryStatus::Failed, 'note' => null, 'problem' => 'The note could not be written this month.']));

    Sanctum::actingAs($this->member->user);
    $this->getJson("/api/v1/groups/{$this->group->id}/monthly-notes")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.month', '2026-03')
        ->assertJsonPath('data.0.status', 'ready')
        ->assertJsonPath('data.0.locale', 'sw')
        ->assertJsonPath('data.0.facts.1', 'Monthly savings: behind by KES 1,500.00 at the end of March 2026.');

    $this->other->user->update(['locale' => 'sw']);
    Sanctum::actingAs($this->other->user->refresh());
    $this->getJson("/api/v1/groups/{$this->group->id}/monthly-notes")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'failed')
        ->assertJsonPath('data.0.problem', __('The note could not be written this month.', locale: 'sw'));
});

it('puts the latest note on the group home page, with the month in the reader\'s language', function (): void {
    $this->artisan('ai:monthly-notes')->assertSuccessful();
    $this->artisan('ai:collect-batches')->assertSuccessful();

    $this->actingAs($this->member->user)
        ->get("/groups/{$this->group->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('groups/show')
            ->where('my_note.month', '2026-03')
            ->where('my_note.month_name', 'Machi 2026')
            ->where('my_note.facts.1', 'Monthly savings: behind by KES 1,500.00 at the end of March 2026.')
            ->where('my_note.note', fn (string $note): bool => str_contains($note, 'Hello Baraka')));
});

it('names the month in the notice in the member\'s language', function (): void {
    $notice = new MonthlyNoteReady($this->group->id, $this->group->name, '2026-03');

    expect($notice->title())->toBe('Your note on March 2026');

    App::setLocale('sw');

    expect($notice->title())->toBe(__('Your note on :month', ['month' => 'Machi 2026']))
        ->and($notice->title())->toContain('Machi 2026')
        ->and($notice->title())->not->toContain('Your note');
});
