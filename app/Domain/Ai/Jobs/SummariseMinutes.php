<?php

declare(strict_types=1);

namespace App\Domain\Ai\Jobs;

use App\Domain\Ai\AiBudget;
use App\Domain\Ai\AiModel;
use App\Domain\Ai\Data\MinutesInput;
use App\Domain\Ai\Data\MinutesSummaryContent;
use App\Domain\Ai\Enums\AiFeature;
use App\Domain\Ai\Enums\AiOutcome;
use App\Domain\Ai\Enums\SummaryStatus;
use App\Domain\Ai\Events\MinutesSummaryReady;
use App\Domain\Ai\Exceptions\AiRefused;
use App\Domain\Ai\Models\MinutesSummary;
use App\Domain\Ai\Prompt;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Meetings\Models\MeetingMinutes;
use App\Domain\Notifications\Notifier;
use App\Domain\Shared\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Traits\Localizable;
use Throwable;

/**
 * Makes one minutes summary (SPEC §20b): checks the group may still spend, asks Claude, logs the tokens whatever the
 * outcome, and tells the official who asked. Network and API errors are retried; a refusal or an unusable answer is
 * final, since asking again wouldn't change it.
 */
#[Queue(QueueName::Ai)]
#[Tries(3)]
#[Backoff([30, 120])]
final class SummariseMinutes implements ShouldQueue
{
    use Localizable;
    use Queueable;

    public function __construct(public readonly string $summaryId, public readonly string $groupId) {}

    public function handle(AiModel $model, AiBudget $budget, CurrentGroup $current, Notifier $notifier): void
    {
        $group = Group::query()->find($this->groupId);

        if (! $group instanceof Group) {
            return;
        }

        // The problem texts are stored in English and translated when read (MinutesSummaryResource), whoever's request
        // ran the job.
        $this->withLocale('en', fn () => $current->run($group, function () use ($group, $model, $budget, $notifier): void {
            $summary = MinutesSummary::query()->with(['meeting', 'requester'])->find($this->summaryId);

            if (! $summary instanceof MinutesSummary || $summary->status !== SummaryStatus::Queued) {
                return;
            }

            $notes = MeetingMinutes::query()->where('meeting_id', $summary->meeting_id)->value('body');

            if (! is_string($notes) || trim($notes) === '') {
                $this->finish($summary, $notifier, SummaryStatus::Failed, __('The meeting notes were removed before the summary was made.'));

                return;
            }

            try {
                $budget->mustAllow($group);
            } catch (AiRefused $e) {
                $this->finish($summary, $notifier, SummaryStatus::Failed, $e->getMessage());

                return;
            }

            $meeting = $summary->meeting;
            $reply = $model->summariseMinutes(new MinutesInput(
                groupName: $group->name,
                meetingTitle: $meeting->title,
                meetingDate: $meeting->scheduled_at->setTimezone($group->timezone)->toDateString(),
                members: $this->memberNames(),
                notes: trim($notes),
            ));

            $budget->record($summary->requester, AiFeature::MinutesSummary, $reply->usage);

            $summary->fill([
                // Made from the notes as they are now, which may have changed since the request.
                'source_hash' => MinutesSummary::hashOf($notes),
                'prompt_version' => Prompt::load('minutes-summary')->version,
                'model' => $reply->usage->model,
            ]);

            if ($reply->outcome === AiOutcome::Answered && $reply->content instanceof MinutesSummaryContent) {
                $summary->content = $reply->content->toArray();
                $this->finish($summary, $notifier, SummaryStatus::Ready);

                return;
            }

            $this->finish($summary, $notifier, ...match ($reply->outcome) {
                AiOutcome::Refused => [SummaryStatus::Refused, __('The AI declined to summarise these notes. Write the minutes by hand.')],
                default => [SummaryStatus::Failed, __('The summary could not be finished. Try again, or write the minutes by hand.')],
            });
        }));
    }

    /**
     * Retries are used up (the AI service unreachable or failing): the official is told, and may ask again.
     */
    public function failed(?Throwable $e): void
    {
        $group = Group::query()->find($this->groupId);

        if (! $group instanceof Group) {
            return;
        }

        $this->withLocale('en', fn () => resolve(CurrentGroup::class)->run($group, function (): void {
            $summary = MinutesSummary::query()->find($this->summaryId);

            if ($summary instanceof MinutesSummary && $summary->status === SummaryStatus::Queued) {
                $this->finish($summary, resolve(Notifier::class), SummaryStatus::Failed, __("Couldn't reach the AI service. Try again later."));
            }
        }));
    }

    private function finish(MinutesSummary $summary, Notifier $notifier, SummaryStatus $status, ?string $problem = null): void
    {
        $summary->status = $status;
        $summary->problem = $problem;
        $summary->save();

        $userId = $summary->requester?->user_id;

        if ($userId !== null) {
            $notifier->live(new MinutesSummaryReady($summary, (string) $userId));
        }
    }

    /**
     * @return list<string>
     */
    private function memberNames(): array
    {
        return array_values(Membership::query()
            ->where('status', MembershipStatus::Active)
            ->with('user:id,name')
            ->get()
            ->map(fn (Membership $m): string => (string) $m->user->name)
            ->filter(fn (string $name): bool => $name !== '')
            ->all());
    }
}
