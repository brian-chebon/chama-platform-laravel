import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useLiveReload } from '@/hooks/use-live';
import { useTrans } from '@/hooks/use-trans';
import { roleLabel } from '@/lib/labels';
import { moneyTone } from '@/lib/money';
import { index as loans } from '@/routes/groups/loans';
import { index as merryGoRound } from '@/routes/groups/merry-go-round';
import { pdf } from '@/routes/groups/members/statement';
import { index as reconciliation } from '@/routes/groups/reconciliation';
import type { Group, Money, Standing } from '@/types';

type Props = {
    group: Group;
    membership: {
        id: string;
        member_no: string;
        role: string;
        joined_at: string | null;
    };
    my_balances: Record<
        'savings' | 'loans' | 'fines' | 'merry_go_round',
        Money
    >;
    my_contributions: (Standing & {
        schedule: { id: string; name: string };
        next_due: { on: string; amount: Money } | null;
    })[];
    totals: Record<string, Money | number> | null;
    /** The member's latest note on a month, written by the AI from the figures in `facts` (SPEC §20c). */
    my_note: {
        month: string;
        month_name: string;
        note: string;
        facts: string[];
    } | null;
    /** Officials only: requests another official made, waiting for a second (SPEC §1). */
    approvals_waiting: {
        total: number;
        by_action: Record<string, number>;
    } | null;
};

/** Where an official decides each kind of request on the web. Fine waivers have no page yet. */
function approvalLink(action: string, group: string): string | null {
    switch (action) {
        case 'loan_approval':
            return loans(group).url;
        case 'mgr_payout':
            return merryGoRound(group).url;
        case 'receipt_allocation':
        case 'issue_resolution':
            return reconciliation(group).url;
        default:
            return null;
    }
}

const balanceLabels: Record<string, string> = {
    savings: 'My savings',
    loans: 'Loan balance',
    fines: 'Fines owed',
    merry_go_round: 'Merry-go-round',
};

const totalLabels: Record<string, string> = {
    active_members: 'Active members',
    cash_at_hand: 'Cash with the treasurer',
    mpesa: 'M-Pesa paybill',
    savings: 'Members’ savings',
    loans_outstanding: 'Loans outstanding',
    welfare_fund: 'Welfare fund',
    unallocated_receipts: 'Unallocated receipts',
};

function Amount({ value }: { value: Money | number }) {
    if (typeof value === 'number') {
        return <span>{value}</span>;
    }

    return <span className={moneyTone(value)}>{value.formatted}</span>;
}

export default function GroupHome({
    group,
    membership,
    my_balances,
    my_contributions,
    totals,
    approvals_waiting,
    my_note,
}: Props) {
    const t = useTrans();
    // Totals move as money is counted; a new request for a second official shows up too (SPEC §15).
    useLiveReload(
        group.id,
        ['ContributionRecorded'],
        ['totals', 'my_balances', 'my_contributions', 'approvals_waiting'],
    );
    const actionLabels: Record<string, string> = {
        fine_waiver: t('Fine waivers'),
        issue_resolution: t('Reconciliation issues'),
        loan_approval: t('Loans to approve'),
        mgr_payout: t('Merry-go-round payouts'),
        receipt_allocation: t('Payments to allocate'),
    };

    return (
        <>
            <Head title={group.name} />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <Heading
                        title={group.name}
                        description={t('Member :member_no', {
                            member_no: membership.member_no,
                        })}
                    />
                    <div className="flex items-center gap-2">
                        <Badge variant="secondary">
                            {t(roleLabel(membership.role))}
                        </Badge>
                        <Button asChild size="sm" variant="outline">
                            {/* A file download, so a plain link rather than an Inertia visit. */}
                            <a
                                href={
                                    pdf({
                                        group: group.id,
                                        member: membership.id,
                                    }).url
                                }
                                data-test="download-statement"
                            >
                                {t('My statement (PDF)')}
                            </a>
                        </Button>
                    </div>
                </div>

                <section
                    aria-label={t('My balances')}
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                >
                    {Object.entries(my_balances).map(([key, value]) => (
                        <Card key={key}>
                            <CardHeader>
                                <CardDescription>
                                    {t(balanceLabels[key] ?? key)}
                                </CardDescription>
                                <CardTitle className="text-2xl">
                                    <Amount value={value} />
                                </CardTitle>
                            </CardHeader>
                        </Card>
                    ))}
                </section>

                {my_note && (
                    <Card data-test="my-note">
                        <CardHeader>
                            <CardTitle>
                                {t('My month: :month', {
                                    month: my_note.month_name,
                                })}
                            </CardTitle>
                            <CardDescription>
                                {t(
                                    'Written by AI from the figures below, which come from the group’s books. If they disagree, the figures are right.',
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <p className="whitespace-pre-line">
                                {my_note.note}
                            </p>
                            <details className="text-sm text-muted-foreground">
                                <summary className="cursor-pointer">
                                    {t('The figures')}
                                </summary>
                                <ul className="mt-2 list-disc space-y-1 ps-5">
                                    {my_note.facts.map((fact) => (
                                        <li key={fact}>{fact}</li>
                                    ))}
                                </ul>
                            </details>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('My contributions')}</CardTitle>
                        <CardDescription>
                            {t(
                                'Expected so far against what you have paid, per schedule.',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {my_contributions.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    'This group has no contribution schedule yet.',
                                )}
                            </p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="text-left text-muted-foreground">
                                    <tr>
                                        <th className="py-2 font-medium">
                                            {t('Schedule')}
                                        </th>
                                        <th className="py-2 text-right font-medium">
                                            {t('Expected')}
                                        </th>
                                        <th className="py-2 text-right font-medium">
                                            {t('Paid')}
                                        </th>
                                        <th className="py-2 text-right font-medium">
                                            {t('Arrears')}
                                        </th>
                                        <th className="py-2 text-right font-medium">
                                            {t('Next due')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {my_contributions.map((row) => (
                                        <tr
                                            key={row.schedule.id}
                                            className="border-t"
                                        >
                                            <td className="py-2">
                                                {row.schedule.name}
                                            </td>
                                            <td className="py-2 text-right">
                                                {row.expected.formatted}
                                            </td>
                                            <td className="py-2 text-right">
                                                {row.paid.formatted}
                                            </td>
                                            <td className="py-2 text-right">
                                                {row.arrears.minor > 0 ? (
                                                    <span className="text-destructive">
                                                        {row.arrears.formatted}
                                                    </span>
                                                ) : row.advance.minor > 0 ? (
                                                    <span>
                                                        {t(':amount ahead', {
                                                            amount: row.advance
                                                                .formatted,
                                                        })}
                                                    </span>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        {t('Up to date')}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-2 text-right">
                                                {row.next_due
                                                    ? t(':amount on :date', {
                                                          amount: row.next_due
                                                              .amount.formatted,
                                                          date: row.next_due.on,
                                                      })
                                                    : '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>

                {approvals_waiting && approvals_waiting.total > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                {t(':count requests wait for you', {
                                    count: approvals_waiting.total,
                                })}
                            </CardTitle>
                            <CardDescription>
                                {t(
                                    'Another official asked; a second official decides.',
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <ul className="space-y-1 text-sm">
                                {Object.entries(
                                    approvals_waiting.by_action,
                                ).map(([action, count]) => {
                                    const href = approvalLink(action, group.id);
                                    const label = `${actionLabels[action] ?? action}: ${count}`;

                                    return (
                                        <li key={action}>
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
                                        </li>
                                    );
                                })}
                            </ul>
                        </CardContent>
                    </Card>
                )}

                {totals && (
                    <section
                        aria-label={t('Group totals')}
                        className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                    >
                        {Object.entries(totals).map(([key, value]) => (
                            <Card key={key}>
                                <CardHeader>
                                    <CardDescription>
                                        {t(totalLabels[key] ?? key)}
                                    </CardDescription>
                                    <CardTitle className="text-xl">
                                        <Amount value={value} />
                                    </CardTitle>
                                </CardHeader>
                            </Card>
                        ))}
                    </section>
                )}
            </div>
        </>
    );
}

GroupHome.layout = { groupSection: 'home' };
