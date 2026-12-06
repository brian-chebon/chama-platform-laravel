<?php

declare(strict_types=1);

namespace App\Domain\Ai\Console;

use App\Domain\Ai\AiBatches;
use App\Domain\Ai\AiBudget;
use App\Domain\Ai\Data\MonthlyNoteInput;
use App\Domain\Ai\Enums\AiFeature;
use App\Domain\Ai\Enums\BatchStatus;
use App\Domain\Ai\Enums\SummaryStatus;
use App\Domain\Ai\MemberMonthFacts;
use App\Domain\Ai\Models\MemberNote;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Models\AiBatch;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes each member's note on last month (SPEC §20c, ADR 0016). For every group with AI on and allowance left, it
 * works out each active member's figures from the books and keeps them as a queued note; then it sends every note not
 * yet sent through the Message Batches API, up to [PER_BATCH] to a batch. Run again for the same month, it skips the
 * notes already made and sends any left waiting by a failed send. `ai:collect-batches` brings the results back.
 */
#[Description('Write each member\'s plain-language note on last month with the AI, as a Message Batch (SPEC §20c)')]
#[Signature('ai:monthly-notes {--month= : The month (Y-m); defaults to last month in each group\'s timezone}')]
final class MonthlyNotesCommand extends Command
{
    public const int PER_BATCH = 1000;

    public function handle(AiBudget $budget, AiBatches $batches, MemberMonthFacts $facts, CurrentGroup $current): int
    {
        $option = $this->option('month');

        if ($option !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $option) !== 1) {
            $this->error('--month must be a month like 2026-11.');

            return self::FAILURE;
        }

        $made = 0;
        $months = [];

        foreach (Group::query()->cursor() as $group) {
            if (! $budget->enabled($group) || $budget->remaining($group) <= 0) {
                continue;
            }

            $start = $option !== null
                ? CarbonImmutable::createFromFormat('!Y-m', (string) $option, $group->timezone)
                : CarbonImmutable::now($group->timezone)->startOfMonth()->subMonthNoOverflow();

            if (! $start instanceof CarbonImmutable) {
                continue;
            }

            $months[$start->format('Y-m')] = true;
            $made += $current->run($group, fn (): int => $this->prepare($facts, $start));
        }

        $sent = 0;

        foreach (array_keys($months) as $month) {
            $sent += $this->send($batches, $month);
        }

        $this->info("Made {$made} note(s); sent {$sent} to be written.");

        return self::SUCCESS;
    }

    /**
     * A queued note, with its figures, for each active member who joined by the end of the month and has none yet.
     */
    private function prepare(MemberMonthFacts $facts, CarbonImmutable $start): int
    {
        $month = $start->format('Y-m');
        $made = 0;

        $members = Membership::query()
            ->with('user')
            ->active()
            ->whereDate('joined_at', '<=', $start->endOfMonth()->toDateString())
            ->whereNotIn('id', MemberNote::query()->where('month', $month)->select('membership_id'))
            ->get();

        foreach ($members as $member) {
            MemberNote::query()->create([
                'membership_id' => $member->getKey(),
                'month' => $month,
                'locale' => $member->user->preferredLocale(),
                'status' => SummaryStatus::Queued,
                'facts' => $facts->for($member, $start),
            ]);
            $made++;
        }

        return $made;
    }

    /**
     * Every queued note of the month not yet in a batch, in batches of [PER_BATCH]. A batch that can't be sent leaves
     * its notes waiting for the next run.
     */
    private function send(AiBatches $batches, string $month): int
    {
        $sent = 0;

        MemberNote::query()
            ->withoutGlobalScopes()
            ->with(['member' => fn ($q) => $q->withoutGlobalScopes()->with('user'), 'group'])
            ->where('month', $month)
            ->where('status', SummaryStatus::Queued)
            ->whereNull('ai_batch_id')
            ->chunkById(self::PER_BATCH, function ($notes) use ($batches, $month, &$sent): void {
                $inputs = [];

                foreach ($notes as $note) {
                    $inputs[$note->id] = new MonthlyNoteInput(
                        $note->group->name,
                        Str::before(trim($note->member->user->name), ' '),
                        CarbonImmutable::createFromFormat('!Y-m', $month)?->format('F Y') ?? $month,
                        $note->locale,
                        $note->facts,
                    );
                }

                try {
                    $providerId = $batches->submitMonthlyNotes($inputs);
                } catch (Throwable $e) {
                    report($e);
                    $this->error("A batch of {$notes->count()} note(s) couldn't be sent; run the command again to retry.");

                    return;
                }

                $batch = AiBatch::query()->create([
                    'feature' => AiFeature::MonthlySummary,
                    'provider_id' => $providerId,
                    'status' => BatchStatus::Submitted,
                    'requests' => count($inputs),
                ]);

                MemberNote::query()->withoutGlobalScopes()->whereKey(array_keys($inputs))->update(['ai_batch_id' => $batch->id]);
                $sent += count($inputs);
            });

        return $sent;
    }
}
