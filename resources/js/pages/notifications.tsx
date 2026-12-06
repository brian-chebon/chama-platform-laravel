import { Form, Head, Link } from '@inertiajs/react';
import NotificationController from '@/actions/App/Http/Controllers/Web/NotificationController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { edit as editNotifications } from '@/routes/notification-preferences';

type Message = {
    id: string;
    type: string | null;
    group: { id: string | null; name: string | null };
    title: string;
    body: string;
    path: string;
    read_at: string | null;
    created_at: string | null;
};

/** Where a message opens on the web: its group's page for the kind of message. */
function webPath(message: Message): string {
    const group = message.group.id
        ? `/groups/${message.group.id}`
        : '/dashboard';

    switch (message.path) {
        case '/fines':
            return `${group}/fines`;
        case '/meetings':
            return `${group}/meetings`;
        case '/loans':
            return `${group}/loans`;
        case '/reports':
            return `${group}/reports`;
        default:
            return group;
    }
}

export default function Notifications({
    notifications,
}: {
    notifications: Message[];
}) {
    const t = useTrans();
    const unread = notifications.filter((n) => n.read_at === null).length;

    return (
        <>
            <Head title={t('Notifications')} />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <Heading
                        title={t('Notifications')}
                        description={t(
                            'Messages from all your groups. Choose how each kind reaches you in Settings.',
                        )}
                    />
                    <div className="flex gap-2">
                        <Button size="sm" variant="outline" asChild>
                            <Link href={editNotifications()}>
                                {t('Settings')}
                            </Link>
                        </Button>
                        {unread > 0 && (
                            <Form {...NotificationController.update.form()}>
                                {({ processing }) => (
                                    <Button size="sm" disabled={processing}>
                                        {t('Mark all read')}
                                    </Button>
                                )}
                            </Form>
                        )}
                    </div>
                </div>
                {notifications.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('No messages yet.')}
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border text-sm">
                        {notifications.map((n) => (
                            <li key={n.id}>
                                <Link
                                    href={webPath(n)}
                                    className="block px-3 py-2 hover:bg-muted/50"
                                >
                                    <span
                                        className={
                                            n.read_at === null
                                                ? 'font-semibold'
                                                : undefined
                                        }
                                    >
                                        {n.group.name
                                            ? `${n.group.name}: `
                                            : ''}
                                        {n.title}
                                    </span>
                                    <span className="block text-muted-foreground">
                                        {n.body}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}
