<?php

declare(strict_types=1);

namespace App\Domain\Documents\Enums;

/**
 * What a document is (SPEC §9). The constitution and the by-laws come first wherever documents are listed or sent to
 * the AI.
 */
enum DocumentKind: string
{
    case Constitution = 'constitution';
    case Bylaws = 'bylaws';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Constitution => __('Constitution'),
            self::Bylaws => __('By-laws'),
            self::Other => __('Other'),
        };
    }

    public function order(): int
    {
        return match ($this) {
            self::Constitution => 0,
            self::Bylaws => 1,
            self::Other => 2,
        };
    }
}
