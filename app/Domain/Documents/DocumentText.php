<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Reads the text out of an uploaded document for the AI (SPEC §9, §20): a PDF through smalot/pdfparser, a text or
 * Markdown file as it is. Whitespace is tidied and the text capped, so one document can't fill a request.
 */
final class DocumentText
{
    /** About 50,000 tokens: far more than any chama constitution. */
    public const int MAX_CHARS = 200_000;

    /** The kinds of file a group may upload. */
    public const array EXTENSIONS = ['pdf', 'txt', 'md'];

    /**
     * The document's text, or null when it has none to read (a scanned PDF, an empty or unreadable file).
     */
    public function extract(string $bytes, string $extension): ?string
    {
        $text = match (mb_strtolower($extension)) {
            'pdf' => $this->pdf($bytes),
            'txt', 'md' => $this->plain($bytes),
            default => null,
        };

        if ($text === null) {
            return null;
        }

        $text = trim((string) preg_replace(["/\r\n?/", "/[ \t\x{00A0}]+/u", "/\n{3,}/"], ["\n", ' ', "\n\n"], $text));

        return $text === '' ? null : mb_substr($text, 0, self::MAX_CHARS);
    }

    private function pdf(string $bytes): ?string
    {
        try {
            return new Parser()->parseContent($bytes)->getText();
        } catch (Throwable) {
            // A damaged or encrypted PDF: kept as a file, with no text for the AI.
            return null;
        }
    }

    private function plain(string $bytes): string
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }

        // Word and older Windows tools save in Windows-1252; everything else here is UTF-8.
        return mb_check_encoding($bytes, 'UTF-8') ? $bytes : mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
    }
}
