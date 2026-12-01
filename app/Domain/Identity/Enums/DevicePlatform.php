<?php

declare(strict_types=1);

namespace App\Domain\Identity\Enums;

/**
 * Where the app runs. Push uses FCM on all three.
 */
enum DevicePlatform: string
{
    case Android = 'android';
    case Ios = 'ios';
    case Web = 'web';
}
