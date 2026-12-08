import { Form, Head, router, usePage, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLiveInbox } from '@/hooks/use-live';
import { useTrans } from '@/hooks/use-trans';
import { moneyTone } from '@/lib/money';
import { exportMethod, index } from '@/routes/groups/reports';
import {
    download as downloadExport,
    store as storeExport,
} from '@/routes/groups/reports/exports';
import type { Money } from '@/types';

type Row = { code: string; name: string; amount: Money };

type ReportKind = 'trial-balance' | 'income-statement' | 'balance-sheet';

type Export = {
    id: string;
    report: ReportKind;
    format: 'xlsx' | 'pdf';
    as_of: string | null;
    from: string | null;
    to: string | null;
    status: 'queued' | 'ready' | 'failed';
    filename: string | null;
    size_bytes: number | null;
    problem: string | null;
    created_at: string | null;
};

type Props = {
    trialBalance: {
        as_of: string;
        rows: { code: string; name: string; debit: Money; credit: Money }[];
        debit: Money;
        credit: Money;
    };
    incomeStatement: {
        from: string;
        to: string;
        income: Row[];
        expenses: Row[];
        total_income: Money;
        total_expenses: Money;
        surplus: Money;
    };
    balanceSheet: {
        as_of: string;
        assets: Row[];
        liabilities: Row[];
        equity: Row[];
        total_assets: Money;
        total_liabilities: Money;
        total_equity: Money;
        surplus_to_date: Money;
        total_funding: Money;
    };
    loanPortfolio: {
        as_of: string;
        loans: number;
        outstanding: Money;
        at_risk: Money;
        par30_bp: number;
    };
    exports: Export[];
};

function Lines({ rows }: { rows: Row[] }) {
    return (
        <>
            {rows.map((row) => (
                <tr key={row.code} className="border-t">
                    <td className="py-1.5 text-muted-foreground">{row.code}</td>
                    <td className="py-1.5">{row.name}</td>
                    <td className="py-1.5 text-right tabular-nums">
                        <span className={moneyTone(row.amount)}>
                            {row.amount.formatted}
                        </span>
                    </td>
                </tr>
            ))}
        </>
    );
}

/**
 * A statement's downloads: CSV at once, Excel and PDF made in the background (SPEC §19) and listed under My exports.
 */
function Downloads({
    group,
    report,
    dates,
}: {
    group: string;
    report: ReportKind;
    dates: Record<string, string>;
}) {
    const t = useTrans();

    return (
        <span className="flex flex-wrap items-center gap-3 text-sm">
            <a
                href={exportMethod.url({ group, report }, { query: dates })}
                className="underline underline-offset-4"
            >
                {t('Download CSV')}
            </a>
            {(['xlsx', 'pdf'] as const).map((format) => (
                <Form
                    key={format}
                    {...storeExport.form(group)}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <>
                            <input type="hidden" name="report" value={report} />
                            <input type="hidden" name="format" value={format} />
                            {Object.entries(dates).map(([name, value]) => (
                                <input
                                    key={name}
                                    type="hidden"
                                    name={name}
                                    value={value}
                                />
                            ))}
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                disabled={processing}
                            >
                                {format === 'xlsx' ? t('Excel') : t('PDF')}
                            </Button>
                        </>
                    )}
                </Form>
            ))}
        </span>
    );
}

function reportLabel(report: ReportKind, t: ReturnType<typeof useTrans>) {
    switch (report) {
        case 'trial-balance':
            return t('Trial balance');
        case 'income-statement':
            return t('Income statement');
        case 'balance-sheet':
            return t('Balance sheet');
    }
}

function Total({ label, amount }: { label: string; amount: Money }) {
    return (
        <tr className="border-t font-medium">
            <td />
            <td className="py-1.5">{label}</td>
            <td className="py-1.5 text-right tabular-nums">
                {amount.formatted}
            </td>
        </tr>
    );
}

export default function Reports({
    trialBalance,
    incomeStatement,
    balanceSheet,
    loanPortfolio,
    exports,
}: Props) {
    const { currentGroup } = usePage().props;
    const t = useTrans();
    const making = exports.some((e) => e.status === 'queued');

    // Ready when the inbox says so; a slow poll covers a missed message while one is being made.
    useLiveInbox<{ type?: string }>((message) => {
        if (message.type === 'export_ready') {
            router.reload({ only: ['exports'] });
        }
    });
    const poll = usePoll(5000, { only: ['exports'] }, { autoStart: false });
    useEffect(() => {
        if (making) {
            poll.start();
        } else {
            poll.stop();
        }
    }, [making, poll]);

    if (!currentGroup) {
        return null;
    }

    const group = currentGroup.id;
    const balanced = trialBalance.debit.minor === trialBalance.credit.minor;

    return (
        <>
            <Head title={t('Reports')} />
            <div className="flex flex-1 flex-col gap-8 p-4">
                <Heading
                    title={t('Reports')}
                    description={t(
                        'From the group’s journal, on a cash basis: interest and fines count when they are posted.',
                    )}
                />

                <Form
                    action={index.url(group)}
                    method="get"
                    className="flex flex-wrap items-end gap-3"
                >
                    <div className="grid gap-1">
                        <Label htmlFor="as_of">{t('Balances on')}</Label>
                        <Input
                            id="as_of"
                            name="as_of"
                            type="date"
                            defaultValue={trialBalance.as_of}
                        />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="from">{t('Income from')}</Label>
                        <Input
                            id="from"
                            name="from"
                            type="date"
                            defaultValue={incomeStatement.from}
                        />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="to">{t('to')}</Label>
                        <Input
                            id="to"
                            name="to"
                            type="date"
                            defaultValue={incomeStatement.to}
                        />
                    </div>
                    <Button size="sm">{t('Show')}</Button>
                </Form>

                <section className="space-y-2">
                    <Heading
                        variant="small"
                        title={t('Loan portfolio')}
                        description={t(
                            'Loans: :count, with :outstanding outstanding. PAR30 (on loans more than 30 days overdue): :par%.',
                            {
                                count: loanPortfolio.loans,
                                outstanding:
                                    loanPortfolio.outstanding.formatted,
                                par: (loanPortfolio.par30_bp / 100).toFixed(2),
                            },
                        )}
                    />
                </section>

                {exports.length > 0 && (
                    <section className="space-y-2" aria-live="polite">
                        <Heading
                            variant="small"
                            title={t('My exports')}
                            description={t(
                                'Excel and PDF files are made in the background and kept for 7 days. Only you see yours.',
                            )}
                        />
                        <ul className="divide-y rounded-md border text-sm">
                            {exports.map((e) => (
                                <li
                                    key={e.id}
                                    className="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                                >
                                    <span>
                                        {reportLabel(e.report, t)}
                                        {', '}
                                        {e.as_of ??
                                            t(':from to :to', {
                                                from: e.from ?? '',
                                                to: e.to ?? '',
                                            })}
                                        <span className="ml-2 text-muted-foreground uppercase">
                                            {e.format}
                                        </span>
                                    </span>
                                    {e.status === 'ready' && (
                                        <a
                                            href={downloadExport.url({
                                                group,
                                                export: e.id,
                                            })}
                                            className="underline underline-offset-4"
                                        >
                                            {t('Download')}
                                        </a>
                                    )}
                                    {e.status === 'queued' && (
                                        <span className="text-muted-foreground">
                                            {t('Making the file…')}
                                        </span>
                                    )}
                                    {e.status === 'failed' && (
                                        <span className="text-destructive">
                                            {e.problem}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section className="space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <Heading
                            variant="small"
                            title={t('Income statement, :from to :to', {
                                from: incomeStatement.from,
                                to: incomeStatement.to,
                            })}
                        />
                        <Downloads
                            group={group}
                            report="income-statement"
                            dates={{
                                from: incomeStatement.from,
                                to: incomeStatement.to,
                            }}
                        />
                    </div>
                    <table className="w-full text-sm">
                        <tbody>
                            <Lines rows={incomeStatement.income} />
                            <Total
                                label={t('Total income')}
                                amount={incomeStatement.total_income}
                            />
                            <Lines rows={incomeStatement.expenses} />
                            <Total
                                label={t('Total expenses')}
                                amount={incomeStatement.total_expenses}
                            />
                            <Total
                                label={t('Surplus')}
                                amount={incomeStatement.surplus}
                            />
                        </tbody>
                    </table>
                </section>

                <section className="space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <Heading
                            variant="small"
                            title={t('Balance sheet on :date', {
                                date: balanceSheet.as_of,
                            })}
                        />
                        <Downloads
                            group={group}
                            report="balance-sheet"
                            dates={{ as_of: balanceSheet.as_of }}
                        />
                    </div>
                    <table className="w-full text-sm">
                        <tbody>
                            <Lines rows={balanceSheet.assets} />
                            <Total
                                label={t('Total assets')}
                                amount={balanceSheet.total_assets}
                            />
                            <Lines rows={balanceSheet.liabilities} />
                            <Lines rows={balanceSheet.equity} />
                            <Total
                                label={t('Surplus to date')}
                                amount={balanceSheet.surplus_to_date}
                            />
                            <Total
                                label={t(
                                    'Total liabilities, equity and surplus',
                                )}
                                amount={balanceSheet.total_funding}
                            />
                        </tbody>
                    </table>
                </section>

                <section className="space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <Heading
                            variant="small"
                            title={t('Trial balance on :date', {
                                date: trialBalance.as_of,
                            })}
                        />
                        <span className="flex items-center gap-2">
                            <Badge
                                variant={balanced ? 'default' : 'destructive'}
                            >
                                {balanced ? t('Balanced') : t('Out of balance')}
                            </Badge>
                            <Downloads
                                group={group}
                                report="trial-balance"
                                dates={{ as_of: trialBalance.as_of }}
                            />
                        </span>
                    </div>
                    <table className="w-full text-sm">
                        <thead className="text-left text-muted-foreground">
                            <tr>
                                <th className="py-1.5 font-medium">
                                    {t('Code')}
                                </th>
                                <th className="py-1.5 font-medium">
                                    {t('Account')}
                                </th>
                                <th className="py-1.5 text-right font-medium">
                                    {t('Debit')}
                                </th>
                                <th className="py-1.5 text-right font-medium">
                                    {t('Credit')}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {trialBalance.rows.map((row) => (
                                <tr key={row.code} className="border-t">
                                    <td className="py-1.5 text-muted-foreground">
                                        {row.code}
                                    </td>
                                    <td className="py-1.5">{row.name}</td>
                                    <td className="py-1.5 text-right tabular-nums">
                                        {row.debit.minor !== 0 &&
                                            row.debit.formatted}
                                    </td>
                                    <td className="py-1.5 text-right tabular-nums">
                                        {row.credit.minor !== 0 &&
                                            row.credit.formatted}
                                    </td>
                                </tr>
                            ))}
                            <tr className="border-t font-medium">
                                <td />
                                <td className="py-1.5">{t('Total')}</td>
                                <td className="py-1.5 text-right tabular-nums">
                                    {trialBalance.debit.formatted}
                                </td>
                                <td className="py-1.5 text-right tabular-nums">
                                    {trialBalance.credit.formatted}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </div>
        </>
    );
}

Reports.layout = { groupSection: 'reports' };
