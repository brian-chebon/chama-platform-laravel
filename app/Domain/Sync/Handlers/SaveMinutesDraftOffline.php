<?php

declare(strict_types=1);

namespace App\Domain\Sync\Handlers;

use App\Domain\Groups\Models\Membership;
use App\Domain\Meetings\Actions\SaveMinutes;
use App\Domain\Meetings\Exceptions\MeetingRefused;
use App\Domain\Meetings\MeetingPermissions;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Sync\Exceptions\RejectedMutation;
use Illuminate\Support\Facades\Validator;

/**
 * `minutes.draft_saved`: an official saved the minutes' draft, perhaps with no signal (SPEC §9, §14).
 *
 * Payload: `{ meeting_id, body, resolutions?: string[] }`. Last writer wins; published minutes are refused.
 */
final readonly class SaveMinutesDraftOffline implements MutationHandler
{
    public function __construct(private SaveMinutes $saveMinutes) {}

    public function apply(Membership $actor, array $payload, string $idempotencyKey): void
    {
        if (! MeetingPermissions::canRun($actor)) {
            throw new RejectedMutation('forbidden', 'Only an official can write the minutes.');
        }

        $validator = Validator::make($payload, [
            'meeting_id' => ['required', 'string', 'size:26'],
            'body' => ['required', 'string', 'max:65000'],
            'resolutions' => ['nullable', 'array', 'max:'.SaveMinutes::MAX_RESOLUTIONS],
            'resolutions.*' => ['string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            throw new RejectedMutation('invalid_payload', (string) $validator->errors()->first());
        }

        /** @var array{meeting_id: string, body: string, resolutions?: list<string>|null} $data */
        $data = $validator->validated();
        $meeting = Meeting::query()->find($data['meeting_id']) ?? throw new RejectedMutation('not_found', 'That meeting is not in this group.');

        try {
            $this->saveMinutes->handle($meeting, $actor, $data['body'], $data['resolutions'] ?? []);
        } catch (MeetingRefused $e) {
            throw new RejectedMutation('domain_rule', $e->getMessage());
        }
    }
}
