<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups;

use App\Demo\DemoMode;
use App\Domain\Documents\Actions\UploadDocument;
use App\Domain\Documents\DocumentText;
use App\Domain\Documents\Enums\DocumentKind;
use App\Domain\Documents\Models\Document;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\DocumentResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Documents (SPEC §9): the constitution, by-laws and others, newest version first, for every member; officials upload.
 * Each file downloads through DocumentDownloadController, never from a public URL.
 */
final class DocumentController extends Controller
{
    public function __construct(private readonly CurrentGroup $currentGroup) {}

    public function index(DemoMode $demo, Request $request): Response
    {
        Gate::authorize('viewAny', Document::class);

        return Inertia::render('groups/documents', [
            'documents' => $this->grouped(),
            'canUpload' => Gate::allows('create', Document::class),
            'demoLogin' => $demo->isDemoLogin($request->user()),
            'kinds' => array_map(fn (DocumentKind $k): array => ['value' => $k->value, 'label' => $k->label()], DocumentKind::cases()),
            'maxKb' => config()->integer('documents.max_kb'),
        ]);
    }

    public function store(Request $request, UploadDocument $upload): RedirectResponse
    {
        Gate::authorize('create', Document::class);

        $validated = $request->validate([
            'kind' => ['required', Rule::enum(DocumentKind::class)],
            'title' => ['required', 'string', 'max:120'],
            'file' => ['required', 'file', 'extensions:'.implode(',', DocumentText::EXTENSIONS), 'max:'.config()->integer('documents.max_kb')],
        ]);

        $document = $upload->handle(
            $this->currentGroup->membership(),
            DocumentKind::from((string) $validated['kind']),
            trim((string) $validated['title']),
            $request->file('file'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => $document->version > 1
            ? __('Saved as version :version of :title.', ['version' => $document->version, 'title' => $document->title])
            : __('Saved :title.', ['title' => $document->title])]);

        return to_route('groups.documents.index', $this->currentGroup->get());
    }

    /**
     * The current version of each title with its older versions under it: the constitution first, then the by-laws,
     * then the rest by title.
     *
     * @return list<array<string, mixed>>
     */
    private function grouped(): array
    {
        return array_values(Document::query()->with('uploader.user')->get()
            ->sortBy([fn (Document $a, Document $b): int => [$a->kind->order(), $a->title, -$a->version] <=> [$b->kind->order(), $b->title, -$b->version]])
            ->groupBy('title')
            ->map(fn ($versions): array => [
                ...new DocumentResource($versions->first())->resolve(),
                'older' => DocumentResource::collection($versions->slice(1)->values())->resolve(),
            ])
            ->all());
    }
}
