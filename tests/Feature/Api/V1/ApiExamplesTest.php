<?php

declare(strict_types=1);

use App\Domain\Ai\AiModel;
use App\Domain\Ai\Data\AiReply;
use App\Domain\Ai\Data\AiUsageData;
use App\Domain\Ai\Data\MinutesSummaryContent;
use App\Domain\Ai\Enums\AiOutcome;
use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Documents\Actions\UploadDocument;
use App\Domain\Documents\Enums\DocumentKind;
use App\Domain\Fines\Actions\CreateFineRule;
use App\Domain\Fines\Enums\FineRuleType;
use App\Domain\Fines\Models\FineRule;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Loans\Actions\DisburseLoan;
use App\Domain\Loans\Actions\RecordLoanRepayment;
use App\Domain\Loans\Actions\SaveLoanProduct;
use App\Domain\Loans\Enums\InterestMethod;
use App\Domain\Loans\Models\Loan;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\MerryGoRound\Actions\PayOutSlot;
use App\Domain\MerryGoRound\Actions\StartCycle;
use App\Domain\MerryGoRound\Enums\OrderMethod;
use App\Domain\Messaging\Sms\ArraySmsSender;
use App\Domain\Messaging\Sms\SmsSender;
use App\Domain\Payments\Gateway\FakeGateway;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Jobs\QueryStkStatus;
use App\Domain\Shared\Money;
use App\Features\Ai;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Uid\Ulid;
use Tests\Concerns\InteractsWithGroups;

/*
| The example responses in the API docs (docs/api/responses, which Scribe reads) are real responses captured here, so
| they can't drift from the code. After changing a resource, rewrite them with
|   API_EXAMPLES_WRITE=1 php vendor/bin/pest tests/Feature/Api/V1/ApiExamplesTest.php
| then run `composer docs:api`. Without the variable, this test fails when a response's fields stop matching its example.
*/

uses(InteractsWithGroups::class);

// The test fixes the ULID sequence; put it back even when an assertion fails part-way.
afterEach(function (): void {
    Str::createUlidsNormally();
    Str::createUuidsNormally();
});

it('matches every documented example response', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));

    // Fixed ids, so rewriting the examples changes only what really changed.
    $sequence = 0;
    Str::createUlidsUsing(function () use (&$sequence): Ulid {
        return new Ulid(sprintf('01JE6Q4M2Z%016d', ++$sequence));
    });
    // Notification ids are UUIDs; fixed ones too.
    $uuids = 0;
    Str::createUuidsUsing(function () use (&$uuids): UuidInterface {
        return Uuid::fromString(sprintf('00000000-0000-4000-8000-%012d', ++$uuids));
    });
    $group = $this->createGroupWithChart(['name' => 'Umoja Women Group', 'slug' => 'umoja-women-group']);
    $phone = '+254700000010';

    [$chair, $member] = resolve(CurrentGroup::class)->run($group, function () use ($phone): array {
        $chair = Membership::factory()->role(MembershipRole::Chairperson)
            ->for(User::factory()->create(['name' => 'Neema Mfano', 'email' => 'neema@example.com', 'phone' => $phone]))
            ->create(['member_no' => '0001', 'joined_at' => '2026-01-01']);
        $member = Membership::factory()
            ->for(User::factory()->create(['name' => 'Baraka Mfano', 'email' => 'baraka@example.com', 'phone' => '+254700000011']))
            ->create(['member_no' => '0002', 'joined_at' => '2026-01-01']);

        $schedule = resolve(CreateSchedule::class)->handle(
            'Monthly savings', Money::parse('1000'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'),
        );
        resolve(GeneratePeriods::class)->handle($schedule, CarbonImmutable::now());

        foreach ([['2026-01-05', '1000', PaymentMethod::Mpesa], ['2026-02-07', '1000', PaymentMethod::Cash], ['2026-03-05', '500', PaymentMethod::Mpesa]] as [$on, $amount, $method]) {
            resolve(RecordContribution::class)->handle($member, $schedule, Money::parse($amount), $method, CarbonImmutable::parse($on), $chair);
        }

        return [$chair, $member];
    });
    resolve(CurrentGroup::class)->forget();

    // Errors first: once a request has signed in, the test client stays signed in.
    documentedExample('errors.unauthenticated', $this->getJson('/api/v1/me')->assertUnauthorized());

    documentedExample('auth.otp.request', $this->postJson('/api/v1/auth/otp/request', ['phone' => $phone])->assertAccepted());
    preg_match('/\b(\d{6})\b/', resolve(SmsSender::class) instanceof ArraySmsSender ? resolve(SmsSender::class)->messagesTo($phone)[0] : '', $code);

    documentedExample('errors.validation', $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => $phone, 'code' => $code[1] === '000000' ? '111111' : '000000', 'device_name' => 'Pixel 8',
    ])->assertUnprocessable());

    $verified = $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => $phone, 'code' => $code[1], 'device_name' => 'Pixel 8', 'platform' => 'android',
    ])->assertOk();
    documentedExample('auth.otp.verify', $verified);
    $this->withToken($verified->json('data.token'));

    documentedExample('me', $this->getJson('/api/v1/me')->assertOk());
    documentedExample('me.email', $this->putJson('/api/v1/me/email', ['email' => 'neema.mfano@example.com'])->assertAccepted());
    documentedExample('devices.store', $this->postJson('/api/v1/devices', ['fcm_token' => 'fcm-registration-token', 'platform' => 'android'])->assertOk());
    documentedExample('devices.index', $this->getJson('/api/v1/devices')->assertOk());
    documentedExample('groups.index', $this->getJson('/api/v1/groups')->assertOk());
    documentedExample('groups.show', $this->getJson("/api/v1/groups/{$group->id}")->assertOk());
    documentedExample('errors.not-found', $this->getJson('/api/v1/groups/01je6q4m2z8xkx7yv3b9n5t0ra')->assertNotFound());
    documentedExample('members.index', $this->getJson("/api/v1/groups/{$group->id}/members")->assertOk());
    documentedExample('members.show', $this->getJson("/api/v1/groups/{$group->id}/members/{$member->id}")->assertOk());
    documentedExample('members.statement', $this->getJson("/api/v1/groups/{$group->id}/members/{$member->id}/statement?from=2026-01-01")->assertOk());
    documentedExample('contributions.index', $this->getJson("/api/v1/groups/{$group->id}/contributions")->assertOk());
    documentedExample('members.store', $this->postJson("/api/v1/groups/{$group->id}/members", [
        'name' => 'Amani Mfano', 'phone' => '+254700000012',
    ])->assertCreated());

    // The invitee answers from their own sign-in.
    $invite = $this->getJson("/api/v1/groups/{$group->id}/members?status=invited")->assertOk()->json('data.0.id');
    $inviteeToken = User::query()->where('phone', '+254700000012')->sole()->createToken('Tecno Spark')->plainTextToken;
    $this->app['auth']->forgetGuards();
    documentedExample('invites.accept', $this->withToken($inviteeToken)->postJson("/api/v1/invites/{$invite}/accept")->assertOk());

    // Offline sync, from the treasurer's phone: one cash contribution and one type that isn't built yet.
    $treasurer = resolve(CurrentGroup::class)->run($group, fn (): Membership => Membership::factory()->role(MembershipRole::Treasurer)
        ->for(User::factory()->create(['name' => 'Zawadi Mfano', 'email' => 'zawadi@example.com', 'phone' => '+254700000013']))
        ->create(['member_no' => '0004', 'joined_at' => '2026-01-01']));
    $schedule = resolve(CurrentGroup::class)->run($group, fn (): string => ContributionSchedule::query()->sole()->id);
    $cursor = (string) Group::query()->findOrFail($group->id)->sync_seq;
    $this->app['auth']->forgetGuards();
    $this->withToken($treasurer->user->createToken('Tecno Spark')->plainTextToken);

    documentedExample('sync.push', $this->postJson("/api/v1/groups/{$group->id}/sync/push", ['mutations' => [
        [
            'id' => '01JE6Q4M2Z0000000000000901', 'idempotency_key' => '01JE6Q4M2Z0000000000000901',
            'type' => 'contribution.cash_recorded', 'recorded_at' => '2026-04-10T05:45:00.000Z',
            'payload' => ['member_id' => $member->id, 'schedule_id' => $schedule, 'amount_minor' => 50_000, 'received_on' => '2026-04-10'],
        ],
        [
            'id' => '01JE6Q4M2Z0000000000000902', 'idempotency_key' => '01JE6Q4M2Z0000000000000902',
            'type' => 'attendance.marked', 'recorded_at' => '2026-04-10T05:46:00.000Z', 'payload' => [],
        ],
    ]])->assertOk());
    documentedExample('sync.pull', $this->getJson("/api/v1/groups/{$group->id}/sync/pull?cursor={$cursor}")->assertOk());

    // Paying by M-Pesa, as the member. The fake gateway stands in for Safaricom, whose callback is then posted to the
    // webhook as Safaricom would. The 90-second status query is held back so the callback settles the payment.
    Bus::fake([QueryStkStatus::class]);
    $this->app['auth']->forgetGuards();
    $this->withToken($member->user->createToken('Pixel 7')->plainTextToken);
    $stk = $this->postJson("/api/v1/groups/{$group->id}/payments/stk", ['schedule_id' => $schedule, 'amount_minor' => 100_000])->assertAccepted();
    documentedExample('payments.stk', $stk);
    $checkout = resolve(PaymentGateway::class);
    assert($checkout instanceof FakeGateway);
    $this->postJson('/api/webhooks/mpesa/'.config()->string('services.mpesa.callback_secret').'/stk', FakeGateway::paidCallback(
        (string) $checkout->lastCheckoutRequestId(), Money::parse('1000'), 'TDA1B2C3D4', CarbonImmutable::now()->addMinute(),
    ))->assertOk();
    documentedExample('payments.show', $this->getJson("/api/v1/groups/{$group->id}/payments/{$stk->json('data.id')}")->assertOk());

    // Loans (SPEC §7): the member applies with the chair as guarantor; the chair recommends and the treasurer decides.
    [$treasurer, $product] = resolve(CurrentGroup::class)->run($group, function () use ($chair, $schedule): array {
        $treasurer = Membership::factory()->role(MembershipRole::Treasurer)
            ->for(User::factory()->create(['name' => 'Jabali Mfano', 'email' => 'jabali@example.com', 'phone' => '+254700000019']))
            ->create(['member_no' => '0009', 'joined_at' => '2026-01-01']);
        resolve(RecordContribution::class)->handle($chair, ContributionSchedule::query()->findOrFail($schedule), Money::parse('3000'), PaymentMethod::Cash, CarbonImmutable::parse('2026-04-01'), $chair);
        $product = resolve(SaveLoanProduct::class)->handle([
            'name' => 'Development', 'interest_method' => InterestMethod::Reducing, 'rate_bp' => 100, 'term_months' => 3,
            'savings_multiple_bp' => 30_000, 'fee_bp' => 100, 'penalty_bp' => 1_000, 'grace_days' => 5, 'guarantors_required' => 1,
        ]);

        return [$treasurer, $product];
    });
    resolve(CurrentGroup::class)->forget();
    $as = function (Membership $who, string $device): void {
        $this->app['auth']->forgetGuards();
        $this->withToken($who->user->createToken($device)->plainTextToken);
    };
    $loans = "/api/v1/groups/{$group->id}/loans";

    documentedExample('loan-products.index', $this->getJson("/api/v1/groups/{$group->id}/loan-products")->assertOk());
    documentedExample('loan-products.quote', $this->postJson("/api/v1/groups/{$group->id}/loan-products/{$product->id}/quote", ['principal_minor' => 500_000])->assertOk());
    $loan = $this->postJson($loans, [
        'product_id' => $product->id, 'principal_minor' => 500_000, 'purpose' => 'Stock for the duka',
        'guarantors' => [['member_id' => $chair->id, 'amount_minor' => 200_000]],
    ])->assertCreated();
    documentedExample('loans.store', $loan);
    $loan = $loan->json('data.id');
    $as($chair, 'Pixel 8');
    documentedExample('loans.guarantee', $this->postJson("{$loans}/{$loan}/guarantee", ['approve' => true])->assertOk());
    $as($member, 'Pixel 7');
    documentedExample('loans.submit', $this->postJson("{$loans}/{$loan}/submit")->assertOk());
    $as($chair, 'Pixel 8');
    documentedExample('loans.recommend', $this->postJson("{$loans}/{$loan}/recommend", ['reason' => 'Saves every month; the stock list is checked.'])->assertOk());
    $as($treasurer, 'Galaxy A14');
    documentedExample('loans.decision', $this->postJson("{$loans}/{$loan}/decision", ['approve' => true, 'note' => 'Agreed at the April meeting'])->assertOk());

    // Paid out and partly repaid, so the detail shows a live schedule.
    resolve(CurrentGroup::class)->run($group, function () use ($loan, $treasurer): void {
        $model = Loan::query()->findOrFail($loan);
        resolve(DisburseLoan::class)->handle($model, $treasurer, PaymentMethod::Mpesa, CarbonImmutable::parse('2026-04-10'));
        resolve(RecordLoanRepayment::class)->handle($model, Money::parse('1734'), PaymentMethod::Mpesa, CarbonImmutable::parse('2026-04-10'), $treasurer);
    });
    resolve(CurrentGroup::class)->forget();
    $as($member, 'Pixel 7');
    documentedExample('loans.show', $this->getJson("{$loans}/{$loan}")->assertOk());
    $draft = $this->postJson($loans, ['product_id' => $product->id, 'principal_minor' => 100_000])->assertCreated()->json('data.id');
    documentedExample('loans.cancel', $this->postJson("{$loans}/{$draft}/cancel")->assertOk());
    documentedExample('loans.index', $this->getJson($loans)->assertOk());

    // Merry-go-round (SPEC §8): a cycle on its own pot schedule, the first round paid.
    resolve(CurrentGroup::class)->run($group, function () use ($chair, $member, $treasurer): void {
        $pot = resolve(CreateSchedule::class)->handle('Merry-go-round', Money::parse('500'), Frequency::Monthly, 15, CarbonImmutable::parse('2026-01-01'), AccountCode::MerryGoRoundPot);
        $cycle = resolve(StartCycle::class)->handle($pot, [$member, $chair, $treasurer], OrderMethod::Fixed, '2026 rotation', $treasurer, CarbonImmutable::parse('2026-03-01'));
        foreach ([$member, $chair, $treasurer] as $who) {
            resolve(RecordContribution::class)->handle($who, $pot, Money::parse('500'), PaymentMethod::Cash, CarbonImmutable::parse('2026-03-15', 'Africa/Nairobi'), $treasurer);
        }
        $payouts = resolve(PayOutSlot::class);
        $approval = $payouts->request($cycle->slots()->where('position', 1)->sole(), $treasurer, 'Round 1');
        $payouts->decide($approval, $chair, true, PaymentMethod::Cash, CarbonImmutable::parse('2026-03-15', 'Africa/Nairobi'));
    });
    resolve(CurrentGroup::class)->forget();
    documentedExample('merry-go-round', $this->getJson("/api/v1/groups/{$group->id}/merry-go-round")->assertOk());

    // Meetings (SPEC §9), last so the ids above don't move: the April meeting is marked and closed under an absence
    // rule, and its minutes are published by the chair.
    resolve(CurrentGroup::class)->run($group, fn (): FineRule => resolve(CreateFineRule::class)->handle('Missed meeting', FineRuleType::Absence, Money::parse('200'), startsOn: CarbonImmutable::parse('2026-01-01')));
    resolve(CurrentGroup::class)->forget();
    $meetings = "/api/v1/groups/{$group->id}/meetings";
    $as($treasurer, 'Galaxy A14');
    $april = $this->postJson($meetings, [
        'title' => 'April meeting', 'scheduled_at' => '2026-04-05T14:00:00+03:00', 'location' => "Neema's home, Kisumu",
        'agenda' => "1. Contributions\n2. Loans\n3. AOB",
    ])->assertCreated();
    documentedExample('meetings.store', $april);
    $april = $april->json('data.id');
    documentedExample('meetings.attendance', $this->postJson("{$meetings}/{$april}/attendance", ['marks' => [
        ['member_id' => $chair->id, 'status' => 'present', 'arrived_at' => '2026-04-05T13:55:00+03:00'],
        ['member_id' => $treasurer->id, 'status' => 'late', 'arrived_at' => '2026-04-05T14:40:00+03:00'],
    ]])->assertOk());
    documentedExample('meetings.close', $this->postJson("{$meetings}/{$april}/close")->assertOk());
    documentedExample('meetings.minutes', $this->putJson("{$meetings}/{$april}/minutes", [
        'body' => "Present: 2 of 3, one late.\nContributions for March were received.", 'resolutions' => ['Raise the monthly contribution to KES 1,500 from June.'],
    ])->assertOk());
    $as($chair, 'Pixel 8');
    $this->postJson("{$meetings}/{$april}/minutes/review")->assertOk();
    $this->postJson("{$meetings}/{$april}/minutes/publish")->assertOk();
    $this->postJson($meetings, ['title' => 'May meeting', 'scheduled_at' => '2026-05-03T14:00:00+03:00'])->assertCreated();
    $as($member, 'Pixel 7');
    documentedExample('meetings.show', $this->getJson("{$meetings}/{$april}")->assertOk());
    documentedExample('meetings.index', $this->getJson($meetings)->assertOk());

    // Fines (SPEC §6), after the meetings that charged two absences: the treasurer charges one by hand and takes part
    // of it in cash.
    $as($treasurer, 'Galaxy A14');
    $fines = "/api/v1/groups/{$group->id}/fines";
    $charged = $this->postJson($fines, ['member_id' => $member->id, 'amount_minor' => 50_000, 'reason' => 'Left the meeting early without permission'])->assertCreated();
    documentedExample('fines.store', $charged);
    documentedExample('fines.payment', $this->postJson("{$fines}/{$charged->json('data.id')}/payments", ['amount_minor' => 20_000, 'method' => 'cash', 'received_on' => '2026-04-10'])->assertCreated());
    documentedExample('fines.index', $this->getJson($fines)->assertOk());
    documentedExample('fine-rules.index', $this->getJson("/api/v1/groups/{$group->id}/fine-rules")->assertOk());

    // Notifications (SPEC §11): the member's inbox after all of the above, and their choices.
    $as($member, 'Pixel 7');
    documentedExample('notifications.index', $this->getJson('/api/v1/me/notifications')->assertOk());
    documentedExample('notification-preferences', $this->getJson('/api/v1/me/notification-preferences')->assertOk());

    // Reports (SPEC §19): the treasurer's view of the group's books after all of the above.
    $as($treasurer, 'Galaxy A14');
    $reports = "/api/v1/groups/{$group->id}/reports";
    documentedExample('reports.trial-balance', $this->getJson("{$reports}/trial-balance?as_of=2026-04-10")->assertOk());
    documentedExample('reports.income-statement', $this->getJson("{$reports}/income-statement?from=2026-01-01&to=2026-04-10")->assertOk());
    documentedExample('reports.balance-sheet', $this->getJson("{$reports}/balance-sheet?as_of=2026-04-10")->assertOk());
    documentedExample('reports.loan-portfolio', $this->getJson("{$reports}/loan-portfolio?as_of=2026-04-10")->assertOk());

    // The AI summary of a meeting's notes (SPEC §20b), last so the ids above don't move. The answer is scripted, in
    // both languages, since the fake driver doesn't translate.
    Feature::for($group)->activate(Ai::class);
    $may = Meeting::query()->withoutGlobalScopes()->where('title', 'May meeting')->value('id');
    $this->putJson("{$meetings}/{$may}/minutes", [
        'body' => "Agreed: contributions rise to KES 1,500 from June.\nTreasurer to open the group's bank account by 2026-05-20.",
    ])->assertOk();
    resolve(AiModel::class)->queue(new AiReply(AiOutcome::Answered, MinutesSummaryContent::fromArray([
        'summary' => [
            'en' => 'The group raised the monthly contribution and asked the treasurer to open a bank account.',
            'sw' => 'Kikundi kiliongeza mchango wa mwezi na kumwomba mweka hazina afungue akaunti ya benki.',
        ],
        'decisions' => [['en' => 'The monthly contribution is KES 1,500 from June.', 'sw' => 'Mchango wa mwezi ni KES 1,500 kuanzia Juni.']],
        'action_items' => [[
            'task' => ['en' => "Open the group's bank account.", 'sw' => 'Kufungua akaunti ya benki ya kikundi.'],
            'owner' => 'Treasurer',
            'due' => '2026-05-20',
        ]],
        'amounts' => [['amount_kes' => 1500, 'about' => ['en' => 'The new monthly contribution.', 'sw' => 'Mchango mpya wa mwezi.']]],
    ]), new AiUsageData('claude-opus-5-5', 1850, 420, 0, 0, 'end_turn', 'msg_01EXAMPLE')));
    documentedExample('meetings.minutes.summary.store', $this->postJson("{$meetings}/{$may}/minutes/summary")->assertStatus(202));
    documentedExample('meetings.minutes.summary', $this->getJson("{$meetings}/{$may}/minutes/summary")->assertOk());

    // The group's documents (SPEC §9), after the AI for the same reason: the constitution in two versions, then the by-laws.
    Storage::fake('local');
    resolve(CurrentGroup::class)->run($group, function () use ($chair): void {
        $upload = resolve(UploadDocument::class);
        $upload->handle($chair, DocumentKind::Constitution, 'Constitution', UploadedFile::fake()->createWithContent('constitution-2025.txt', 'Clause 4. Each member saves KES 1,000 a month.'));
        $this->travel(1)->days();
        $upload->handle($chair, DocumentKind::Constitution, 'Constitution', UploadedFile::fake()->createWithContent('constitution-2026.txt', 'Clause 4. Each member saves KES 1,500 a month.'));
        $upload->handle($chair, DocumentKind::Bylaws, 'Fines and lateness', UploadedFile::fake()->createWithContent('fines.md', "# Fines\n\nKES 100 for coming late."));
    });
    documentedExample('documents.index', $this->getJson("/api/v1/groups/{$group->id}/documents")->assertOk());

    // Ask the records (SPEC §20a): the fake driver answers from the documents above, quoting the constitution.
    $asked = $this->postJson("/api/v1/groups/{$group->id}/ask", ['question' => 'How much does each member save a month?'])->assertStatus(202);
    documentedExample('ask.store', $asked);
    documentedExample('ai-requests.show', $this->getJson("/api/v1/groups/{$group->id}/ai-requests/{$asked->json('data.id')}")->assertOk());
    documentedExample('ai-requests.index', $this->getJson("/api/v1/groups/{$group->id}/ai-requests")->assertOk());

    // Monthly notes (SPEC §20c): March's, sent as a batch on the 1st and collected, written by the fake driver.
    $this->artisan('ai:monthly-notes', ['--month' => '2026-03'])->assertSuccessful();
    $this->artisan('ai:collect-batches')->assertSuccessful();
    documentedExample('monthly-notes.index', $this->getJson("/api/v1/groups/{$group->id}/monthly-notes")->assertOk());

    // A statement exported as Excel (SPEC §19) by the treasurer, after the AI examples so their ids don't move. It is
    // made at once here (the tests' queue is synchronous), so the list shows it ready.
    documentedExample('reports.exports.store', $this->postJson("{$reports}/exports", ['report' => 'balance-sheet', 'format' => 'xlsx', 'as_of' => '2026-04-10'])->assertAccepted());
    documentedExample('reports.exports.index', $this->getJson("{$reports}/exports")->assertOk());

    // The app's language choice (SPEC §16), last for the same reason, and after the documents and answers so they read
    // in English.
    documentedExample('me.locale', $this->putJson('/api/v1/me/locale', ['locale' => 'sw'])->assertOk());

    expect($chair->role)->toBe(MembershipRole::Chairperson);
});

function documentedExample(string $name, TestResponse $response): void
{
    $path = base_path("docs/api/responses/{$name}.json");
    $actual = $response->json();

    if (getenv('API_EXAMPLES_WRITE')) {
        file_put_contents($path, json_encode(maskForDocs($actual), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }

    expect(is_file($path))->toBeTrue("{$path} is missing: run this test with API_EXAMPLES_WRITE=1.");

    $documented = json_decode((string) file_get_contents($path), true);

    expect(jsonShape($actual))->toBe(
        jsonShape($documented),
        "The response no longer matches docs/api/responses/{$name}.json: rewrite it with API_EXAMPLES_WRITE=1.",
    );
}

/**
 * The structure of a JSON value: object keys all the way down, with every scalar (and null) the same.
 */
function jsonShape(mixed $value): mixed
{
    if (! is_array($value)) {
        return 'value';
    }

    if (array_is_list($value)) {
        return $value === [] ? [] : [jsonShape($value[0])];
    }

    ksort($value);

    return array_map(jsonShape(...), $value);
}

/**
 * Tokens and phone numbers don't belong in published docs, even from a test database.
 */
function maskForDocs(mixed $value, int|string|null $key = null): mixed
{
    if (is_array($value)) {
        $masked = [];

        foreach ($value as $childKey => $child) {
            $masked[$childKey] = maskForDocs($child, $childKey);
        }

        return $masked;
    }

    return match (true) {
        $key === 'token' && is_string($value) => '7|exampletokenexampletokenexampletoken0000',
        $key === 'phone' && is_string($value) => '+2547XXXXXXXX',
        default => $value,
    };
}
