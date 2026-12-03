import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { Check, Contrast, Minus, X } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { useTrans } from '@/hooks/use-trans';
import type { Translate } from '@/hooks/use-trans';
import { dueDateLabel, periodHeading } from '@/lib/periods';
import { cn } from '@/lib/utils';
import type { GridCell, Money, Standing } from '@/types';

export type GridRow = {
    member: { id: string; member_no: string; name: string; status: string };
    cells: GridCell[];
} & Partial<Standing>;

type Props = {
    due: string[];
    earlier: number;
    frequency: string;
    rows: GridRow[];
    /** The "paid in full" count under each period, for officials who see every member. */
    showTotals: boolean;
};

const looks: Record<
    GridCell['status'],
    { icon: LucideIcon; className: string; legend: string }
> = {
    paid: {
        icon: Check,
        className:
            'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
        legend: 'Fully paid',
    },
    part: {
        icon: Contrast,
        className:
            'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-300',
        legend: 'Part paid',
    },
    unpaid: {
        icon: X,
        className: 'bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-300',
        legend: 'Unpaid',
    },
    none: {
        icon: Minus,
        className: 'text-muted-foreground',
        legend: 'Nothing due',
    },
};

function cellLabel(cell: GridCell, t: Translate): string {
    switch (cell.status) {
        case 'paid':
            return t(':amount paid', { amount: cell.covered.formatted });
        case 'part':
            return t(':covered of :expected paid', {
                covered: cell.covered.formatted,
                expected: cell.expected.formatted,
            });
        case 'unpaid':
            return t(':amount unpaid', { amount: cell.expected.formatted });
        default:
            return t('Nothing due');
    }
}

function Mark({
    status,
    label,
}: {
    status: GridCell['status'];
    label?: string;
}) {
    const { icon: Icon, className } = looks[status];

    return (
        <span
            className={cn(
                'inline-flex size-7 items-center justify-center rounded-md',
                className,
            )}
            title={label}
        >
            <Icon className="size-4" aria-hidden />
            {label && <span className="sr-only">{label}</span>}
        </span>
    );
}

function StandingCell({
    paid,
    arrears,
    advance,
    t,
}: Partial<Standing> & { t: Translate }) {
    if (arrears && arrears.minor > 0) {
        return <span className="text-destructive">{arrears.formatted}</span>;
    }

    if (advance && advance.minor > 0) {
        return <span>{t(':amount ahead', { amount: advance.formatted })}</span>;
    }

    return (
        <span className="text-muted-foreground">
            {paid ? t('Up to date') : '—'}
        </span>
    );
}

/**
 * Members × periods for one schedule (SPEC §16). Each member's payments cover their periods oldest first, so a row
 * always adds up to the Paid and Arrears columns at its end. On a narrow screen the member column stays put and the
 * grid opens scrolled to the end, on the latest periods and the totals; older periods are to the left.
 */
export function ContributionGrid({
    due,
    earlier,
    frequency,
    rows,
    showTotals,
}: Props) {
    const t = useTrans();
    const { locale } = usePage().props;
    const money = (value: Money | undefined) => value?.formatted ?? '—';
    const scroller = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (scroller.current) {
            scroller.current.scrollLeft = scroller.current.scrollWidth;
        }
    }, [due]);

    return (
        <div className="min-w-0 space-y-2">
            <ul
                className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground"
                aria-label={t('Key')}
            >
                {(Object.keys(looks) as GridCell['status'][]).map((status) => (
                    <li key={status} className="flex items-center gap-1.5">
                        <Mark status={status} />
                        {t(looks[status].legend)}
                    </li>
                ))}
            </ul>

            <div ref={scroller} className="overflow-x-auto rounded-xl border">
                <table className="w-full text-sm" data-test="contribution-grid">
                    <caption className="sr-only">
                        {t('Contributions by member and period')}
                    </caption>
                    <thead className="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th
                                scope="col"
                                className="sticky left-0 z-10 bg-muted px-3 py-2 text-left font-medium"
                            >
                                {t('Member')}
                            </th>
                            {due.map((date) => {
                                const heading = periodHeading(
                                    date,
                                    frequency,
                                    locale,
                                );

                                return (
                                    <th
                                        key={date}
                                        scope="col"
                                        className="px-1 py-1.5 text-center leading-tight font-medium"
                                    >
                                        <abbr
                                            title={dueDateLabel(date, locale)}
                                            className="no-underline"
                                        >
                                            <span className="block">
                                                {heading.top}
                                            </span>
                                            <span className="block text-xs font-normal">
                                                {heading.bottom}
                                            </span>
                                        </abbr>
                                    </th>
                                );
                            })}
                            <th
                                scope="col"
                                className="px-3 py-2 text-right font-medium"
                            >
                                {t('Paid')}
                            </th>
                            <th
                                scope="col"
                                className="px-3 py-2 text-right font-medium"
                            >
                                {t('Arrears')}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr key={row.member.id} className="border-t">
                                <th
                                    scope="row"
                                    className="sticky left-0 z-10 bg-background px-3 py-2 text-left font-normal whitespace-nowrap"
                                >
                                    <span className="mr-2 text-muted-foreground tabular-nums">
                                        {row.member.member_no}
                                    </span>
                                    {row.member.name}
                                    {row.member.status === 'suspended' && (
                                        <Badge
                                            variant="destructive"
                                            className="ml-2"
                                        >
                                            {t('Suspended')}
                                        </Badge>
                                    )}
                                </th>
                                {row.cells.map((cell, i) => (
                                    <td
                                        key={due[i]}
                                        className="px-1 py-1 text-center"
                                    >
                                        <Mark
                                            status={cell.status}
                                            label={cellLabel(cell, t)}
                                        />
                                    </td>
                                ))}
                                <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">
                                    {money(row.paid)}
                                </td>
                                <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">
                                    <StandingCell {...row} t={t} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                    {showTotals && rows.length > 1 && due.length > 0 && (
                        <tfoot className="border-t bg-muted/30 text-muted-foreground">
                            <tr>
                                <th
                                    scope="row"
                                    className="sticky left-0 z-10 bg-muted px-3 py-2 text-left font-medium"
                                >
                                    {t('Paid in full')}
                                </th>
                                {due.map((date, i) => {
                                    const owed = rows.filter(
                                        (row) =>
                                            row.cells[i] &&
                                            row.cells[i].status !== 'none',
                                    );
                                    const paid = owed.filter(
                                        (row) => row.cells[i].status === 'paid',
                                    );

                                    return (
                                        <td
                                            key={date}
                                            className="px-1 py-2 text-center text-xs tabular-nums"
                                        >
                                            {`${paid.length}/${owed.length}`}
                                        </td>
                                    );
                                })}
                                <td colSpan={2} />
                            </tr>
                        </tfoot>
                    )}
                </table>
            </div>

            {due.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('No period of this schedule is due yet.')}
                </p>
            ) : (
                earlier > 0 && (
                    <p className="text-xs text-muted-foreground">
                        {t(
                            'Showing the last :count periods. Paid and Arrears also count the :earlier before them.',
                            { count: due.length, earlier },
                        )}
                    </p>
                )
            )}
        </div>
    );
}
