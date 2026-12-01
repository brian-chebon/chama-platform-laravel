<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Domain\Groups\Enums\MembershipRole;
use App\Domain\Identity\PhoneNumber;
use App\Rules\ValidPhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class InviteMemberRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:32', new ValidPhoneNumber],
            'email' => ['nullable', 'email', 'max:255'],
            'role' => ['sometimes', Rule::enum(MembershipRole::class)],
        ];
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
    }

    public function phone(): PhoneNumber
    {
        return PhoneNumber::parse($this->string('phone')->toString());
    }

    public function email(): ?string
    {
        $email = $this->string('email')->trim()->lower()->toString();

        return $email === '' ? null : $email;
    }

    public function role(): MembershipRole
    {
        return $this->enum('role', MembershipRole::class) ?? MembershipRole::Member;
    }
}
