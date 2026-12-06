import { router, usePage } from '@inertiajs/react';
import { echo } from '@laravel/echo-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { connectRealtime, debounce } from '@/lib/realtime';
import type { RealtimeSettings } from '@/lib/realtime';

type Handler<T> = (event: string, payload: T) => void;

/**
 * Listens to events on a private channel (SPEC §15) while the component is on screen. Does nothing when live updates
 * are off. Only this component's listeners are removed on unmount, so the sidebar and a page can share a channel.
 */
export function useLive<T = Record<string, unknown>>(
    channel: string | null,
    events: string[],
    onEvent: Handler<T>,
): void {
    const settings = usePage().props.realtime as RealtimeSettings | undefined;
    const handler = useRef(onEvent);
    const key = events.join('|');

    useEffect(() => {
        handler.current = onEvent;
    });

    useEffect(() => {
        if (!channel || !connectRealtime(settings)) {
            return;
        }

        const subscription = echo().private(channel);
        const listeners = key.split('|').map((event) => {
            const listener = (payload: T) => handler.current(event, payload);
            subscription.listen(`.${event}`, listener);

            return [event, listener] as const;
        });

        return () => {
            listeners.forEach(([event, listener]) =>
                subscription.stopListening(`.${event}`, listener),
            );
        };
    }, [channel, key, settings]);
}

/**
 * New inbox messages for the signed-in person, as they are created.
 */
export function useLiveInbox<T>(onMessage: (message: T) => void): void {
    const { auth, realtime } = usePage().props;
    const settings = realtime as RealtimeSettings | undefined;
    const handler = useRef(onMessage);
    const userId = auth?.user?.id;

    useEffect(() => {
        handler.current = onMessage;
    });

    useEffect(() => {
        if (userId === undefined || !connectRealtime(settings)) {
            return;
        }

        const subscription = echo().private(`user.${userId}`);
        const listener = (message: T) => handler.current(message);
        subscription.notification(listener);

        return () => {
            subscription.stopListeningForNotification(listener);
        };
    }, [userId, settings]);
}

/**
 * Reloads the current page's props (all, or `only`) when any of `events` arrives on the group's channel, at most once
 * per quiet moment. For pages that show totals: the grid, the group's home.
 */
export function useLiveReload(
    groupId: string | null | undefined,
    events: string[],
    only?: string[],
): void {
    const reload = useMemo(
        () =>
            debounce(() =>
                router.reload({
                    ...(only ? { only } : {}),
                    preserveUrl: true,
                } as Parameters<typeof router.reload>[0]),
            ),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [only?.join('|')],
    );

    useLive(groupId ? `group.${groupId}` : null, events, reload);
}

/**
 * Whether the page is connected for live updates right now: 'off' when they are turned off on the server.
 */
export function useLiveStatus(): 'off' | 'connecting' | 'connected' {
    const settings = usePage().props.realtime as RealtimeSettings | undefined;
    const [status, setStatus] = useState<'off' | 'connecting' | 'connected'>(
        settings ? 'connecting' : 'off',
    );

    useEffect(() => {
        if (!connectRealtime(settings)) {
            setStatus('off');

            return;
        }

        const connection = echo<'reverb'>().connector.pusher.connection;
        const update = () =>
            setStatus(
                connection.state === 'connected' ? 'connected' : 'connecting',
            );
        update();
        connection.bind('state_change', update);

        return () => {
            connection.unbind('state_change', update);
        };
    }, [settings]);

    return status;
}
