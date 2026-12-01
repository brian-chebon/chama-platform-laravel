<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\DevicePlatform;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreDeviceRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'fcm_token' => ['required', 'string', 'max:512'],
            'platform' => ['required', Rule::enum(DevicePlatform::class)],
        ];
    }

    public function fcmToken(): string
    {
        return $this->string('fcm_token')->toString();
    }

    public function platform(): DevicePlatform
    {
        return $this->enum('platform', DevicePlatform::class) ?? DevicePlatform::Android;
    }

    /**
     * What the API docs say about each parameter (Scribe reads this; validation uses rules()).
     *
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'fcm_token' => ['description' => 'The Firebase Cloud Messaging registration token for push notifications.', 'example' => 'fcm-registration-token-from-the-firebase-sdk'],
            'platform' => ['description' => '`android`, `ios` or `web`.', 'example' => 'android'],
        ];
    }
}
