<?php

declare(strict_types=1);

namespace App\Domain\Documents\Jobs;

use App\Domain\Documents\DocumentText;
use App\Domain\Documents\Enums\TextStatus;
use App\Domain\Documents\Models\Document;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Shared\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Storage;

/**
 * Reads an uploaded document's text for the AI (SPEC §9, §20), on the imports queue with the other slow file work.
 */
#[Queue(QueueName::Imports)]
#[Tries(2)]
final class ExtractDocumentText implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $documentId, public readonly string $groupId) {}

    public function handle(DocumentText $reader, CurrentGroup $current): void
    {
        $group = Group::query()->find($this->groupId);

        if (! $group instanceof Group) {
            return;
        }

        $current->run($group, function () use ($reader): void {
            $document = Document::query()->find($this->documentId);

            if (! $document instanceof Document || $document->text_status !== TextStatus::Pending) {
                return;
            }

            $bytes = Storage::disk(config()->string('documents.disk'))->get($document->path);
            $text = $bytes === null ? null : $reader->extract($bytes, $document->extension);

            $document->forceFill([
                'text' => $text,
                'text_status' => $text === null ? TextStatus::Unreadable : TextStatus::Ready,
            ])->save();
        });
    }
}
