<?php

declare(strict_types=1);

namespace App\Domain\Ai\Data;

use App\Domain\Ai\Exceptions\AiReplyInvalid;
use App\Domain\Shared\Money;

/**
 * A minutes summary (SPEC §20b): the gist, the decisions, the action items with their owners and the amounts
 * mentioned, each in English and Kiswahili. It is a suggestion: an official copies it into the minutes, edits it, and
 * the secretary reviews it before anyone else can read it.
 *
 * @phpstan-type Bilingual array{en: string, sw: string}
 * @phpstan-type ActionItem array{task: Bilingual, owner: string, due: string}
 * @phpstan-type Amount array{amount_kes: float|int, about: Bilingual}
 * @phpstan-type Shape array{summary: Bilingual, decisions: list<Bilingual>, action_items: list<ActionItem>, amounts: list<Amount>}
 */
final readonly class MinutesSummaryContent
{
    public const int MAX_ITEMS = 50;

    /**
     * @param  Bilingual  $summary
     * @param  list<Bilingual>  $decisions
     * @param  list<ActionItem>  $actionItems
     * @param  list<Amount>  $amounts
     */
    public function __construct(
        public array $summary,
        public array $decisions,
        public array $actionItems,
        public array $amounts,
    ) {}

    /**
     * The JSON schema Claude's answer must follow (structured outputs): every field required, nothing extra. Empty
     * strings stand for "none" (no owner, no date), which keeps the schema free of null unions.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $bilingual = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['en', 'sw'],
            'properties' => [
                'en' => ['type' => 'string', 'description' => 'In English.'],
                'sw' => ['type' => 'string', 'description' => 'In Kenyan Kiswahili.'],
            ],
        ];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['summary', 'decisions', 'action_items', 'amounts'],
            'properties' => [
                'summary' => $bilingual,
                'decisions' => ['type' => 'array', 'items' => $bilingual],
                'action_items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['task', 'owner', 'due'],
                        'properties' => [
                            'task' => $bilingual,
                            'owner' => ['type' => 'string', 'description' => 'A name from the member list, or an office such as "Treasurer"; empty if the notes name nobody.'],
                            'due' => ['type' => 'string', 'description' => 'YYYY-MM-DD if the notes give a date; empty otherwise.'],
                        ],
                    ],
                ],
                'amounts' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['amount_kes', 'about'],
                        'properties' => [
                            'amount_kes' => ['type' => 'number', 'description' => 'Kenyan shillings, as a number.'],
                            'about' => $bilingual,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Reads Claude's answer (or a stored summary) and checks it against the schema, since a stored or faked answer
     * did not pass through the API's check.
     *
     * @param  array<mixed>  $data
     *
     * @throws AiReplyInvalid
     */
    public static function fromArray(array $data): self
    {
        $summary = self::bilingual($data['summary'] ?? null);
        $decisions = array_map(self::bilingual(...), self::list($data['decisions'] ?? null));

        $actionItems = array_map(function (mixed $item): array {
            if (! is_array($item)) {
                throw AiReplyInvalid::shape('action_items');
            }

            $due = self::string($item['due'] ?? '');

            return [
                'task' => self::bilingual($item['task'] ?? null),
                'owner' => self::string($item['owner'] ?? ''),
                'due' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) === 1 ? $due : '',
            ];
        }, self::list($data['action_items'] ?? null));

        $amounts = array_map(function (mixed $item): array {
            if (! is_array($item) || ! is_int($item['amount_kes'] ?? null) && ! is_float($item['amount_kes'] ?? null)) {
                throw AiReplyInvalid::shape('amounts');
            }

            return ['amount_kes' => $item['amount_kes'], 'about' => self::bilingual($item['about'] ?? null)];
        }, self::list($data['amounts'] ?? null));

        return new self($summary, $decisions, $actionItems, $amounts);
    }

    /**
     * @return Shape
     */
    public function toArray(): array
    {
        return [
            'summary' => $this->summary,
            'decisions' => $this->decisions,
            'action_items' => $this->actionItems,
            'amounts' => $this->amounts,
        ];
    }

    /**
     * The summary written as minutes, for the official to copy into the editor: English first, then Kiswahili, and
     * the decisions as resolutions.
     *
     * @return array{body: string, resolutions: list<string>}
     */
    public function asMinutes(): array
    {
        $body = [];

        foreach (['en' => ['Decisions', 'Action items', 'Amounts mentioned', 'by'], 'sw' => ['Maamuzi', 'Kazi za kufanya', 'Kiasi kilichotajwa', 'kufikia']] as $language => [$decided, $todo, $money, $by]) {
            $section = [$this->summary[$language]];

            if ($this->decisions !== []) {
                $section[] = "\n{$decided}:\n".implode("\n", array_map(fn (array $d): string => '- '.$d[$language], $this->decisions));
            }

            if ($this->actionItems !== []) {
                $section[] = "\n{$todo}:\n".implode("\n", array_map(function (array $item) use ($language, $by): string {
                    $who = array_filter([$item['owner'], $item['due'] === '' ? '' : "{$by} {$item['due']}"], fn (string $s): bool => $s !== '');

                    return '- '.$item['task'][$language].($who === [] ? '' : ' ('.implode(', ', $who).')');
                }, $this->actionItems));
            }

            if ($this->amounts !== []) {
                $section[] = "\n{$money}:\n".implode("\n", array_map(
                    fn (array $a): string => '- '.Money::ofMinor((int) round($a['amount_kes'] * 100))->format().': '.$a['about'][$language],
                    $this->amounts,
                ));
            }

            $body[] = implode("\n", $section);
        }

        return [
            'body' => implode("\n\n---\n\n", $body),
            'resolutions' => array_map(
                fn (array $d): string => $d['en'] === $d['sw'] ? $d['en'] : "{$d['en']} ({$d['sw']})",
                $this->decisions,
            ),
        ];
    }

    /**
     * @return array{en: string, sw: string}
     *
     * @throws AiReplyInvalid
     */
    private static function bilingual(mixed $value): array
    {
        if (! is_array($value) || ! is_string($value['en'] ?? null) || ! is_string($value['sw'] ?? null)) {
            throw AiReplyInvalid::shape('en/sw text');
        }

        return ['en' => trim($value['en']), 'sw' => trim($value['sw'])];
    }

    /**
     * @return list<mixed>
     *
     * @throws AiReplyInvalid
     */
    private static function list(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw AiReplyInvalid::shape('list');
        }

        return array_slice($value, 0, self::MAX_ITEMS);
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
