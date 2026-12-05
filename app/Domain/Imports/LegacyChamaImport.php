<?php

declare(strict_types=1);

namespace App\Domain\Imports;

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Data\EntryData;
use App\Domain\Ledger\Data\LineData;
use App\Domain\Ledger\Enums\AccountCode;
use App\Domain\Ledger\Enums\EntryType;
use App\Domain\Ledger\LedgerService;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Brings the 2022 plain-PHP chama app (github.com/brian-chebon/Women-group-chama) into the current group, as
 * ADR 0012 maps it: `doctorapp` rows become members numbered `L-<contact>`, and each `payment` becomes an opening
 * savings balance on the day given. Loan types (`package`) and mentors (`trainer`) are only reported: the old app
 * kept no rates, terms or usable phone numbers for them. `logintb` (plain-text passwords) is never read.
 *
 * Safe to run again: members are found by number and payments by their idempotency key.
 */
final readonly class LegacyChamaImport
{
    public function __construct(private LedgerService $ledger, private CurrentGroup $currentGroup) {}

    public function run(ConnectionInterface $legacy, CarbonImmutable $asOf): LegacyImportReport
    {
        $report = new LegacyImportReport;
        /** @var array<string, Membership> $members */
        $members = [];

        foreach ($legacy->table('doctorapp')->orderBy('contact')->get() as $row) {
            $contact = trim((string) $row->contact);
            $name = trim(trim((string) $row->fname).' '.trim((string) $row->lname));

            if ($contact === '' || $name === '') {
                $report->skip('member', $contact, 'no name or member number');

                continue;
            }

            $memberNo = 'L-'.$contact;
            $existing = Membership::query()->where('member_no', $memberNo)->first();

            if ($existing instanceof Membership) {
                $members[$contact] = $existing;
                $report->existingMembers++;

                continue;
            }

            $email = $this->usableEmail((string) $row->email, $report, $contact);
            $user = User::query()->create(['name' => $name, 'email' => $email, 'locale' => $this->currentGroup->get()->locale]);
            $members[$contact] = Membership::query()->create([
                'user_id' => $user->getKey(),
                'member_no' => $memberNo,
                'role' => MembershipRole::Member,
                'status' => MembershipStatus::Active,
                'joined_at' => $asOf->toDateString(),
            ]);
            $report->newMembers++;
        }

        foreach ($legacy->table('payment')->orderBy('Payment_id')->get() as $row) {
            $id = (string) $row->Payment_id;
            $member = $members[trim((string) $row->customer_id)] ?? null;
            $amount = (int) $row->Amount;

            if (! $member instanceof Membership) {
                $report->skip('payment', $id, "no member {$row->customer_id}");

                continue;
            }

            if ($amount <= 0) {
                $report->skip('payment', $id, 'amount is not above zero');

                continue;
            }

            $key = "legacy:payment:{$id}";
            $already = JournalEntry::query()->where('idempotency_key', $key)->exists();
            $money = Money::ofMinor($amount * 100);
            $this->ledger->post(new EntryData(
                type: EntryType::OpeningBalance,
                description: "Legacy payment {$id} ({$row->payment_type})",
                lines: [
                    LineData::debit(AccountCode::CashWithTreasurer, $money),
                    LineData::credit(AccountCode::MemberSavings, $money, $member),
                ],
                effectiveDate: $asOf,
                idempotencyKey: $key,
            ));

            if ($already) {
                $report->existingPayments++;
            } else {
                $report->newPayments++;
                $report->total = $report->total->plus($money);
            }
        }

        foreach ($legacy->table('package')->orderBy('Package_id')->get() as $row) {
            $report->loanTypes[] = trim((string) $row->Package_name).' (up to KES '.number_format((int) $row->Amount).')';
        }

        $report->mentors = $legacy->table('trainer')->count();

        return $report;
    }

    private function usableEmail(string $email, LegacyImportReport $report, string $contact): ?string
    {
        $email = strtolower(trim($email));

        if ($email === '') {
            return null;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $report->warn("Member L-{$contact}: \"{$email}\" is not an email address, left out.");

            return null;
        }

        if (User::query()->where('email', $email)->exists()) {
            $report->warn("Member L-{$contact}: {$email} belongs to another account, left out.");

            return null;
        }

        return $email;
    }
}
