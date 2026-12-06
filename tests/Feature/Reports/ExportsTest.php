<?php

declare(strict_types=1);

use App\Domain\Fines\Actions\ChargeFine;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Notifications\Messages\ExportReady;
use App\Domain\Reports\Enums\ExportStatus;
use App\Domain\Reports\Jobs\BuildExport;
use App\Domain\Reports\Models\ReportExport;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Spatie\SimpleExcel\SimpleExcelReader;
use Tests\Concerns\InteractsWithGroups;

// Statements exported as Excel or PDF in the background (SPEC §19): queued by an official, made in their language,
// downloaded by them alone, and deleted after a week.

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    $this->disk = Storage::fake(config()->string('documents.disk'));
    Notification::fake();
    $this->group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);
    [$this->chair, $this->treasurer, $this->member] = resolve(CurrentGroup::class)->run($this->group, function (): array {
        $chair = Membership::factory()->role(MembershipRole::Chairperson)->for(User::factory()->withTwoFactor())->create();
        $treasurer = Membership::factory()->role(MembershipRole::Treasurer)->for(User::factory()->withTwoFactor()->state(['locale' => 'sw']))->create();
        $member = Membership::factory()->for(User::factory())->create();
        resolve(ChargeFine::class)->handle($member, Money::parse('1500'), 'Late', CarbonImmutable::parse('2026-04-05'), $chair);

        return [$chair, $treasurer, $member];
    });
    resolve(CurrentGroup::class)->forget();
    $this->exports = fn (): array => ReportExport::query()->withoutGlobalScopes()->oldest()->orderBy('id')->get()->all();
});

it('makes an Excel workbook with amounts a spreadsheet can add up, and tells the official', function (): void {
    $this->actingAs($this->chair->user)
        ->from(route('groups.reports.index', $this->group->id))
        ->post(route('groups.reports.exports.store', $this->group->id), ['report' => 'trial-balance', 'format' => 'xlsx', 'as_of' => '2026-04-10'])
        ->assertRedirect(route('groups.reports.index', $this->group->id));

    [$export] = ($this->exports)();
    expect($export->status)->toBe(ExportStatus::Ready)
        ->and($export->as_of?->toDateString())->toBe('2026-04-10')
        ->and($export->from)->toBeNull()
        ->and($export->filename)->toBe('umoja-women-group-trial-balance-2026-04-10.xlsx');
    $this->disk->assertExists((string) $export->path);

    $rows = SimpleExcelReader::create($this->disk->path((string) $export->path))->noHeaderRow()->getRows()->all();
    // Numbers, not text (the reader gives whole amounts back as integers).
    expect($rows[0])->toBe(['Code', 'Account', 'Debit', 'Credit'])
        ->and($rows)->toContain(['1200', 'Fines receivable', 1500, 0])
        ->and(end($rows))->toBe(['', 'Total', 1500, 1500]);

    Notification::assertSentTo($this->chair->user, ExportReady::class, fn (ExportReady $n, array $channels): bool => $n->report === 'trial-balance'
        && ! in_array('mail', $channels, true) && in_array('database', $channels, true));
});

it('makes a PDF of the income statement for the period asked', function (): void {
    $this->actingAs($this->chair->user)
        ->post(route('groups.reports.exports.store', $this->group->id), ['report' => 'income-statement', 'format' => 'pdf', 'from' => '2026-04-01', 'to' => '2026-04-30'])
        ->assertRedirect();

    [$export] = ($this->exports)();
    expect($export->status)->toBe(ExportStatus::Ready)
        ->and($export->as_of)->toBeNull()
        ->and($export->filename)->toBe('umoja-women-group-income-statement-2026-04-01_2026-04-30.pdf')
        ->and(substr((string) $this->disk->get((string) $export->path), 0, 5))->toBe('%PDF-');

    $this->actingAs($this->chair->user)
        ->get(route('groups.reports.exports.download', [$this->group->id, $export->id]))
        ->assertOk()
        ->assertDownload('umoja-women-group-income-statement-2026-04-01_2026-04-30.pdf')
        ->assertHeader('Content-Type', 'application/pdf');
});

it('writes the headings in the language of the official who asked', function (): void {
    Sanctum::actingAs($this->treasurer->user);

    $this->postJson("/api/v1/groups/{$this->group->id}/reports/exports", ['report' => 'balance-sheet', 'format' => 'xlsx'])
        ->assertAccepted()
        ->assertJsonPath('data.status', 'queued')
        ->assertJsonPath('data.as_of', '2026-04-10');

    [$export] = ($this->exports)();
    $rows = SimpleExcelReader::create($this->disk->path((string) $export->path))->noHeaderRow()->getRows()->all();
    expect($rows[0])->toBe(['Namba', 'Akaunti', 'Kiasi']);
    Notification::assertSentTo($this->treasurer->user, ExportReady::class, fn (ExportReady $n, array $channels, object $notifiable): bool => $n->toArray($notifiable)['title'] === 'Mizania iko tayari kupakuliwa');
});

it('shows and downloads each official their own exports only', function (): void {
    Sanctum::actingAs($this->treasurer->user);
    $mine = $this->postJson("/api/v1/groups/{$this->group->id}/reports/exports", ['report' => 'trial-balance', 'format' => 'xlsx'])->assertAccepted()->json('data.id');
    Sanctum::actingAs($this->chair->user);
    $theirs = $this->postJson("/api/v1/groups/{$this->group->id}/reports/exports", ['report' => 'balance-sheet', 'format' => 'pdf'])->assertAccepted()->json('data.id');

    $this->getJson("/api/v1/groups/{$this->group->id}/reports/exports")->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $theirs)
        ->assertJsonPath('data.0.status', 'ready');
    $this->get("/api/v1/groups/{$this->group->id}/reports/exports/{$mine}/download")->assertNotFound();
    $this->get("/api/v1/groups/{$this->group->id}/reports/exports/{$theirs}/download")->assertOk();
});

it('lists the official\'s own exports on the reports page', function (): void {
    $this->actingAs($this->treasurer->user)
        ->post(route('groups.reports.exports.store', $this->group->id), ['report' => 'trial-balance', 'format' => 'xlsx']);
    $this->actingAs($this->chair->user)
        ->post(route('groups.reports.exports.store', $this->group->id), ['report' => 'balance-sheet', 'format' => 'pdf', 'as_of' => '2026-03-31']);

    $this->get(route('groups.reports.index', $this->group->id))->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('exports', 1)
            ->where('exports.0.report', 'balance-sheet')
            ->where('exports.0.format', 'pdf')
            ->where('exports.0.as_of', '2026-03-31')
            ->where('exports.0.status', 'ready'));
});

it('keeps members out', function (): void {
    Sanctum::actingAs($this->member->user);

    $this->postJson("/api/v1/groups/{$this->group->id}/reports/exports", ['report' => 'trial-balance', 'format' => 'xlsx'])->assertForbidden();
    $this->getJson("/api/v1/groups/{$this->group->id}/reports/exports")->assertForbidden();
    expect(($this->exports)())->toBe([]);
});

it('keeps members out on the web too', function (): void {
    $this->actingAs($this->member->user)
        ->post(route('groups.reports.exports.store', $this->group->id), ['report' => 'trial-balance', 'format' => 'pdf'])
        ->assertForbidden();
    expect(($this->exports)())->toBe([]);
});

it('checks the report, the format and the dates', function (): void {
    Sanctum::actingAs($this->chair->user);
    $url = "/api/v1/groups/{$this->group->id}/reports/exports";

    $this->postJson($url, ['report' => 'cash-book', 'format' => 'xlsx'])->assertUnprocessable()->assertJsonValidationErrors('report');
    $this->postJson($url, ['report' => 'balance-sheet', 'format' => 'docx'])->assertUnprocessable()->assertJsonValidationErrors('format');
    $this->postJson($url, ['report' => 'income-statement', 'format' => 'pdf', 'from' => '2026-04-10', 'to' => '2026-04-01'])
        ->assertUnprocessable()->assertJsonValidationErrors('to');
});

it('marks an export failed when it cannot be made, so the page stops waiting', function (): void {
    Queue::fake();
    Sanctum::actingAs($this->chair->user);
    $id = $this->postJson("/api/v1/groups/{$this->group->id}/reports/exports", ['report' => 'trial-balance', 'format' => 'pdf'])->assertAccepted()->json('data.id');
    Queue::assertPushed(BuildExport::class, fn (BuildExport $job): bool => $job->exportId === $id && $job->groupId === $this->group->id);

    new BuildExport($id, $this->group->id)->failed(new RuntimeException('disk full'));

    $this->getJson("/api/v1/groups/{$this->group->id}/reports/exports")->assertOk()
        ->assertJsonPath('data.0.status', 'failed')
        ->assertJsonPath('data.0.problem', 'The file could not be made. Try again.');
    $this->get("/api/v1/groups/{$this->group->id}/reports/exports/{$id}/download")->assertNotFound();
});

it('deletes exports and their files after a week', function (): void {
    Sanctum::actingAs($this->chair->user);
    $old = $this->postJson("/api/v1/groups/{$this->group->id}/reports/exports", ['report' => 'trial-balance', 'format' => 'xlsx'])->json('data.id');
    $this->travel(6)->days();
    $recent = $this->postJson("/api/v1/groups/{$this->group->id}/reports/exports", ['report' => 'trial-balance', 'format' => 'xlsx'])->json('data.id');
    $oldPath = (string) ReportExport::query()->withoutGlobalScopes()->findOrFail($old)->path;
    $this->travel(2)->days();

    $this->artisan('reports:prune-exports')->expectsOutput('Deleted 1 export(s).')->assertSuccessful();

    $this->disk->assertMissing($oldPath);
    expect(collect(($this->exports)())->pluck('id')->all())->toBe([$recent]);
});
