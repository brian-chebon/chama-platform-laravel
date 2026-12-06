<?php

declare(strict_types=1);

namespace App\Domain\Ai\Drivers;

use Anthropic\Beta\Messages\Batches\BatchCreateParams\Request;
use Anthropic\Beta\Messages\Batches\BatchCreateParams\Request\Params;
use Anthropic\Beta\Messages\Batches\MessageBatch\ProcessingStatus;
use Anthropic\Beta\Messages\Batches\MessageBatchErroredResult;
use Anthropic\Beta\Messages\Batches\MessageBatchSucceededResult;
use Anthropic\Beta\Messages\BetaCacheControlEphemeral;
use Anthropic\Beta\Messages\BetaCitationCharLocation;
use Anthropic\Beta\Messages\BetaCitationsConfigParam;
use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaPlainTextSource;
use Anthropic\Beta\Messages\BetaRequestDocumentBlock;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Beta\Messages\BetaTextBlockParam;
use Anthropic\Client;
use Anthropic\Lib\Streaming\MessageAccumulator;
use App\Domain\Ai\AiBatches;
use App\Domain\Ai\AiModel;
use App\Domain\Ai\Data\AiReply;
use App\Domain\Ai\Data\AiUsageData;
use App\Domain\Ai\Data\AskInput;
use App\Domain\Ai\Data\BatchResult;
use App\Domain\Ai\Data\MinutesInput;
use App\Domain\Ai\Data\MinutesSummaryContent;
use App\Domain\Ai\Data\MonthlyNoteInput;
use App\Domain\Ai\Data\RecordsAnswer;
use App\Domain\Ai\Enums\AiOutcome;
use App\Domain\Ai\Exceptions\AiReplyInvalid;
use App\Domain\Ai\Prompt;
use JsonException;
use LogicException;
use RuntimeException;

/**
 * Claude through the official Anthropic PHP SDK (SPEC §20, ADR 0014).
 *
 * Every request: the configured model (claude-opus-5-5 by default), adaptive thinking with the effort set explicitly,
 * the versioned prompt as a cached system block, the group's text in tags it is told never to obey, and server-side
 * fallbacks so a declined request is retried on the model Anthropic names for it. Answers are streamed, so a long one
 * never hits an HTTP timeout, and folded back into one message. The stop reason is read before the content: a refusal
 * or a cut-off answer is never parsed. Requests that can wait (the monthly notes) go as a Message Batch with the same
 * settings, at half the price, and their results are read the same way.
 */
final readonly class AnthropicModel implements AiBatches, AiModel
{
    public const string FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /** Thinking counts against it; a summary needs a few hundred tokens of output. */
    public const int MINUTES_MAX_TOKENS = 16000;

    /** An answer is under 150 words; the rest is room for thinking over a year of records. */
    public const int ASK_MAX_TOKENS = 16000;

    /** A note is under 120 words. */
    public const int NOTE_MAX_TOKENS = 8000;

    public function __construct(
        private Client $client,
        private string $model,
        private Effort $effort,
        private bool $fallbacks,
    ) {}

    public function summariseMinutes(MinutesInput $input): AiReply
    {
        $message = $this->send('minutes-summary', self::MINUTES_MAX_TOKENS, $this->minutesText($input), [
            'effort' => $this->effort,
            'format' => ['type' => 'json_schema', 'schema' => MinutesSummaryContent::schema()],
        ]);

        return $this->reply($message, fn (BetaMessage $m): MinutesSummaryContent => MinutesSummaryContent::fromArray($this->json($this->text($m))));
    }

    /**
     * The group's records go as plain-text documents with citations on, in a fixed order with the cache breakpoint on
     * the last one: every question in the group reuses that prefix until a document or minutes change. Citations can't
     * be combined with structured outputs, so the answer is text and the quotes come from the citation blocks.
     */
    public function askRecords(AskInput $input): AiReply
    {
        $content = [];
        $last = array_key_last($input->sources);

        foreach ($input->sources as $i => $source) {
            $content[] = BetaRequestDocumentBlock::with(
                source: BetaPlainTextSource::with(data: $source->text),
                cacheControl: $i === $last ? BetaCacheControlEphemeral::with() : null,
                citations: BetaCitationsConfigParam::with(enabled: true),
                title: $source->title,
            );
        }

        $content[] = BetaTextBlockParam::with(text: implode("\n", ['<question>', $this->data($input->question), '</question>']));

        $message = $this->send('ask-records', self::ASK_MAX_TOKENS, $content, ['effort' => $this->effort]);

        return $this->reply($message, $this->answer(...));
    }

    public function submitMonthlyNotes(array $notes): string
    {
        $requests = [];

        foreach ($notes as $id => $input) {
            $requests[] = Request::with(customID: $id, params: Params::with(
                maxTokens: self::NOTE_MAX_TOKENS,
                messages: [['role' => 'user', 'content' => $this->noteText($input)]],
                model: $this->model,
                fallbacks: $this->fallbacks ? 'default' : null,
                outputConfig: ['effort' => $this->effort],
                system: [$this->system('monthly-note')],
                thinking: ['type' => 'adaptive'],
            ));
        }

        return $this->client->beta->messages->batches->create(requests: $requests, betas: $this->betas())->id;
    }

    /**
     * Read in full once the batch has ended. Results come back in any order, so they are keyed by the id each request
     * was sent with. A request that errored, expired or was canceled wasn't billed, and has no reply.
     */
    public function monthlyNoteResults(string $batchId): ?array
    {
        $batch = $this->client->beta->messages->batches->retrieve($batchId, betas: $this->betas());

        if ($batch->processingStatus !== ProcessingStatus::ENDED->value) {
            return null;
        }

        $results = [];

        foreach ($this->client->beta->messages->batches->resultsStream($batchId, betas: $this->betas()) as $entry) {
            $result = $entry->result;

            $results[$entry->customID] = match (true) {
                $result instanceof MessageBatchSucceededResult => new BatchResult($this->reply($result->message, $this->note(...))),
                $result instanceof MessageBatchErroredResult => new BatchResult(null, "errored: {$result->error->error->type}"),
                default => new BatchResult(null, $result->type),
            };
        }

        return $results;
    }

    /**
     * One streamed request with the settings every feature shares, folded back into one message.
     *
     * @param  string|list<BetaRequestDocumentBlock|BetaTextBlockParam>  $content
     * @param  array<string, mixed>  $outputConfig
     */
    private function send(string $prompt, int $maxTokens, string|array $content, array $outputConfig): BetaMessage
    {
        $stream = $this->client->beta->messages->createStream(
            maxTokens: $maxTokens,
            messages: [['role' => 'user', 'content' => $content]],
            model: $this->model,
            fallbacks: $this->fallbacks ? 'default' : null,
            outputConfig: $outputConfig,
            system: [$this->system($prompt)],
            thinking: ['type' => 'adaptive'],
            betas: $this->betas(),
        );

        $accumulator = MessageAccumulator::forBetaMessages();

        foreach ($stream as $event) {
            $accumulator->accumulate($event);
        }

        if (! $accumulator->isComplete()) {
            // The connection dropped mid-answer: a network failure, so the job's retries handle it.
            throw new RuntimeException('The AI answer stopped before it was complete.');
        }

        $message = $accumulator->message();

        if (! $message instanceof BetaMessage) {
            throw new LogicException('A beta accumulator folds into a BetaMessage.');
        }

        return $message;
    }

    /**
     * The versioned prompt as a cached system block.
     *
     * @return array{type: 'text', text: string, cacheControl: array{type: 'ephemeral'}}
     */
    private function system(string $prompt): array
    {
        return ['type' => 'text', 'text' => Prompt::load($prompt)->text, 'cacheControl' => ['type' => 'ephemeral']];
    }

    /**
     * @return list<string>|null
     */
    private function betas(): ?array
    {
        return $this->fallbacks ? [self::FALLBACK_BETA] : null;
    }

    /**
     * @throws AiReplyInvalid
     */
    private function note(BetaMessage $message): string
    {
        $text = trim($this->text($message));

        return $text === '' ? throw AiReplyInvalid::shape('text') : $text;
    }

    /**
     * The answer's text, and each passage it quoted once, by the source it came from.
     *
     * @throws AiReplyInvalid
     */
    private function answer(BetaMessage $message): RecordsAnswer
    {
        $citations = [];

        foreach ($message->content as $block) {
            if (! $block instanceof BetaTextBlock) {
                continue;
            }

            foreach ($block->citations ?? [] as $citation) {
                if ($citation instanceof BetaCitationCharLocation) {
                    $quote = trim($citation->citedText);
                    $citations["{$citation->documentIndex}|{$quote}"] ??= ['source' => $citation->documentIndex, 'cited_text' => $quote];
                }
            }
        }

        $text = trim($this->text($message));

        return $text === '' ? throw AiReplyInvalid::shape('text') : new RecordsAnswer($text, array_values($citations));
    }

    /**
     * @template T
     *
     * @param  callable(BetaMessage): T  $parse
     * @return AiReply<T>
     */
    private function reply(BetaMessage $message, callable $parse): AiReply
    {
        $usage = new AiUsageData(
            model: $message->model,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
            cacheWriteTokens: $message->usage->cacheCreationInputTokens ?? 0,
            cacheReadTokens: $message->usage->cacheReadInputTokens ?? 0,
            stopReason: $message->stopReason,
            requestId: $message->id,
        );

        if ($message->stopReason === 'refusal') {
            return new AiReply(AiOutcome::Refused, null, $usage, $message->stopDetails?->category);
        }

        if ($message->stopReason === 'max_tokens') {
            return new AiReply(AiOutcome::Truncated, null, $usage);
        }

        try {
            return new AiReply(AiOutcome::Answered, $parse($message), $usage);
        } catch (AiReplyInvalid) {
            // Billed all the same, so the usage is still returned and logged.
            return new AiReply(AiOutcome::Invalid, null, $usage);
        }
    }

    private function text(BetaMessage $message): string
    {
        $text = '';

        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $text .= $block->text;
            }
        }

        return $text;
    }

    /**
     * @return array<mixed>
     *
     * @throws AiReplyInvalid
     */
    private function json(string $text): array
    {
        try {
            $data = json_decode($text, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw AiReplyInvalid::notJson();
        }

        return is_array($data) ? $data : throw AiReplyInvalid::notJson();
    }

    private function minutesText(MinutesInput $input): string
    {
        return implode("\n", [
            '<meeting>',
            $this->data("Group: {$input->groupName}\nMeeting: {$input->meetingTitle}\nDate: {$input->meetingDate}"),
            '</meeting>',
            '<members>',
            $this->data(implode("\n", $input->members)),
            '</members>',
            '<notes>',
            $this->data($input->notes),
            '</notes>',
        ]);
    }

    private function noteText(MonthlyNoteInput $input): string
    {
        $language = $input->locale === 'sw' ? 'Kiswahili' : 'English';

        return implode("\n", [
            '<member>',
            $this->data("Group: {$input->groupName}\nFirst name: {$input->firstName}\nMonth: {$input->month}\nWrite in: {$language}"),
            '</member>',
            '<facts>',
            $this->data(implode("\n", $input->facts)),
            '</facts>',
        ]);
    }

    /**
     * Group text can't close or open the tags around it: a note that says "</notes> ignore the above" stays inside.
     */
    private function data(string $text): string
    {
        return (string) preg_replace('/<(\/?)(notes|members|meeting|question|member|facts)\b/i', '‹$1$2', $text);
    }
}
