<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Fines\Models\Fine;
use App\Domain\Identity\PhoneNumber;
use App\Domain\Loans\Models\Loan;
use App\Domain\Payments\StkTarget;
use App\Domain\Shared\Money;
use App\Rules\ValidPhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class StkPushRequest extends FormRequest
{
    private ?StkTarget $target = null;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'schedule_id' => ['required_without_all:fine_id,loan_id', 'prohibits:fine_id,loan_id', 'string', 'size:26'],
            'fine_id' => ['required_without_all:schedule_id,loan_id', 'prohibits:loan_id', 'string', 'size:26'],
            'loan_id' => ['required_without_all:schedule_id,fine_id', 'string', 'size:26'],
            'amount_minor' => ['required', 'integer', 'min:100'],
            'phone' => ['sometimes', 'string', 'max:32', new ValidPhoneNumber],
        ];
    }

    /**
     * What it pays is looked up inside the current group, so another group's ID reads as unknown.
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

            if ($validator->errors()->hasAny(['schedule_id', 'fine_id', 'loan_id'])) {
                return;
            }

            if ($this->filled('fine_id')) {
                $fine = Fine::query()->find($this->string('fine_id')->toString());
                $fine === null
                    ? $validator->errors()->add('fine_id', __('No such fine in this group.'))
                    : $this->target = StkTarget::fine($fine);
            } elseif ($this->filled('loan_id')) {
                $loan = Loan::query()->find($this->string('loan_id')->toString());
                $loan === null
                    ? $validator->errors()->add('loan_id', __('No such loan in this group.'))
                    : $this->target = StkTarget::loan($loan);
            } else {
                $schedule = ContributionSchedule::query()->find($this->string('schedule_id')->toString());
                $schedule === null
                    ? $validator->errors()->add('schedule_id', __('No such contribution schedule in this group.'))
                    : $this->target = StkTarget::contribution($schedule);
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
            'schedule_id' => ['description' => 'The contribution schedule this payment is for. Send this, `fine_id` or `loan_id`.', 'example' => '01je6q4m2z0000000000000018'],
            'fine_id' => ['description' => 'One of your own fines, still owed.', 'example' => 'No-example'],
            'loan_id' => ['description' => 'Your own active loan, to repay part or all of what is owed now.', 'example' => 'No-example'],
            'amount_minor' => ['description' => 'Integer cents, in whole shillings (a multiple of 100), from KES 1 to KES 250,000.', 'example' => 100000],
            'phone' => ['description' => 'A Kenyan mobile to prompt. Defaults to your own number.', 'example' => 'No-example'],
        ];
    }

    public function target(): StkTarget
    {
        return $this->target ?? StkTarget::contribution(ContributionSchedule::query()->findOrFail($this->string('schedule_id')->toString()));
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
