<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Domain\Ai\Data\RecordSource;
use App\Domain\Documents\Enums\TextStatus;
use App\Domain\Documents\Models\Document;
use App\Domain\Groups\Models\Group;
use App\Domain\Meetings\Enums\MinutesStatus;
use App\Domain\Meetings\Models\MeetingMinutes;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a question is answered from (SPEC §20a): the current version of each readable document, the constitution
 * first, then the published minutes of the last 12 months, oldest first. The order is fixed so the prompt prefix
 * caches. There is no retrieval: everything goes, up to MAX_CHARS; past that the oldest minutes are left out first
 * (ADR 0015 says when to add retrieval). Runs in the group's tenancy.
 */
final class RecordSources
{
    /** About 100,000 tokens: well inside the context window, and a predictable cost per question. */
    public const int MAX_CHARS = 400_000;

    /**
     * Whether there is anything to answer from, without loading it.
     */
    public function any(): bool
    {
        return Document::query()->where('text_status', TextStatus::Ready)->exists()
            || $this->publishedMinutes()->exists();
    }

    /**
     * @return array{sources: list<RecordSource>, left_out: int}
     */
    public function for(Group $group): array
    {
        $budget = self::MAX_CHARS;
        $leftOut = 0;
        $documents = [];

        $current = Document::query()->current()->where('text_status', TextStatus::Ready)->get()
            ->sortBy([fn (Document $a, Document $b): int => [$a->kind->order(), $a->title] <=> [$b->kind->order(), $b->title]]);

        foreach ($current as $document) {
            $text = (string) $document->text;

            if (mb_strlen($text) > $budget) {
                $leftOut++;

                continue;
            }

            $budget -= mb_strlen($text);
            $documents[] = new RecordSource(RecordSource::DOCUMENT, $document->id, "{$document->title} (version {$document->version})", $text);
        }

        // Newest first while they fit, then put back in date order.
        $minutes = [];
        $published = $this->publishedMinutes()->with('meeting')->get()
            ->sortByDesc(fn (MeetingMinutes $m): int => $m->meeting->scheduled_at->getTimestamp());

        foreach ($published as $m) {
            $text = $this->minutesText($m);

            if (mb_strlen($text) > $budget) {
                $leftOut++;

                continue;
            }

            $budget -= mb_strlen($text);
            $date = $m->meeting->scheduled_at->setTimezone($group->timezone)->toDateString();
            $minutes[] = new RecordSource(RecordSource::MINUTES, $m->meeting_id, "Minutes: {$m->meeting->title}, {$date}", $text);
        }

        return ['sources' => [...$documents, ...array_reverse($minutes)], 'left_out' => $leftOut];
    }

    /**
     * @return Builder<MeetingMinutes>
     */
    private function publishedMinutes(): Builder
    {
        return MeetingMinutes::query()
            ->where('status', MinutesStatus::Published)
            ->whereHas('meeting', fn (Builder $q) => $q->where('scheduled_at', '>=', CarbonImmutable::now()->subYear()));
    }

    private function minutesText(MeetingMinutes $minutes): string
    {
        $resolutions = array_values(array_filter($minutes->resolutions ?? [], fn (string $r): bool => trim($r) !== ''));

        if ($resolutions === []) {
            return trim($minutes->body);
        }

        $numbered = array_map(fn (int $i, string $r): string => ($i + 1).'. '.trim($r), array_keys($resolutions), $resolutions);

        return trim($minutes->body)."\n\nResolutions:\n".implode("\n", $numbered);
    }
}
