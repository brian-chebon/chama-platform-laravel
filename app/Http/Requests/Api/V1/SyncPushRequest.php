<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The shape of a push batch (SPEC §14). A malformed batch is a 422 for the whole request, because it means a bug in the
 * app; problems with one mutation's payload or permissions are per-item rejections instead.
 */
final class SyncPushRequest extends FormRequest
{
    public const int MAX_BATCH = 50;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mutations' => ['required', 'array', 'min:1', 'max:'.self::MAX_BATCH],
            'mutations.*' => ['array:id,idempotency_key,type,payload,recorded_at'],
            'mutations.*.id' => ['required', 'string', 'regex:/^[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}$/', 'distinct'],
            'mutations.*.idempotency_key' => ['required', 'string', 'max:100'],
            'mutations.*.type' => ['required', 'string', 'max:60'],
            'mutations.*.payload' => ['present', 'array'],
            'mutations.*.recorded_at' => ['required', 'date'],
        ];
    }

    /**
     * For the API docs (Scribe).
     *
     * @return array<string, array{description: string, example?: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'mutations' => ['description' => 'Up to 50 offline writes, oldest first.'],
            'mutations.*.id' => ['description' => 'The mutation\'s ULID, made on the phone.', 'example' => '01JE6Q4M2Z0000000000000901'],
            'mutations.*.idempotency_key' => ['description' => 'Unique per group. A repeat gets the first result back.', 'example' => '01JE6Q4M2Z0000000000000901'],
            'mutations.*.type' => ['description' => '`contribution.cash_recorded`. (`attendance.marked` and `minutes.draft_saved` are in the contract but answer `unsupported_type` until meetings exist.)', 'example' => 'contribution.cash_recorded'],
            'mutations.*.payload' => ['description' => 'For `contribution.cash_recorded`: `member_id`, `schedule_id`, `amount_minor` (integer cents) and `received_on` (Y-m-d).', 'example' => ['member_id' => '01je6q4m2z0000000000000017', 'schedule_id' => '01je6q4m2z0000000000000018', 'amount_minor' => 50000, 'received_on' => '2026-04-10']],
            'mutations.*.recorded_at' => ['description' => 'When the treasurer recorded it on the phone, ISO 8601.', 'example' => '2026-04-10T05:45:00.000Z'],
        ];
    }

    /**
     * @return list<array{id: string, idempotency_key: string, type: string, payload: array<array-key, mixed>, recorded_at: string}>
     */
    public function mutations(): array
    {
        /** @var list<array{id: string, idempotency_key: string, type: string, payload: array<array-key, mixed>, recorded_at: string}> */
        return array_values($this->validated('mutations'));
    }
}
