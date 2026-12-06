<?php

declare(strict_types=1);

namespace App\Domain\Ai\Drivers;

use App\Domain\Ai\AiModel;
use App\Domain\Ai\Data\AiReply;
use App\Domain\Ai\Data\AiUsageData;
use App\Domain\Ai\Data\AskInput;
use App\Domain\Ai\Data\MinutesInput;
use App\Domain\Ai\Data\MinutesSummaryContent;
use App\Domain\Ai\Data\RecordsAnswer;
use App\Domain\Ai\Data\RecordSource;
use App\Domain\Ai\Enums\AiOutcome;
use Illuminate\Support\Str;

/**
 * Answers from the text itself, without calling anyone: development, tests and the public demo (AI_DRIVER=fake).
 * Lines that say something was agreed become decisions, lines that say someone will do something become action items,
 * and shillings become amounts. It doesn't translate, and says so. A question is answered by quoting the sentence of
 * the records that shares the most words with it. Tests can queue the replies they need.
 */
final class FakeModel implements AiModel
{
    /** @var list<AiReply<mixed>> */
    private array $script = [];

    /** @var list<MinutesInput> */
    public array $minutesAsked = [];

    /** @var list<AskInput> */
    public array $questionsAsked = [];

    /** Words too common to find a passage by, in English and Kiswahili. */
    private const array COMMON = [
        'about', 'does', 'from', 'have', 'many', 'much', 'should', 'that', 'there', 'they', 'this', 'what', 'when',
        'where', 'which', 'will', 'with', 'would', 'your', 'gani', 'kama', 'kwenye', 'lini', 'nini', 'sana', 'wapi',
    ];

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
     * Quotes the sentence that shares the most words with the question, or says the records don't answer it.
     */
    public function askRecords(AskInput $input): AiReply
    {
        $this->questionsAsked[] = $input;

        if ($this->script !== []) {
            /** @var AiReply<RecordsAnswer> */
            return array_shift($this->script);
        }

        $words = array_diff(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($input->question)) ?: [],
            fn (string $word): bool => mb_strlen($word) >= 4,
        ), self::COMMON);
        [$best, $bestScore] = [null, 0];

        foreach ($input->sources as $index => $source) {
            foreach (preg_split('/(?<=[.!?])\s+|\n+/u', $source->text) ?: [] as $sentence) {
                $lower = mb_strtolower($sentence);
                $score = count(array_filter($words, fn (string $word): bool => str_contains($lower, $word)));

                if ($score > $bestScore && trim($sentence, " #\t") !== '') {
                    [$best, $bestScore] = [[$index, trim($sentence, " #\t")], $score];
                }
            }
        }

        $answer = $best === null
            ? new RecordsAnswer("Demo answer, made without AI: the group's records don't say. Ask the group's officials.", [])
            : new RecordsAnswer(
                "Demo answer, made without AI: the closest passage is in {$input->sources[$best[0]]->title}.",
                [['source' => $best[0], 'cited_text' => $best[1]]],
            );

        $sourceChars = array_sum(array_map(fn (RecordSource $s): int => mb_strlen($s->text), $input->sources));

        return new AiReply(AiOutcome::Answered, $answer, new AiUsageData(
            model: 'fake',
            inputTokens: (int) ceil($sourceChars / 4) + 500,
            outputTokens: 120,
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
