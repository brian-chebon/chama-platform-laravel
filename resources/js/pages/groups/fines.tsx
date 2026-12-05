import { Form, Head, usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import FineController from '@/actions/App/Http/Controllers/Web/Groups/Fines/FineController';
import FinePaymentController from '@/actions/App/Http/Controllers/Web/Groups/Fines/FinePaymentController';
import FineRuleController from '@/actions/App/Http/Controllers/Web/Groups/Fines/FineRuleController';
import FineWaiverController from '@/actions/App/Http/Controllers/Web/Groups/Fines/FineWaiverController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Translate } from '@/hooks/use-trans';
import { useTrans } from '@/hooks/use-trans';
import type { Money } from '@/types';

type Fine = {
    id: string;
    member: { id: string; member_no: string; name: string };
    reason: string;
    amount: Money;
    paid: Money;
    remaining: Money;
    status: 'outstanding' | 'paid' | 'waived';
    charged_on: string;
    rule: { id: string; name: string; type: string } | null;
    waiver: { maker_id: string; maker: string; reason: string } | null;
};

type FineRule = {
    id: string;
    name: string;
    type: 'late_contribution' | 'absence' | 'late_arrival' | 'custom';
    amount: Money | null;
    rate_bp: number | null;
    schedule: { id: string; name: string } | null;
    grace_days: number;
    starts_on: string;
    active: boolean;
};

type Props = {
    fines: Fine[];
    rules: FineRule[];
    myOutstanding: Money;
    members: { id: string; member_no: string; name: string }[];
    schedules: { id: string; name: string }[];
    can: {
        seeAll: boolean;
        charge: boolean;
        pay: boolean;
        manageRules: boolean;
    };
    me: { id: string };
    today: string;
};

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

function statusLabel(status: Fine['status'], t: Translate): string {
    switch (status) {
        case 'outstanding':
            return t('Owed');
        case 'paid':
            return t('Paid');
        case 'waived':
            return t('Waived');
    }
}

function ruleTypeLabel(type: FineRule['type'], t: Translate): string {
    switch (type) {
        case 'late_contribution':
            return t('Late contribution');
        case 'absence':
            return t('Missed meeting');
        case 'late_arrival':
            return t('Late to a meeting');
        case 'custom':
            return t('Custom');
    }
}

function ruleTerms(rule: FineRule, t: Translate): string {
    const amount = rule.amount
        ? rule.amount.formatted
        : t(':percent% of the amount due', {
              percent: (rule.rate_bp ?? 0) / 100,
          });

    return rule.type === 'late_contribution'
        ? t(':amount, :days days after the due date of :schedule', {
              amount,
              days: rule.grace_days,
              schedule: rule.schedule?.name ?? '',
          })
        : amount;
}

export default function Fines({
    fines,
    rules,
    myOutstanding,
    members,
    schedules,
    can,
    me,
    today,
}: Props) {
    const { currentGroup, errors } = usePage<{
        errors: Record<string, string>;
    }>().props;
    const t = useTrans();
    // One key per page load, so a double submit records a payment once.
    const paymentKey = useMemo(
        () =>
            Array.from(crypto.getRandomValues(new Uint8Array(13)))
                .map((b) => b.toString(16).padStart(2, '0'))
                .join(''),
        [fines],
    );

    if (!currentGroup) {
        return null;
    }

    const group = currentGroup.id;

    return (
        <>
            <Head title={t('Fines')} />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <Heading
                    title={t('Fines')}
                    description={t('You owe :amount in fines.', {
                        amount: myOutstanding.formatted,
                    })}
                />
                <InputError message={errors.fines} />

                <section className="space-y-2">
                    <Heading
                        variant="small"
                        title={
                            can.seeAll ? t('Fines still owed') : t('My fines')
                        }
                    />
                    {fines.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('No fines.')}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {fines.map((fine) => (
                                <li key={fine.id} className="space-y-2 p-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span>
                                            {can.seeAll && (
                                                <span className="font-medium">
                                                    {`${fine.member.member_no} ${fine.member.name} · `}
                                                </span>
                                            )}
                                            {fine.reason}
                                            <span className="ml-2 text-muted-foreground">
                                                {fine.charged_on}
                                            </span>
                                        </span>
                                        <span className="flex items-center gap-2 tabular-nums">
                                            {fine.paid.minor > 0 &&
                                                fine.status === 'outstanding' &&
                                                t(':paid of :amount paid', {
                                                    paid: fine.paid.formatted,
                                                    amount: fine.amount
                                                        .formatted,
                                                })}
                                            <span>
                                                {fine.remaining.minor > 0
                                                    ? fine.remaining.formatted
                                                    : fine.amount.formatted}
                                            </span>
                                            <Badge
                                                variant={
                                                    fine.status ===
                                                    'outstanding'
                                                        ? 'destructive'
                                                        : 'secondary'
                                                }
                                            >
                                                {statusLabel(fine.status, t)}
                                            </Badge>
                                        </span>
                                    </div>

                                    {fine.status === 'outstanding' &&
                                        can.pay && (
                                            <Form
                                                {...FinePaymentController.store.form(
                                                    { group, fine: fine.id },
                                                )}
                                                className="flex flex-wrap items-center gap-2"
                                            >
                                                {({ processing }) => (
                                                    <>
                                                        <input
                                                            type="hidden"
                                                            name="idempotency_key"
                                                            value={paymentKey}
                                                        />
                                                        <Input
                                                            name="amount"
                                                            inputMode="decimal"
                                                            required
                                                            defaultValue={
                                                                fine.remaining
                                                                    .minor / 100
                                                            }
                                                            aria-label={t(
                                                                'Amount received',
                                                            )}
                                                            className="w-32"
                                                        />
                                                        <select
                                                            name="method"
                                                            aria-label={t(
                                                                'Paid by',
                                                            )}
                                                            className={`${selectClass} w-32`}
                                                        >
                                                            <option value="cash">
                                                                {t('Cash')}
                                                            </option>
                                                            <option value="mpesa">
                                                                {t('M-Pesa')}
                                                            </option>
                                                        </select>
                                                        <Input
                                                            name="received_on"
                                                            type="date"
                                                            defaultValue={today}
                                                            max={today}
                                                            aria-label={t(
                                                                'Received on',
                                                            )}
                                                            className="w-40"
                                                        />
                                                        <Button
                                                            size="sm"
                                                            disabled={
                                                                processing
                                                            }
                                                        >
                                                            {t(
                                                                'Record payment',
                                                            )}
                                                        </Button>
                                                    </>
                                                )}
                                            </Form>
                                        )}

                                    {fine.status === 'outstanding' &&
                                        can.charge &&
                                        fine.waiver &&
                                        fine.waiver.maker_id !== me.id && (
                                            <Form
                                                {...FineWaiverController.update.form(
                                                    { group, fine: fine.id },
                                                )}
                                                className="flex flex-wrap items-center gap-2"
                                            >
                                                <span className="text-muted-foreground">
                                                    {t(
                                                        ':name asks to waive it: “:reason”',
                                                        {
                                                            name: fine.waiver
                                                                .maker,
                                                            reason: fine.waiver
                                                                .reason,
                                                        },
                                                    )}
                                                </span>
                                                <Button
                                                    size="sm"
                                                    name="approve"
                                                    value="1"
                                                >
                                                    {t('Approve')}
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    name="approve"
                                                    value="0"
                                                >
                                                    {t('Reject')}
                                                </Button>
                                            </Form>
                                        )}
                                    {fine.status === 'outstanding' &&
                                        can.charge &&
                                        fine.waiver?.maker_id === me.id && (
                                            <Badge variant="outline">
                                                {t(
                                                    'Waiting for another official',
                                                )}
                                            </Badge>
                                        )}
                                    {fine.status === 'outstanding' &&
                                        can.charge &&
                                        !fine.waiver &&
                                        fine.paid.minor === 0 && (
                                            <Form
                                                {...FineWaiverController.store.form(
                                                    { group, fine: fine.id },
                                                )}
                                                className="flex flex-wrap items-center gap-2"
                                            >
                                                <Input
                                                    name="reason"
                                                    required
                                                    maxLength={255}
                                                    placeholder={t(
                                                        'Why waive it',
                                                    )}
                                                    aria-label={t(
                                                        'Why waive it',
                                                    )}
                                                    className="max-w-xs"
                                                />
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    {t('Ask to waive')}
                                                </Button>
                                            </Form>
                                        )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {can.charge && (
                    <details className="rounded-xl border p-4">
                        <summary className="cursor-pointer text-sm font-medium">
                            {t('Charge a fine')}
                        </summary>
                        <Form
                            {...FineController.store.form(group)}
                            className="mt-4 grid gap-3 sm:grid-cols-3"
                        >
                            {({ processing, errors: formErrors }) => (
                                <>
                                    <div className="grid gap-1">
                                        <Label htmlFor="fine-member">
                                            {t('Member')}
                                        </Label>
                                        <select
                                            id="fine-member"
                                            name="member_id"
                                            className={selectClass}
                                        >
                                            {members.map((m) => (
                                                <option key={m.id} value={m.id}>
                                                    {`${m.member_no} ${m.name}`}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="grid gap-1">
                                        <Label htmlFor="fine-amount">
                                            {t('Amount (KES)')}
                                        </Label>
                                        <Input
                                            id="fine-amount"
                                            name="amount"
                                            inputMode="decimal"
                                            required
                                        />
                                        <InputError
                                            message={formErrors.amount}
                                        />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label htmlFor="fine-reason">
                                            {t('What for')}
                                        </Label>
                                        <Input
                                            id="fine-reason"
                                            name="reason"
                                            required
                                            maxLength={255}
                                        />
                                    </div>
                                    <Button
                                        disabled={processing}
                                        className="justify-self-start"
                                    >
                                        {t('Charge')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    </details>
                )}

                <section className="space-y-2">
                    <Heading
                        variant="small"
                        title={t('Rules')}
                        description={t(
                            'Late contributions are fined every morning; meeting fines when a meeting is closed.',
                        )}
                    />
                    {rules.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('The group has no fine rules.')}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {rules.map((rule) => (
                                <li
                                    key={rule.id}
                                    className="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                                >
                                    <span>
                                        <span className="font-medium">
                                            {rule.name}
                                        </span>
                                        <span className="ml-2 text-muted-foreground">
                                            {`${ruleTypeLabel(rule.type, t)} · ${ruleTerms(rule, t)}`}
                                        </span>
                                    </span>
                                    <span className="flex items-center gap-2">
                                        <Badge
                                            variant={
                                                rule.active
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {rule.active ? t('On') : t('Off')}
                                        </Badge>
                                        {can.manageRules && (
                                            <Form
                                                {...FineRuleController.update.form(
                                                    { group, rule: rule.id },
                                                )}
                                            >
                                                <input
                                                    type="hidden"
                                                    name="active"
                                                    value={
                                                        rule.active ? '0' : '1'
                                                    }
                                                />
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    {rule.active
                                                        ? t('Switch off')
                                                        : t('Switch on')}
                                                </Button>
                                            </Form>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {can.manageRules && (
                        <details className="rounded-xl border p-4">
                            <summary className="cursor-pointer text-sm font-medium">
                                {t('Add a rule')}
                            </summary>
                            <Form
                                {...FineRuleController.store.form(group)}
                                className="mt-4 grid gap-3 sm:grid-cols-3"
                            >
                                {({ processing }) => (
                                    <>
                                        <div className="grid gap-1">
                                            <Label htmlFor="rule-name">
                                                {t('Name')}
                                            </Label>
                                            <Input
                                                id="rule-name"
                                                name="name"
                                                required
                                                maxLength={80}
                                            />
                                        </div>
                                        <div className="grid gap-1">
                                            <Label htmlFor="rule-type">
                                                {t('For')}
                                            </Label>
                                            <select
                                                id="rule-type"
                                                name="type"
                                                className={selectClass}
                                            >
                                                {(
                                                    [
                                                        'late_contribution',
                                                        'absence',
                                                        'late_arrival',
                                                        'custom',
                                                    ] as const
                                                ).map((type) => (
                                                    <option
                                                        key={type}
                                                        value={type}
                                                    >
                                                        {ruleTypeLabel(type, t)}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <div className="grid gap-1">
                                            <Label htmlFor="rule-schedule">
                                                {t(
                                                    'Schedule (late contributions)',
                                                )}
                                            </Label>
                                            <select
                                                id="rule-schedule"
                                                name="schedule_id"
                                                className={selectClass}
                                            >
                                                <option value="">—</option>
                                                {schedules.map((s) => (
                                                    <option
                                                        key={s.id}
                                                        value={s.id}
                                                    >
                                                        {s.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <div className="grid gap-1">
                                            <Label htmlFor="rule-amount">
                                                {t('Amount (KES)')}
                                            </Label>
                                            <Input
                                                id="rule-amount"
                                                name="amount"
                                                inputMode="decimal"
                                            />
                                        </div>
                                        <div className="grid gap-1">
                                            <Label htmlFor="rule-rate">
                                                {t('Or % of the amount due')}
                                            </Label>
                                            <Input
                                                id="rule-rate"
                                                name="rate_percent"
                                                inputMode="decimal"
                                            />
                                        </div>
                                        <div className="grid gap-1">
                                            <Label htmlFor="rule-grace">
                                                {t('Grace days')}
                                            </Label>
                                            <Input
                                                id="rule-grace"
                                                name="grace_days"
                                                type="number"
                                                min={0}
                                                max={60}
                                                defaultValue={0}
                                            />
                                        </div>
                                        <Button
                                            disabled={processing}
                                            className="justify-self-start"
                                        >
                                            {t('Add')}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </details>
                    )}
                </section>
            </div>
        </>
    );
}

Fines.layout = { groupSection: 'fines' };
