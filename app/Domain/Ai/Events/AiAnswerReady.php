<?php

declare(strict_types=1);

namespace App\Domain\Ai\Events;

use App\Domain\Ai\Models\AiQuestion;
use App\Domain\Realtime\LiveEvent;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * A question to the records has its answer (ready, refused or failed), on the asker's own channel: the page or the app
 * fetches it (ADR 0013). Questions are private to whoever asked, so never on the group channel.
 */
final class AiAnswerReady extends LiveEvent
{
    public readonly string $questionId;

    public readonly string $status;

    public function __construct(AiQuestion $question, public readonly string $userId)
    {
        $this->questionId = $question->id;
        $this->status = $question->status->value;
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel("user.{$this->userId}")];
    }

    /**
     * @return array{question_id: string, status: string}
     */
    public function broadcastWith(): array
    {
        return ['question_id' => $this->questionId, 'status' => $this->status];
    }
}
