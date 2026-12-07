<?php

declare(strict_types=1);

use App\Domain\Contributions\Actions\CreateSchedule;
use App\Domain\Contributions\Enums\Frequency;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\LedgerVerifier;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Tests\Concerns\InteractsWithGroups;

// Contributions → Import past contributions (SPEC §19): all or nothing, every problem listed by line, the treasurer
// only, and never twice from the same file.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->group = $this->createGroupWithChart();
    $this->inGroup = fn (Closure $callback): mixed => resolve(CurrentGroup::class)->run($this->group, $callback);

    [$this->treasurer, $this->chair, $this->amani, $this->baraka] = ($this->inGroup)(function (): array {
        $official = fn (MembershipRole $role, string $no) => Membership::factory()->role($role)->for(User::factory()->withTwoFactor())->create(['member_no' => $no]);
        resolve(CreateSchedule::class)->handle('Monthly savings', Money::parse('1000'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'));
        resolve(CreateSchedule::class)->handle('Welfare', Money::parse('200'), Frequency::Monthly, 5, CarbonImmutable::parse('2026-01-01'));

        return [
            $official(MembershipRole::Treasurer, '0001'),
            $official(MembershipRole::Chairperson, '0002'),
            Membership::factory()->for(User::factory()->create(['phone' => '+254712345678']))->create(['member_no' => '0003']),
            Membership::factory()->for(User::factory()->create(['phone' => '+254722000111']))->create(['member_no' => '0004']),
        ];
    });
    resolve(CurrentGroup::class)->forget();
});

function importContributions(Membership $official, UploadedFile $file): TestResponse
{
    return test()->actingAs($official->user)
        ->from(route('groups.contributions.import', test()->group))
        ->post(route('groups.contributions.import.store', test()->group), ['file' => $file]);
}

function contributionsCsv(string $contents): UploadedFile
{
    return UploadedFile::fake()->createWithContent('contributions.csv', $contents);
}

it('records each row on its own date, by cash or M-Pesa, and never twice from the same file', function (): void {
    // As people write them: header words with spaces, day-first dates, amounts with commas, M-Pesa with a dash.
    $csv = "\u{FEFF}Member No,Schedule,Amount,Received On,Method\r\n0003,Monthly savings,\"1,000\",05/01/2026,cash\r\n0003,monthly savings,1000,2026-02-05,M-Pesa\r\n0004,Welfare,200,5/1/2026,\r\n,,,,\r\n";

    importContributions($this->treasurer, contributionsCsv($csv))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('groups.contributions.index', $this->group))
        ->assertInertiaFlash('toast.message', 'Recorded 3 past contributions, KES 2,200.00 in all.');

    ($this->inGroup)(function (): void {
        $ledger = resolve(LedgerService::class);
        $verifier = resolve(LedgerVerifier::class);

        expect(Contribution::query()->oldest('received_on')->pluck('received_on')->map->toDateString()->all())
            ->toBe(['2026-01-05', '2026-01-05', '2026-02-05'])
            ->and(Contribution::query()->where('method', PaymentMethod::Mpesa)->count())->toBe(1)
            ->and(Contribution::query()->pluck('recorded_by')->unique()->all())->toBe([$this->treasurer->id])
            ->and($ledger->balance(AccountCode::MemberSavings, $this->amani)->minor)->toBe(200_000)
            ->and($ledger->balance(AccountCode::MpesaPaybill)->minor)->toBe(100_000)
            ->and($ledger->balance(AccountCode::CashWithTreasurer)->minor)->toBe(120_000)
            ->and($verifier->trialBalanceMinor())->toBe(0);
    });

    importContributions($this->treasurer, contributionsCsv($csv))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Recorded 0 past contributions. 3 were in already from this file.');

    expect(($this->inGroup)(fn (): int => Contribution::query()->count()))->toBe(3);
});

it('records nothing when any line is wrong, and lists every problem by line', function (): void {
    ($this->inGroup)(fn () => $this->baraka->forceFill(['status' => MembershipStatus::Exited])->save());

    $csv = implode("\n", [
        'member_no,schedule,amount,received_on,method',
        '0003,Monthly savings,1000,2026-01-05,cash',
        '0099,Monthly savings,1000,2026-01-05,cash',
        '0003,Harambee,1000,2026-01-05,cash',
        '0003,Monthly savings,lots,2026-01-05,cash',
        '0003,Monthly savings,1000,01/13/2026,cash',
        '0003,Monthly savings,1000,2026-01-05,cheque',
        '0003,Monthly savings,0,2026-01-05,cash',
        '0004,Monthly savings,1000,2026-01-05,cash',
        '0003,Monthly savings,1000,2026-04-11,cash',
    ]);

    importContributions($this->treasurer, contributionsCsv($csv))->assertSessionHasErrors([
        'rows.3' => 'Line 3: No member numbered "0099".',
        'rows.4' => 'Line 4: No schedule called "Harambee". The schedules are: Monthly savings, Welfare.',
        'rows.5' => 'Line 5: "lots" is not an amount in shillings.',
        'rows.6' => 'Line 6: "01/13/2026" is not a date. Write it as 2026-03-31 or 31/03/2026.',
        'rows.7' => 'Line 7: "cheque" is not cash or mpesa.',
        'rows.8' => 'Line 8: A contribution must be more than zero.',
        'rows.10' => 'Line 10: A contribution cannot be received in the future.',
    ])->assertSessionHasErrors('rows.9');

    expect(($this->inGroup)(fn (): int => Contribution::query()->count()))->toBe(0);
});

it('checks the file as a whole', function (string $csv, string $error): void {
    importContributions($this->treasurer, contributionsCsv($csv))->assertSessionHasErrors(['file' => $error]);
})->with([
    'no header' => ['0003,Monthly savings,1000,2026-01-05', 'The first line must name the columns: member_no (or phone), schedule, amount, received_on and, if you like, method.'],
    'no rows' => ["member_no,schedule,amount,received_on\n", 'The file has no contributions in it.'],
]);

it('finds members by phone, and reads an Excel workbook the same way', function (): void {
    // As Excel keeps them: a phone typed as a number loses its leading 0, amounts are numbers, and a date in a cell
    // not formatted as one is a day number (46086 is 5 March 2026).
    $path = sys_get_temp_dir().'/contributions-'.Str::ulid().'.xlsx';
    SimpleExcelWriter::create($path)->noHeaderRow()->addRows([
        ['Phone', 'Schedule', 'Amount', 'Received on'],
        [712345678, 'Monthly savings', 1000, new DateTimeImmutable('2026-03-05')],
        ['+254722000111', 'Welfare', 200.5, '2026-03-05'],
    ])->close();

    importContributions($this->treasurer, new UploadedFile($path, 'contributions.xlsx', null, null, true))
        ->assertSessionHasNoErrors();
    File::delete($path);

    ($this->inGroup)(function (): void {
        $ledger = resolve(LedgerService::class);

        expect($ledger->balance(AccountCode::MemberSavings, $this->amani)->minor)->toBe(100_000)
            ->and(Contribution::query()->where('member_id', $this->baraka->id)->sole()->amount_minor->minor)->toBe(20_050);
    });
});

it('is for the treasurer only', function (): void {
    $this->actingAs($this->chair->user)->get(route('groups.contributions.import', $this->group))->assertForbidden();
    importContributions($this->chair, contributionsCsv("member_no,schedule,amount,received_on\n0003,Monthly savings,1000,2026-01-05\n"))->assertForbidden();
    $this->actingAs($this->amani->user)->get(route('groups.contributions.import.template', $this->group))->assertForbidden();

    $this->actingAs($this->treasurer->user)->get(route('groups.contributions.import', $this->group))->assertOk();
    $this->actingAs($this->treasurer->user)->get(route('groups.contributions.import.template', $this->group))
        ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
});
