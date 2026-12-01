<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// The web app's Kiswahili (SPEC §16): every English string a page passes to t() needs an entry in lang/sw.json, with
// the same :placeholders. The translations want a native speaker's check before launch.

/**
 * @return array<string, string>
 */
function swahiliStrings(): array
{
    /** @var array<string, string> */
    return json_decode((string) file_get_contents(dirname(__DIR__, 3).'/lang/sw.json'), true, flags: JSON_THROW_ON_ERROR);
}

it('translates every literal string the pages pass to t()', function (): void {
    $missing = [];
    $found = 0;
    $sw = swahiliStrings();

    foreach (Finder::create()->files()->in(dirname(__DIR__, 3).'/resources/js')->name('*.tsx')->notName('*.test.tsx') as $file) {
        preg_match_all('/\bt\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/', $file->getContents(), $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $key = stripcslashes($match[1] !== '' ? $match[1] : ($match[2] ?? ''));

            $found++;

            if ($key !== '' && ! array_key_exists($key, $sw)) {
                $missing[] = "{$file->getRelativePathname()}: {$key}";
            }
        }
    }

    expect($found)->toBeGreaterThan(50)
        ->and($missing)->toBe([]);
});

it('keeps every placeholder in the translation', function (): void {
    foreach (swahiliStrings() as $english => $swahili) {
        preg_match_all('/:[a-z_]+/', $english, $placeholders);

        foreach ($placeholders[0] as $placeholder) {
            expect($swahili)->toContain($placeholder);
        }

        expect($swahili)->not->toBe('');
    }
});
