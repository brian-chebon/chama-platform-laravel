<?php

declare(strict_types=1);

use App\Domain\Ai\AiBudget;
use App\Domain\Ai\AiModel;
use App\Domain\Ai\Data\AiReply;
use App\Domain\Ai\Data\AiUsageData;
use App\Domain\Ai\Data\RecordsAnswer;
use App\Domain\Ai\Data\RecordSource;
use App\Domain\Ai\Enums\AiFeature;
use App\Domain\Ai\Enums\AiOutcome;
use App\Domain\Ai\Events\AiAnswerReady;
use App\Domain\Ai\Models\AiUsage;
use App\Domain\Ai\RecordSources;
use App\Domain\Documents\Actions\UploadDocument;
use App\Domain\Documents\Enums\DocumentKind;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Actions\PublishMinutes;
use App\Domain\Meetings\Actions\ReviewMinutes;
use App\Domain\Meetings\Actions\SaveMinutes;
use App\Domain\Meetings\Actions\ScheduleMeeting;
use App\Domain\Meetings\Models\Meeting;
use App\Features\Ai;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;

// Ask the records (SPEC §20a, ADR 0015): any member asks, a queued job sends the group's documents and the last
// year's published minutes to Claude (the fake driver here) with citations on, and the answer keeps each quote with
// the record it came from. Only the person who asked reads it.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    Storage::fake('local');
    $this->group = $this->createGroupWithChart(['name' => 'Tumaini Women Group']);
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);
    [$this->chair, $this->secretary, $this->member, $this->other] = ($this->inGroup)(function (): array {
        $joined = ['joined_at' => '2026-01-01'];

        return [
            Membership::factory()->role(MembershipRole::Chairperson)->for(User::factory()->withTwoFactor())->create($joined),
            Membership::factory()->role(MembershipRole::Secretary)->for(User::factory()->withTwoFactor())->create($joined),
            Membership::factory()->for(User::factory())->create($joined),
            Membership::factory()->for(User::factory())->create($joined),
        ];
    });
    resolve(CurrentGroup::class)->forget();
    Feature::for($this->group)->activate(Ai::class);
    $this->api = "/api/v1/groups/{$this->group->id}";
    $this->fake = resolve(AiModel::class);
});

function uploadRecord(string $title, string $text, DocumentKind $kind = DocumentKind::Constitution): void
{
    (test()->inGroup)(fn () => resolve(UploadDocument::class)->handle(test()->secretary, $kind, $title, UploadedFile::fake()->createWithContent('record.md', $text)));
}

/**
 * @param  list<string>  $resolutions
 */
function minutesOn(string $at, string $body, array $resolutions = [], bool $publish = true): Meeting
{
    return (test()->inGroup)(function () use ($at, $body, $resolutions, $publish): Meeting {
        $when = CarbonImmutable::parse("{$at} 14:00", 'Africa/Nairobi');
        $meeting = resolve(ScheduleMeeting::class)->handle(test()->chair, $when->format('F Y').' meeting', $when);
        resolve(SaveMinutes::class)->handle($meeting, test()->secretary, $body, $resolutions);

        if ($publish) {
            resolve(ReviewMinutes::class)->handle($meeting, test()->chair);
            resolve(PublishMinutes::class)->handle($meeting, test()->chair);
        }

        return $meeting;
    });
}

it('answers a member from the documents and minutes, quoting them, and tells them', function (): void {
    Event::fake([AiAnswerReady::class]);
    uploadRecord('Constitution', "6.1 A member may borrow up to three times their savings.\n6.2 Every loan needs two guarantors.");
    minutesOn('2026-03-05', 'Agreed: the emergency loan fee is KES 100.', ['Emergency loans are repaid within 3 months.']);
    Sanctum::actingAs($this->member->user);

    $id = $this->postJson("{$this->api}/ask", ['question' => 'How much can a member borrow?'])
        ->assertStatus(202)
        ->assertJsonPath('data.status', 'queued')
        ->json('data.id');

    $this->getJson("{$this->api}/ai-requests/{$id}")->assertOk()
        ->assertJsonPath('data.status', 'ready')
        ->assertJsonPath('data.question', 'How much can a member borrow?')
        ->assertJsonPath('data.answer', 'Demo answer, made without AI: the closest passage is in Constitution (version 1).')
        ->assertJsonPath('data.citations.0.kind', 'document')
        ->assertJsonPath('data.citations.0.title', 'Constitution (version 1)')
        ->assertJsonPath('data.citations.0.cited_text', '6.1 A member may borrow up to three times their savings.')
        ->assertJsonPath('data.sources', 2)
        ->assertJsonPath('data.sources_left_out', 0)
        ->assertJsonPath('data.model', 'fake')
        ->assertJsonPath('data.prompt_version', 1);

    // The records went in a fixed order: documents, then minutes with their resolutions.
    [$asked] = $this->fake->questionsAsked;
    expect(array_map(fn (RecordSource $s): string => $s->title, $asked->sources))->toBe(['Constitution (version 1)', 'Minutes: March 2026 meeting, 2026-03-05'])
        ->and($asked->sources[1]->text)->toBe("Agreed: the emergency loan fee is KES 100.\n\nResolutions:\n1. Emergency loans are repaid within 3 months.");

    $usage = ($this->inGroup)(fn (): AiUsage => AiUsage::query()->sole());
    expect($usage->feature)->toBe(AiFeature::Ask)
        ->and($usage->membership_id)->toBe($this->member->id);
    Event::assertDispatched(AiAnswerReady::class, fn (AiAnswerReady $e): bool => $e->userId === (string) $this->member->user_id
        && $e->broadcastWith() === ['question_id' => $id, 'status' => 'ready']);
});

it('sends only current readable documents and the last 12 months of published minutes', function (): void {
    uploadRecord('Constitution', 'Version one says KES 500.');
    uploadRecord('Constitution', 'Version two says KES 700.');
    (test()->inGroup)(fn () => resolve(UploadDocument::class)->handle($this->secretary, DocumentKind::Other, 'Scan', UploadedFile::fake()->createWithContent('scan.pdf', '%PDF-1.4 not really')));
    minutesOn('2025-03-01', 'Thirteen months ago.');
    minutesOn('2026-02-01', 'Published in February.');
    minutesOn('2026-04-05', 'Still a draft.', publish: false);

    $records = ($this->inGroup)(fn (): array => resolve(RecordSources::class)->for($this->group));

    expect(array_map(fn (RecordSource $s): string => "{$s->title}: {$s->text}", $records['sources']))->toBe([
        'Constitution (version 2): Version two says KES 700.',
        'Minutes: February 2026 meeting, 2026-02-01: Published in February.',
    ]);
});

it('leaves out the oldest minutes once the records pass the budget', function (): void {
    // Documents first: two long ones take 300,000 of the 400,000 characters; then minutes, newest first, while they fit.
    $text = fn (string $word, int $chars): string => trim(str_repeat("{$word} ", intdiv($chars, mb_strlen($word) + 1)));
    uploadRecord('Constitution', $text('katiba', 150_000));
    uploadRecord('By-laws', $text('sheria', 150_000), DocumentKind::Bylaws);
    minutesOn('2026-01-05', $text('january', 40_000));
    minutesOn('2026-02-05', $text('february', 40_000));
    minutesOn('2026-03-05', $text('march', 40_000));

    $records = ($this->inGroup)(fn (): array => resolve(RecordSources::class)->for($this->group));

    expect(array_map(fn (RecordSource $s): string => $s->title, $records['sources']))->toBe([
        'Constitution (version 1)',
        'By-laws (version 1)',
        'Minutes: February 2026 meeting, 2026-02-05',
        'Minutes: March 2026 meeting, 2026-03-05',
    ])->and($records['left_out'])->toBe(1);
});

it('shows each person only their own questions', function (): void {
    uploadRecord('Constitution', 'Fines are KES 200.');
    Sanctum::actingAs($this->member->user);
    $mine = $this->postJson("{$this->api}/ask", ['question' => 'What are the fines?'])->assertStatus(202)->json('data.id');

    Sanctum::actingAs($this->other->user);
    $this->getJson("{$this->api}/ai-requests/{$mine}")->assertNotFound();
    $this->getJson("{$this->api}/ai-requests")->assertOk()->assertJsonCount(0, 'data');

    // Officials don't see members' questions either.
    Sanctum::actingAs($this->chair->user);
    $this->getJson("{$this->api}/ai-requests/{$mine}")->assertNotFound();

    Sanctum::actingAs($this->member->user);
    $this->getJson("{$this->api}/ai-requests")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine);
});

it('refuses when AI is off, the month is spent, or there is nothing to answer from', function (): void {
    Sanctum::actingAs($this->member->user);
    $ask = fn () => $this->postJson("{$this->api}/ask", ['question' => 'How much can I borrow?']);

    $ask()->assertUnprocessable()->assertJsonPath('detail', 'There is nothing to answer from yet: upload the constitution, or publish some minutes.');

    uploadRecord('Constitution', 'Borrow up to three times your savings.');
    config()->set('ai.monthly_token_cap', 1);
    ($this->inGroup)(fn () => resolve(AiBudget::class)->record($this->member, AiFeature::Ask, new AiUsageData('fake', 10, 10)));
    $ask()->assertUnprocessable()->assertJsonPath('detail', "This group has used this month's AI allowance. It renews on the 1st.");

    Feature::for($this->group)->deactivate(Ai::class);
    $ask()->assertUnprocessable()->assertJsonPath('detail', 'AI is not turned on for this group.');

    $this->postJson("{$this->api}/ask", ['question' => str_repeat('a', 501)])->assertUnprocessable()->assertJsonValidationErrors('question');
});

it('says so when the AI declines, in the reader\'s language, and drops quotes from records it was not sent', function (): void {
    uploadRecord('Constitution', 'Borrow up to three times your savings.');
    $usage = new AiUsageData('claude-opus-5-5', 900, 40, stopReason: 'refusal');
    $this->fake->queue(new AiReply(AiOutcome::Refused, null, $usage, 'cyber'));
    $this->fake->queue(new AiReply(AiOutcome::Answered, new RecordsAnswer('Three times your savings.', [
        ['source' => 0, 'cited_text' => 'Borrow up to three times your savings.'],
        ['source' => 7, 'cited_text' => 'Made up.'],
    ]), $usage));
    $this->member->user->forceFill(['locale' => 'sw'])->save();
    Sanctum::actingAs($this->member->user);

    $refused = $this->postJson("{$this->api}/ask", ['question' => 'Nikope kiasi gani?'])->json('data.id');
    $answered = $this->postJson("{$this->api}/ask", ['question' => 'How much can I borrow?'])->json('data.id');

    $this->getJson("{$this->api}/ai-requests/{$refused}")
        ->assertJsonPath('data.status', 'refused')
        ->assertJsonPath('data.problem', 'AI imekataa kujibu swali hili. Waulize viongozi wa kikundi.')
        ->assertJsonPath('data.answer', null);
    $this->getJson("{$this->api}/ai-requests/{$answered}")
        ->assertJsonPath('data.status', 'ready')
        ->assertJsonCount(1, 'data.citations');
    // Both were billed, so both are logged.
    expect(($this->inGroup)(fn (): int => AiUsage::query()->count()))->toBe(2);
});

it('has a page where a member asks and reads their answers, in the sidebar once AI is on', function (): void {
    uploadRecord('Constitution', '6.1 A member may borrow up to three times their savings.');

    $this->actingAs($this->member->user)
        ->post(route('groups.ask.store', $this->group), ['question' => 'How much can I borrow?'])
        ->assertRedirect(route('groups.ask.index', $this->group));

    $this->actingAs($this->member->user)->get(route('groups.ask.index', $this->group))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('groups/ask')
            ->where('enabled', true)
            ->where('currentGroup.ai', true)
            ->has('questions', 1)
            ->where('questions.0.status', 'ready')
            ->where('questions.0.citations.0.cited_text', '6.1 A member may borrow up to three times their savings.'));

    Feature::for($this->group)->deactivate(Ai::class);
    $this->actingAs($this->member->user)->get(route('groups.ask.index', $this->group))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('enabled', false)->where('currentGroup.ai', false));
});
