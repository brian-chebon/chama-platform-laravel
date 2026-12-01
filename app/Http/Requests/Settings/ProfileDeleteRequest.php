<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ProfileDeleteRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => $this->currentPasswordRules(),
        ];
    }

    /**
     * Group members can't delete their account yet: their ledger lines must stay, so deleting will anonymise the
     * person instead (CLAUDE.md rule 6). TODO: replace this guard with anonymisation in the Phase 3 security pass.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $user = $this->user();

                if ($user !== null && $user->memberships()->exists()) {
                    $validator->errors()->add(
                        'password',
                        'Your account holds group records, so it can\'t be deleted yet.',
                    );
                }
            },
        ];
    }
}
