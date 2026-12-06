<?php

declare(strict_types=1);

namespace App\Domain\Ai\Console;

use App\Domain\Ai\AiBatches;
use App\Domain\Ai\AiBudget;
use App\Domain\Ai\Data\AiReply;
use App\Domain\Ai\Data\BatchResult;
use App\Domain\Ai\Enums\AiFeature;
use App\Domain\Ai\Enums\AiOutcome;
use App\Domain\Ai\Enums\BatchStatus;
use App\Domain\Ai\Enums\SummaryStatus;
use App\Domain\Ai\Models\MemberNote;
use App\Domain\Ai\Prompt;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Notifications\Messages\MonthlyNoteReady;
use App\Domain\Notifications\Notifier;
use App\Models\AiBatch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Traits\Localizable;
use Throwable;

/**
 * Brings back the results of the Message Batches that have ended (ADR 0016). Each result is matched to its note by the
 * id it was sent with, never by order; the tokens are logged against the note's group, the note is kept, and the
 * member is told. A note the batch has no result for ends as failed. A batch still processing is left for the next
 * run (every ten minutes).
 */
#[Description('Collect the results of ended AI Message Batches (SPEC §20c)')]
#[Signature('ai:collect-batches')]
final class CollectBatchesCommand extends Command
{
    use Localizable;

    public function handle(AiBatches $batches, AiBudget $budget, CurrentGroup $current, Notifier $notifier): int
    {
        $collected = 0;

        foreach (AiBatch::query()->where('status', BatchStatus::Submitted)->oldest()->get() as $batch) {
            try {
                $results = $batches->monthlyNoteResults($batch->provider_id);
            } catch (Throwable $e) {
                // The provider unreachable for a moment: the next run asks again.
                report($e);

                continue;
            }

            if ($results === null) {
                continue;
            }

            // Problems are stored in English and translated when read (MemberNoteResource).
            $this->withLocale('en', function () use ($batch, $results, $budget, $current, $notifier, &$collected): void {
                $notes = MemberNote::query()->withoutGlobalScopes()->where('ai_batch_id', $batch->id)->where('status', SummaryStatus::Queued)->get();

                foreach ($notes->groupBy('group_id') as $groupId => $groupNotes) {
                    $group = Group::query()->find($groupId);

                    if (! $group instanceof Group) {
                        continue;
                    }

                    $current->run($group, function () use ($groupNotes, $results, $budget, $notifier, $group, &$collected): void {
                        foreach ($groupNotes as $note) {
                            $this->keep($note, $results[$note->id] ?? null, $budget, $notifier, $group);
                            $collected++;
                        }
                    });
                }
            });

            $batch->update(['status' => BatchStatus::Ended, 'ended_at' => Date::now()]);
        }

        $this->info("Collected {$collected} note(s).");

        return self::SUCCESS;
    }

    private function keep(MemberNote $note, ?BatchResult $result, AiBudget $budget, Notifier $notifier, Group $group): void
    {
        $note->loadMissing('member.user');
        $reply = $result?->reply;

        if ($reply instanceof AiReply) {
            $budget->record($note->member, AiFeature::MonthlySummary, $reply->usage);
            $note->model = $reply->usage->model;
            $note->prompt_version = Prompt::load('monthly-note')->version;
        }

        if ($reply?->outcome === AiOutcome::Answered && is_string($reply->content)) {
            $note->note = $reply->content;
            $note->status = SummaryStatus::Ready;
            $note->problem = null;
            $note->save();

            $notifier->send($note->member->user, new MonthlyNoteReady($group->id, $group->name, $note->month));

            return;
        }

        [$note->status, $note->problem] = $reply?->outcome === AiOutcome::Refused
            ? [SummaryStatus::Refused, __('The AI declined to write this note.')]
            : [SummaryStatus::Failed, __('The note could not be written this month.')];
        $note->save();
    }
}
