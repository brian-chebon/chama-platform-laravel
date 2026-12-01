import { usePage } from '@inertiajs/react';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/**
 * Says the data is made up (SPEC §25). Shown only when the server runs in demo mode.
 */
export function DemoBanner({ className }: { className?: string }) {
    const { demo } = usePage().props;
    const t = useTrans();

    if (!demo) {
        return null;
    }

    return (
        <p
            role="note"
            className={cn(
                'bg-amber-100 px-4 py-2 text-center text-sm text-amber-950 dark:bg-amber-950 dark:text-amber-100',
                className,
            )}
        >
            {t(
                'This is a demo. Every group, person and amount here is made up, and the data starts again every night at 03:00 EAT.',
            )}
        </p>
    );
}
