<?php

declare(strict_types=1);

namespace App\Domain\Imports;

use App\Domain\Shared\Money;
use DateTimeInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OpenSpout\Common\Exception\OpenSpoutException;
use RuntimeException;
use Spatie\SimpleExcel\SimpleExcelReader;

/**
 * Reading the spreadsheets officials upload (SPEC §19): a CSV as Excel or Google Sheets saves it, or the first sheet of
 * an Excel workbook, as rows of text cells, plus the amount format people actually type.
 */
final class SpreadsheetRows
{
    /**
     * @return list<list<string|null>> the header, then one list of cells per row
     */
    public static function fromCsv(string $csv): array
    {
        // Excel saves UTF-8 with a byte-order mark, and older files in Windows-1252.
        $csv = Str::of($csv)->replaceStart("\u{FEFF}", '')->toString();
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('Could not open a temporary stream.');
        }
        fwrite($handle, $csv);
        rewind($handle);

        $rows = [];
        while (($cells = fgetcsv($handle, escape: '')) !== false) {
            $rows[] = $cells;
        }
        fclose($handle);

        return $rows;
    }

    /**
     * The first sheet of the workbook at $path, read up to $limit rows (the header included), or null when it isn't
     * an Excel workbook.
     *
     * @return array<int, list<string|null>>|null
     */
    public static function fromWorkbook(string $path, int $limit): ?array
    {
        try {
            return SimpleExcelReader::create($path, 'xlsx')->noHeaderRow()->getRows()->take($limit)
                ->map(fn (array $cells): array => array_map(self::cell(...), array_values($cells)))
                ->values()->all();
        } catch (OpenSpoutException) {
            return null;
        }
    }

    /**
     * The header's cells as column names: trimmed, lower case, spaces as underscores ("Opening Savings" is
     * opening_savings).
     *
     * @param  list<string|null>|null  $header
     * @return list<string>
     */
    public static function columns(?array $header): array
    {
        return array_map(fn (?string $c): string => Str::of((string) $c)->trim()->lower()->replace([' ', '-'], '_')->toString(), $header ?? []);
    }

    /**
     * One row's cells by column name, trimmed.
     *
     * @param  list<string>  $columns
     * @param  list<string|null>  $cells
     * @return array<string, string>
     */
    public static function named(array $columns, array $cells): array
    {
        $row = [];
        foreach ($columns as $i => $column) {
            $row[$column] = trim((string) ($cells[$i] ?? ''));
        }

        return $row;
    }

    /**
     * Null for an empty cell, false for one that isn't an amount. "1,500", "KES 1,500.00" and "1500" all read.
     */
    public static function amount(string $cell): Money|false|null
    {
        $amount = Str::of($cell)->replace([',', ' '], '')->replaceStart('KES', '')->replaceStart('Ksh', '')->toString();

        if ($amount === '') {
            return null;
        }

        try {
            $money = Money::parse($amount);
        } catch (InvalidArgumentException) {
            return false;
        }

        return $money->isNegative() ? false : $money;
    }

    /**
     * A workbook cell as the text a CSV would hold. Whole numbers lose any ".0", others keep two decimals at most, and
     * dates are written as 2026-03-31.
     */
    private static function cell(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_string($value) => $value,
            is_int($value) => (string) $value,
            is_float($value) => floor($value) === $value && abs($value) < 1e15 ? (string) (int) $value : (string) round($value, 2),
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? '1' : '0',
            default => '',
        };
    }
}
