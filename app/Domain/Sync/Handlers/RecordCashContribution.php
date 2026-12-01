<?php

declare(strict_types=1);

namespace App\Domain\Sync\Handlers;

use App\Domain\Contributions\Actions\RecordContribution;
use App\Domain\Contributions\Enums\PaymentMethod;
use App\Domain\Contributions\Exceptions\InvalidContribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Exceptions\InvalidPosting;
use App\Domain\Shared\Money;
use App\Domain\Sync\Exceptions\RejectedMutation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/**
 * `contribution.cash_recorded`: the treasurer took cash at a meeting (SPEC §6, §14).
 *
 * Payload: `{ member_id, schedule_id, amount_minor, received_on (Y-m-d) }`. Cash contributions only add, so they never
 * conflict; the ledger entry also carries the key, as a second guard against counting a payment twice.
 */
final readonly class RecordCashContribution implements MutationHandler
{
    public function __construct(
        private RecordContribution $recordContribution,
        private CurrentGroup $currentGroup,
    ) {}

    public function apply(Membership $actor, array $payload, string $idempotencyKey): void
    {
        if ($actor->role !== MembershipRole::Treasurer) {
            throw new RejectedMutation('forbidden', 'Only the treasurer can record cash contributions.');
        }

        $validator = Validator::make($payload, [
            'member_id' => ['required', 'string', 'size:26'],
            'schedule_id' => ['required', 'string', 'size:26'],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'received_on' => ['required', 'date_format:Y-m-d'],
        ]);

        if ($validator->fails()) {
            throw new RejectedMutation('invalid_payload', (string) $validator->errors()->first());
        }

        /** @var array{member_id: string, schedule_id: string, amount_minor: int, received_on: string} $data */
        $data = $validator->validated();

        $member = Membership::query()->find($data['member_id'])
            ?? throw new RejectedMutation('not_found', 'That member is not in this group.');
        $schedule = ContributionSchedule::query()->find($data['schedule_id'])
            ?? throw new RejectedMutation('not_found', 'That contribution schedule is not in this group.');

        try {
            $this->recordContribution->handle(
                $member,
                $schedule,
                Money::ofMinor($data['amount_minor']),
                PaymentMethod::Cash,
                CarbonImmutable::parse($data['received_on'], $this->currentGroup->get()->timezone),
                $actor,
                'sync:'.$idempotencyKey,
            );
        } catch (InvalidContribution|InvalidPosting $e) {
            throw new RejectedMutation('domain_rule', $e->getMessage());
        }
    }
}
