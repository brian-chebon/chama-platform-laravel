<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class BroadcastAuthRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // The Pusher protocol's socket id ("123.456") and one of the two private channel kinds (SPEC §15).
            'socket_id' => ['required', 'string', 'regex:/^\d+\.\d+$/'],
            'channel_name' => ['required', 'string', 'regex:/^private-(user|group)\.[0-9A-Za-z]{1,26}$/'],
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function bodyParameters(): array
    {
        return [
            'socket_id' => ['description' => 'The socket id Reverb gave the connection (`pusher:connection_established`).', 'example' => '123456.7890123'],
            'channel_name' => ['description' => 'The channel to join: `private-user.{your id}` or `private-group.{group id}` for a group you are an active member of.', 'example' => 'private-group.01JRGD8M0000000000000000G1'],
        ];
    }
}
