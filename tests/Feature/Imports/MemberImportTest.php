<?php

declare(strict_types=1);

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Messaging\Sms\ArraySmsSender;
use App\Domain\Messaging\Sms\SmsSender;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Tests\Concerns\InteractsWithGroups;

// Members → Import from a spreadsheet (SPEC §19): all or nothing, every problem listed by line, savings by the treasurer.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->app->instance(SmsSender::class, $this->sms = new ArraySmsSender);
    $this->group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);
    [$this->treasurer, $this->secretary, $this->member] = resolve(CurrentGroup::class)->run($this->group, fn (): array => [
        Membership::factory()->role(MembershipRole::Treasurer)->for(User::factory()->withTwoFactor()->create())->create(['member_no' => '0001']),
        Membership::factory()->role(MembershipRole::Secretary)->for(User::factory()->withTwoFactor()->create())->create(['member_no' => '0002']),
        Membership::factory()->for(User::factory()->create(['phone' => '+254700000003']))->create(['member_no' => '0003']),
    ]);
});

function membersCsv(string $contents): UploadedFile
{
    return UploadedFile::fake()->createWithContent('members.csv', $contents);
}

function importMembers(Membership $official, string $csv, string $asOf = '2026-03-31'): TestResponse
{
    return test()->actingAs($official->user)
        ->from(route('groups.members.import', test()->group))
        ->post(route('groups.members.import.store', test()->group), ['file' => membersCsv($csv), 'as_of' => $asOf]);
}

it('invites everyone in the file and brings in their savings', function (): void {
    // As Excel saves it: a byte-order mark, a header in its own words, and amounts written as people write them.
    $csv = "\u{FEFF}Name,Phone,Opening Savings\r\nAkinyi Otieno,0712 345 678,\"1,500\"\r\nWanjiru Kamau,+254722000111,\r\nBaraka Mwangi,722000222,KES 2000.50\r\n,,\r\n";

    importMembers($this->treasurer, $csv)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('groups.members.index', $this->group));

    resolve(CurrentGroup::class)->run($this->group, function (): void {
        $akinyi = Membership::query()->whereRelation('user', 'phone', '+254712345678')->sole();
        $ledger = resolve(LedgerService::class);

        expect(Membership::query()->where('status', MembershipStatus::Invited)->count())->toBe(3)
            ->and($akinyi->user->name)->toBe('Akinyi Otieno')
            ->and($akinyi->member_no)->toBe('0004')
            ->and($ledger->balance(AccountCode::MemberSavings, $akinyi)->minor)->toBe(150_000)
            ->and($ledger->balance(AccountCode::CashWithTreasurer)->minor)->toBe(350_050)
            ->and(JournalEntry::query()->pluck('effective_date')->map->toDateString()->unique()->all())->toBe(['2026-03-31'])
            ->and(resolve(LedgerVerifier::class)->drift())->toBe([]);
    });
    expect($this->sms->messagesTo('+254712345678'))->toHaveCount(1)
        ->and($this->sms->messagesTo('+254722000222'))->toHaveCount(1);
});

it('imports nothing when any line is wrong, and lists every problem by line', function (): void {
    $csv = "name,phone,opening_savings\nAkinyi Otieno,0712345678,100\n,0712000000,\nPeter,12345,\nJoy,0712345678,\nAmina,0700000003,\nZawadi,0733000000,-5\n";

    importMembers($this->treasurer, $csv)->assertSessionHasErrors([
        'rows.3' => 'Line 3: No name.',
        'rows.4' => 'Line 4: "12345" is not a Kenyan phone number.',
        'rows.5' => 'Line 5: The same phone number as line 2.',
        'rows.6' => 'Line 6: This person is already in the group as member 0003.',
        'rows.7' => 'Line 7: "-5" is not an amount in shillings.',
    ]);

    expect(resolve(CurrentGroup::class)->run($this->group, fn (): int => Membership::query()->count()))->toBe(3);
    expect($this->sms->sent)->toBeEmpty();
});

it('checks the file as a whole', function (string $csv, string $error): void {
    importMembers($this->treasurer, $csv)->assertSessionHasErrors(['file' => $error]);
})->with([
    'no header' => ["Akinyi,0712345678\n", 'The first line must name the columns: name, phone and, if you like, opening_savings.'],
    'no rows' => ["name,phone\n", 'The file has no members in it.'],
    'too many' => ["name,phone\n".implode("\n", array_map(fn (int $i): string => "M{$i},07".str_pad((string) $i, 8, '0', STR_PAD_LEFT), range(1, 201))), 'At most 200 members in one file. Split the list and import each part.'],
]);

it('leaves savings to the treasurer, but lets any official import members', function (): void {
    importMembers($this->secretary, "name,phone,opening_savings\nAkinyi Otieno,0712345678,1500\n")
        ->assertSessionHasErrors(['file' => 'Only the treasurer can bring in savings. Leave opening_savings empty, or ask the treasurer to import the file.']);

    importMembers($this->secretary, "name,phone,opening_savings\nAkinyi Otieno,0712345678,\n")->assertSessionHasNoErrors();

    expect(resolve(CurrentGroup::class)->run($this->group, fn (): array => [Membership::query()->count(), JournalEntry::query()->count()]))
        ->toBe([4, 0]);
});

it('is for officials only, and records the import in the audit log', function (): void {
    $this->actingAs($this->member->user)->get(route('groups.members.import', $this->group))->assertForbidden();
    $this->actingAs($this->member->user)->get(route('groups.members.import.template', $this->group))->assertForbidden();

    $this->actingAs($this->treasurer->user)->get(route('groups.members.import', $this->group))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('groups/members-import')->where('maxRows', 200)->where('canBringInSavings', true));
    $this->actingAs($this->treasurer->user)->get(route('groups.members.import.template', $this->group))
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="members.csv"')
        ->assertSee('name,phone,opening_savings', false);

    importMembers($this->treasurer, "name,phone\nAkinyi Otieno,0712345678\n")->assertSessionHasNoErrors();
    expect(DB::table('audit_logs')->where('action', 'members.import.store')->where('outcome', 'done')->exists())->toBeTrue();
});

it('refuses a date after today', function (): void {
    importMembers($this->treasurer, "name,phone\nAkinyi Otieno,0712345678\n", '2026-04-11')->assertSessionHasErrors('as_of');
});

it('reads the first sheet of an Excel workbook the same way', function (): void {
    // As Excel keeps them: a phone typed as a number loses its leading 0, and amounts are numbers.
    $path = sys_get_temp_dir().'/members-'.Str::ulid().'.xlsx';
    SimpleExcelWriter::create($path)->noHeaderRow()->addRows([
        ['Name', 'Phone', 'Opening savings'],
        ['Akinyi Otieno', 712345678, 1500],
        ['Wanjiru Kamau', '+254722000111', null],
        ['Baraka Mwangi', 254722000222, 2000.5],
    ])->close();

    $this->actingAs($this->treasurer->user)
        ->from(route('groups.members.import', $this->group))
        ->post(route('groups.members.import.store', $this->group), [
            'file' => new UploadedFile($path, 'members.xlsx', null, null, true),
            'as_of' => '2026-03-31',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('groups.members.index', $this->group));
    File::delete($path);

    resolve(CurrentGroup::class)->run($this->group, function (): void {
        $ledger = resolve(LedgerService::class);
        $baraka = Membership::query()->whereRelation('user', 'phone', '+254722000222')->sole();

        expect(Membership::query()->whereRelation('user', 'phone', '+254712345678')->exists())->toBeTrue()
            ->and(Membership::query()->whereRelation('user', 'phone', '+254722000111')->exists())->toBeTrue()
            ->and($ledger->balance(AccountCode::MemberSavings, $baraka)->minor)->toBe(200_050);
    });
});

it('says so when a workbook cannot be read, and imports nothing', function (): void {
    $this->actingAs($this->treasurer->user)
        ->from(route('groups.members.import', $this->group))
        ->post(route('groups.members.import.store', $this->group), [
            'file' => UploadedFile::fake()->createWithContent('members.xlsx', 'name,phone'),
            'as_of' => '2026-03-31',
        ])
        ->assertSessionHasErrors(['file' => 'The file could not be read as an Excel workbook (.xlsx). Save it again, or as CSV.']);

    expect(Membership::query()->withoutGlobalScopes()->count())->toBe(3);
});
