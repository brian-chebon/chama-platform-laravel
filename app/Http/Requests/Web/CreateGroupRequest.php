<?php

declare(strict_types=1);

namespace App\Http\Requests\Web;

use App\Domain\Groups\Enums\GroupType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateGroupRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:100'],
            'type' => ['required', Rule::enum(GroupType::class)],
            'locale' => ['sometimes', 'in:en,sw'],
        ];
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
    }

    public function type(): GroupType
    {
        return $this->enum('type', GroupType::class) ?? GroupType::Chama;
    }

    public function locale(): string
    {
        return $this->string('locale', 'en')->toString();
    }
}
