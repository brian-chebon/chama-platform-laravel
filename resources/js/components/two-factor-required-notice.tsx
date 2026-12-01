import { usePage } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

/**
 * Explains why an official was sent to the security page (SPEC §12). Shown only while they still need to turn on
 * two-factor authentication.
 */
export function TwoFactorRequiredNotice() {
    const { twoFactorRequired } = usePage().props;

    if (!twoFactorRequired) {
        return null;
    }

    return (
        <Alert>
            <ShieldAlert />
            <AlertTitle>Turn on two-factor authentication</AlertTitle>
            <AlertDescription>
                You are an official of a group, so your account needs a second
                step at sign-in. Turn it on below to open the rest of the app.
            </AlertDescription>
        </Alert>
    );
}
