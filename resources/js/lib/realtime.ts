import { configureEcho, echoIsConfigured } from '@laravel/echo-react';

/**
 * Where the page connects for live updates (SPEC §15), shared by HandleInertiaRequests as `realtime`. It is read at
 * run time rather than from VITE_ variables, so one built image works on any host. Null when live updates are off.
 */
export type RealtimeSettings = {
    broadcaster: 'reverb';
    key: string;
    host: string;
    port: number;
    scheme: 'http' | 'https';
} | null;

/**
 * Configures Echo once, from the first page's settings. Returns whether live updates are available; when they are
 * not, pages keep working as before and show changes on the next visit.
 */
export function connectRealtime(
    settings: RealtimeSettings | undefined,
): boolean {
    if (echoIsConfigured()) {
        return true;
    }

    if (!settings) {
        return false;
    }

    configureEcho({
        broadcaster: 'reverb',
        key: settings.key,
        wsHost: settings.host,
        wsPort: settings.port,
        wssPort: settings.port,
        forceTLS: settings.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
    });

    return true;
}

/**
 * Runs `run` once things go quiet for `wait` ms: ten cash payments recorded in a row reload the page once.
 */
export function debounce(run: () => void, wait = 400): () => void {
    let timer: ReturnType<typeof setTimeout> | undefined;

    return () => {
        clearTimeout(timer);
        timer = setTimeout(run, wait);
    };
}
