<?php

declare(strict_types=1);

namespace App\Domain\Ai\Enums;

enum SummaryStatus: string
{
    case Queued = 'queued';
    case Ready = 'ready';
    case Refused = 'refused';
    case Failed = 'failed';

    public function isFinished(): bool
    {
        return $this !== self::Queued;
    }
}
