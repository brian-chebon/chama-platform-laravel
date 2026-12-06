<?php

declare(strict_types=1);

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Documents\Enums\DocumentKind;
use App\Domain\Documents\Enums\TextStatus;
use App\Domain\Documents\Models\Document;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithGroups;

// Documents (SPEC §9): versioned, read by every member, uploaded by officials, their text read for the AI (§20).

uses(InteractsWithGroups::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00', 'Africa/Nairobi'));
    Storage::fake('local');
    $this->group = $this->createGroupWithChart(['name' => 'Umoja Women Group']);
    [$this->secretary, $this->member] = resolve(CurrentGroup::class)->run($this->group, fn (): array => [
        Membership::factory()->role(MembershipRole::Secretary)->for(User::factory()->withTwoFactor()->create(['name' => 'Zawadi Mfano']))->create(),
        Membership::factory()->for(User::factory()->create())->create(),
    ]);
});

function pdfOf(string $html, string $name = 'constitution.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, Pdf::loadHTML($html)->output());
}

function uploadDocument(Membership $by, UploadedFile $file, string $title = 'Constitution', DocumentKind $kind = DocumentKind::Constitution): TestResponse
{
    return test()->actingAs($by->user)
        ->from(route('groups.documents.index', test()->group))
        ->post(route('groups.documents.store', test()->group), ['kind' => $kind->value, 'title' => $title, 'file' => $file]);
}

/**
 * @return list<Document>
 */
function documents(): array
{
    return resolve(CurrentGroup::class)->run(test()->group, fn (): array => Document::query()->orderBy('title')->orderBy('version')->get()->all());
}

it('stores an upload privately and reads its text for the AI', function (): void {
    uploadDocument($this->secretary, pdfOf('<h1>Umoja Women Group constitution</h1><p>Clause 4. Each member saves KES 500 a month.</p>'))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('groups.documents.index', $this->group))
        ->assertInertiaFlash('toast.message', 'Saved Constitution.');

    [$document] = documents();
    expect($document->version)->toBe(1)
        ->and($document->kind)->toBe(DocumentKind::Constitution)
        ->and($document->filename)->toBe('constitution.pdf')
        ->and($document->uploaded_by)->toBe($this->secretary->id)
        ->and($document->text_status)->toBe(TextStatus::Ready)
        ->and($document->text)->toContain('Clause 4. Each member saves KES 500 a month.')
        ->and($document->path)->toStartWith("groups/{$this->group->id}/documents/");
    Storage::disk('local')->assertExists($document->path);

    // Officials' writes are on the audit log, without the file.
    $line = resolve(CurrentGroup::class)->run($this->group, fn (): AuditLog => AuditLog::query()->sole());
    expect($line->action)->toBe('documents.store');
});

it('keeps every version: the same title again is the next one', function (): void {
    uploadDocument($this->secretary, pdfOf('<p>Version one.</p>'))->assertSessionHasNoErrors();
    $this->travel(1)->days();
    uploadDocument($this->secretary, UploadedFile::fake()->createWithContent('Constitution 2026.md', "# Constitution\n\nVersion two."))
        ->assertInertiaFlash('toast.message', 'Saved as version 2 of Constitution.');
    uploadDocument($this->secretary, UploadedFile::fake()->createWithContent('rules.txt', 'Fines: KES 100 for lateness.'), 'Fines rules', DocumentKind::Bylaws);

    $this->actingAs($this->member->user)->get(route('groups.documents.index', $this->group))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('groups/documents')
            ->where('canUpload', false)
            ->has('documents', 2)
            // The constitution first, then the by-laws; the newest version on top with the older under it.
            ->where('documents.0.title', 'Constitution')
            ->where('documents.0.version', 2)
            ->where('documents.0.filename', 'Constitution 2026.md')
            ->where('documents.0.uploaded_by', 'Zawadi Mfano')
            ->where('documents.0.readable', true)
            ->has('documents.0.older', 1)
            ->where('documents.0.older.0.version', 1)
            ->where('documents.1.title', 'Fines rules')
            ->where('documents.1.kind_label', 'By-laws')
            ->missing('documents.0.text')
            ->missing('documents.0.path'));

    [$first] = documents();
    $this->actingAs($this->member->user)->get(route('groups.documents.download', [$this->group, $first]))
        ->assertOk()
        ->assertDownload('constitution.pdf');
});

it('lets every member read and download, and only officials upload', function (): void {
    uploadDocument($this->member, UploadedFile::fake()->createWithContent('rules.txt', 'Our rules.'))->assertForbidden();
    expect(documents())->toBe([]);

    $this->actingAs($this->secretary->user)->get(route('groups.documents.index', $this->group))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('canUpload', true)->has('documents', 0));
    $this->actingAs(User::factory()->create())->get(route('groups.documents.index', $this->group))->assertNotFound();
});

it('takes no uploads from the shared demo logins, which every visitor uses', function (): void {
    config()->set('demo.enabled', true);
    $demoSecretary = resolve(CurrentGroup::class)->run($this->group, fn (): Membership => Membership::factory()->role(MembershipRole::Chairperson)
        ->for(User::factory()->withTwoFactor()->create(['email' => 'demo.treasurer@example.com']))->create());

    uploadDocument($demoSecretary, UploadedFile::fake()->createWithContent('rules.txt', 'Anything at all.'))->assertForbidden();
    $this->actingAs($demoSecretary->user)->get(route('groups.documents.index', $this->group))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('canUpload', false)->where('demoLogin', true));
    expect(documents())->toBe([]);
});

it('takes PDF, text and Markdown only, up to the size limit', function (): void {
    uploadDocument($this->secretary, UploadedFile::fake()->createWithContent('photo.jpg', 'not text'))->assertSessionHasErrors('file');
    uploadDocument($this->secretary, UploadedFile::fake()->create('huge.pdf', config()->integer('documents.max_kb') + 1, 'application/pdf'))->assertSessionHasErrors('file');
    uploadDocument($this->secretary, UploadedFile::fake()->createWithContent('rules.txt', 'x'), str_repeat('a', 121))->assertSessionHasErrors('title');

    expect(documents())->toBe([]);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('marks a scanned or damaged PDF as unreadable, and keeps the file', function (string $bytes): void {
    uploadDocument($this->secretary, UploadedFile::fake()->createWithContent('scan.pdf', $bytes))->assertSessionHasNoErrors();

    [$document] = documents();
    expect($document->text_status)->toBe(TextStatus::Unreadable)
        ->and($document->text)->toBeNull();
    Storage::disk('local')->assertExists($document->path);
})->with([
    'pictures of pages' => fn (): string => Pdf::loadHTML('<div style="width:200px;height:200px;background:#000"></div>')->output(),
    'damaged' => '%PDF-1.4 this is not really a PDF',
]);

it("never serves another group's document", function (): void {
    uploadDocument($this->secretary, UploadedFile::fake()->createWithContent('rules.txt', 'Our rules.'))->assertSessionHasNoErrors();
    [$theirs] = documents();

    $other = $this->createGroupWithChart();
    $outsider = resolve(CurrentGroup::class)->run($other, fn (): Membership => Membership::factory()->for(User::factory())->create());

    $this->actingAs($outsider->user)->get(route('groups.documents.download', [$other, $theirs]))->assertNotFound();
    Sanctum::actingAs($outsider->user);
    $this->getJson("/api/v1/groups/{$other->id}/documents/{$theirs->id}/download")->assertNotFound();
    $this->getJson("/api/v1/groups/{$other->id}/documents")->assertOk()->assertJsonCount(0, 'data');
});

it('lists the current versions over the API, constitution first, and downloads any version', function (): void {
    uploadDocument($this->secretary, UploadedFile::fake()->createWithContent('minutes-policy.txt', 'Minutes are kept for 7 years.'), 'Records policy', DocumentKind::Other);
    uploadDocument($this->secretary, UploadedFile::fake()->createWithContent('constitution.txt', 'Version one.'));
    uploadDocument($this->secretary, UploadedFile::fake()->createWithContent('constitution.txt', 'Version two.'));

    Sanctum::actingAs($this->member->user);
    $this->getJson("/api/v1/groups/{$this->group->id}/documents")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.title', 'Constitution')
        ->assertJsonPath('data.0.version', 2)
        ->assertJsonPath('data.0.kind', 'constitution')
        ->assertJsonPath('data.0.readable', true)
        ->assertJsonPath('data.1.title', 'Records policy')
        ->assertJsonMissingPath('data.0.text');

    $old = collect(documents())->firstWhere('version', 1);
    $download = $this->get("/api/v1/groups/{$this->group->id}/documents/{$old?->id}/download")->assertOk();
    expect($download->streamedContent())->toBe('Version one.');

    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/groups/{$this->group->id}/documents")->assertUnauthorized();
});
