<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use RuntimeException;

/**
 * A prompt from resources/prompts/{name}.md (SPEC §20): a front matter with its `version`, then the text. The
 * version is stored with every answer, so a change of wording can be traced to what it changed.
 */
final readonly class Prompt
{
    public function __construct(public string $name, public int $version, public string $text) {}

    public static function load(string $name): self
    {
        $path = resource_path("prompts/{$name}.md");
        $raw = is_file($path) ? file_get_contents($path) : false;

        if ($raw === false || preg_match('/\A---\s*\nversion:\s*(\d+)\s*\n---\s*\n(.+)\z/s', $raw, $m) !== 1) {
            throw new RuntimeException("Prompt [{$name}] is missing or has no version.");
        }

        return new self($name, (int) $m[1], trim($m[2]));
    }
}
