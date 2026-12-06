<?php

declare(strict_types=1);

namespace App\Domain\Ai\Drivers;

use App\Domain\Ai\AiModel;
use App\Domain\Ai\Data\AiReply;
use App\Domain\Ai\Data\AiUsageData;
use App\Domain\Ai\Data\MinutesInput;
use App\Domain\Ai\Data\MinutesSummaryContent;
use App\Domain\Ai\Enums\AiOutcome;
use Illuminate\Support\Str;

/**
 * Answers from the text itself, without calling anyone: development, tests and the public demo (AI_DRIVER=fake).
 * Lines that say something was agreed become decisions, lines that say someone will do something become action items,
 * and shillings become amounts. It doesn't translate, and says so. Tests can queue the replies they need.
 */
final class FakeModel implements AiModel
{
    /** @var list<AiReply<mixed>> */
    private array $script = [];

    /** @var list<MinutesInput> */
    public array $minutesAsked = [];

    /**
     * @param  AiReply<mixed>  $reply
     */
    public function queue(AiReply $reply): void
    {
        $this->script[] = $reply;
    }

    public function summariseMinutes(MinutesInput $input): AiReply
    {
        $this->minutesAsked[] = $input;

        if ($this->script !== []) {
            /** @var AiReply<MinutesSummaryContent> */
            return array_shift($this->script);
        }

        $lines = array_values(array_filter(array_map(
            fn (string $line): string => trim(ltrim(trim($line), '-*•')),
            preg_split('/\R/', $input->notes) ?: [],
        ), fn (string $line): bool => $line !== ''));

        $same = fn (string $text): array => ['en' => $text, 'sw' => $text];

        $decisions = array_values(array_map($same, array_filter($lines,
            fn (string $l): bool => preg_match('/\b(agreed|resolved|decided|approved|tumekubaliana|imeamuliwa)\b/iu', $l) === 1)));

        $actions = array_values(array_map(fn (string $l): array => [
            'task' => $same($l),
            'owner' => $this->owner($l, $input->members),
            'due' => preg_match('/\b\d{4}-\d{2}-\d{2}\b/', $l, $m) === 1 ? $m[0] : '',
        ], array_filter($lines, fn (string $l): bool => preg_match('/\b(will|to do|atafanya|watafanya)\b/iu', $l) === 1)));

        $amounts = [];
        foreach ($lines as $line) {
            if (preg_match_all('/\b(?:KES|KSh|Ksh)\.?\s*([\d,]+(?:\.\d+)?)/u', $line, $found) > 0) {
                foreach ($found[1] as $number) {
                    $amounts[] = ['amount_kes' => (float) str_replace(',', '', $number), 'about' => $same($line)];
                }
            }
        }

        $content = new MinutesSummaryContent(
            summary: [
                'en' => "Demo summary, made without AI: {$input->meetingTitle} on {$input->meetingDate}, with "
                    .count($decisions).' decisions and '.count($actions).' action items found in the notes.',
                'sw' => "Muhtasari wa majaribio, bila AI: {$input->meetingTitle} tarehe {$input->meetingDate}, maamuzi "
                    .count($decisions).' na kazi '.count($actions).' zimepatikana kwenye maelezo.',
            ],
            decisions: array_slice($decisions, 0, MinutesSummaryContent::MAX_ITEMS),
            actionItems: array_slice($actions, 0, MinutesSummaryContent::MAX_ITEMS),
            amounts: array_slice($amounts, 0, MinutesSummaryContent::MAX_ITEMS),
        );

        return new AiReply(AiOutcome::Answered, $content, new AiUsageData(
            model: 'fake',
            inputTokens: (int) ceil(mb_strlen($input->notes) / 4) + 600,
            outputTokens: 300,
            stopReason: 'end_turn',
            requestId: 'fake_'.Str::ulid(),
        ));
    }

    /**
     * @param  list<string>  $members
     */
    private function owner(string $line, array $members): string
    {
        foreach ($members as $name) {
            if ($name !== '' && mb_stripos($line, $name) !== false) {
                return $name;
            }
        }

        return preg_match('/\b(treasurer|secretary|chairperson|chair)\b/i', $line, $m) === 1 ? ucfirst(strtolower($m[1])) : '';
    }
}
