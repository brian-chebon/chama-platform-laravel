<?php

declare(strict_types=1);

namespace App\Domain\Ai\Actions;

use App\Domain\Ai\AiBudget;
use App\Domain\Ai\Enums\SummaryStatus;
use App\Domain\Ai\Exceptions\AiRefused;
use App\Domain\Ai\Jobs\AnswerQuestion;
use App\Domain\Ai\Models\AiQuestion;
use App\Domain\Ai\RecordSources;
use App\Domain\Groups\Models\Membership;
use Illuminate\Support\Facades\DB;

/**
 * A member asks the group's records a question (SPEC §20a). It is answered in the background from the documents and
 * the last year's published minutes; the answer quotes them.
 */
final readonly class AskTheRecords
{
    public function __construct(private AiBudget $budget, private RecordSources $sources) {}

    /**
     * @throws AiRefused
     */
    public function handle(Membership $by, string $question): AiQuestion
    {
        $this->budget->mustAllow($by->group);

        if (! $this->sources->any()) {
            throw AiRefused::noRecords();
        }

        return DB::transaction(function () use ($by, $question): AiQuestion {
            $asked = AiQuestion::query()->create([
                'membership_id' => $by->getKey(),
                'question' => $question,
                'status' => SummaryStatus::Queued,
            ]);

            dispatch(new AnswerQuestion($asked->getKey(), $by->group_id))->afterCommit();

            return $asked;
        });
    }
}
