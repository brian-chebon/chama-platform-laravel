import { Form, Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import LoanCancellationController from '@/actions/App/Http/Controllers/Web/Groups/Loans/LoanCancellationController';
import LoanDecisionController from '@/actions/App/Http/Controllers/Web/Groups/Loans/LoanDecisionController';
import LoanDefaultController from '@/actions/App/Http/Controllers/Web/Groups/Loans/LoanDefaultController';
import LoanDisbursementController from '@/actions/App/Http/Controllers/Web/Groups/Loans/LoanDisbursementController';
import LoanGuaranteeController from '@/actions/App/Http/Controllers/Web/Groups/Loans/LoanGuaranteeController';
import LoanRecommendationController from '@/actions/App/Http/Controllers/Web/Groups/Loans/LoanRecommendationController';
import LoanRepaymentController from '@/actions/App/Http/Controllers/Web/Groups/Loans/LoanRepaymentController';
import LoanSubmissionController from '@/actions/App/Http/Controllers/Web/Groups/Loans/LoanSubmissionController';
import LoanWriteOffController from '@/actions/App/Http/Controllers/Web/Groups/Loans/LoanWriteOffController';
import LoanWriteOffDecisionController from '@/actions/App/Http/Controllers/Web/Groups/Loans/LoanWriteOffDecisionController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import {
    percent,
    statusLabel,
    statusVariant,
} from '@/components/loans/loan-labels';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';
import type { Loan, Money } from '@/types';

type Props = {
    loan: Loan;
    today: string;
    problems: string[];
    /** How late the oldest unpaid installment is, for an active or defaulted loan. */
    days_late: number;
    write_off: {
        maker: string;
        reason: string;
        from_guarantors: boolean;
    } | null;
    written_off: { on: string | null; recovered: Money; lost: Money } | null;
    can: {
        answer: boolean;
        submit: boolean;
        cancel: boolean;
        recommend: boolean;
        decide: boolean;
        disburse: boolean;
        repay: boolean;
        mark_defaulted: boolean;
        request_write_off: boolean;
        decide_write_off: boolean;
    };
};

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

export default function LoanPage({
    loan,
    today,
    problems,
    days_late,
    write_off,
    written_off,
    can,
}: Props) {
    const { currentGroup } = usePage().props;
    const t = useTrans();

    if (!currentGroup) {
        return null;
    }

    const args = { group: currentGroup.id, loan: loan.id };
    const anyAction = Object.values(can).some(Boolean) || write_off !== null;

    return (
        <>
            <Head title={t('Loan to :name', { name: loan.member.name })} />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <Heading
                        title={`${loan.member.member_no} ${loan.member.name} · ${loan.principal.formatted}`}
                        description={`${loan.product.name}${loan.purpose ? ` · ${loan.purpose}` : ''}`}
                    />
                    <Badge variant={statusVariant(loan.status)}>
                        {statusLabel(loan.status, t)}
                    </Badge>
                </div>

                {problems.length > 0 && (
                    <ul
                        role="status"
                        className="list-disc space-y-1 rounded-xl border border-amber-300 bg-amber-50 py-3 pr-4 pl-8 text-sm dark:border-amber-800 dark:bg-amber-950"
                    >
                        {problems.map((p) => (
                            <li key={p}>{p}</li>
                        ))}
                    </ul>
                )}

                <div className="flex flex-col gap-6 lg:flex-row">
                    <div className="min-w-0 flex-1 space-y-6">
                        <dl className="grid grid-cols-2 gap-3 rounded-xl border p-4 text-sm sm:grid-cols-4">
                            <Term label={t('Principal')}>
                                {loan.principal.formatted}
                            </Term>
                            <Term label={t('Processing fee')}>
                                {loan.fee.formatted}
                            </Term>
                            <Term label={t('Paid out')}>
                                {loan.net_disbursement.formatted}
                            </Term>
                            <Term label={t('Still owed')}>
                                {loan.outstanding?.formatted ?? '—'}
                            </Term>
                            <Term label={t('Interest')}>
                                {`${percent(loan.rate_bp)} ${loan.interest_method === 'flat' ? t('flat') : t('reducing balance')}`}
                            </Term>
                            <Term label={t('Term')}>
                                {t(':months months', {
                                    months: loan.term_months,
                                })}
                            </Term>
                            <Term label={t('Late penalty')}>
                                {t(':penalty after :grace days', {
                                    penalty: percent(loan.penalty_bp),
                                    grace: loan.grace_days,
                                })}
                            </Term>
                            <Term label={t('Paid out on')}>
                                {loan.disbursed_on ?? '—'}
                            </Term>
                            {written_off && (
                                <>
                                    <Term label={t('Written off on')}>
                                        {written_off.on ?? '—'}
                                    </Term>
                                    <Term label={t('Taken from guarantors')}>
                                        {written_off.recovered.formatted}
                                    </Term>
                                    <Term label={t('Lost')}>
                                        {written_off.lost.formatted}
                                    </Term>
                                </>
                            )}
                            {days_late > 0 && (
                                <Term label={t('Days late')}>
                                    <span className="text-destructive">
                                        {days_late}
                                    </span>
                                </Term>
                            )}
                        </dl>

                        <section className="space-y-2">
                            <Heading variant="small" title={t('Guarantors')} />
                            {loan.guarantors.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('No guarantors named.')}
                                </p>
                            ) : (
                                <ul className="divide-y rounded-xl border text-sm">
                                    {loan.guarantors.map((g) => (
                                        <li
                                            key={g.id}
                                            className="flex items-center justify-between px-3 py-2"
                                        >
                                            <span>{`${g.member.member_no} ${g.member.name}`}</span>
                                            <span className="flex items-center gap-2">
                                                <Badge variant="outline">
                                                    {g.status === 'accepted'
                                                        ? t('Accepted')
                                                        : g.status ===
                                                            'declined'
                                                          ? t('Declined')
                                                          : t('Not answered')}
                                                </Badge>
                                                <span className="tabular-nums">
                                                    {g.amount.formatted}
                                                </span>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>

                        {loan.approval && (
                            <section className="space-y-1 rounded-xl border p-4 text-sm">
                                <p>
                                    {t('Recommended by :name: “:reason”', {
                                        name: loan.approval.maker.name,
                                        reason: loan.approval.reason,
                                    })}
                                </p>
                                {loan.approval.checker && (
                                    <p>
                                        {loan.approval.status === 'approved'
                                            ? t('Approved by :name.', {
                                                  name: loan.approval.checker
                                                      .name,
                                              })
                                            : t('Rejected by :name.', {
                                                  name: loan.approval.checker
                                                      .name,
                                              })}
                                        {loan.approval.decision_note &&
                                            ` “${loan.approval.decision_note}”`}
                                    </p>
                                )}
                            </section>
                        )}

                        {loan.installments && loan.installments.length > 0 && (
                            <section className="space-y-2">
                                <Heading
                                    variant="small"
                                    title={t('Schedule')}
                                />
                                <div className="overflow-x-auto rounded-xl border">
                                    <table className="w-full text-sm">
                                        <thead className="bg-muted/50 text-left">
                                            <tr>
                                                <th className="px-3 py-2">#</th>
                                                <th className="px-3 py-2">
                                                    {t('Due')}
                                                </th>
                                                <th className="px-3 py-2 text-right">
                                                    {t('Principal')}
                                                </th>
                                                <th className="px-3 py-2 text-right">
                                                    {t('Interest')}
                                                </th>
                                                <th className="px-3 py-2 text-right">
                                                    {t('Penalty')}
                                                </th>
                                                <th className="px-3 py-2 text-right">
                                                    {t('Still owed')}
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y tabular-nums">
                                            {loan.installments.map((i) => (
                                                <tr
                                                    key={i.number}
                                                    className={
                                                        i.paid_on
                                                            ? 'text-muted-foreground'
                                                            : undefined
                                                    }
                                                >
                                                    <td className="px-3 py-2">
                                                        {i.number}
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        {i.due_on}
                                                    </td>
                                                    <td className="px-3 py-2 text-right">
                                                        {i.principal.formatted}
                                                    </td>
                                                    <td className="px-3 py-2 text-right">
                                                        {i.interest.formatted}
                                                    </td>
                                                    <td className="px-3 py-2 text-right">
                                                        {i.penalty.minor > 0
                                                            ? i.penalty
                                                                  .formatted
                                                            : '—'}
                                                    </td>
                                                    <td className="px-3 py-2 text-right">
                                                        {i.paid_on
                                                            ? t('Paid :date', {
                                                                  date: i.paid_on,
                                                              })
                                                            : i.owed.formatted}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        )}

                        {loan.repayments && loan.repayments.length > 0 && (
                            <section className="space-y-2">
                                <Heading
                                    variant="small"
                                    title={t('Repayments')}
                                />
                                <ul className="divide-y rounded-xl border text-sm">
                                    {loan.repayments.map((r) => (
                                        <li
                                            key={r.id}
                                            className="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                                        >
                                            <span>{r.received_on}</span>
                                            <span className="text-muted-foreground">
                                                {t(
                                                    'Penalty :penalty · interest :interest · principal :principal',
                                                    {
                                                        penalty:
                                                            r.penalty.formatted,
                                                        interest:
                                                            r.interest
                                                                .formatted,
                                                        principal:
                                                            r.principal
                                                                .formatted,
                                                    },
                                                )}
                                            </span>
                                            <span className="tabular-nums">
                                                {r.amount.formatted}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                    </div>

                    {anyAction && (
                        <aside className="w-full space-y-4 lg:w-80">
                            <Heading variant="small" title={t('Next step')} />

                            {can.answer && (
                                <Step
                                    title={t(
                                        'You were asked to guarantee this loan.',
                                    )}
                                >
                                    <div className="flex gap-2">
                                        <Form
                                            {...LoanGuaranteeController.form(
                                                args,
                                            )}
                                            className="flex-1"
                                        >
                                            <input
                                                type="hidden"
                                                name="approve"
                                                value="1"
                                            />
                                            <Button className="w-full">
                                                {t('Accept')}
                                            </Button>
                                        </Form>
                                        <Form
                                            {...LoanGuaranteeController.form(
                                                args,
                                            )}
                                            className="flex-1"
                                        >
                                            <input
                                                type="hidden"
                                                name="approve"
                                                value="0"
                                            />
                                            <Button
                                                variant="outline"
                                                className="w-full"
                                            >
                                                {t('Decline')}
                                            </Button>
                                        </Form>
                                    </div>
                                </Step>
                            )}

                            {can.submit && (
                                <Form {...LoanSubmissionController.form(args)}>
                                    {({ processing, errors }) => (
                                        <Step
                                            title={t(
                                                'Send it to the officials once every guarantor has answered.',
                                            )}
                                        >
                                            <InputError message={errors.loan} />
                                            <Button
                                                disabled={processing}
                                                className="w-full"
                                            >
                                                {t('Submit')}
                                            </Button>
                                        </Step>
                                    )}
                                </Form>
                            )}

                            {can.recommend && (
                                <Form
                                    {...LoanRecommendationController.form(args)}
                                >
                                    {({ processing, errors }) => (
                                        <Step
                                            title={t(
                                                'Recommend it. A second official decides.',
                                            )}
                                        >
                                            <Label htmlFor="reason">
                                                {t('Why')}
                                            </Label>
                                            <Input
                                                id="reason"
                                                name="reason"
                                                required
                                                maxLength={255}
                                            />
                                            <InputError
                                                message={
                                                    errors.loan ?? errors.reason
                                                }
                                            />
                                            <Button
                                                disabled={processing}
                                                className="w-full"
                                            >
                                                {t('Recommend')}
                                            </Button>
                                        </Step>
                                    )}
                                </Form>
                            )}

                            {can.decide && (
                                <Form {...LoanDecisionController.form(args)}>
                                    {({ processing, errors }) => (
                                        <Step
                                            title={t(
                                                'Approve or reject. The rules are checked again.',
                                            )}
                                        >
                                            <Label htmlFor="note">
                                                {t('Note')}
                                            </Label>
                                            <Input
                                                id="note"
                                                name="note"
                                                maxLength={255}
                                            />
                                            <InputError message={errors.loan} />
                                            <div className="flex gap-2">
                                                <Button
                                                    name="approve"
                                                    value="1"
                                                    disabled={processing}
                                                    className="flex-1"
                                                >
                                                    {t('Approve')}
                                                </Button>
                                                <Button
                                                    name="approve"
                                                    value="0"
                                                    variant="destructive"
                                                    disabled={processing}
                                                    className="flex-1"
                                                >
                                                    {t('Reject')}
                                                </Button>
                                            </div>
                                        </Step>
                                    )}
                                </Form>
                            )}

                            {can.disburse && (
                                <Form
                                    {...LoanDisbursementController.form(args)}
                                >
                                    {({ processing, errors }) => (
                                        <Step
                                            title={t(
                                                'Pay out :amount (the fee is kept).',
                                                {
                                                    amount: loan
                                                        .net_disbursement
                                                        .formatted,
                                                },
                                            )}
                                        >
                                            <MethodField t={t} />
                                            <Label htmlFor="disbursed_on">
                                                {t('Paid out on')}
                                            </Label>
                                            <Input
                                                id="disbursed_on"
                                                name="disbursed_on"
                                                type="date"
                                                max={today}
                                                defaultValue={today}
                                                required
                                            />
                                            <InputError message={errors.loan} />
                                            <Button
                                                disabled={processing}
                                                className="w-full"
                                            >
                                                {t('Record the payout')}
                                            </Button>
                                        </Step>
                                    )}
                                </Form>
                            )}

                            {can.repay && (
                                <Form
                                    {...LoanRepaymentController.store.form(
                                        args,
                                    )}
                                    resetOnSuccess={['amount']}
                                >
                                    {({ processing, errors }) => (
                                        <Step
                                            title={t(
                                                'Record a repayment. Penalties and interest are paid first.',
                                            )}
                                        >
                                            <Label htmlFor="amount">
                                                {t('Amount (KES)')}
                                            </Label>
                                            <Input
                                                id="amount"
                                                name="amount"
                                                inputMode="decimal"
                                                required
                                                autoComplete="off"
                                            />
                                            <MethodField t={t} />
                                            <Label htmlFor="received_on">
                                                {t('Received on')}
                                            </Label>
                                            <Input
                                                id="received_on"
                                                name="received_on"
                                                type="date"
                                                max={today}
                                                defaultValue={today}
                                                required
                                            />
                                            <InputError
                                                message={
                                                    errors.loan ?? errors.amount
                                                }
                                            />
                                            <Button
                                                disabled={processing}
                                                className="w-full"
                                            >
                                                {t('Record repayment')}
                                            </Button>
                                        </Step>
                                    )}
                                </Form>
                            )}

                            {can.mark_defaulted && (
                                <Form {...LoanDefaultController.form(args)}>
                                    {({ processing, errors }) => (
                                        <Step
                                            title={t(
                                                'A payment is :days days late. Mark the loan defaulted; the borrower still owes it and can still pay.',
                                                { days: days_late },
                                            )}
                                        >
                                            <InputError message={errors.loan} />
                                            <Button
                                                variant="destructive"
                                                disabled={processing}
                                                className="w-full"
                                            >
                                                {t('Mark defaulted')}
                                            </Button>
                                        </Step>
                                    )}
                                </Form>
                            )}

                            {can.request_write_off && (
                                <Form {...LoanWriteOffController.form(args)}>
                                    {({ processing, errors }) => (
                                        <Step
                                            title={t(
                                                'Ask to write it off. A second official decides.',
                                            )}
                                        >
                                            <Label htmlFor="write_off_reason">
                                                {t('Why')}
                                            </Label>
                                            <Input
                                                id="write_off_reason"
                                                name="reason"
                                                required
                                                maxLength={255}
                                            />
                                            <label className="flex items-start gap-2">
                                                <input
                                                    type="checkbox"
                                                    name="from_guarantors"
                                                    value="1"
                                                    defaultChecked
                                                    className="mt-1"
                                                />
                                                <span>
                                                    {t(
                                                        "First take each guarantor's pledge from their savings",
                                                    )}
                                                </span>
                                            </label>
                                            <InputError
                                                message={
                                                    errors.loan ?? errors.reason
                                                }
                                            />
                                            <Button
                                                variant="destructive"
                                                disabled={processing}
                                                className="w-full"
                                            >
                                                {t('Ask to write off')}
                                            </Button>
                                        </Step>
                                    )}
                                </Form>
                            )}

                            {write_off && (
                                <div className="space-y-1 rounded-xl border p-4 text-sm">
                                    <p>
                                        {t(
                                            ':name asked to write it off: “:reason”',
                                            {
                                                name: write_off.maker,
                                                reason: write_off.reason,
                                            },
                                        )}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {write_off.from_guarantors
                                            ? t(
                                                  "The guarantors' pledges are taken from their savings first; the rest is a loss.",
                                              )
                                            : t(
                                                  'All the principal still owed is a loss; the guarantors keep their savings.',
                                              )}
                                    </p>
                                </div>
                            )}

                            {can.decide_write_off && (
                                <Form
                                    {...LoanWriteOffDecisionController.form(
                                        args,
                                    )}
                                >
                                    {({ processing, errors }) => (
                                        <Step
                                            title={t(
                                                'Write it off or keep it defaulted.',
                                            )}
                                        >
                                            <Label htmlFor="write_off_note">
                                                {t('Note')}
                                            </Label>
                                            <Input
                                                id="write_off_note"
                                                name="note"
                                                maxLength={255}
                                            />
                                            <InputError message={errors.loan} />
                                            <div className="flex gap-2">
                                                <Button
                                                    name="approve"
                                                    value="1"
                                                    variant="destructive"
                                                    disabled={processing}
                                                    className="flex-1"
                                                >
                                                    {t('Write off')}
                                                </Button>
                                                <Button
                                                    name="approve"
                                                    value="0"
                                                    variant="outline"
                                                    disabled={processing}
                                                    className="flex-1"
                                                >
                                                    {t('Keep it defaulted')}
                                                </Button>
                                            </div>
                                        </Step>
                                    )}
                                </Form>
                            )}

                            {can.cancel && (
                                <Form
                                    {...LoanCancellationController.form(args)}
                                >
                                    {({ processing }) => (
                                        <Button
                                            variant="outline"
                                            disabled={processing}
                                            className="w-full"
                                        >
                                            {t('Withdraw this loan')}
                                        </Button>
                                    )}
                                </Form>
                            )}
                        </aside>
                    )}
                </div>
            </div>
        </>
    );
}

function Term({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium tabular-nums">{children}</dd>
        </div>
    );
}

function Step({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="space-y-2 rounded-xl border p-4 text-sm">
            <p>{title}</p>
            {children}
        </div>
    );
}

function MethodField({ t }: { t: (key: string) => string }) {
    return (
        <>
            <Label htmlFor="method">{t('Paid by')}</Label>
            <select id="method" name="method" className={selectClass}>
                <option value="cash">{t('Cash')}</option>
                <option value="mpesa">{t('M-Pesa')}</option>
            </select>
        </>
    );
}

LoanPage.layout = { groupSection: 'loans' };
