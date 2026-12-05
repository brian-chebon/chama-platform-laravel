<?php

declare(strict_types=1);

namespace App\Domain\Sync\Handlers;

use App\Domain\Groups\Models\Membership;
use App\Domain\Meetings\Actions\MarkAttendance;
use App\Domain\Meetings\Enums\AttendanceStatus;
use App\Domain\Meetings\Exceptions\MeetingRefused;
use App\Domain\Meetings\MeetingPermissions;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Sync\Exceptions\RejectedMutation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * `attendance.marked`: an official marked a member at a meeting, perhaps with no signal (SPEC §9, §14).
 *
 * Payload: `{ meeting_id, member_id, status (present|late|absent|apology), arrived_at? (ISO 8601), note? }`. Marks are
 * last-writer-wins on the server: a later mutation for the same member replaces the earlier one.
 */
final readonly class MarkAttendanceOffline implements MutationHandler
{
    public function __construct(private MarkAttendance $markAttendance) {}

    public function apply(Membership $actor, array $payload, string $idempotencyKey): void
    {
        if (! MeetingPermissions::canRun($actor)) {
            throw new RejectedMutation('forbidden', 'Only an official can mark attendance.');
        }

        $validator = Validator::make($payload, [
            'meeting_id' => ['required', 'string', 'size:26'],
            'member_id' => ['required', 'string', 'size:26'],
            'status' => ['required', Rule::enum(AttendanceStatus::class)],
            'arrived_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            throw new RejectedMutation('invalid_payload', (string) $validator->errors()->first());
        }

        /** @var array{meeting_id: string, member_id: string, status: string, arrived_at?: string|null, note?: string|null} $data */
        $data = $validator->validated();
        $meeting = Meeting::query()->find($data['meeting_id']) ?? throw new RejectedMutation('not_found', 'That meeting is not in this group.');
        $member = Membership::query()->find($data['member_id']) ?? throw new RejectedMutation('not_found', 'That member is not in this group.');
        $arrivedAt = isset($data['arrived_at']) ? CarbonImmutable::parse($data['arrived_at']) : null;

        try {
            $this->markAttendance->handle($meeting, $member, AttendanceStatus::from($data['status']), $actor, $arrivedAt, $data['note'] ?? null);
        } catch (MeetingRefused $e) {
            throw new RejectedMutation('domain_rule', $e->getMessage());
        }
    }
}
