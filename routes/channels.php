<?php

declare(strict_types=1);

use App\Domain\Realtime\Channels\GroupChannel;
use App\Domain\Realtime\Channels\UserChannel;
use Illuminate\Support\Facades\Broadcast;

// Private channels (SPEC §15). The web signs in through /broadcasting/auth, the app through
// POST /api/v1/broadcasting/auth with its token.
Broadcast::channel('user.{userId}', UserChannel::class);
Broadcast::channel('group.{groupId}', GroupChannel::class);
