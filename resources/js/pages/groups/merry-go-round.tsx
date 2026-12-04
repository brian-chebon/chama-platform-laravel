import { Form, Head, usePage } from '@inertiajs/react';
import MerryGoRoundController from '@/actions/App/Http/Controllers/Web/Groups/MerryGoRound/MerryGoRoundController';
import MgrPayoutController from '@/actions/App/Http/Controllers/Web/Groups/MerryGoRound/MgrPayoutController';
import MgrSwapController from '@/actions/App/Http/Controllers/Web/Groups/MerryGoRound/MgrSwapController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';
import type { MgrCycle } from '@/types';

type Props = {
    cycles: MgrCycle[];
    payouts: Record<
        string,
        { maker_id: string; maker: string; reason: string }
    >;
    me: { id: string; official: boolean; canStart: boolean };
    swapParties: Record<string, { from: string; to: string }>;
    potSchedules: { id: string; name: string }[];
    members: { id: string; member_no: string; name: string }[];
    today: string;
};

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

export default function MerryGoRound({
    cycles,
    payouts,
    me,
    swapParties,
    potSchedules,
    members,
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
            <Head title={t('Merry-go-round')} />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <Heading
                    title={t('Merry-go-round')}
                    description={t(
                        'Each round one member takes the pot, in order. Swapping needs both members and an official; a payout needs two officials.',
                    )}
                />
                <InputError message={errors.mgr} />

                {cycles.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('No merry-go-round is running.')}
                    </p>
                )}

                {cycles.map((cycle) => {
                    const mine = cycle.slots.find(
                        (s) => s.member.id === me.id && s.status === 'pending',
                    );

                    return (
                        <section key={cycle.id} className="space-y-3">
                            <Heading
                                variant="small"
                                title={cycle.name}
                                description={t(
                                    ':schedule: :amount a round from each member.',
                                    {
                                        schedule: cycle.schedule.name,
                                        amount: cycle.schedule.amount.formatted,
                                    },
                                )}
                            />
                            <ol className="divide-y rounded-xl border text-sm">
                                {cycle.slots.map((slot) => {
                                    const payout = payouts[slot.id];
                                    const isRecipient =
                                        slot.member.id === me.id;
                                    const due =
                                        slot.status === 'pending' &&
                                        slot.payout_on <= today;

                                    return (
                                        <li
                                            key={slot.id}
                                            className="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                                        >
                                            <span>
                                                {`${slot.position}. ${slot.member.member_no} ${slot.member.name}`}
                                                {slot.swapped && (
                                                    <Badge
                                                        variant="outline"
                                                        className="ml-2"
                                                    >
                                                        {t('Swapped')}
                                                    </Badge>
                                                )}
                                            </span>
                                            <span className="flex flex-wrap items-center gap-2">
                                                <span className="text-muted-foreground">
                                                    {slot.payout_on}
                                                </span>
                                                <span className="tabular-nums">
                                                    {slot.amount.formatted}
                                                </span>
                                                <Badge
                                                    variant={
                                                        slot.status ===
                                                        'paid_out'
                                                            ? 'default'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {slot.status === 'paid_out'
                                                        ? t('Paid out')
                                                        : slot.status ===
                                                            'skipped'
                                                          ? t('Skipped')
                                                          : t('Waiting')}
                                                </Badge>
                                            </span>
                                            {me.official &&
                                                due &&
                                                !payout &&
                                                !isRecipient && (
                                                    <Form
                                                        {...MgrPayoutController.store.form(
                                                            {
                                                                group,
                                                                slot: slot.id,
                                                            },
                                                        )}
                                                        className="flex w-full gap-2"
                                                    >
                                                        <Input
                                                            name="reason"
                                                            required
                                                            placeholder={t(
                                                                'Why it is due',
                                                            )}
                                                            aria-label={t(
                                                                'Why it is due',
                                                            )}
                                                        />
                                                        <Button size="sm">
                                                            {t(
                                                                'Ask for the payout',
                                                            )}
                                                        </Button>
                                                    </Form>
                                                )}
                                            {me.official &&
                                                payout &&
                                                payout.maker_id !== me.id &&
                                                !isRecipient && (
                                                    <Form
                                                        {...MgrPayoutController.update.form(
                                                            {
                                                                group,
                                                                slot: slot.id,
                                                            },
                                                        )}
                                                        className="flex w-full flex-wrap gap-2"
                                                    >
                                                        <span className="w-full text-muted-foreground">
                                                            {t(
                                                                ':name asked: “:reason”',
                                                                {
                                                                    name: payout.maker,
                                                                    reason: payout.reason,
                                                                },
                                                            )}
                                                        </span>
                                                        <select
                                                            name="method"
                                                            aria-label={t(
                                                                'Paid by',
                                                            )}
                                                            className={`${selectClass} w-32`}
                                                        >
                                                            <option value="mpesa">
                                                                {t('M-Pesa')}
                                                            </option>
                                                            <option value="cash">
                                                                {t('Cash')}
                                                            </option>
                                                        </select>
                                                        <Input
                                                            name="paid_on"
                                                            type="date"
                                                            defaultValue={today}
                                                            max={today}
                                                            aria-label={t(
                                                                'Paid out on',
                                                            )}
                                                            className="w-40"
                                                        />
                                                        <Button
                                                            size="sm"
                                                            name="approve"
                                                            value="1"
                                                        >
                                                            {t(
                                                                'Approve and pay',
                                                            )}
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
                                        </li>
                                    );
                                })}
                            </ol>

                            {cycle.swaps.map((swap) => {
                                const parties = swapParties[swap.id];
                                const from = cycle.slots.find(
                                    (s) => s.id === swap.from_slot_id,
                                );
                                const to = cycle.slots.find(
                                    (s) => s.id === swap.to_slot_id,
                                );

                                if (!parties || !from || !to) {
                                    return null;
                                }

                                return (
                                    <div
                                        key={swap.id}
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-xl border p-3 text-sm"
                                    >
                                        <span>
                                            {t(
                                                ':from offers to swap places with :to.',
                                                {
                                                    from: from.member.name,
                                                    to: to.member.name,
                                                },
                                            )}
                                        </span>
                                        {swap.status === 'pending' &&
                                            parties.to === me.id && (
                                                <span className="flex gap-2">
                                                    <SwapStep
                                                        group={group}
                                                        swap={swap.id}
                                                        step="accept"
                                                        label={t('Agree')}
                                                    />
                                                    <SwapStep
                                                        group={group}
                                                        swap={swap.id}
                                                        step="decline"
                                                        label={t('Decline')}
                                                    />
                                                </span>
                                            )}
                                        {swap.status === 'accepted' &&
                                            me.official &&
                                            parties.from !== me.id &&
                                            parties.to !== me.id && (
                                                <SwapStep
                                                    group={group}
                                                    swap={swap.id}
                                                    step="confirm"
                                                    label={t(
                                                        'Confirm the swap',
                                                    )}
                                                />
                                            )}
                                        {swap.status === 'accepted' &&
                                            !me.official && (
                                                <Badge variant="outline">
                                                    {t(
                                                        'Waiting for an official',
                                                    )}
                                                </Badge>
                                            )}
                                    </div>
                                );
                            })}

                            {mine && (
                                <Form
                                    {...MgrSwapController.store.form(group)}
                                    className="flex flex-wrap items-end gap-2"
                                >
                                    <input
                                        type="hidden"
                                        name="from_slot_id"
                                        value={mine.id}
                                    />
                                    <div className="grid gap-2">
                                        <Label htmlFor={`swap-${cycle.id}`}>
                                            {t('Offer to swap your place with')}
                                        </Label>
                                        <select
                                            id={`swap-${cycle.id}`}
                                            name="to_slot_id"
                                            className={selectClass}
                                        >
                                            {cycle.slots
                                                .filter(
                                                    (s) =>
                                                        s.id !== mine.id &&
                                                        s.status === 'pending',
                                                )
                                                .map((s) => (
                                                    <option
                                                        key={s.id}
                                                        value={s.id}
                                                    >
                                                        {`${s.position}. ${s.member.name} (${s.payout_on})`}
                                                    </option>
                                                ))}
                                        </select>
                                    </div>
                                    <Button size="sm" variant="outline">
                                        {t('Ask')}
                                    </Button>
                                </Form>
                            )}
                        </section>
                    );
                })}

                {me.canStart && potSchedules.length > 0 && (
                    <details className="max-w-xl rounded-xl border p-4">
                        <summary className="cursor-pointer text-sm font-medium">
                            {t('Start a merry-go-round')}
                        </summary>
                        <Form
                            {...MerryGoRoundController.store.form(group)}
                            className="mt-4 space-y-4"
                        >
                            {({ processing, errors: formErrors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="mgr-name">
                                            {t('Name')}
                                        </Label>
                                        <Input
                                            id="mgr-name"
                                            name="name"
                                            required
                                            defaultValue={`${new Date().getFullYear()}`}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="mgr-schedule">
                                            {t('Pot schedule')}
                                        </Label>
                                        <select
                                            id="mgr-schedule"
                                            name="schedule_id"
                                            className={selectClass}
                                        >
                                            {potSchedules.map((s) => (
                                                <option key={s.id} value={s.id}>
                                                    {s.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="grid grid-cols-2 gap-3">
                                        <div className="grid gap-2">
                                            <Label htmlFor="mgr-order">
                                                {t('Order')}
                                            </Label>
                                            <select
                                                id="mgr-order"
                                                name="order_method"
                                                className={selectClass}
                                            >
                                                <option value="random">
                                                    {t('Random draw')}
                                                </option>
                                                <option value="fixed">
                                                    {t('As listed')}
                                                </option>
                                            </select>
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="mgr-first">
                                                {t('First round from')}
                                            </Label>
                                            <Input
                                                id="mgr-first"
                                                name="first_payout"
                                                type="date"
                                                defaultValue={today}
                                                required
                                            />
                                        </div>
                                    </div>
                                    <fieldset className="space-y-1">
                                        <legend className="text-sm font-medium">
                                            {t('Members')}
                                        </legend>
                                        {members.map((m) => (
                                            <label
                                                key={m.id}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <input
                                                    type="checkbox"
                                                    name="members[]"
                                                    value={m.id}
                                                    defaultChecked
                                                />
                                                {`${m.member_no} ${m.name}`}
                                            </label>
                                        ))}
                                    </fieldset>
                                    <InputError
                                        message={
                                            formErrors.mgr ??
                                            formErrors.members ??
                                            formErrors.name
                                        }
                                    />
                                    <Button disabled={processing}>
                                        {t('Start')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    </details>
                )}
            </div>
        </>
    );
}

function SwapStep({
    group,
    swap,
    step,
    label,
}: {
    group: string;
    swap: string;
    step: 'accept' | 'decline' | 'confirm';
    label: string;
}) {
    return (
        <Form {...MgrSwapController.update.form({ group, swap })}>
            <input type="hidden" name="step" value={step} />
            <Button
                size="sm"
                variant={step === 'decline' ? 'outline' : 'default'}
            >
                {label}
            </Button>
        </Form>
    );
}

MerryGoRound.layout = { groupSection: 'merry-go-round' };
