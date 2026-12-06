<?php

declare(strict_types=1);

namespace App\Domain\Documents\Actions;

use App\Domain\Documents\Enums\DocumentKind;
use App\Domain\Documents\Enums\TextStatus;
use App\Domain\Documents\Jobs\ExtractDocumentText;
use App\Domain\Documents\Models\Document;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stores an uploaded document as the next version of its title (SPEC §9), then reads its text in the background. The
 * file goes to the private documents disk under the group's folder; it is only ever served through a download that
 * checks membership.
 */
final readonly class UploadDocument
{
    public function handle(Membership $by, DocumentKind $kind, string $title, UploadedFile $file): Document
    {
        $extension = mb_strtolower($file->getClientOriginalExtension());
        $disk = Storage::disk(config()->string('documents.disk'));
        $path = "groups/{$by->group_id}/documents/".Str::ulid()->toBase32().".{$extension}";
        $disk->putFileAs(dirname($path), $file, basename($path));

        try {
            return DB::transaction(function () use ($by, $kind, $title, $file, $extension, $path): Document {
                // One upload at a time per group picks the next version (PostgreSQL can't lock an aggregate).
                Group::query()->whereKey($by->group_id)->lockForUpdate()->sole();
                $version = 1 + (int) Document::query()->where('title', $title)->max('version');

                $document = Document::query()->create([
                    'kind' => $kind,
                    'title' => $title,
                    'version' => $version,
                    'path' => $path,
                    'filename' => $this->filename($file->getClientOriginalName(), $extension),
                    'extension' => $extension,
                    'size_bytes' => (int) $file->getSize(),
                    'text_status' => TextStatus::Pending,
                    'uploaded_by' => $by->id,
                ]);

                dispatch(new ExtractDocumentText($document->id, $by->group_id))->afterCommit();

                return $document;
            });
        } catch (Throwable $e) {
            // Nothing points at the file any more.
            $disk->delete($path);

            throw $e;
        }
    }

    /**
     * The name the file had, safe to send back in a download header.
     */
    private function filename(string $original, string $extension): string
    {
        $base = Str::of(pathinfo($original, PATHINFO_FILENAME))->ascii()->replaceMatches('/[^A-Za-z0-9 ._-]+/', '')->trim()->limit(150, '');

        return ($base->isEmpty() ? 'document' : $base->toString()).".{$extension}";
    }
}
