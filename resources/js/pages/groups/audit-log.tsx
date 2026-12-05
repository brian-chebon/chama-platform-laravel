import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { useTrans } from '@/hooks/use-trans';

type Entry = {
    id: string;
    at: string;
    who: string | null;
    action: string;
    channel: 'web' | 'api';
    outcome: 'done' | 'refused' | 'failed';
    ip: string | null;
};

type Props = {
    entries: {
        data: Entry[];
        next_page_url: string | null;
        prev_page_url: string | null;
    };
};

export default function AuditLog({ entries }: Props) {
    const t = useTrans();
    const when = new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
    const outcome = {
        done: t('Done'),
        refused: t('Refused'),
        failed: t('Failed'),
    } as const;

    return (
        <>
            <Head title={t('Audit log')} />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <Heading
                    title={t('Audit log')}
                    description={t(
                        'Everything the officials asked the group to do, on the web or in the app, and how it went. It records what was done to which record, never what was typed.',
                    )}
                />

                {entries.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('Nothing yet.')}
                    </p>
                ) : (
                    <table className="w-full text-sm">
                        <thead className="text-left text-muted-foreground">
                            <tr>
                                <th className="py-1.5 font-medium">
                                    {t('When')}
                                </th>
                                <th className="py-1.5 font-medium">
                                    {t('Who')}
                                </th>
                                <th className="py-1.5 font-medium">
                                    {t('What')}
                                </th>
                                <th className="py-1.5 font-medium">
                                    {t('Outcome')}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {entries.data.map((entry) => (
                                <tr key={entry.id} className="border-t">
                                    <td className="py-1.5 whitespace-nowrap tabular-nums">
                                        {when.format(new Date(entry.at))}
                                    </td>
                                    <td className="py-1.5">
                                        {entry.who ?? t('A former official')}
                                    </td>
                                    <td className="py-1.5">
                                        {entry.action}
                                        <span className="ml-2 text-xs text-muted-foreground">
                                            {entry.channel === 'api'
                                                ? t('app')
                                                : t('web')}
                                        </span>
                                    </td>
                                    <td className="py-1.5">
                                        <Badge
                                            variant={
                                                entry.outcome === 'done'
                                                    ? 'secondary'
                                                    : 'destructive'
                                            }
                                        >
                                            {outcome[entry.outcome]}
                                        </Badge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}

                <div className="flex gap-4 text-sm">
                    {entries.prev_page_url && (
                        <Link
                            href={entries.prev_page_url}
                            className="underline underline-offset-4"
                        >
                            {t('Newer')}
                        </Link>
                    )}
                    {entries.next_page_url && (
                        <Link
                            href={entries.next_page_url}
                            className="underline underline-offset-4"
                        >
                            {t('Older')}
                        </Link>
                    )}
                </div>
            </div>
        </>
    );
}

AuditLog.layout = { groupSection: 'audit-log' };
