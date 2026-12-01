<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\PhoneNumber;
use App\Rules\ValidPhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SendOtpRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:32', new ValidPhoneNumber],
        ];
    }

    public function phone(): PhoneNumber
    {
        return PhoneNumber::parse($this->string('phone')->toString());
    }

    /**
     * What the API docs say about each parameter (Scribe reads this; validation uses rules()).
     *
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'phone' => ['description' => 'The member\'s phone number. Kenyan numbers may be written as 07XX XXX XXX, 2547XXXXXXXX or +2547XXXXXXXX; other countries need their + prefix.', 'example' => '+2547XXXXXXXX'],
        ];
    }
}
