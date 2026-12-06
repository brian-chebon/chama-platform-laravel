<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Domain\Ai\Data\AiUsageData;
use App\Domain\Ai\Enums\AiFeature;
use App\Domain\Ai\Exceptions\AiRefused;
use App\Domain\Ai\Models\AiUsage;
use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Models\Membership;
use App\Features\Ai;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;

/**
 * Whether a group may send a Claude request, and the log of what each one used (SPEC §20): the `ai` flag, then a
 * monthly token cap per group counted in the group's own calendar month. The cap is checked before a request is
 * queued and again before it is sent, so a burst of requests can overshoot by at most the ones already in flight.
 */
final readonly class AiBudget
{
    public function enabled(Group $group): bool
    {
        return Feature::for($group)->active(Ai::class);
    }

    public function cap(): int
    {
        return max(0, config()->integer('ai.monthly_token_cap'));
    }

    public function usedThisMonth(Group $group): int
    {
        $since = CarbonImmutable::now($group->timezone)->startOfMonth()->utc();

        $used = AiUsage::query()
            ->withoutGlobalScopes()
            ->where('group_id', $group->getKey())
            ->where('created_at', '>=', $since)
            ->selectRaw('coalesce(sum(input_tokens + output_tokens + cache_write_tokens), 0) as used')
            ->value('used');

        return is_numeric($used) ? (int) $used : 0;
    }

    public function remaining(Group $group): int
    {
        return max(0, $this->cap() - $this->usedThisMonth($group));
    }

    /**
     * @throws AiRefused
     */
    public function mustAllow(Group $group): void
    {
        if (! $this->enabled($group)) {
            throw AiRefused::notEnabled();
        }

        if ($this->remaining($group) <= 0) {
            throw AiRefused::capReached();
        }
    }

    public function record(?Membership $by, AiFeature $feature, AiUsageData $usage): AiUsage
    {
        // Inside the group's tenancy (the job runs there), which sets and checks group_id.
        return AiUsage::query()->create([
            'membership_id' => $by?->getKey(),
            'feature' => $feature,
            'model' => $usage->model,
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'cache_write_tokens' => $usage->cacheWriteTokens,
            'cache_read_tokens' => $usage->cacheReadTokens,
            'stop_reason' => $usage->stopReason,
            'request_id' => $usage->requestId,
        ]);
    }
}
