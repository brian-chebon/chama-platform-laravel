<?php

declare(strict_types=1);

namespace App\Domain\Imports;

use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Exceptions\InvalidContribution;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Notifications\Notifier;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Past contributions from a spreadsheet (SPEC §19), for a group moving its records in: a CSV, or the first sheet of an
 * Excel workbook, with the columns `member_no` (or `phone`), `schedule`, `amount`, `received_on` and, optionally,
 * `method` (cash when empty).
 *
 * As with members, a file is all or nothing: {@see check()} reads every row against the contribution rules and lists
 * what is wrong by line, saving nothing; {@see import()} then records every row in one transaction, as the treasurer
 * would one by one, dated as written, with no messages sent. Each row's idempotency key comes from the file's
 * contents and the line, so importing the same file twice records it once.
 */
final readonly class ContributionImport
{
    /** Rows in one file: about three years of a 50-member group paying monthly. */
    public const int MAX_ROWS = 2000;

    public function __construct(private RecordContribution $record, private CurrentGroup $currentGroup) {}

    /**
     * The template treasurers download: the header and two example rows.
     */
    public static function template(): string
    {
        return "member_no,schedule,amount,received_on,method\n0003,Monthly savings,1000,2026-01-05,cash\n0004,Monthly savings,\"1,000\",05/01/2026,mpesa\n";
    }

    public function check(string $csv): ContributionImportCheck
    {
        return $this->checkRows(SpreadsheetRows::fromCsv($csv), $csv);
    }

    public function checkWorkbook(string $path): ContributionImportCheck
    {
        $rows = SpreadsheetRows::fromWorkbook($path, self::MAX_ROWS + 2);

        if ($rows === null) {
            $check = new ContributionImportCheck('');
            $check->fail(0, $this->say('The file could not be read as an Excel workbook (.xlsx). Save it again, or as CSV.'));

            return $check;
        }

        return $this->checkRows($rows, (string) file_get_contents($path));
    }

    /**
     * @param  array<int, list<string|null>>  $lines  the header, then one list of cells per row
     */
    private function checkRows(array $lines, string $contents): ContributionImportCheck
    {
        $check = new ContributionImportCheck(substr(hash('sha256', $contents), 0, 32));
        $columns = SpreadsheetRows::columns(array_shift($lines));
        $byPhone = in_array('phone', $columns, true) && ! in_array('member_no', $columns, true);

        if (array_diff(['schedule', 'amount', 'received_on'], $columns) !== [] || (! $byPhone && ! in_array('member_no', $columns, true))) {
            $check->fail(0, $this->say('The first line must name the columns: member_no (or phone), schedule, amount, received_on and, if you like, method.'));

            return $check;
        }

        if ($lines === []) {
            $check->fail(0, $this->say('The file has no contributions in it.'));

            return $check;
        }

        if (count($lines) > self::MAX_ROWS) {
            $check->fail(0, $this->say('At most :max contributions in one file. Split it, by year say, and import each part.', ['max' => self::MAX_ROWS]));

            return $check;
        }

        $members = Membership::query()->with('user:id,phone')->get();
        $schedules = ContributionSchedule::query()->get()->keyBy(fn (ContributionSchedule $s): string => mb_strtolower($s->name));
        $today = CarbonImmutable::now($this->currentGroup->get()->timezone)->startOfDay();

        foreach ($lines as $index => $cells) {
            $line = $index + 2;
            $row = SpreadsheetRows::named($columns, $cells);

            if (implode('', $row) === '') {
                continue;
            }

            $member = $byPhone
                ? $members->first(fn (Membership $m): bool => $m->user->phone === PhoneNumber::tryParse($row['phone'])?->e164)
                : $members->firstWhere('member_no', $row['member_no']);
            $schedule = $schedules->get(mb_strtolower($row['schedule']));
            $amount = SpreadsheetRows::amount($row['amount']);
            $receivedOn = $this->date($row['received_on']);
            $method = $this->method($row['method'] ?? '');

            $error = match (true) {
                ! $member instanceof Membership => $byPhone
                    ? $this->say('No member with the phone ":phone".', ['phone' => $row['phone']])
                    : $this->say('No member numbered ":no".', ['no' => $row['member_no']]),
                ! $schedule instanceof ContributionSchedule => $this->say('No schedule called ":name". The schedules are: :list.', [
                    'name' => $row['schedule'],
                    'list' => $schedules->map->name->implode(', '),
                ]),
                ! $amount instanceof Money => $this->say('":amount" is not an amount in shillings.', ['amount' => $row['amount']]),
                ! $receivedOn instanceof CarbonImmutable => $this->say('":date" is not a date. Write it as 2026-03-31 or 31/03/2026.', ['date' => $row['received_on']]),
                ! $method instanceof PaymentMethod => $this->say('":method" is not cash or mpesa.', ['method' => $row['method'] ?? '']),
                ! $amount->isPositive() => InvalidContribution::notPositive()->getMessage(),
                ! $member->isActive() => InvalidContribution::inactiveMember($member->member_no)->getMessage(),
                ! $schedule->active => InvalidContribution::inactiveSchedule($schedule->name)->getMessage(),
                $receivedOn->gt($today) => InvalidContribution::futureDate()->getMessage(),
                default => null,
            };

            if ($error !== null) {
                $check->fail($line, $error);

                continue;
            }

            /** @var Membership $member */
            /** @var ContributionSchedule $schedule */
            /** @var CarbonImmutable $receivedOn */
            /** @var PaymentMethod $method */
            $check->add($line, $member, $schedule, $amount, $method, $receivedOn);
        }

        return $check;
    }

    /**
     * Records every row of a clean $check as $treasurer. Returns how many were new and how many were already in from
     * an earlier import of the same file.
     *
     * @return array{imported: int, already: int}
     */
    public function import(ContributionImportCheck $check, Membership $treasurer): array
    {
        if (! $check->passed()) {
            throw new InvalidArgumentException('Only a file with no errors can be imported.');
        }

        $already = Contribution::query()->whereIn('idempotency_key', array_map(fn (array $row): string => $check->key($row['line']), $check->rows))->count();

        Notifier::muted(fn () => DB::transaction(function () use ($check, $treasurer): void {
            foreach ($check->rows as $row) {
                $this->record->handle($row['member'], $row['schedule'], $row['amount'], $row['method'], $row['received_on'], $treasurer, $check->key($row['line']));
            }
        }));

        return ['imported' => count($check->rows) - $already, 'already' => $already];
    }

    /**
     * 2026-03-31, the day-first 31/03/2026 Kenyans write (never month-first), or the day number Excel keeps for a date
     * in a cell not formatted as one. Null when it is none of these.
     */
    private function date(string $cell): ?CarbonImmutable
    {
        $timezone = $this->currentGroup->get()->timezone;

        // Excel counts days from 30 December 1899; 18264 to 73050 is 1950 to 2099.
        if (ctype_digit($cell) && (int) $cell >= 18_264 && (int) $cell <= 73_050) {
            return CarbonImmutable::create(1899, 12, 30, 0, 0, 0, $timezone)->addDays((int) $cell);
        }

        foreach (['!Y-m-d', '!d/m/Y', '!j/n/Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat($format, $cell, $timezone);
            } catch (InvalidFormatException) {
                continue;
            }

            if ($date instanceof CarbonImmutable && $date->format(ltrim($format, '!')) === $cell) {
                return $date;
            }
        }

        return null;
    }

    private function method(string $cell): ?PaymentMethod
    {
        return match (mb_strtolower(str_replace(['-', ' '], '', $cell))) {
            '', 'cash' => PaymentMethod::Cash,
            'mpesa' => PaymentMethod::Mpesa,
            default => null,
        };
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private function say(string $message, array $replace = []): string
    {
        $text = __($message, $replace);

        return is_string($text) ? $text : $message;
    }
}
