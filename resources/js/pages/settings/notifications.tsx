import { Form, Head } from '@inertiajs/react';
import NotificationPreferenceController from '@/actions/App/Http/Controllers/Settings/NotificationPreferenceController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import type { Translate } from '@/hooks/use-trans';
import { useTrans } from '@/hooks/use-trans';
import { edit as editNotifications } from '@/routes/notification-preferences';

type Channel = 'push' | 'sms' | 'mail';

type Props = {
    preferences: Record<string, Partial<Record<Channel, boolean>>>;
    reachable: Record<Channel, boolean>;
};

function typeLabel(type: string, t: Translate): string {
    switch (type) {
        case 'payment_confirmed':
            return t('M-Pesa payment received');
        case 'contribution_reminder':
            return t('Contribution due in two days');
        case 'approval_needed':
            return t('Your approval is needed (officials)');
        case 'fine_charged':
            return t('Fine charged');
        case 'meeting_scheduled':
            return t('Meeting scheduled');
        case 'guarantee_called':
            return t('A loan I guarantee is being written off');
        case 'monthly_note':
            return t('My monthly note');
        default:
            return type;
    }
}

function channelLabel(channel: Channel, t: Translate): string {
    switch (channel) {
        case 'push':
            return t('Phone app');
        case 'sms':
            return t('Text message');
        case 'mail':
            return t('Email');
    }
}

export default function NotificationSettings({
    preferences,
    reachable,
}: Props) {
    const t = useTrans();

    return (
        <>
            <Head title={t('Notifications')} />
            <h1 className="sr-only">{t('Notifications')}</h1>
            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('Notifications')}
                    description={t(
                        'Every message is in your inbox. Choose which also reach you by phone app, text or email.',
                    )}
                />
                <Form
                    {...NotificationPreferenceController.update.form()}
                    className="space-y-4"
                >
                    {({ processing }) => (
                        <>
                            {Object.entries(preferences).map(
                                ([type, channels]) => (
                                    <fieldset
                                        key={type}
                                        className="space-y-2 rounded-lg border p-3"
                                    >
                                        <legend className="px-1 text-sm font-medium">
                                            {typeLabel(type, t)}
                                        </legend>
                                        {(
                                            Object.keys(channels) as Channel[]
                                        ).map((channel) => (
                                            <label
                                                key={channel}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <input
                                                    type="checkbox"
                                                    name={`preferences[${type}][${channel}]`}
                                                    value="1"
                                                    defaultChecked={
                                                        channels[channel]
                                                    }
                                                    className="size-4"
                                                />
                                                {channelLabel(channel, t)}
                                                {!reachable[channel] && (
                                                    <span className="text-muted-foreground">
                                                        {t(
                                                            '(not set up for you yet)',
                                                        )}
                                                    </span>
                                                )}
                                            </label>
                                        ))}
                                    </fieldset>
                                ),
                            )}
                            <Button disabled={processing}>{t('Save')}</Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

NotificationSettings.layout = {
    breadcrumbs: [{ title: 'Notifications', href: editNotifications() }],
};
