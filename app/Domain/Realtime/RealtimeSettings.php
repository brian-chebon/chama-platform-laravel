<?php

declare(strict_types=1);

namespace App\Domain\Realtime;

/**
 * What a browser or the app needs to connect to Reverb (SPEC §15): the public key and where to connect. Never the
 * secret, which only this server uses to sign channel sign-ins. Null when live updates are off.
 */
final class RealtimeSettings
{
    /**
     * @return array{broadcaster: string, key: string, host: string, port: int, scheme: string}|null
     */
    public function forClients(): ?array
    {
        if (config('broadcasting.default') !== 'reverb') {
            return null;
        }

        $key = config('broadcasting.connections.reverb.key');
        $host = config('broadcasting.connections.reverb.public.host');

        if (! is_string($key) || $key === '' || ! is_string($host) || $host === '') {
            return null;
        }

        return [
            'broadcaster' => 'reverb',
            'key' => $key,
            'host' => $host,
            'port' => config()->integer('broadcasting.connections.reverb.public.port'),
            'scheme' => config()->string('broadcasting.connections.reverb.public.scheme'),
        ];
    }

    /**
     * The WebSocket origin for the Content Security Policy's connect-src, e.g. `wss://chama.example:443`.
     */
    public function socketOrigin(): ?string
    {
        $settings = $this->forClients();

        if ($settings === null) {
            return null;
        }

        $scheme = $settings['scheme'] === 'https' ? 'wss' : 'ws';

        return "{$scheme}://{$settings['host']}:{$settings['port']}";
    }
}
