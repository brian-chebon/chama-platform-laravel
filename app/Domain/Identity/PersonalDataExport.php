<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Domain\Fines\Models\Fine;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Loans\Models\Loan;
use App\Domain\Meetings\Models\MeetingAttendance;
use App\Domain\Notifications\NotificationPreferences;
use App\Domain\Shared\Money;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Everything the platform holds about one person, for them to download (SPEC §24, Kenya Data Protection Act 2019
 * s. 26: the right of access). Each group's records are read inside that group, as the person's own membership.
 * Secrets stay out: no password hash, 2FA secret, recovery codes, tokens or push tokens.
 */
final readonly class PersonalDataExport
{
    public function __construct(private CurrentGroup $currentGroup, private NotificationPreferences $preferences) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        $memberships = Membership::query()->withoutGlobalScopes()->with('group')->where('user_id', $user->getKey())->get();

        return [
            'exported_at' => now()->toIso8601String(),
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'locale' => $user->locale,
                'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'signed_in_apps' => PersonalAccessToken::query()->whereMorphedTo('tokenable', $user)->get()
                ->map(fn (PersonalAccessToken $token): array => [
                    'name' => $token->name,
                    'created_at' => $token->created_at?->toIso8601String(),
                    'last_used_at' => $token->last_used_at?->toIso8601String(),
                ])->all(),
            'notification_preferences' => $this->preferences->all($user),
            'notifications' => $user->notifications()->get()->map(fn (DatabaseNotification $n): array => [
                'title' => $n->data['title'] ?? null,
                'body' => $n->data['body'] ?? null,
                'created_at' => $n->created_at?->toIso8601String(),
                'read_at' => $n->read_at?->toIso8601String(),
            ])->all(),
            'groups' => $memberships->map(fn (Membership $m): array => $this->currentGroup->run($m->group, fn (): array => $this->group($m)))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function group(Membership $membership): array
    {
        return [
            'group' => $membership->group->name,
            'member_no' => $membership->member_no,
            'role' => $membership->role->value,
            'status' => $membership->status->value,
            'joined_at' => $membership->joined_at?->toDateString(),
            'ledger' => JournalLine::query()->with(['entry', 'account'])->where('member_id', $membership->getKey())->oldest('id')->get()
                ->map(fn (JournalLine $line): array => [
                    'date' => $line->entry->effective_date->toDateString(),
                    'description' => $line->entry->description,
                    'account' => $line->account->name,
                    'debit' => Money::ofMinor($line->debit_minor)->toDecimalString(),
                    'credit' => Money::ofMinor($line->credit_minor)->toDecimalString(),
                ])->all(),
            'loans' => Loan::query()->where('member_id', $membership->getKey())->oldest('created_at')->get()
                ->map(fn (Loan $loan): array => [
                    'principal' => $loan->principal_minor->toDecimalString(),
                    'purpose' => $loan->purpose,
                    'status' => $loan->status->value,
                    'disbursed_on' => $loan->disbursed_on?->toDateString(),
                    'repaid_at' => $loan->repaid_at?->toIso8601String(),
                ])->all(),
            'fines' => Fine::query()->where('member_id', $membership->getKey())->oldest('charged_on')->get()
                ->map(fn (Fine $fine): array => [
                    'charged_on' => $fine->charged_on->toDateString(),
                    'reason' => $fine->reason,
                    'amount' => $fine->amount_minor->toDecimalString(),
                    'paid' => $fine->paid_minor->toDecimalString(),
                    'status' => $fine->status->value,
                ])->all(),
            'attendance' => MeetingAttendance::query()->with('meeting')->where('member_id', $membership->getKey())->get()
                ->map(fn (MeetingAttendance $a): array => [
                    'meeting' => $a->meeting->title,
                    'date' => $a->meeting->scheduled_at->toIso8601String(),
                    'status' => $a->status->value,
                ])->all(),
        ];
    }
}
