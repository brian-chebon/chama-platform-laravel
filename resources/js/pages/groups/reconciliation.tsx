import { Form, Head, usePage } from '@inertiajs/react';
import IssueAllocationController from '@/actions/App/Http/Controllers/Web/Groups/Reconciliation/IssueAllocationController';
import IssueResolutionController from '@/actions/App/Http/Controllers/Web/Groups/Reconciliation/IssueResolutionController';
import ReconciliationRunController from '@/actions/App/Http/Controllers/Web/Groups/Reconciliation/ReconciliationRunController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Translate } from '@/hooks/use-trans';
import { useTrans } from '@/hooks/use-trans';
import type { Money } from '@/types';

type Person = { member_no: string; name: string };

type IssueType =
    | 'unallocated_receipt'
    | 'unmatched_prompt'
    | 'stuck_prompt'
    | 'missing_receipt'
    | 'amount_mismatch'
    | 'suspense_mismatch';

type Outcome = 'paid' | 'not_paid' | 'receipt' | 'acknowledge';

export type ReconciliationIssue = {
    id: string;
    type: IssueType;
    outcomes: Outcome[];
    opened_at: string | null;
    resolution: string | null;
    resolved_at: string | null;
    payment: {
        kind: 'paybill' | 'prompt';
        reference: string | null;
        amount: Money;
        requested: Money | null;
        at: string | null;
        account: string | null;
        reason: string | null;
        payer: string;
        member: Person | null;
        schedule: string | null;
    } | null;
    suspense: { ledger: Money; records: Money; difference: Money } | null;
    approval: {
        id: string;
        maker_id: string;
        maker: string;
        reason: string;
        member: Person | null;
        schedule: string | null;
        outcome: Outcome | null;
        receipt: string | null;
        paid_on: string | null;
    } | null;
};

type Run = {
    started_at: string;
    finished: boolean;
    trigger: 'schedule' | 'manual';
    requester: string | null;
    requeried: number;
    settled: number;
    unreachable: number;
    opened: number;
    closed: number;
    ledger: Money;
    records: Money;
};

type Props = {
    issues: ReconciliationIssue[];
    resolved: ReconciliationIssue[];
    lastRun: Run | null;
    members: { id: string; member_no: string; name: string }[];
    schedules: { id: string; name: string }[];
    me: { id: string };
    today: string;
};

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

export function issueTitle(type: IssueType, t: Translate): string {
    switch (type) {
        case 'unallocated_receipt':
            return t('Paybill payment waiting in 2900');
        case 'unmatched_prompt':
            return t('Prompt paid into 2900');
        case 'stuck_prompt':
            return t('Prompt with no answer');
        case 'missing_receipt':
            return t('Paid prompt without a receipt');
        case 'amount_mismatch':
            return t('Different amount paid');
        case 'suspense_mismatch':
            return t('2900 does not match the payments');
    }
}

function issueHelp(type: IssueType, t: Translate): string {
    switch (type) {
        case 'unallocated_receipt':
            return t(
                'The account number matched nobody, or the payment could be for more than one schedule. Say whose it is.',
            );
        case 'unmatched_prompt':
            return t(
                'The member left, or the schedule closed, while the prompt was open. The money is real: say whose it is.',
            );
        case 'stuck_prompt':
            return t(
                'Neither Safaricom’s answer nor a status check settled it in a day. Check the M-Pesa statement.',
            );
        case 'missing_receipt':
            return t(
                'A status check confirmed the payment but gives no receipt. Copy it from the M-Pesa statement.',
            );
        case 'amount_mismatch':
            return t(
                'It was counted at the amount Safaricom reported. Explain the difference.',
            );
        case 'suspense_mismatch':
            return t(
                'Money left 2900 without a payment being allocated, or the other way round. Explain the difference.',
            );
    }
}

function outcomeLabel(outcome: Outcome, t: Translate): string {
    switch (outcome) {
        case 'paid':
            return t('It was paid');
        case 'not_paid':
            return t('It was not paid');
        case 'receipt':
            return t('Add the receipt');
        case 'acknowledge':
            return t('Explained');
    }
}

export default function Reconciliation({
    issues,
    resolved,
    lastRun,
    members,
    schedules,
    me,
    today,
}: Props) {
    const { currentGroup, errors } = usePage<{
        errors: Record<string, string>;
    }>().props;
    const t = useTrans();

    if (!currentGroup) {
        return null;
    }

    const group = currentGroup.id;

    return (
        <>
            <Head title={t('Reconciliation')} />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <Heading
                    title={t('Reconciliation')}
                    description={t(
                        'M-Pesa against the books, checked every night at 02:00. Closing an issue needs two officials: one asks, another approves.',
                    )}
                />

                <section className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4 text-sm">
                    <div className="space-y-1">
                        {lastRun ? (
                            <>
                                <p>
                                    {lastRun.trigger === 'manual' &&
                                    lastRun.requester
                                        ? t(
                                              'Last checked :at, asked by :name.',
                                              {
                                                  at: lastRun.started_at,
                                                  name: lastRun.requester,
                                              },
                                          )
                                        : t('Last checked :at.', {
                                              at: lastRun.started_at,
                                          })}{' '}
                                    {!lastRun.finished && (
                                        <Badge variant="outline">
                                            {t('Still running')}
                                        </Badge>
                                    )}
                                </p>
                                <p className="text-muted-foreground">
                                    {t(
                                        'Asked M-Pesa about :count prompts: :settled settled, :unreachable unreachable. :opened issues opened, :closed closed.',
                                        {
                                            count: lastRun.requeried,
                                            settled: lastRun.settled,
                                            unreachable: lastRun.unreachable,
                                            opened: lastRun.opened,
                                            closed: lastRun.closed,
                                        },
                                    )}
                                </p>
                                <p className="text-muted-foreground">
                                    {t(
                                        '2900 in the books: :ledger. Payments waiting there: :records.',
                                        {
                                            ledger: lastRun.ledger.formatted,
                                            records: lastRun.records.formatted,
                                        },
                                    )}
                                </p>
                            </>
                        ) : (
                            <p className="text-muted-foreground">
                                {t('Not checked yet.')}
                            </p>
                        )}
                    </div>
                    <Form {...ReconciliationRunController.store.form(group)}>
                        {({ processing }) => (
                            <Button size="sm" disabled={processing}>
                                {t('Check now')}
                            </Button>
                        )}
                    </Form>
                </section>

                <InputError message={errors.reconciliation} />

                <section className="space-y-3">
                    <Heading
                        variant="small"
                        title={t('Open issues')}
                        description={
                            issues.length === 0
                                ? t('Nothing waits for the officials.')
                                : undefined
                        }
                    />
                    {issues.map((issue) => (
                        <IssueCard
                            key={issue.id}
                            issue={issue}
                            group={group}
                            me={me.id}
                            members={members}
                            schedules={schedules}
                            today={today}
                            t={t}
                        />
                    ))}
                </section>

                {resolved.length > 0 && (
                    <section className="space-y-3">
                        <Heading variant="small" title={t('Resolved lately')} />
                        <ul className="divide-y rounded-xl border text-sm">
                            {resolved.map((issue) => (
                                <li
                                    key={issue.id}
                                    className="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                                >
                                    <span>
                                        {issueTitle(issue.type, t)}
                                        {issue.payment && (
                                            <span className="ml-2 text-muted-foreground tabular-nums">
                                                {issue.payment.amount.formatted}
                                            </span>
                                        )}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {issue.resolution} · {issue.resolved_at}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

function IssueCard({
    issue,
    group,
    me,
    members,
    schedules,
    today,
    t,
}: {
    issue: ReconciliationIssue;
    group: string;
    me: string;
    members: Props['members'];
    schedules: Props['schedules'];
    today: string;
    t: Translate;
}) {
    const allocation =
        issue.type === 'unallocated_receipt' ||
        issue.type === 'unmatched_prompt';
    const approval = issue.approval;
    const payment = issue.payment;

    return (
        <article className="space-y-3 rounded-xl border p-4 text-sm">
            <header className="flex flex-wrap items-center justify-between gap-2">
                <span className="font-medium">{issueTitle(issue.type, t)}</span>
                <span className="text-muted-foreground">
                    {t('Opened :at', { at: issue.opened_at ?? '' })}
                </span>
            </header>
            <p className="text-muted-foreground">{issueHelp(issue.type, t)}</p>

            {payment && (
                <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                    <dt className="text-muted-foreground">{t('Amount')}</dt>
                    <dd className="tabular-nums">
                        {payment.amount.formatted}
                        {payment.requested &&
                            payment.requested.minor !== payment.amount.minor &&
                            ` (${t('asked for :amount', { amount: payment.requested.formatted })})`}
                    </dd>
                    <dt className="text-muted-foreground">
                        {payment.kind === 'paybill'
                            ? t('Paid on')
                            : t('Prompt')}
                    </dt>
                    <dd>{payment.at}</dd>
                    {payment.reference && (
                        <>
                            <dt className="text-muted-foreground">
                                {t('Receipt')}
                            </dt>
                            <dd className="font-mono">{payment.reference}</dd>
                        </>
                    )}
                    {payment.account && (
                        <>
                            <dt className="text-muted-foreground">
                                {t('Account number')}
                            </dt>
                            <dd className="font-mono">{payment.account}</dd>
                        </>
                    )}
                    {payment.payer && (
                        <>
                            <dt className="text-muted-foreground">
                                {t('From')}
                            </dt>
                            <dd>{payment.payer}</dd>
                        </>
                    )}
                    {payment.member && (
                        <>
                            <dt className="text-muted-foreground">
                                {t('Member')}
                            </dt>
                            <dd>{`${payment.member.member_no} ${payment.member.name}`}</dd>
                        </>
                    )}
                    {payment.schedule && (
                        <>
                            <dt className="text-muted-foreground">
                                {t('Schedule')}
                            </dt>
                            <dd>{payment.schedule}</dd>
                        </>
                    )}
                </dl>
            )}

            {issue.suspense && (
                <p className="tabular-nums">
                    {t(
                        '2900 in the books: :ledger. Payments waiting there: :records. Difference: :difference.',
                        {
                            ledger: issue.suspense.ledger.formatted,
                            records: issue.suspense.records.formatted,
                            difference: issue.suspense.difference.formatted,
                        },
                    )}
                </p>
            )}

            {approval && (
                <div className="space-y-2 rounded-lg bg-muted/50 p-3">
                    <p>
                        {allocation && approval.member
                            ? t(
                                  ':name asks to count it for :member (:schedule): “:reason”',
                                  {
                                      name: approval.maker,
                                      member: `${approval.member.member_no} ${approval.member.name}`,
                                      schedule: approval.schedule ?? '',
                                      reason: approval.reason,
                                  },
                              )
                            : t(':name proposes “:outcome”: “:reason”', {
                                  name: approval.maker,
                                  outcome: approval.outcome
                                      ? outcomeLabel(approval.outcome, t)
                                      : '',
                                  reason: approval.reason,
                              })}
                    </p>
                    {approval.receipt && (
                        <p className="font-mono">
                            {t('Receipt :receipt', {
                                receipt: approval.receipt,
                            })}
                            {approval.paid_on &&
                                ` · ${t('paid on :date', { date: approval.paid_on })}`}
                        </p>
                    )}
                    {approval.maker_id === me ? (
                        <Badge variant="outline">
                            {t('Waiting for another official')}
                        </Badge>
                    ) : (
                        <Form
                            {...(allocation
                                ? IssueAllocationController.update.form({
                                      group,
                                      issue: issue.id,
                                  })
                                : IssueResolutionController.update.form({
                                      group,
                                      issue: issue.id,
                                  }))}
                            className="flex flex-wrap gap-2"
                        >
                            {({ processing }) => (
                                <>
                                    <Input
                                        name="note"
                                        placeholder={t('Note (optional)')}
                                        aria-label={t('Note (optional)')}
                                        className="max-w-xs"
                                    />
                                    <Button
                                        size="sm"
                                        name="approve"
                                        value="1"
                                        disabled={processing}
                                    >
                                        {t('Approve')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        name="approve"
                                        value="0"
                                        disabled={processing}
                                    >
                                        {t('Reject')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </div>
            )}

            {!approval && allocation && (
                <Form
                    {...IssueAllocationController.store.form({
                        group,
                        issue: issue.id,
                    })}
                    className="grid gap-2 sm:grid-cols-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-1">
                                <Label htmlFor={`member-${issue.id}`}>
                                    {t('Whose is it?')}
                                </Label>
                                <select
                                    id={`member-${issue.id}`}
                                    name="member_id"
                                    className={selectClass}
                                    required
                                >
                                    {members.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {`${m.member_no} ${m.name}`}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.member_id} />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor={`schedule-${issue.id}`}>
                                    {t('For which schedule?')}
                                </Label>
                                <select
                                    id={`schedule-${issue.id}`}
                                    name="schedule_id"
                                    className={selectClass}
                                    required
                                >
                                    {schedules.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.schedule_id} />
                            </div>
                            <Input
                                name="reason"
                                required
                                maxLength={255}
                                placeholder={t(
                                    'How you know (a call, the statement…)',
                                )}
                                aria-label={t(
                                    'How you know (a call, the statement…)',
                                )}
                                className="sm:col-span-2"
                            />
                            <Button
                                size="sm"
                                disabled={processing}
                                className="justify-self-start"
                            >
                                {t('Ask to allocate')}
                            </Button>
                        </>
                    )}
                </Form>
            )}

            {!approval && !allocation && issue.outcomes.length > 0 && (
                <Form
                    {...IssueResolutionController.store.form({
                        group,
                        issue: issue.id,
                    })}
                    className="grid gap-2 sm:grid-cols-2"
                >
                    {({ processing, errors }) => (
                        <>
                            {issue.outcomes.length > 1 ? (
                                <fieldset className="flex flex-wrap gap-4 sm:col-span-2">
                                    <legend className="sr-only">
                                        {t('What happened?')}
                                    </legend>
                                    {issue.outcomes.map((o, i) => (
                                        <label
                                            key={o}
                                            className="flex items-center gap-2"
                                        >
                                            <input
                                                type="radio"
                                                name="outcome"
                                                value={o}
                                                defaultChecked={i === 0}
                                            />
                                            {outcomeLabel(o, t)}
                                        </label>
                                    ))}
                                </fieldset>
                            ) : (
                                <input
                                    type="hidden"
                                    name="outcome"
                                    value={issue.outcomes[0]}
                                />
                            )}
                            {issue.outcomes.some(
                                (o) => o === 'paid' || o === 'receipt',
                            ) && (
                                <div className="grid gap-1">
                                    <Label htmlFor={`receipt-${issue.id}`}>
                                        {t('M-Pesa receipt (when paid)')}
                                    </Label>
                                    <Input
                                        id={`receipt-${issue.id}`}
                                        name="receipt"
                                        maxLength={12}
                                        className="font-mono uppercase"
                                        placeholder="SLK4H7RT2B"
                                    />
                                    <InputError message={errors.receipt} />
                                </div>
                            )}
                            {issue.outcomes.includes('paid') && (
                                <div className="grid gap-1">
                                    <Label htmlFor={`paid-on-${issue.id}`}>
                                        {t('Paid on')}
                                    </Label>
                                    <Input
                                        id={`paid-on-${issue.id}`}
                                        name="paid_on"
                                        type="date"
                                        max={today}
                                        defaultValue={today}
                                    />
                                </div>
                            )}
                            <Input
                                name="reason"
                                required
                                maxLength={255}
                                placeholder={t('What you found')}
                                aria-label={t('What you found')}
                                className="sm:col-span-2"
                            />
                            <Button
                                size="sm"
                                disabled={processing}
                                className="justify-self-start"
                            >
                                {t('Ask to close')}
                            </Button>
                        </>
                    )}
                </Form>
            )}
        </article>
    );
}

Reconciliation.layout = { groupSection: 'reconciliation' };
