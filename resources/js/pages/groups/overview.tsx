import { Head, Link, usePage } from '@inertiajs/react';
import { BarChart } from '@/components/bar-chart';
import Heading from '@/components/heading';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useLiveReload } from '@/hooks/use-live';
import { useTrans } from '@/hooks/use-trans';
import { moneyTone } from '@/lib/money';
import { index as approvals } from '@/routes/groups/approvals';
import { index as contributions } from '@/routes/groups/contributions';
import { index as loans } from '@/routes/groups/loans';
import { index as reconciliation } from '@/routes/groups/reconciliation';
import type { Money } from '@/types';

type Month = {
    month: string;
    label: string;
    mpesa: Money;
    cash: Money;
    collected: Money;
    cash_at_end: Money;
};

type Props = {
    as_of: string;
    cash: { mpesa: Money; cash: Money; total: Money; suspense: Money };
    months: Month[];
    arrears: {
        total: Money;
        members_behind: number;
        members: {
            member_id: string;
            name: string;
            member_no: string;
            arrears: Money;
        }[];
    };
    loan_book: {
        loans: number;
        outstanding: Money;
        at_risk: Money;
        par30_bp: number;
        aging: { key: string; loans: number; principal: Money }[];
        by_status: Record<string, number>;
    };
};

/** PAR30 in basis points as a percentage with one decimal, the way the reports page shows it. */
export function percent(bp: number): string {
    return `${(bp / 100).toFixed(1)}%`;
}

export default function GroupOverview({
    as_of,
    cash,
    months,
    arrears,
    loan_book,
}: Props) {
    const t = useTrans();
    const { currentGroup } = usePage().props;
    const group = currentGroup?.id ?? '';
    // New money moves the cash and the arrears (SPEC §15).
    useLiveReload(
        group,
        ['ContributionRecorded'],
        ['cash', 'months', 'arrears'],
    );

    const agingLabels: Record<string, string> = {
        current: t('Not late'),
        '1_30': t('1–30 days late'),
        '31_60': t('31–60 days late'),
        '61_90': t('61–90 days late'),
        over_90: t('Over 90 days late'),
    };
    const statusLabels: Record<string, string> = {
        draft: t('Draft'),
        submitted: t('Submitted'),
        approved: t('Approved'),
        rejected: t('Rejected'),
        cancelled: t('Cancelled'),
        active: t('Active'),
        repaid: t('Repaid'),
        defaulted: t('Defaulted'),
        written_off: t('Written off'),
    };

    const tiles: [string, Money, string | null][] = [
        [t('Cash in hand and paybill'), cash.total, null],
        [t('M-Pesa paybill'), cash.mpesa, null],
        [t('Cash with the treasurer'), cash.cash, null],
        [
            t('Waiting to be allocated'),
            cash.suspense,
            reconciliation(group).url,
        ],
    ];

    return (
        <>
            <Head title={t('Overview')} />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <Heading
                    title={t('Overview')}
                    description={t('Officials only. Figures as of :date.', {
                        date: as_of,
                    })}
                />

                <section
                    aria-label={t('Cash')}
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                >
                    {tiles.map(([label, value, href]) => (
                        <Card key={label}>
                            <CardHeader>
                                <CardDescription>
                                    {href ? (
                                        <Link
                                            href={href}
                                            className="underline underline-offset-4"
                                        >
                                            {label}
                                        </Link>
                                    ) : (
                                        label
                                    )}
                                </CardDescription>
                                <CardTitle className="text-2xl">
                                    <span className={moneyTone(value)}>
                                        {value.formatted}
                                    </span>
                                </CardTitle>
                            </CardHeader>
                        </Card>
                    ))}
                </section>

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                {t('Contributions collected')}
                            </CardTitle>
                            <CardDescription>
                                {t(
                                    'The last twelve months, by how they were paid.',
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <BarChart
                                title={t('Contributions collected per month')}
                                rowHeader={t('Month')}
                                series={[
                                    { name: t('M-Pesa'), fill: 'fill-chart-2' },
                                    { name: t('Cash'), fill: 'fill-chart-4' },
                                ]}
                                points={months.map((m) => ({
                                    label: m.label,
                                    values: [m.mpesa.minor, m.cash.minor],
                                    formatted: [
                                        m.mpesa.formatted,
                                        m.cash.formatted,
                                    ],
                                }))}
                                tableCaption={t(
                                    'Contributions collected per month',
                                )}
                                showTable={t('Show the numbers')}
                            />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Cash at month end')}</CardTitle>
                            <CardDescription>
                                {t(
                                    'Paybill and treasurer together; this month as of today.',
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <BarChart
                                title={t('Cash at the end of each month')}
                                rowHeader={t('Month')}
                                series={[
                                    { name: t('Cash'), fill: 'fill-chart-3' },
                                ]}
                                points={months.map((m) => ({
                                    label: m.label,
                                    values: [m.cash_at_end.minor],
                                    formatted: [m.cash_at_end.formatted],
                                }))}
                                tableCaption={t(
                                    'Cash at the end of each month',
                                )}
                                showTable={t('Show the numbers')}
                            />
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card data-test="arrears">
                        <CardHeader>
                            <CardTitle>
                                {t('Arrears: :amount', {
                                    amount: arrears.total.formatted,
                                })}
                            </CardTitle>
                            <CardDescription>
                                {arrears.members_behind === 0
                                    ? t('Everyone is up to date.')
                                    : t(
                                          ':count members are behind; the most behind first.',
                                          {
                                              count: arrears.members_behind,
                                          },
                                      )}
                            </CardDescription>
                        </CardHeader>
                        {arrears.members.length > 0 && (
                            <CardContent>
                                <table className="w-full text-sm">
                                    <thead className="text-left text-muted-foreground">
                                        <tr>
                                            <th className="py-2 font-medium">
                                                {t('Member')}
                                            </th>
                                            <th className="py-2 text-right font-medium">
                                                {t('Arrears')}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {arrears.members.map((m) => (
                                            <tr
                                                key={m.member_id}
                                                className="border-t"
                                            >
                                                <td className="py-2">
                                                    {m.name}{' '}
                                                    <span className="text-muted-foreground">
                                                        {m.member_no}
                                                    </span>
                                                </td>
                                                <td className="py-2 text-right text-destructive">
                                                    {m.arrears.formatted}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                                <p className="mt-3 text-sm">
                                    <Link
                                        href={contributions(group).url}
                                        className="underline underline-offset-4"
                                    >
                                        {t('Open the contributions grid')}
                                    </Link>
                                </p>
                            </CardContent>
                        )}
                    </Card>

                    <Card data-test="loan-book">
                        <CardHeader>
                            <CardTitle>
                                {t('Loan book: :amount', {
                                    amount: loan_book.outstanding.formatted,
                                })}
                            </CardTitle>
                            <CardDescription>
                                {t(
                                    'Loans out: :count. PAR30 :par (:amount at risk).',
                                    {
                                        count: loan_book.loans,
                                        par: percent(loan_book.par30_bp),
                                        amount: loan_book.at_risk.formatted,
                                    },
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <table className="w-full text-sm">
                                <thead className="text-left text-muted-foreground">
                                    <tr>
                                        <th className="py-2 font-medium">
                                            {t('Oldest unpaid installment')}
                                        </th>
                                        <th className="py-2 text-right font-medium">
                                            {t('Loans')}
                                        </th>
                                        <th className="py-2 text-right font-medium">
                                            {t('Principal owed')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {loan_book.aging.map((bucket) => (
                                        <tr
                                            key={bucket.key}
                                            className="border-t"
                                        >
                                            <td className="py-2">
                                                {agingLabels[bucket.key] ??
                                                    bucket.key}
                                            </td>
                                            <td className="py-2 text-right">
                                                {bucket.loans}
                                            </td>
                                            <td className="py-2 text-right">
                                                {bucket.principal.formatted}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            <p className="text-sm text-muted-foreground">
                                {Object.entries(loan_book.by_status)
                                    .map(
                                        ([status, count]) =>
                                            `${statusLabels[status] ?? status}: ${count}`,
                                    )
                                    .join(' · ')}
                            </p>
                            <p className="flex flex-wrap gap-4 text-sm">
                                <Link
                                    href={loans(group).url}
                                    className="underline underline-offset-4"
                                >
                                    {t('Open the loans')}
                                </Link>
                                <Link
                                    href={approvals(group).url}
                                    className="underline underline-offset-4"
                                >
                                    {t('Open the approvals')}
                                </Link>
                            </p>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

GroupOverview.layout = { groupSection: 'overview' };
