<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\DevicePlatform;
use App\Domain\Identity\Otp\OtpBroker;
use App\Domain\Identity\PhoneNumber;
use App\Rules\ValidPhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class VerifyOtpRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:32', new ValidPhoneNumber],
            'code' => ['required', 'string', 'regex:/^\d{'.OtpBroker::LENGTH.'}$/'],
            // Shown in the device list, e.g. "Pixel 8" or "Wanjiku's iPhone".
            'device_name' => ['required', 'string', 'max:100'],
            'platform' => ['sometimes', Rule::enum(DevicePlatform::class)],
        ];
    }

    public function phone(): PhoneNumber
    {
        return PhoneNumber::parse($this->string('phone')->toString());
    }

    public function code(): string
    {
        return $this->string('code')->toString();
    }

    public function deviceName(): string
    {
        return $this->string('device_name')->toString();
    }

    public function platform(): ?DevicePlatform
    {
        return $this->enum('platform', DevicePlatform::class);
    }

    /**
     * What the API docs say about each parameter (Scribe reads this; validation uses rules()).
     *
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'phone' => ['description' => 'The same phone number the code was sent to.', 'example' => '+2547XXXXXXXX'],
            'code' => ['description' => 'The six-digit code from the text message.', 'example' => '123456'],
            'device_name' => ['description' => 'Shown in the person\'s device list.', 'example' => 'Pixel 8'],
            'platform' => ['description' => '`android`, `ios` or `web`.', 'example' => 'android'],
        ];
    }
}
