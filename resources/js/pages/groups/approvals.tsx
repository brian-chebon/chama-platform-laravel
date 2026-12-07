import { Head, Link, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useTrans } from '@/hooks/use-trans';
import { approvalHref } from '@/lib/approvals';
import type { Money } from '@/types';

export type ApprovalRow = {
    id: string;
    action: string;
    member: string | null;
    amount: Money | null;
    issue: string | null;
    reason: string;
    maker: string;
    asked_at: string | null;
    mine: boolean;
};

type Props = {
    to_decide: ApprovalRow[];
    waiting_on_others: ApprovalRow[];
};

export default function Approvals({ to_decide, waiting_on_others }: Props) {
    const t = useTrans();
    const { currentGroup } = usePage().props;
    const group = currentGroup?.id ?? '';
    const actionLabels: Record<string, string> = {
        fine_waiver: t('Fine waiver'),
        issue_resolution: t('Reconciliation issue'),
        loan_approval: t('Loan'),
        loan_write_off: t('Loan write-off'),
        mgr_payout: t('Merry-go-round payout'),
        receipt_allocation: t('Payment to allocate'),
    };
    const issueLabels: Record<string, string> = {
        unallocated_receipt: t('Paybill payment nobody claimed'),
        unmatched_prompt: t('Prompt with no matching payment'),
        stuck_prompt: t('Prompt still pending'),
        missing_receipt: t('Payment without a receipt'),
        amount_mismatch: t('Amount differs'),
        suspense_mismatch: t('Suspense account does not add up'),
    };

    const list = (rows: ApprovalRow[], empty: string, testId: string) =>
        rows.length === 0 ? (
            <p className="text-sm text-muted-foreground">{empty}</p>
        ) : (
            <ul className="divide-y" data-test={testId}>
                {rows.map((row) => {
                    const href = approvalHref(row.action, group);
                    const about = [
                        row.member,
                        row.amount?.formatted,
                        row.issue
                            ? (issueLabels[row.issue] ?? row.issue)
                            : null,
                    ]
                        .filter(Boolean)
                        .join(' · ');

                    return (
                        <li
                            key={row.id}
                            className="flex flex-wrap items-start justify-between gap-2 py-3"
                        >
                            <div className="space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant="secondary">
                                        {actionLabels[row.action] ?? row.action}
                                    </Badge>
                                    <span className="font-medium">{about}</span>
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    {t(':maker asked: “:reason”', {
                                        maker: row.maker,
                                        reason: row.reason,
                                    })}
                                    {row.asked_at &&
                                        ` · ${new Date(row.asked_at).toLocaleDateString()}`}
                                </p>
                            </div>
                            {href && (
                                <Link
                                    href={href}
                                    className="text-sm underline underline-offset-4"
                                >
                                    {row.mine ? t('View') : t('Decide')}
                                </Link>
                            )}
                        </li>
                    );
                })}
            </ul>
        );

    return (
        <>
            <Head title={t('Approvals')} />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <Heading
                    title={t('Approvals')}
                    description={t(
                        'Loans, payouts, waivers and allocations need two officials: one asks, another decides.',
                    )}
                />
                <Card>
                    <CardHeader>
                        <CardTitle>
                            {t('Yours to decide (:count)', {
                                count: to_decide.length,
                            })}
                        </CardTitle>
                        <CardDescription>
                            {t('Asked by another official, oldest first.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {list(
                            to_decide,
                            t('Nothing waits for you.'),
                            'to-decide',
                        )}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle>
                            {t('You asked (:count)', {
                                count: waiting_on_others.length,
                            })}
                        </CardTitle>
                        <CardDescription>
                            {t('Waiting for a second official to decide.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {list(
                            waiting_on_others,
                            t('You have no requests waiting.'),
                            'waiting-on-others',
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Approvals.layout = { groupSection: 'approvals' };
