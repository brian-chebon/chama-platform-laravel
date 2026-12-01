<?php

declare(strict_types=1);

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Actions\GeneratePeriods;
use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\Money;
use App\Domain\Statements\MemberStatement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);

    [$this->chair, $this->member, $this->other] = resolve(CurrentGroup::class)->run($this->group, function (): array {
        $chair = Membership::factory()->role(MembershipRole::Chairperson)
            ->for(User::factory()->withTwoFactor()->create(['name' => 'Neema Mfano']))
            ->create(['member_no' => '0001', 'joined_at' => '2026-01-01']);
        $member = Membership::factory()
            ->for(User::factory()->create(['name' => 'Baraka <b>Mfano</b>', 'locale' => 'sw']))
            ->create(['member_no' => '0002', 'joined_at' => '2026-01-01']);
        $other = Membership::factory()
            ->for(User::factory()->create(['name' => 'Zawadi Mfano']))
            ->create(['member_no' => '0003', 'joined_at' => '2026-01-01']);

        $schedule = resolve(CreateSchedule::class)->handle(
            'Monthly savings', Money::parse('1000'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'),
        );
        resolve(GeneratePeriods::class)->handle($schedule, CarbonImmutable::now());
        resolve(RecordContribution::class)->handle($member, $schedule, Money::parse('1500'), PaymentMethod::Cash, CarbonImmutable::parse('2026-02-05'));

        return [$chair, $member, $other];
    });

    resolve(CurrentGroup::class)->forget();
});

describe('the API', function (): void {
    it('gives a member their own statement as a PDF to download', function (): void {
        Sanctum::actingAs($this->member->user);

        $response = $this->get("/api/v1/groups/{$this->group->id}/members/{$this->member->id}/statement?format=pdf&from=2026-01-01")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('statement-0002-2026-01-01-2026-04-10.pdf');

        expect($response->getContent())->toStartWith('%PDF-');
    });

    it('refuses another member\'s statement to an ordinary member, PDF or not', function (): void {
        Sanctum::actingAs($this->member->user);

        $this->getJson("/api/v1/groups/{$this->group->id}/members/{$this->other->id}/statement?format=pdf")->assertForbidden();
    });

    it('knows only json and pdf', function (): void {
        Sanctum::actingAs($this->member->user);

        $this->getJson("/api/v1/groups/{$this->group->id}/members/{$this->member->id}/statement?format=xlsx")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed');
    });
});

describe('the web app', function (): void {
    it('lets an official download any member\'s statement', function (): void {
        $this->actingAs($this->chair->user)
            ->get(route('groups.members.statement.pdf', ['group' => $this->group->id, 'member' => $this->member->id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    });

    it('sends an official without 2FA to turn it on first', function (): void {
        $this->chair->user->forceFill(['two_factor_confirmed_at' => null])->save();

        $this->actingAs($this->chair->user)
            ->get(route('groups.members.statement.pdf', ['group' => $this->group->id, 'member' => $this->member->id]))
            ->assertRedirect(route('security.edit'));
    });

    it('answers 404 to someone outside the group', function (): void {
        $this->actingAs(User::factory()->create())
            ->get(route('groups.members.statement.pdf', ['group' => $this->group->id, 'member' => $this->member->id]))
            ->assertNotFound();
    });
});

describe('the document', function (): void {
    function renderStatement(Membership $member, string $locale): string
    {
        $statement = resolve(CurrentGroup::class)->run($member->group, fn (): array => resolve(MemberStatement::class)
            ->build($member, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-04-10')));

        return view('statements.member', [
            'statement' => $statement,
            'group' => $member->group,
            'locale' => $locale,
            'generatedAt' => CarbonImmutable::now('Africa/Nairobi'),
        ])->render();
    }

    it('lists the opening balance, each movement and the closing balance', function (): void {
        $html = renderStatement($this->member, 'en');

        expect($html)
            ->toContain('Umoja Women Group', 'Member statement', '0002', '1 Jan 2026', '10 Apr 2026')
            ->toContain('Opening balance', 'KES 0.00', 'Monthly savings: member 0002 (cash)', 'KES 1,500.00', 'Closing balance');
    });

    it('escapes what people typed, so a name can\'t inject markup', function (): void {
        expect(renderStatement($this->member, 'en'))
            ->toContain('Baraka &lt;b&gt;Mfano&lt;/b&gt;')
            ->not->toContain('<b>Mfano</b>');
    });

    it('speaks Swahili to Swahili speakers', function (): void {
        expect(renderStatement($this->member, 'sw'))->toContain('Taarifa ya mwanachama', 'Salio la mwanzo', 'Salio la mwisho');
    });

    it('says so when nothing happened in the period', function (): void {
        expect(renderStatement($this->other, 'en'))->toContain('No activity in this period.');
    });
});
