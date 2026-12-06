<?php

declare(strict_types=1);

namespace App\Domain\Ai\Actions;

use App\Domain\Ai\AiBudget;
use App\Domain\Ai\Enums\SummaryStatus;
use App\Domain\Ai\Exceptions\AiRefused;
use App\Domain\Ai\Jobs\SummariseMinutes;
use App\Domain\Ai\Models\MinutesSummary;
use App\Domain\Groups\Models\Membership;
use App\Domain\Meetings\Exceptions\MeetingRefused;
use App\Domain\Meetings\MeetingPermissions;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingMinutes;
use Illuminate\Support\Facades\DB;

/**
 * An official asks for an AI summary of the meeting's notes (SPEC §20b). It is made in the background; asking again
 * about the same notes returns the summary already made or on its way, so a double tap is never billed twice.
 */
final readonly class RequestMinutesSummary
{
    public function __construct(private AiBudget $budget) {}

    /**
     * @throws AiRefused
     * @throws MeetingRefused
     */
    public function handle(Meeting $meeting, Membership $by): MinutesSummary
    {
        MeetingPermissions::mustRun($by);

        $minutes = MeetingMinutes::query()->where('meeting_id', $meeting->getKey())->first();

        if (! $minutes instanceof MeetingMinutes || trim($minutes->body) === '') {
            throw AiRefused::noMinutes();
        }

        if ($minutes->isPublished()) {
            throw AiRefused::minutesPublished();
        }

        $hash = MinutesSummary::hashOf($minutes->body);
        $existing = MinutesSummary::query()->where('meeting_id', $meeting->getKey())->first();

        if ($existing instanceof MinutesSummary && $existing->source_hash === $hash
            && in_array($existing->status, [SummaryStatus::Queued, SummaryStatus::Ready], true)) {
            return $existing;
        }

        $this->budget->mustAllow($meeting->group);

        return DB::transaction(function () use ($meeting, $by, $hash): MinutesSummary {
            $summary = MinutesSummary::query()->updateOrCreate(['meeting_id' => $meeting->getKey()], [
                'requested_by' => $by->getKey(),
                'status' => SummaryStatus::Queued,
                'source_hash' => $hash,
                'prompt_version' => null,
                'model' => null,
                'content' => null,
                'problem' => null,
            ]);

            dispatch(new SummariseMinutes($summary->getKey(), $meeting->group_id))->afterCommit();

            return $summary;
        });
    }
}
