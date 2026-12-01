import { Form } from '@inertiajs/react';
import { useState } from 'react';
import ContributionScheduleController from '@/actions/App/Http/Controllers/Web/Groups/ContributionScheduleController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

const frequencyLabels: Record<string, string> = {
    weekly: 'Weekly',
    biweekly: 'Every two weeks',
    monthly: 'Monthly',
    per_meeting: 'Every meeting',
};

/**
 * Sets up a contribution schedule (SPEC §6), for the chairperson and the treasurer.
 */
export function NewScheduleForm({
    groupId,
    frequencies,
    today,
}: {
    groupId: string;
    frequencies: string[];
    today: string;
}) {
    const t = useTrans();
    const [frequency, setFrequency] = useState('monthly');
    const weekly = frequency === 'weekly' || frequency === 'biweekly';

    return (
        <Form
            {...ContributionScheduleController.store.form(groupId)}
            options={{ preserveScroll: true }}
            className="space-y-4 rounded-xl border p-4"
            data-test="new-schedule-form"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="schedule-name">{t('Name')}</Label>
                        <Input
                            id="schedule-name"
                            name="name"
                            required
                            minLength={3}
                            maxLength={60}
                            placeholder={t('Monthly savings')}
                        />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="schedule-amount">
                            {t('Amount per period (KES)')}
                        </Label>
                        <Input
                            id="schedule-amount"
                            name="amount"
                            inputMode="decimal"
                            required
                            placeholder="1,000"
                            autoComplete="off"
                        />
                        <InputError message={errors.amount} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="schedule-purpose">
                            {t('What it is for')}
                        </Label>
                        <select
                            id="schedule-purpose"
                            name="purpose"
                            defaultValue="savings"
                            className={selectClass}
                        >
                            <option value="savings">{t('Savings')}</option>
                            <option value="merry_go_round">
                                {t('Merry-go-round')}
                            </option>
                            <option value="welfare">{t('Welfare fund')}</option>
                        </select>
                        <InputError message={errors.purpose} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="schedule-frequency">
                            {t('How often')}
                        </Label>
                        <select
                            id="schedule-frequency"
                            name="frequency"
                            value={frequency}
                            onChange={(event) =>
                                setFrequency(event.target.value)
                            }
                            className={selectClass}
                        >
                            {frequencies.map((f) => (
                                <option key={f} value={f}>
                                    {t(frequencyLabels[f] ?? f)}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.frequency} />
                    </div>
                    {frequency !== 'per_meeting' && (
                        <div className="grid gap-2">
                            <Label htmlFor="schedule-due-day">
                                {weekly
                                    ? t(
                                          'Day of the week it is due (1 = Monday, 7 = Sunday)',
                                      )
                                    : t('Day of the month it is due')}
                            </Label>
                            <Input
                                id="schedule-due-day"
                                name="due_day"
                                type="number"
                                required
                                min={1}
                                max={weekly ? 7 : 31}
                                defaultValue={weekly ? 1 : 5}
                            />
                            <InputError message={errors.due_day} />
                        </div>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="schedule-starts-on">
                            {t('Starts on')}
                        </Label>
                        <Input
                            id="schedule-starts-on"
                            name="starts_on"
                            type="date"
                            required
                            defaultValue={today}
                        />
                        <InputError message={errors.starts_on} />
                    </div>
                    <Button
                        disabled={processing}
                        className="w-full"
                        data-test="create-schedule-button"
                    >
                        {t('Create schedule')}
                    </Button>
                </>
            )}
        </Form>
    );
}
