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
            // Officials invite by phone only; a person sets their own email (see InviteMember). Refused, not ignored,
            // so a client that sends one finds out.
            'email' => ['prohibited'],
            'role' => ['sometimes', Rule::enum(MembershipRole::class)],
        ];
    }

    /**
     * For the API docs (Scribe).
     *
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'name' => ['description' => 'Used only if the number is new to the platform; an existing person keeps their own name.', 'example' => 'Amani Mfano'],
            'phone' => ['description' => 'A Kenyan mobile in any common form, or any number with its + prefix.', 'example' => '+2547XXXXXXXX'],
            'role' => ['description' => '`member` (the default), `treasurer`, `secretary` or `chairperson`. Only the chairperson can invite officials.', 'example' => 'member'],
            'email' => ['description' => 'Refused. A person sets their own email, because password reset trusts it.', 'example' => 'No-example'],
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

    public function role(): MembershipRole
    {
        return $this->enum('role', MembershipRole::class) ?? MembershipRole::Member;
    }
}
