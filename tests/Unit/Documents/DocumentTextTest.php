<?php

declare(strict_types=1);

use App\Domain\Documents\DocumentText;

// What the AI is given from a document (SPEC §20): tidy text, never too much of it, nothing from an unreadable file.

it('tidies line endings and spacing', function (): void {
    expect(new DocumentText()->extract("\u{FEFF}Clause 1.\r\n\r\n\r\n\r\nEach   member\tsaves.\u{00A0}\u{00A0}Monthly.\r\n", 'txt'))
        ->toBe("Clause 1.\n\nEach member saves. Monthly.");
});

it('reads text saved by Windows tools as Windows-1252', function (): void {
    expect(new DocumentText()->extract("Chama\x92s rules \x96 2026", 'md'))->toBe('Chama’s rules – 2026');
});

it('caps the text', function (): void {
    expect(mb_strlen((string) new DocumentText()->extract(str_repeat('a', DocumentText::MAX_CHARS + 50), 'txt')))->toBe(DocumentText::MAX_CHARS);
});

it('has nothing for an empty file or a kind it does not read', function (string $bytes, string $extension): void {
    expect(new DocumentText()->extract($bytes, $extension))->toBeNull();
})->with([
    'empty' => [" \n\t ", 'txt'],
    'a picture' => ['GIF89a', 'gif'],
    'a damaged PDF' => ['%PDF-1.7 broken', 'pdf'],
]);
