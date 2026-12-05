<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Meetings\Enums\AttendanceStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MarkAttendanceRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'marks' => ['required', 'array', 'min:1', 'max:500'],
            'marks.*.member_id' => ['required', 'string', 'size:26', 'distinct'],
            'marks.*.status' => ['required', Rule::enum(AttendanceStatus::class)],
            'marks.*.arrived_at' => ['nullable', 'date'],
            'marks.*.note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return list<array{member_id: string, status: string, arrived_at?: string|null, note?: string|null}>
     */
    public function marks(): array
    {
        /** @var list<array{member_id: string, status: string, arrived_at?: string|null, note?: string|null}> */
        return $this->validated('marks');
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'marks' => ['description' => 'One mark per member. Marking a member again replaces their mark.', 'example' => 'No-example'],
            'marks.*.member_id' => ['description' => 'A membership ID.', 'example' => '01je6q4m2z0000000000000002'],
            'marks.*.status' => ['description' => '`present`, `late`, `absent` or `apology`.', 'example' => 'late'],
            'marks.*.arrived_at' => ['description' => 'For present or late: when they arrived.', 'example' => '2026-04-25T14:40:00+03:00'],
            'marks.*.note' => ['description' => 'Optional, such as the reason for an apology.', 'example' => 'No-example'],
        ];
    }
}
