<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Documents;

use App\Domain\Documents\Models\Document;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\DocumentResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;
use Knuckles\Scribe\Attributes\UrlParam;

/**
 * GET documents (SPEC §9, §13): the group's constitution, by-laws and others, for every member. Uploading is on the
 * web; DocumentDownloadController serves the files.
 */
#[Group('Documents')]
final class DocumentController extends Controller
{
    #[Endpoint('List the group\'s documents', 'The current version of each document: the constitution first, then the by-laws, then the rest by title. `version` counts the uploads with that title; `readable` says whether its text could be read for the AI (a scanned PDF can\'t).')]
    #[UrlParam('group', 'string', 'The group ULID.', example: '01je6q4m2z0000000000000001')]
    #[ResponseFromFile('docs/api/responses/documents.index.json', 200)]
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Document::class);

        $documents = Document::query()->current()->with('uploader.user')->get()
            ->sortBy([fn (Document $a, Document $b): int => [$a->kind->order(), $a->title] <=> [$b->kind->order(), $b->title]])
            ->values();

        return DocumentResource::collection($documents);
    }
}
