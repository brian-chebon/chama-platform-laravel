<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups;

use App\Domain\Documents\Models\Document;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads any version of a group document (SPEC §9), for its members only: the files are on a private disk with no
 * public URL.
 */
final class DocumentDownloadController extends Controller
{
    public function __invoke(Document $document): StreamedResponse
    {
        Gate::authorize('view', $document);

        return Storage::disk(config()->string('documents.disk'))->download($document->path, $document->filename);
    }
}
