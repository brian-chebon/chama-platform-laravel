<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\Broadcast;

/**
 * Turns live updates on for one test (phpunit.xml keeps BROADCAST_CONNECTION=null). The channels in
 * routes/channels.php were registered on the null broadcaster at boot, so they are registered again on Reverb's.
 * Nothing connects anywhere: signing a channel join is local, and broadcasting itself is faked or queued.
 */
trait InteractsWithRealtime
{
    protected function turnOnRealtime(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.options.host' => 'reverb',
            'broadcasting.connections.reverb.public' => ['host' => 'ws.chama.test', 'port' => 443, 'scheme' => 'https'],
        ]);
        Broadcast::purge('reverb');
        require base_path('routes/channels.php');
    }
}
