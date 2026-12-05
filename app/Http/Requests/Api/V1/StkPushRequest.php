<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Shared\Money;
use App\Rules\ValidPhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class StkPushRequest extends FormRequest
{
    private ?ContributionSchedule $schedule = null;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'schedule_id' => ['required', 'string', 'size:26'],
            'amount_minor' => ['required', 'integer', 'min:100'],
            'phone' => ['sometimes', 'string', 'max:32', new ValidPhoneNumber],
        ];
    }

    /**
     * The schedule is looked up inside the current group, so another group's ID reads as unknown.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $key = $this->header('Idempotency-Key');

            if ($key !== null && preg_match('/^[A-Za-z0-9_-]{8,64}$/', $key) !== 1) {
                $validator->errors()->add('idempotency_key', __('The Idempotency-Key header must be 8 to 64 letters, digits, dashes or underscores.'));
            }

            if ($validator->errors()->has('schedule_id')) {
                return;
            }

            $this->schedule = ContributionSchedule::query()->find($this->string('schedule_id')->toString());

            if ($this->schedule === null) {
                $validator->errors()->add('schedule_id', __('No such contribution schedule in this group.'));
            }
        }];
    }

    /**
     * For the API docs (Scribe).
     *
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'schedule_id' => ['description' => 'The contribution schedule this payment is for.', 'example' => '01je6q4m2z0000000000000018'],
            'amount_minor' => ['description' => 'Integer cents, in whole shillings (a multiple of 100), from KES 1 to KES 250,000.', 'example' => 100000],
            'phone' => ['description' => 'A Kenyan mobile to prompt. Defaults to your own number.', 'example' => 'No-example'],
        ];
    }

    public function schedule(): ContributionSchedule
    {
        return $this->schedule ?? ContributionSchedule::query()->findOrFail($this->string('schedule_id')->toString());
    }

    public function amount(): Money
    {
        return Money::ofMinor($this->integer('amount_minor'));
    }

    /**
     * The app's key for this payment, so a retry after a dropped connection doesn't ring the phone twice.
     */
    public function idempotencyKey(): ?string
    {
        $key = $this->header('Idempotency-Key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    public function phone(): ?PhoneNumber
    {
        return $this->filled('phone') ? PhoneNumber::parse($this->string('phone')->toString()) : null;
    }
}
