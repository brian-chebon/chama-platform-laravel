import { Form, Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';
import { login } from '@/routes';

type Props = {
    state: 'ready' | 'confirmed' | 'outdated' | 'taken' | 'expired';
    email: string | null;
    needsPassword: boolean;
    confirmUrl: string | null;
};

/**
 * The page behind the link mailed to an address someone wants to add (SPEC §12). Opening the link only shows this
 * page; the button confirms, so a mail scanner that follows links can't.
 */
export default function ConfirmEmail({
    state,
    email,
    needsPassword,
    confirmUrl,
}: Props) {
    const t = useTrans();

    const messages: Record<Exclude<Props['state'], 'ready'>, string> = {
        confirmed: t('This email address is already confirmed.'),
        outdated: t(
            'This link is for an email address you have since changed. Use the newest link, or ask for a new one in the app.',
        ),
        taken: t('This email address already belongs to another account.'),
        expired: t('This link has expired. Ask for a new one in the app.'),
    };

    return (
        <>
            <Head title={t('Confirm your email address')} />

            {state === 'ready' && confirmUrl !== null ? (
                <Form
                    action={confirmUrl}
                    method="post"
                    className="space-y-6 text-center"
                >
                    {({ processing }) => (
                        <>
                            <p className="text-sm">
                                {t('Use :email as your email address?', {
                                    email: email ?? '',
                                })}
                            </p>

                            {needsPassword && (
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'Next, choose a password so you can also sign in to the web app.',
                                    )}
                                </p>
                            )}

                            <Button
                                className="w-full"
                                disabled={processing}
                                data-test="confirm-email-button"
                            >
                                {processing && <Spinner />}
                                {t('Confirm email address')}
                            </Button>
                        </>
                    )}
                </Form>
            ) : (
                <div className="space-y-6 text-center">
                    <p className="text-sm" role="status">
                        {messages[state as keyof typeof messages]}
                    </p>

                    <TextLink href={login()} className="text-sm">
                        {t('Go to sign in')}
                    </TextLink>
                </div>
            )}
        </>
    );
}

ConfirmEmail.layout = {
    title: 'Confirm your email address',
};
