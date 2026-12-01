import { usePage } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { useTrans } from '@/hooks/use-trans';

/**
 * Explains why an official was sent to the security page (SPEC §12). Shown only while they still need to turn on
 * two-factor authentication.
 */
export function TwoFactorRequiredNotice() {
    const { twoFactorRequired } = usePage().props;
    const t = useTrans();

    if (!twoFactorRequired) {
        return null;
    }

    return (
        <Alert>
            <ShieldAlert />
            <AlertTitle>{t('Turn on two-factor authentication')}</AlertTitle>
            <AlertDescription>
                {t(
                    'You are an official of a group, so your account needs a second step at sign-in. Turn it on below to open the rest of the app.',
                )}
            </AlertDescription>
        </Alert>
    );
}
