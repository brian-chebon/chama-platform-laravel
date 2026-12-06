<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Documents;

use App\Domain\Documents\Models\Document;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;
use Knuckles\Scribe\Attributes\UrlParam;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET documents/{document}/download (SPEC §9, §13): any version of a group document, for its members only.
 */
#[Group('Documents')]
final class DocumentDownloadController extends Controller
{
    #[Endpoint('Download a document', 'The file as it was uploaded (PDF, text or Markdown), as an attachment with its original name. Any version can be downloaded.')]
    #[UrlParam('group', 'string', 'The group ULID.', example: '01je6q4m2z0000000000000001')]
    #[UrlParam('document', 'string', 'The document ULID.', example: '01je6q4m2z0000000000000156')]
    #[Response(status: 404, description: 'Not a document of this group')]
    public function __invoke(Document $document): StreamedResponse
    {
        Gate::authorize('view', $document);

        return Storage::disk(config()->string('documents.disk'))->download($document->path, $document->filename);
    }
}
