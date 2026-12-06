<?php

declare(strict_types=1);

namespace App\Domain\Reports\Enums;

/**
 * The files a statement can be exported as in the background (SPEC §19). CSV is downloaded at once instead.
 */
enum ExportFormat: string
{
    case Xlsx = 'xlsx';
    case Pdf = 'pdf';

    public function mimeType(): string
    {
        return match ($this) {
            self::Xlsx => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            self::Pdf => 'application/pdf',
        };
    }
}
