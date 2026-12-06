<?php

declare(strict_types=1);

namespace App\Domain\Ai\Jobs;

use App\Domain\Ai\AiBudget;
use App\Domain\Ai\AiModel;
use App\Domain\Ai\Data\AskInput;
use App\Domain\Ai\Data\RecordsAnswer;
use App\Domain\Ai\Data\RecordSource;
use App\Domain\Ai\Enums\AiFeature;
use App\Domain\Ai\Enums\AiOutcome;
use App\Domain\Ai\Enums\SummaryStatus;
use App\Domain\Ai\Events\AiAnswerReady;
use App\Domain\Ai\Exceptions\AiRefused;
use App\Domain\Ai\Models\AiQuestion;
use App\Domain\Ai\Prompt;
use App\Domain\Ai\RecordSources;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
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
 * Answers one question from the group's records (SPEC §20a): checks the group may still spend, sends the records as
 * documents with citations on, logs the tokens whatever the outcome, keeps each quote with the record it came from,
 * and tells the member who asked. Network and API errors are retried; a refusal is final.
 */
#[Queue(QueueName::Ai)]
#[Tries(3)]
#[Backoff([30, 120])]
final class AnswerQuestion implements ShouldQueue
{
    use Localizable;
    use Queueable;

    public function __construct(public readonly string $questionId, public readonly string $groupId) {}

    public function handle(AiModel $model, AiBudget $budget, RecordSources $records, CurrentGroup $current, Notifier $notifier): void
    {
        $group = Group::query()->find($this->groupId);

        if (! $group instanceof Group) {
            return;
        }

        // Problems are stored in English and translated when read (AiQuestionResource).
        $this->withLocale('en', fn () => $current->run($group, function () use ($group, $model, $budget, $records, $notifier): void {
            $question = AiQuestion::query()->with('asker')->find($this->questionId);

            if (! $question instanceof AiQuestion || $question->status !== SummaryStatus::Queued) {
                return;
            }

            try {
                $budget->mustAllow($group);
            } catch (AiRefused $e) {
                $this->finish($question, $notifier, SummaryStatus::Failed, $e->getMessage());

                return;
            }

            ['sources' => $sources, 'left_out' => $leftOut] = $records->for($group);

            if ($sources === []) {
                $this->finish($question, $notifier, SummaryStatus::Failed, AiRefused::noRecords()->getMessage());

                return;
            }

            $reply = $model->askRecords(new AskInput($group->name, $question->question, $sources));
            $budget->record($question->asker, AiFeature::Ask, $reply->usage);

            $question->fill([
                'sources' => count($sources),
                'sources_left_out' => $leftOut,
                'prompt_version' => Prompt::load('ask-records')->version,
                'model' => $reply->usage->model,
            ]);

            if ($reply->outcome === AiOutcome::Answered && $reply->content instanceof RecordsAnswer) {
                $question->answer = $reply->content->text;
                $question->citations = $this->citations($reply->content, $sources);
                $this->finish($question, $notifier, SummaryStatus::Ready);

                return;
            }

            $this->finish($question, $notifier, ...match ($reply->outcome) {
                AiOutcome::Refused => [SummaryStatus::Refused, __('The AI declined to answer this question. Ask the group\'s officials.')],
                default => [SummaryStatus::Failed, __('The answer could not be finished. Try asking again, more simply.')],
            });
        }));
    }

    /**
     * Retries are used up (the AI service unreachable or failing): the member is told, and may ask again.
     */
    public function failed(?Throwable $e): void
    {
        $group = Group::query()->find($this->groupId);

        if (! $group instanceof Group) {
            return;
        }

        $this->withLocale('en', fn () => resolve(CurrentGroup::class)->run($group, function (): void {
            $question = AiQuestion::query()->find($this->questionId);

            if ($question instanceof AiQuestion && $question->status === SummaryStatus::Queued) {
                $this->finish($question, resolve(Notifier::class), SummaryStatus::Failed, __("Couldn't reach the AI service. Try again later."));
            }
        }));
    }

    /**
     * Each quote with the record it came from, copied in so it still reads after a new version. A quote pointing at a
     * record that wasn't sent is dropped.
     *
     * @param  list<RecordSource>  $sources
     * @return list<array{kind: string, id: string, title: string, cited_text: string}>
     */
    private function citations(RecordsAnswer $answer, array $sources): array
    {
        $citations = [];

        foreach ($answer->citations as ['source' => $index, 'cited_text' => $quote]) {
            $source = $sources[$index] ?? null;

            if ($source instanceof RecordSource && $quote !== '') {
                $citations[] = ['kind' => $source->kind, 'id' => $source->id, 'title' => $source->title, 'cited_text' => $quote];
            }
        }

        return $citations;
    }

    private function finish(AiQuestion $question, Notifier $notifier, SummaryStatus $status, ?string $problem = null): void
    {
        $question->status = $status;
        $question->problem = $problem;
        $question->save();

        $userId = $question->asker?->user_id;

        if ($userId !== null) {
            $notifier->live(new AiAnswerReady($question, (string) $userId));
        }
    }
}
