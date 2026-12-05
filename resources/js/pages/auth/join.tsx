import { Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';

type Props = {
    storeUrl: string | null;
};

/**
 * The page behind a join link (app SPEC §3.11) when the phone has no app to open it. It names no group and no person:
 * anyone with the link sees the same page.
 */
export default function Join({ storeUrl }: Props) {
    const t = useTrans();

    return (
        <>
            <Head title={t('You have been invited to a group')} />

            <div className="space-y-6 text-center">
                <p className="text-sm">
                    {t(
                        'Get the app on the phone the text came to, sign in with that number, and the invitation will be waiting on the home screen. Then open this link again, or answer it there.',
                    )}
                </p>

                {storeUrl !== null && (
                    <Button asChild className="w-full">
                        <a href={storeUrl}>{t('Get the app on Google Play')}</a>
                    </Button>
                )}
            </div>
        </>
    );
}

Join.layout = {
    title: 'You have been invited to a group',
};
