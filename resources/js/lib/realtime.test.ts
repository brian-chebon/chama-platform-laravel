import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';

const echoState = vi.hoisted(() => ({
    configured: false,
    options: null as unknown,
}));

vi.mock('@laravel/echo-react', () => ({
    echoIsConfigured: () => echoState.configured,
    configureEcho: (options: unknown) => {
        echoState.configured = true;
        echoState.options = options;
    },
}));

import { connectRealtime, debounce } from './realtime';

describe('connectRealtime', () => {
    beforeEach(() => {
        echoState.configured = false;
        echoState.options = null;
    });

    it('stays off when the server sends no settings', () => {
        expect(connectRealtime(null)).toBe(false);
        expect(connectRealtime(undefined)).toBe(false);
        expect(echoState.configured).toBe(false);
    });

    it('configures Reverb from the settings the page was given', () => {
        expect(
            connectRealtime({
                broadcaster: 'reverb',
                key: 'abc',
                host: 'chama.example',
                port: 443,
                scheme: 'https',
            }),
        ).toBe(true);
        expect(echoState.options).toEqual({
            broadcaster: 'reverb',
            key: 'abc',
            wsHost: 'chama.example',
            wsPort: 443,
            wssPort: 443,
            forceTLS: true,
            enabledTransports: ['ws', 'wss'],
        });
    });

    it('configures once, whatever later pages send', () => {
        connectRealtime({
            broadcaster: 'reverb',
            key: 'first',
            host: 'localhost',
            port: 8080,
            scheme: 'http',
        });
        connectRealtime({
            broadcaster: 'reverb',
            key: 'second',
            host: 'other',
            port: 1,
            scheme: 'https',
        });

        expect(echoState.options).toMatchObject({
            key: 'first',
            forceTLS: false,
        });
    });
});

describe('debounce', () => {
    it('runs once after a burst', () => {
        vi.useFakeTimers();
        const run = vi.fn();
        const later = debounce(run, 100);

        later();
        later();
        later();
        vi.advanceTimersByTime(99);
        expect(run).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1);
        expect(run).toHaveBeenCalledTimes(1);
        vi.useRealTimers();
    });
});
