<?php

declare(strict_types=1);

namespace App\Domain\Groups\Enums;

enum GroupType: string
{
    case Chama = 'chama';
    case Welfare = 'welfare';
    case Sacco = 'sacco';

    public function label(): string
    {
        return match ($this) {
            self::Chama => 'Chama',
            self::Welfare => 'Welfare group',
            self::Sacco => 'SACCO',
        };
    }
}
