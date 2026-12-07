<?php

declare(strict_types=1);

namespace App\Domain\Imports;

use App\Domain\Groups\Actions\InviteMember;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Exceptions\InvalidInvite;
use App\Domain\Groups\Models\Membership;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Members from a spreadsheet (SPEC §19): a CSV, or the first sheet of an Excel workbook, with the columns `name`,
 * `phone` and, optionally, `opening_savings`.
 *
 * Two steps, so a file is all or nothing: {@see check()} reads every row and lists what is wrong with each, without
 * saving anything; {@see import()} then invites everyone in one transaction (each gets the usual text, sent only once
 * the transaction commits) and brings in each opening balance on the day given, as cash with the treasurer.
 */
final readonly class MemberImport
{
    /** Rows in one file: each sends a text, and a group bigger than this can split its list. */
    public const int MAX_ROWS = 200;

    public const array COLUMNS = ['name', 'phone', 'opening_savings'];

    public function __construct(private InviteMember $invite, private LedgerService $ledger) {}

    /**
     * The template officials download: the header and two example rows.
     */
    public static function template(): string
    {
        return "name,phone,opening_savings\nAkinyi Otieno,0712345678,1500\nWanjiru Kamau,+254722000111,\n";
    }

    /**
     * Reads [csv] for the current group. Errors are keyed by the row's line number in the file (the header is line 1);
     * 0 is for the file as a whole.
     */
    public function check(string $csv): MemberImportCheck
    {
        return $this->checkRows(SpreadsheetRows::fromCsv($csv));
    }

    /**
     * Reads the first sheet of the Excel workbook at [path], the same way as a CSV. Excel keeps a phone typed as a
     * number without its leading 0 (712345678), which still reads as a Kenyan number; amounts are numbers already.
     */
    public function checkWorkbook(string $path): MemberImportCheck
    {
        // One row past the limit is enough to know the file is over it.
        $rows = SpreadsheetRows::fromWorkbook($path, self::MAX_ROWS + 2);

        if ($rows === null) {
            $check = new MemberImportCheck;
            $check->fail(0, $this->say('The file could not be read as an Excel workbook (.xlsx). Save it again, or as CSV.'));

            return $check;
        }

        return $this->checkRows($rows);
    }

    /**
     * @param  array<int, list<string|null>>  $lines  the header, then one list of cells per row
     */
    private function checkRows(array $lines): MemberImportCheck
    {
        $check = new MemberImportCheck;

        $columns = SpreadsheetRows::columns(array_shift($lines));

        if (! in_array('name', $columns, true) || ! in_array('phone', $columns, true)) {
            $check->fail(0, $this->say('The first line must name the columns: name, phone and, if you like, opening_savings.'));

            return $check;
        }

        if ($lines === []) {
            $check->fail(0, $this->say('The file has no members in it.'));

            return $check;
        }

        if (count($lines) > self::MAX_ROWS) {
            $check->fail(0, $this->say('At most :max members in one file. Split the list and import each part.', ['max' => self::MAX_ROWS]));

            return $check;
        }

        $seen = [];

        foreach ($lines as $index => $cells) {
            $line = $index + 2;
            $row = SpreadsheetRows::named($columns, $cells);

            if (implode('', $row) === '') {
                continue;
            }

            $name = $row['name'];
            $phone = PhoneNumber::tryParse($row['phone']);
            $savings = SpreadsheetRows::amount($row['opening_savings'] ?? '');

            $error = match (true) {
                $name === '' => $this->say('No name.'),
                mb_strlen($name) > 255 => $this->say('The name is too long.'),
                ! $phone instanceof PhoneNumber => $this->say('":phone" is not a Kenyan phone number.', ['phone' => $row['phone']]),
                isset($seen[$phone->e164]) => $this->say('The same phone number as line :line.', ['line' => $seen[$phone->e164]]),
                $savings === false => $this->say('":amount" is not an amount in shillings.', ['amount' => $row['opening_savings'] ?? '']),
                default => $this->alreadyHere($phone),
            };

            if ($error !== null) {
                $check->fail($line, $error);

                continue;
            }

            /** @var PhoneNumber $phone */
            $seen[$phone->e164] = $line;
            $check->add($line, $name, $phone, $savings instanceof Money ? $savings : null);
        }

        return $check;
    }

    /**
     * Invites everyone in a clean [check] and brings in their savings. Returns how many were added.
     */
    public function import(MemberImportCheck $check, Membership $official, CarbonImmutable $asOf): int
    {
        if (! $check->passed()) {
            throw new InvalidArgumentException('Only a file with no errors can be imported.');
        }

        $run = (string) Str::ulid();

        DB::transaction(function () use ($check, $official, $asOf, $run): void {
            foreach ($check->rows as $row) {
                $member = $this->invite->handle($official, $row['name'], $row['phone'], MembershipRole::Member);

                if ($row['savings'] instanceof Money && $row['savings']->isPositive()) {
                    $this->ledger->post(new EntryData(
                        type: EntryType::OpeningBalance,
                        description: __('Savings brought in from a spreadsheet'),
                        lines: [
                            LineData::debit(AccountCode::CashWithTreasurer, $row['savings']),
                            LineData::credit(AccountCode::MemberSavings, $row['savings'], $member),
                        ],
                        effectiveDate: $asOf,
                        idempotencyKey: "import:{$run}:{$row['line']}",
                        createdBy: $official->user_id,
                    ));
                }
            }
        });

        return count($check->rows);
    }

    /**
     * Why this phone can't be invited to the current group, or null if it can (InviteMember's own rules).
     */
    private function alreadyHere(PhoneNumber $phone): ?string
    {
        $user = User::query()->where('phone', $phone->e164)->first();
        $existing = $user === null ? null : Membership::query()->where('user_id', $user->getKey())->first();

        return match ($existing?->status) {
            MembershipStatus::Active, MembershipStatus::Invited => InvalidInvite::alreadyMember($existing->member_no)->getMessage(),
            MembershipStatus::Suspended => InvalidInvite::suspended($existing->member_no)->getMessage(),
            default => null,
        };
    }

    /**
     * A translated message, always as a string (its keys end in a full stop, which __() could read as a file's key).
     *
     * @param  array<string, string|int>  $replace
     */
    private function say(string $message, array $replace = []): string
    {
        $text = __($message, $replace);

        return is_string($text) ? $text : $message;
    }
}
