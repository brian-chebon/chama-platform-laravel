<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Domain\Ai\Data\AiReply;
use App\Domain\Ai\Data\AskInput;
use App\Domain\Ai\Data\MinutesInput;
use App\Domain\Ai\Data\MinutesSummaryContent;
use App\Domain\Ai\Data\RecordsAnswer;

/**
 * Claude, behind an interface (SPEC §20, ADR 0014): `AnthropicModel` calls the API with the official PHP SDK;
 * `FakeModel` answers from the text itself for development, tests and the demo. Network and API errors are thrown,
 * so a queued job can retry them; a refusal or a cut-off answer is a reply, since retrying wouldn't change it.
 */
interface AiModel
{
    /**
     * @return AiReply<MinutesSummaryContent>
     */
    public function summariseMinutes(MinutesInput $input): AiReply;

    /**
     * Answers a member's question from the group's records, quoting them (SPEC §20a).
     *
     * @return AiReply<RecordsAnswer>
     */
    public function askRecords(AskInput $input): AiReply;
}
