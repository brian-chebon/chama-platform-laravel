<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Sms;

use RuntimeException;

/**
 * The SMS gateway did not accept a message. The message never names the recipient's number, so it is safe to log.
 */
final class SmsFailed extends RuntimeException {}
