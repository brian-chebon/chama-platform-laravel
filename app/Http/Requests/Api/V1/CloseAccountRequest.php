<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Otp\OtpBroker;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class CloseAccountRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^\d{'.OtpBroker::LENGTH.'}$/'],
        ];
    }

    public function code(): string
    {
        return $this->string('code')->toString();
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function bodyParameters(): array
    {
        return [
            'code' => ['description' => 'A sign-in code just texted to your own phone (`POST auth/otp/request`).', 'example' => '123456'],
        ];
    }
}
