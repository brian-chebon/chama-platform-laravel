<?php

declare(strict_types=1);

namespace App\Domain\Ai\Data;

/**
 * What a minutes summary is made from: the officials' notes or a transcript, and enough about the meeting to name
 * the owners of action items.
 */
final readonly class MinutesInput
{
    /**
     * @param  list<string>  $members  the names of the members, so owners are written as the group knows them
     */
    public function __construct(
        public string $groupName,
        public string $meetingTitle,
        public string $meetingDate,
        public array $members,
        public string $notes,
    ) {}
}
