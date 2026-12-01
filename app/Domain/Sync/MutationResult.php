<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use JsonSerializable;

/**
 * The answer for one pushed mutation, in the wire format of SPEC §14.
 */
final readonly class MutationResult implements JsonSerializable
{
    public function __construct(
        public string $id,
        public MutationStatus $status,
        public ?string $code = null,
        public ?string $message = null,
    ) {}

    /**
     * @return array{id: string, status: string, code?: string, message?: string}
     */
    public function jsonSerialize(): array
    {
        $result = ['id' => $this->id, 'status' => $this->status->value];

        if ($this->code !== null) {
            $result['code'] = $this->code;
        }

        if ($this->message !== null) {
            $result['message'] = $this->message;
        }

        return $result;
    }
}
