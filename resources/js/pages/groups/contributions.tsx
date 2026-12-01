import { Form, Head, Link, usePage } from '@inertiajs/react';
import ContributionController from '@/actions/App/Http/Controllers/Web/Groups/ContributionController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NewScheduleForm } from '@/components/new-schedule-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';
import { index } from '@/routes/groups/contributions';
import type { Contribution, Money, Standing } from '@/types';

type Row = {
    member: { id: string; member_no: string; name: string; status: string };
} & Partial<Standing>;

type Props = {
    schedules: { id: string; name: string; amount: Money }[];
    schedule: string | null;
    rows: Row[];
    recent: Contribution[];
    canRecord: boolean;
    canManageSchedules: boolean;
    frequencies: string[];
    idempotencyKey: string;
    today: string;
};

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

export default function Contributions({
    schedules,
    schedule,
    rows,
    recent,
    canRecord,
    idempotencyKey,
    today,
    canManageSchedules,
    frequencies,
}: Props) {
    const { currentGroup } = usePage().props;
    const t = useTrans();
    const current = schedules.find((s) => s.id === schedule);

    if (!currentGroup) {
        return null;
    }

    return (
        <>
            <Head title={t('Contributions')} />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <Heading
                        title={t('Contributions')}
                        description={
                            current
                                ? t(':schedule: :amount a period.', {
                                      schedule: current.name,
                                      amount: current.amount.formatted,
                                  })
                                : t(
                                      'This group has no contribution schedule yet.',
                                  )
                        }
                    />
                    {schedules.length > 1 && (
                        <nav
                            className="flex flex-wrap gap-2"
                            aria-label={t('Schedules')}
                        >
                            {schedules.map((s) => (
                                <Button
                                    key={s.id}
                                    asChild
                                    size="sm"
                                    variant={
                                        s.id === schedule
                                            ? 'default'
                                            : 'outline'
                                    }
                                >
                                    <Link
                                        href={index(currentGroup.id, {
                                            query: { schedule: s.id },
                                        })}
                                        preserveScroll
                                    >
                                        {s.name}
                                    </Link>
                                </Button>
                            ))}
                        </nav>
                    )}
                </div>

                <div className="flex flex-col gap-6 lg:flex-row">
                    <section
                        className="flex-1 space-y-2"
                        aria-label={t('Where each member stands')}
                    >
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">
                                            {t('No.')}
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            {t('Member')}
                                        </th>
                                        <th className="px-3 py-2 text-right font-medium">
                                            {t('Expected')}
                                        </th>
                                        <th className="px-3 py-2 text-right font-medium">
                                            {t('Paid')}
                                        </th>
                                        <th className="px-3 py-2 text-right font-medium">
                                            {t('Arrears')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row) => (
                                        <tr
                                            key={row.member.id}
                                            className="border-t"
                                        >
                                            <td className="px-3 py-2 tabular-nums">
                                                {row.member.member_no}
                                            </td>
                                            <td className="px-3 py-2">
                                                {row.member.name}
                                                {row.member.status ===
                                                    'suspended' && (
                                                    <Badge
                                                        variant="destructive"
                                                        className="ml-2"
                                                    >
                                                        {t('suspended')}
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {row.expected?.formatted ?? '—'}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {row.paid?.formatted ?? '—'}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {row.arrears &&
                                                row.arrears.minor > 0 ? (
                                                    <span className="text-destructive">
                                                        {row.arrears.formatted}
                                                    </span>
                                                ) : row.advance &&
                                                  row.advance.minor > 0 ? (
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
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <Heading variant="small" title={t('Latest payments')} />
                        {recent.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('No payments recorded yet.')}
                            </p>
                        ) : (
                            <ul className="divide-y rounded-xl border text-sm">
                                {recent.map((c) => (
                                    <li
                                        key={c.id}
                                        className="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                                    >
                                        <span>{`${c.received_on} · ${c.member.member_no} ${c.member.name}`}</span>
                                        <span className="flex items-center gap-2">
                                            <Badge variant="outline">
                                                {t(
                                                    c.method === 'mpesa'
                                                        ? 'M-Pesa'
                                                        : 'Cash',
                                                )}
                                            </Badge>
                                            <span
                                                className={
                                                    c.voided
                                                        ? 'text-muted-foreground line-through'
                                                        : 'tabular-nums'
                                                }
                                            >
                                                {c.amount.formatted}
                                            </span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    {canManageSchedules && (
                        <aside className="w-full space-y-4 lg:order-last lg:w-80">
                            {schedules.length === 0 ? (
                                <>
                                    <Heading
                                        variant="small"
                                        title={t(
                                            'Set up a contribution schedule',
                                        )}
                                        description={t(
                                            'How much each member pays, how often, and from when. Arrears are counted from the start date.',
                                        )}
                                    />
                                    <NewScheduleForm
                                        groupId={currentGroup.id}
                                        frequencies={frequencies}
                                        today={today}
                                    />
                                </>
                            ) : (
                                <details className="rounded-xl border p-4">
                                    <summary className="cursor-pointer text-sm font-medium">
                                        {t('Add a schedule')}
                                    </summary>
                                    <div className="mt-4">
                                        <NewScheduleForm
                                            groupId={currentGroup.id}
                                            frequencies={frequencies}
                                            today={today}
                                        />
                                    </div>
                                </details>
                            )}
                        </aside>
                    )}

                    {canRecord && current && (
                        <aside className="w-full space-y-4 lg:w-80">
                            <Heading
                                variant="small"
                                title={t('Record cash')}
                                description={t(
                                    'Cash taken at a meeting. It is posted to the ledger straight away.',
                                )}
                            />
                            <Form
                                {...ContributionController.store.form(
                                    currentGroup.id,
                                )}
                                options={{ preserveScroll: true }}
                                resetOnSuccess={['amount']}
                                className="space-y-4 rounded-xl border p-4"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="schedule_id"
                                            value={current.id}
                                        />
                                        <input
                                            type="hidden"
                                            name="idempotency_key"
                                            value={idempotencyKey}
                                        />
                                        <div className="grid gap-2">
                                            <Label htmlFor="member_id">
                                                {t('Member')}
                                            </Label>
                                            <select
                                                id="member_id"
                                                name="member_id"
                                                required
                                                className={selectClass}
                                            >
                                                {rows.map((row) => (
                                                    <option
                                                        key={row.member.id}
                                                        value={row.member.id}
                                                    >
                                                        {`${row.member.member_no} ${row.member.name}`}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError
                                                message={errors.member_id}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="amount">
                                                {t('Amount (KES)')}
                                            </Label>
                                            <Input
                                                id="amount"
                                                name="amount"
                                                inputMode="decimal"
                                                required
                                                placeholder="1,000"
                                                autoComplete="off"
                                            />
                                            <InputError
                                                message={errors.amount}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="received_on">
                                                {t('Received on')}
                                            </Label>
                                            <Input
                                                id="received_on"
                                                name="received_on"
                                                type="date"
                                                required
                                                max={today}
                                                defaultValue={today}
                                            />
                                            <InputError
                                                message={errors.received_on}
                                            />
                                        </div>
                                        <Button
                                            disabled={processing}
                                            data-test="record-cash-button"
                                            className="w-full"
                                        >
                                            {t('Record payment')}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </aside>
                    )}
                </div>
            </div>
        </>
    );
}

Contributions.layout = { groupSection: 'contributions' };
