<?php

declare(strict_types=1);

use App\Domain\Ai\Enums\SummaryStatus;
use App\Domain\Ai\Models\MemberNote;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Documents\Enums\TextStatus;
use App\Domain\Documents\Models\Document;
use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanRepayment;
use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Enums\MinutesStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendance;
use App\Domain\Meetings\Models\MeetingMinutes;
use App\Domain\Payments\Enums\ReconciliationIssueType;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Payments\Models\ReconciliationRun;
use App\Features\Ai;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;
use Laravel\Pennant\Feature;

// Two months of history keeps these tests quick; `demo:reset` seeds 24.
beforeEach(function (): void {
    config()->set('demo.history_months', 2);
    Storage::fake('local');
});

it('seeds the groups from the spec with made-up people, balanced ledgers and a history', function (): void {
    $this->seed(DemoSeeder::class);

    expect(Group::query()->orderBy('name')->pluck('name')->all())
        ->toBe(['Bidii Welfare', 'Sandbox Chama', 'Tumaini SACCO', 'Umoja Women Group']);

    foreach (Group::all() as $group) {
        resolve(CurrentGroup::class)->run($group, function (Group $group): void {
            $verifier = resolve(LedgerVerifier::class);

            expect(Contribution::query()->count())->toBeGreaterThan(0, "{$group->name} has no contributions")
                ->and($verifier->unbalancedEntries())->toBe([])
                ->and($verifier->trialBalanceMinor())->toBe(0)
                ->and($verifier->drift())->toBe([]);

            // Recorded "at the time", not all at the moment of seeding.
            expect(CarbonImmutable::parse((string) Contribution::query()->min('created_at'))->lt(now()->subWeeks(3)))->toBeTrue();
        });
    }

    expect(Contribution::withoutGlobalScopes()->whereNotNull('voided_at')->exists())->toBeTrue();

    // Fictional people only (CLAUDE.md): example.com addresses and no phone numbers at all.
    $users = User::all();

    expect($users)->not->toBeEmpty()
        ->and($users->reject(fn (User $user): bool => str_ends_with($user->email, '@example.com')))->toBeEmpty()
        ->and($users->whereNotNull('phone'))->toBeEmpty();
});

it('puts the two demo logins in the sandbox group, and only they know their password', function (): void {
    $this->seed(DemoSeeder::class);

    $sandbox = Group::query()->where('name', 'Sandbox Chama')->sole();
    $roles = resolve(CurrentGroup::class)->run($sandbox, fn (): array => Membership::query()
        ->with('user')
        ->get()
        ->mapWithKeys(fn (Membership $m): array => [$m->user->email => $m->role])
        ->all());

    expect($roles['demo.treasurer@example.com'])->toBe(MembershipRole::Treasurer)
        ->and($roles['demo.member@example.com'])->toBe(MembershipRole::Member)
        ->and(User::query()->where('email', 'demo.member@example.com')->sole()->memberships)->toHaveCount(1);

    $this->post(route('login.store'), ['email' => 'demo.treasurer@example.com', 'password' => 'password']);
    $this->assertAuthenticated();

    auth()->logout();
    $someoneElse = User::query()->where('email', 'not like', 'demo.%')->firstOrFail();

    $this->post(route('login.store'), ['email' => $someoneElse->email, 'password' => 'password']);
    $this->assertGuest();
});

it('seeds loans in each state a visitor should see, with the ledger still balanced', function (): void {
    config()->set('demo.history_months', 9);
    $this->seed(DemoSeeder::class);

    resolve(CurrentGroup::class)->run(Group::query()->where('name', 'Umoja Women Group')->sole(), function (): void {
        $statuses = Loan::query()->pluck('status')->map(fn (LoanStatus $s): string => $s->value)->sort()->values()->all();
        $verifier = resolve(LedgerVerifier::class);

        expect($statuses)->toBe(['active', 'draft', 'repaid', 'submitted'])
            ->and(LoanRepayment::query()->count())->toBeGreaterThan(3)
            ->and($verifier->trialBalanceMinor())->toBe(0)
            ->and($verifier->drift())->toBe([]);
    });
});

it('leaves two M-Pesa payments for the sandbox officials to allocate, already reconciled', function (): void {
    $this->seed(DemoSeeder::class);

    resolve(CurrentGroup::class)->run(Group::query()->where('name', 'Sandbox Chama')->sole(), function (): void {
        $run = ReconciliationRun::query()->sole();

        expect(ReconciliationIssue::query()->pluck('type')->map(fn (ReconciliationIssueType $t): string => $t->value)->all())
            ->toBe(['unallocated_receipt', 'unallocated_receipt'])
            ->and($run->suspense_ledger_minor->minor)->toBe(150_000)
            ->and($run->suspenseDifference()->isZero())->toBeTrue()
            ->and(resolve(LedgerVerifier::class)->drift())->toBe([]);
    });
});

it('seeds three held meetings with published minutes and next month\'s, fining who stayed away', function (): void {
    $this->seed(DemoSeeder::class);

    resolve(CurrentGroup::class)->run(Group::query()->where('name', 'Umoja Women Group')->sole(), function (): void {
        $statuses = Meeting::query()->oldest('scheduled_at')->pluck('status')->map(fn (MeetingStatus $s): string => $s->value)->all();

        expect($statuses)->toBe(['held', 'held', 'held', 'scheduled'])
            ->and(MeetingMinutes::query()->where('status', MinutesStatus::Published)->count())->toBe(3)
            ->and(Fine::query()->whereNotNull('meeting_id')->count())->toBe(MeetingAttendance::query()->where('status', AttendanceStatus::Absent)->count())
            ->and(resolve(LedgerVerifier::class)->drift())->toBe([]);
    });

    // The sandbox leaves last month's minutes in draft, with AI on, so a visitor can try the summary (ADR 0014).
    $sandbox = Group::query()->where('name', 'Sandbox Chama')->sole();
    resolve(CurrentGroup::class)->run($sandbox, function (): void {
        $draft = MeetingMinutes::query()->where('status', MinutesStatus::Draft)->sole();

        expect(MeetingMinutes::query()->where('status', MinutesStatus::Published)->count())->toBe(2)
            ->and($draft->body)->toContain('Agreed to raise the merry-go-round contribution to KES 1,200');
    });
    expect(Feature::for($sandbox)->active(Ai::class))->toBeTrue()
        ->and(Feature::for(Group::query()->where('name', 'Umoja Women Group')->sole())->active(Ai::class))->toBeFalse();
});

it('gives the sandbox a constitution in two versions and a fines by-law, read for the AI', function (): void {
    $this->seed(DemoSeeder::class);

    $documents = resolve(CurrentGroup::class)->run(Group::query()->where('name', 'Sandbox Chama')->sole(), fn (): array => Document::query()->oldest()->get()->map(fn (Document $d): array => [$d->title, $d->version, $d->text_status, Storage::disk('local')->exists($d->path)])->all());

    expect($documents)->toBe([
        ['Constitution', 1, TextStatus::Ready, true],
        ['Constitution', 2, TextStatus::Ready, true],
        ['Fines', 1, TextStatus::Ready, true],
    ]);
    // The amended constitution has the emergency loan; the other groups have no documents.
    expect(Document::query()->withoutGlobalScopes()->where('version', 2)->sole()->text)->toContain('6.4 A member of at least 3 months may take an emergency loan')
        ->and(Document::query()->withoutGlobalScopes()->count())->toBe(3);
});

it('writes each sandbox member a note on last month, from the books, with the fake driver', function (): void {
    $this->seed(DemoSeeder::class);

    $sandbox = Group::query()->where('name', 'Sandbox Chama')->sole();
    $notes = MemberNote::query()->withoutGlobalScopes()->get();
    $baraka = $notes->first(fn (MemberNote $note): bool => $note->member()->withoutGlobalScopes()->sole()->user->name === 'Baraka Mfano');

    expect($notes)->not->toBeEmpty()
        ->and($notes->pluck('group_id')->unique()->all())->toBe([$sandbox->id])
        ->and($notes->every(fn (MemberNote $note): bool => $note->status === SummaryStatus::Ready && $note->month === CarbonImmutable::now('Africa/Nairobi')->subMonthNoOverflow()->format('Y-m')))->toBeTrue()
        ->and($baraka?->note)->toContain('Hello Baraka')
        ->and(collect($baraka?->facts)->contains(fn (string $fact): bool => str_starts_with($fact, 'Savings: ')))->toBeTrue();
});
