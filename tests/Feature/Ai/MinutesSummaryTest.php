<?php

declare(strict_types=1);

use App\Domain\Ai\AiBudget;
use App\Domain\Ai\AiModel;
use App\Domain\Ai\Data\AiReply;
use App\Domain\Ai\Data\AiUsageData;
use App\Domain\Ai\Drivers\FakeModel;
use App\Domain\Ai\Enums\AiFeature;
use App\Domain\Ai\Enums\AiOutcome;
use App\Domain\Ai\Events\MinutesSummaryReady;
use App\Domain\Ai\Jobs\SummariseMinutes;
use App\Domain\Ai\Models\AiUsage;
use App\Domain\Ai\Models\MinutesSummary;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Actions\PublishMinutes;
use App\Domain\Meetings\Actions\ReviewMinutes;
use App\Domain\Meetings\Actions\SaveMinutes;
use App\Domain\Meetings\Actions\ScheduleMeeting;
use App\Features\Ai;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;

// The AI summary of a meeting's notes (SPEC §20b, ADR 0014): officials ask, a queued job asks Claude (the fake
// driver here), every request's tokens are logged against the group's monthly cap, and the summary is only ever a
// suggestion for the minutes.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart(['name' => 'Tumaini Women Group']);
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);
    [$this->chair, $this->secretary, $this->member, $this->april] = ($this->inGroup)(function (): array {
        $joined = ['joined_at' => '2026-01-01'];
        // Officials on the web need two-factor sign-in (SPEC §12).
        $chair = Membership::factory()->role(MembershipRole::Chairperson)->for(User::factory()->withTwoFactor()->state(['name' => 'Achieng Otieno']))->create($joined);
        $secretary = Membership::factory()->role(MembershipRole::Secretary)->for(User::factory()->withTwoFactor()->state(['name' => 'Wanjiru Kamau']))->create($joined);
        $member = Membership::factory()->for(User::factory())->create($joined);
        $april = resolve(ScheduleMeeting::class)->handle($chair, 'April meeting', CarbonImmutable::parse('2026-04-05 14:00', 'Africa/Nairobi'));
        resolve(SaveMinutes::class)->handle($april, $chair, "Agreed to raise the contribution to KES 1,500 from June.\nWanjiru Kamau will open the bank account by 2026-05-01.");

        return [$chair, $secretary, $member, $april];
    });
    resolve(CurrentGroup::class)->forget();
    Feature::for($this->group)->activate(Ai::class);
    $this->url = "/api/v1/groups/{$this->group->id}/meetings/{$this->april->id}/minutes/summary";
    $this->fake = resolve(AiModel::class);
});

it('makes the summary in the background for an official, logs the tokens and tells them', function (): void {
    Event::fake([MinutesSummaryReady::class]);
    Sanctum::actingAs($this->chair->user);

    $this->postJson($this->url)->assertStatus(202)->assertJsonPath('data.status', 'queued');

    $summary = $this->getJson($this->url)->assertOk()
        ->assertJsonPath('data.status', 'ready')
        ->assertJsonPath('data.stale', false)
        ->assertJsonPath('data.model', 'fake')
        ->assertJsonPath('data.prompt_version', 1)
        ->assertJsonPath('data.summary.decisions.0.en', 'Agreed to raise the contribution to KES 1,500 from June.')
        ->assertJsonPath('data.summary.action_items.0.owner', 'Wanjiru Kamau')
        ->assertJsonPath('data.summary.action_items.0.due', '2026-05-01')
        ->assertJsonPath('data.summary.amounts.0.amount_kes', 1500)
        ->json('data');

    expect($summary['as_minutes']['resolutions'])->toBe(['Agreed to raise the contribution to KES 1,500 from June.'])
        ->and($summary['as_minutes']['body'])->toContain("Decisions:\n- Agreed to raise")
        ->and($summary['as_minutes']['body'])->toContain('(Wanjiru Kamau, by 2026-05-01)')
        ->and($summary['as_minutes']['body'])->toContain('Maamuzi:')
        ->and($this->fake->minutesAsked)->toHaveCount(1)
        ->and($this->fake->minutesAsked[0]->members)->toContain('Achieng Otieno', 'Wanjiru Kamau')
        ->and($this->fake->minutesAsked[0]->meetingDate)->toBe('2026-04-05');

    $usage = AiUsage::query()->withoutGlobalScopes()->sole();
    expect($usage->feature)->toBe(AiFeature::MinutesSummary)
        ->and($usage->membership_id)->toBe($this->chair->id)
        ->and($usage->group_id)->toBe($this->group->id)
        ->and($usage->output_tokens)->toBe(300);

    Event::assertDispatched(MinutesSummaryReady::class, fn (MinutesSummaryReady $e): bool => $e->broadcastOn()[0]->name === "private-user.{$this->chair->user_id}"
        && $e->broadcastWith() === ['meeting_id' => $this->april->id, 'status' => 'ready']);
});

it('never pays twice for the same notes, and says when the notes have changed since', function (): void {
    Sanctum::actingAs($this->chair->user);

    $this->postJson($this->url)->assertStatus(202);
    $this->postJson($this->url)->assertStatus(202)->assertJsonPath('data.status', 'ready');
    expect($this->fake->minutesAsked)->toHaveCount(1);

    ($this->inGroup)(fn () => resolve(SaveMinutes::class)->handle($this->april, $this->chair, 'Agreed to meet in May.'));
    $this->getJson($this->url)->assertJsonPath('data.stale', true);

    $this->postJson($this->url)->assertStatus(202);
    expect($this->fake->minutesAsked)->toHaveCount(2)
        ->and($this->getJson($this->url)->json('data.stale'))->toBeFalse()
        ->and(MinutesSummary::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(AiUsage::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('is for officials only, and only while there are notes to summarise and minutes to change', function (): void {
    Sanctum::actingAs($this->member->user);
    $this->postJson($this->url)->assertForbidden();
    $this->getJson($this->url)->assertForbidden();

    Sanctum::actingAs($this->chair->user);
    $this->getJson($this->url)->assertNotFound();

    $may = ($this->inGroup)(fn () => resolve(ScheduleMeeting::class)->handle($this->chair, 'May meeting', CarbonImmutable::parse('2026-05-03 14:00', 'Africa/Nairobi')));
    $this->postJson("/api/v1/groups/{$this->group->id}/meetings/{$may->id}/minutes/summary")
        ->assertUnprocessable()->assertJsonPath('detail', 'Write the meeting notes first: the summary is made from them.');

    ($this->inGroup)(function (): void {
        resolve(ReviewMinutes::class)->handle($this->april, $this->secretary);
        resolve(PublishMinutes::class)->handle($this->april, $this->secretary);
    });
    $this->postJson($this->url)->assertUnprocessable()->assertJsonPath('detail', 'These minutes are published and can no longer change.');
    expect($this->fake->minutesAsked)->toBe([]);
});

it('refuses in the language the person chose, on the API too', function (): void {
    Feature::for($this->group)->deactivate(Ai::class);
    $this->chair->user->forceFill(['locale' => 'sw'])->save();
    Sanctum::actingAs($this->chair->user);

    $this->postJson($this->url)->assertUnprocessable()->assertJsonPath('detail', 'AI haijawashwa kwa kikundi hiki.');
});

it('needs the group to have AI turned on', function (): void {
    Feature::for($this->group)->deactivate(Ai::class);
    Sanctum::actingAs($this->chair->user);

    $this->postJson($this->url)->assertUnprocessable()->assertJsonPath('detail', 'AI is not turned on for this group.');
    expect(MinutesSummary::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('stops at the monthly cap, counted in the group\'s own month', function (): void {
    Sanctum::actingAs($this->chair->user);
    config(['ai.monthly_token_cap' => 10_000]);
    $log = fn (int $tokens, string $at) => ($this->inGroup)(function () use ($tokens, $at): void {
        $this->travelTo(CarbonImmutable::parse($at, 'Africa/Nairobi'));
        resolve(AiBudget::class)->record($this->chair, AiFeature::MinutesSummary, new AiUsageData('claude-opus-5-5', $tokens, 0, 0, 5_000));
    });

    // 23:30 on 31 March in Nairobi is last month; 00:30 on 1 April is this month, though both are 31 March in UTC.
    $log(9_500, '2026-03-31 23:30');
    // Cache reads don't count against the cap; input, output and cache writes do.
    $log(9_500, '2026-04-01 00:30');
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));

    expect(resolve(AiBudget::class)->usedThisMonth($this->group))->toBe(9_500);
    $this->postJson($this->url)->assertStatus(202);

    expect(resolve(AiBudget::class)->remaining($this->group))->toBe(0);
    ($this->inGroup)(fn () => resolve(SaveMinutes::class)->handle($this->april, $this->chair, 'Agreed to meet in May.'));
    $this->postJson($this->url)->assertUnprocessable()
        ->assertJsonPath('detail', "This group has used this month's AI allowance. It renews on the 1st.");

    $this->travelTo(CarbonImmutable::parse('2026-05-01 00:05', 'Africa/Nairobi'));
    $this->postJson($this->url)->assertStatus(202);
});

it('keeps a refusal or an unusable answer as final, still logging the tokens', function (AiOutcome $outcome, string $status, string $problem): void {
    $this->fake->queue(new AiReply($outcome, null, new AiUsageData('claude-opus-5-5', 800, 20, stopReason: 'refusal'), 'cyber'));
    Sanctum::actingAs($this->chair->user);

    $this->postJson($this->url)->assertStatus(202);

    $this->getJson($this->url)->assertJsonPath('data.status', $status)
        ->assertJsonPath('data.problem', $problem)
        ->assertJsonPath('data.summary', null)
        ->assertJsonPath('data.as_minutes', null);
    expect(AiUsage::query()->withoutGlobalScopes()->sole()->input_tokens)->toBe(800);
})->with([
    'refused' => [AiOutcome::Refused, 'refused', 'The AI declined to summarise these notes. Write the minutes by hand.'],
    'cut off' => [AiOutcome::Truncated, 'failed', 'The summary could not be finished. Try again, or write the minutes by hand.'],
    'unreadable' => [AiOutcome::Invalid, 'failed', 'The summary could not be finished. Try again, or write the minutes by hand.'],
]);

it('stores why in English and tells a Kiswahili reader in Kiswahili', function (): void {
    $this->fake->queue(new AiReply(AiOutcome::Refused, null, new AiUsageData('claude-opus-5-5', 800, 20, stopReason: 'refusal')));
    $this->chair->user->forceFill(['locale' => 'sw'])->save();
    $page = "/groups/{$this->group->id}/meetings/{$this->april->id}";

    // The job runs inside this request on the test's sync queue, in the chair's language; it still writes English.
    $this->actingAs($this->chair->user)->post("{$page}/minutes/summary")->assertRedirect($page);

    expect(MinutesSummary::query()->withoutGlobalScopes()->sole()->problem)
        ->toBe('The AI declined to summarise these notes. Write the minutes by hand.');
    $this->get($page)->assertInertia(fn (AssertableInertia $p): AssertableInertia => $p
        ->where('ai.summary.problem', 'AI imekataa kufupisha maelezo haya. Andika kumbukumbu kwa mkono.'));
});

it('says so when the AI service stays unreachable, and lets the official ask again', function (): void {
    Queue::fake();
    Sanctum::actingAs($this->chair->user);
    $this->postJson($this->url)->assertStatus(202);
    $job = Queue::pushed(SummariseMinutes::class)->sole();

    $job->failed(new RuntimeException('Connection refused'));

    $this->getJson($this->url)->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.problem', "Couldn't reach the AI service. Try again later.");
    $this->postJson($this->url)->assertStatus(202)->assertJsonPath('data.status', 'queued');
    Queue::assertPushed(SummariseMinutes::class, 2);
});

it('runs on the ai queue, retrying network errors', function (): void {
    Queue::fake();
    Sanctum::actingAs($this->chair->user);

    $this->postJson($this->url)->assertStatus(202);

    Queue::assertPushedOn('ai', SummariseMinutes::class);
});

it('shows officials the panel on the meeting page, and members nothing', function (): void {
    $page = "/groups/{$this->group->id}/meetings/{$this->april->id}";

    $this->actingAs($this->member->user)->get($page)->assertInertia(fn (AssertableInertia $p): AssertableInertia => $p->where('ai', null));

    $this->actingAs($this->chair->user)
        ->post("{$page}/minutes/summary")
        ->assertRedirect($page);
    $this->get($page)->assertInertia(fn (AssertableInertia $p): AssertableInertia => $p
        ->where('ai.enabled', true)
        ->where('ai.cap', 500_000)
        ->where('ai.summary.status', 'ready')
        ->has('ai.summary.as_minutes.body'));
});

it('switches a group on and off from the shell', function (): void {
    Feature::for($this->group)->deactivate(Ai::class);

    $this->artisan('ai:switch', ['group' => $this->group->slug, 'state' => 'on'])
        ->expectsOutputToContain('Tumaini Women Group: AI is on. This month: 0 of 500,000 tokens.')
        ->assertSuccessful();
    expect(resolve(AiBudget::class)->enabled($this->group))->toBeTrue();

    $this->artisan('ai:switch', ['group' => $this->group->slug, 'state' => 'off'])->assertSuccessful();
    expect(resolve(AiBudget::class)->enabled($this->group))->toBeFalse();
    $this->artisan('ai:switch', ['group' => 'nobody'])->assertFailed();
    $this->artisan('ai:switch', ['group' => $this->group->slug, 'state' => 'maybe'])->assertFailed();
});

it('refuses the fake driver in production unless it is the demo, and the real one without a key', function (): void {
    app()->forgetInstance(AiModel::class);
    app()->detectEnvironment(fn (): string => 'production');
    expect(fn () => resolve(AiModel::class))->toThrow(RuntimeException::class, 'The fake AI driver is for development and the demo only.');

    app()->forgetInstance(AiModel::class);
    config(['ai.driver' => 'anthropic', 'ai.anthropic.key' => null]);
    expect(fn () => resolve(AiModel::class))->toThrow(RuntimeException::class, 'AI_DRIVER=anthropic needs ANTHROPIC_API_KEY.');

    app()->forgetInstance(AiModel::class);
    config(['ai.anthropic.key' => 'sk-ant-test', 'ai.effort' => 'extreme']);
    expect(fn () => resolve(AiModel::class))->toThrow(InvalidArgumentException::class, 'Unknown AI effort [extreme].');

    app()->forgetInstance(AiModel::class);
    config(['ai.effort' => 'medium']);
    expect(resolve(AiModel::class))->not->toBeInstanceOf(FakeModel::class);
});
