import { Form, Head, Link, usePage } from '@inertiajs/react';
import LoanController from '@/actions/App/Http/Controllers/Web/Groups/Loans/LoanController';
import LoanProductController from '@/actions/App/Http/Controllers/Web/Groups/Loans/LoanProductController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import {
    multiple,
    percent,
    statusLabel,
    statusVariant,
} from '@/components/loans/loan-labels';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';
import { index, show } from '@/routes/groups/loans';
import type { Loan, LoanProduct, LoanStatus, Money } from '@/types';

type Props = {
    loans: Loan[];
    status: LoanStatus | null;
    statuses: LoanStatus[];
    products: (LoanProduct & { my_limit: Money | null })[];
    members: { id: string; member_no: string; name: string }[];
    me: string;
    freeSavings: Money;
    waitingForMe: number;
    canApply: boolean;
    canApplyForOthers: boolean;
    canManageProducts: boolean;
};

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

const filters: (LoanStatus | null)[] = [
    null,
    'draft',
    'submitted',
    'approved',
    'active',
    'repaid',
];

export default function Loans({
    loans,
    status,
    products,
    members,
    me,
    freeSavings,
    waitingForMe,
    canApply,
    canApplyForOthers,
    canManageProducts,
}: Props) {
    const { currentGroup } = usePage().props;
    const t = useTrans();
    const offered = products.filter((p) => p.active);

    if (!currentGroup) {
        return null;
    }

    return (
        <>
            <Head title={t('Loans')} />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <Heading
                    title={t('Loans')}
                    description={t(
                        'Your free savings are :amount. Pledges you give as a guarantor lock part of them until the loan is repaid.',
                        { amount: freeSavings.formatted },
                    )}
                />

                {waitingForMe > 0 && (
                    <p
                        role="status"
                        className="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm dark:border-amber-800 dark:bg-amber-950"
                    >
                        {t(':count loan(s) are waiting for you.', {
                            count: waitingForMe,
                        })}
                    </p>
                )}

                <div className="flex flex-col gap-6 lg:flex-row">
                    <section className="min-w-0 flex-1 space-y-3">
                        <nav
                            className="flex flex-wrap gap-2"
                            aria-label={t('Filter loans')}
                        >
                            {filters.map((f) => (
                                <Button
                                    key={f ?? 'all'}
                                    asChild
                                    size="sm"
                                    variant={
                                        f === status ? 'default' : 'outline'
                                    }
                                >
                                    <Link
                                        href={index(currentGroup.id, {
                                            query: f ? { status: f } : {},
                                        })}
                                        preserveScroll
                                    >
                                        {f ? statusLabel(f, t) : t('All')}
                                    </Link>
                                </Button>
                            ))}
                        </nav>

                        {loans.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('No loans here yet.')}
                            </p>
                        ) : (
                            <ul className="divide-y rounded-xl border text-sm">
                                {loans.map((loan) => {
                                    const pledge = loan.guarantors.find(
                                        (g) => g.member.id === me,
                                    );

                                    return (
                                        <li key={loan.id}>
                                            <Link
                                                href={show({
                                                    group: currentGroup.id,
                                                    loan: loan.id,
                                                })}
                                                className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 hover:bg-muted/50"
                                            >
                                                <span>
                                                    {`${loan.member.member_no} ${loan.member.name} · ${loan.product.name}`}
                                                    {pledge && (
                                                        <span className="ml-2 text-muted-foreground">
                                                            {t(
                                                                'You guarantee :amount',
                                                                {
                                                                    amount: pledge
                                                                        .amount
                                                                        .formatted,
                                                                },
                                                            )}
                                                        </span>
                                                    )}
                                                </span>
                                                <span className="flex items-center gap-2">
                                                    <Badge
                                                        variant={statusVariant(
                                                            loan.status,
                                                        )}
                                                    >
                                                        {statusLabel(
                                                            loan.status,
                                                            t,
                                                        )}
                                                    </Badge>
                                                    <span className="tabular-nums">
                                                        {
                                                            loan.principal
                                                                .formatted
                                                        }
                                                    </span>
                                                </span>
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}

                        <Heading variant="small" title={t('Loan products')} />
                        {products.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('This group offers no loans yet.')}
                            </p>
                        ) : (
                            <ul className="grid gap-3 sm:grid-cols-2">
                                {products.map((p) => (
                                    <li
                                        key={p.id}
                                        className="space-y-1 rounded-xl border p-3 text-sm"
                                    >
                                        <p className="flex items-center justify-between font-medium">
                                            {p.name}
                                            {!p.active && (
                                                <Badge variant="outline">
                                                    {t('Not offered')}
                                                </Badge>
                                            )}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {t(
                                                ':rate a month (:method), over :months months, up to :multiple your free savings.',
                                                {
                                                    rate: percent(p.rate_bp),
                                                    method:
                                                        p.interest_method ===
                                                        'flat'
                                                            ? t('flat')
                                                            : t(
                                                                  'reducing balance',
                                                              ),
                                                    months: p.term_months,
                                                    multiple: multiple(
                                                        p.savings_multiple_bp,
                                                    ),
                                                },
                                            )}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {t(
                                                'Fee :fee. :guarantors guarantor(s). Late penalty :penalty after :grace days.',
                                                {
                                                    fee: p.fee.amount
                                                        ? p.fee.amount.formatted
                                                        : p.fee.rate_bp
                                                          ? percent(
                                                                p.fee.rate_bp,
                                                            )
                                                          : t('none'),
                                                    guarantors:
                                                        p.guarantors_required,
                                                    penalty: percent(
                                                        p.penalty_bp,
                                                    ),
                                                    grace: p.grace_days,
                                                },
                                            )}
                                        </p>
                                        {p.active && (
                                            <p>
                                                {p.my_limit
                                                    ? t(
                                                          'You can borrow up to :amount.',
                                                          {
                                                              amount: p.my_limit
                                                                  .formatted,
                                                          },
                                                      )
                                                    : t(
                                                          "You can't borrow more on this product now.",
                                                      )}
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <aside className="w-full space-y-6 lg:w-96">
                        {canApply && offered.length > 0 && (
                            <section className="space-y-3">
                                <Heading
                                    variant="small"
                                    title={t('Apply for a loan')}
                                    description={t(
                                        'It is saved as a draft. Your guarantors answer, then you submit it for two officials to decide.',
                                    )}
                                />
                                <Form
                                    {...LoanController.store.form(
                                        currentGroup.id,
                                    )}
                                    className="space-y-4 rounded-xl border p-4"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="product_id">
                                                    {t('Loan product')}
                                                </Label>
                                                <select
                                                    id="product_id"
                                                    name="product_id"
                                                    required
                                                    className={selectClass}
                                                >
                                                    {offered.map((p) => (
                                                        <option
                                                            key={p.id}
                                                            value={p.id}
                                                        >
                                                            {p.name}
                                                        </option>
                                                    ))}
                                                </select>
                                                <InputError
                                                    message={errors.product_id}
                                                />
                                            </div>
                                            {canApplyForOthers && (
                                                <div className="grid gap-2">
                                                    <Label htmlFor="member_id">
                                                        {t('Borrower')}
                                                    </Label>
                                                    <select
                                                        id="member_id"
                                                        name="member_id"
                                                        defaultValue={me}
                                                        className={selectClass}
                                                    >
                                                        {members.map((m) => (
                                                            <option
                                                                key={m.id}
                                                                value={m.id}
                                                            >
                                                                {`${m.member_no} ${m.name}`}
                                                            </option>
                                                        ))}
                                                    </select>
                                                    <InputError
                                                        message={
                                                            errors.member_id
                                                        }
                                                    />
                                                </div>
                                            )}
                                            <div className="grid gap-2">
                                                <Label htmlFor="amount">
                                                    {t('Amount (KES)')}
                                                </Label>
                                                <Input
                                                    id="amount"
                                                    name="amount"
                                                    inputMode="decimal"
                                                    required
                                                    placeholder="30,000"
                                                    autoComplete="off"
                                                />
                                                <InputError
                                                    message={errors.amount}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="purpose">
                                                    {t('What is it for?')}
                                                </Label>
                                                <Input
                                                    id="purpose"
                                                    name="purpose"
                                                    maxLength={200}
                                                />
                                            </div>
                                            <fieldset className="space-y-2">
                                                <legend className="text-sm font-medium">
                                                    {t('Guarantors')}
                                                </legend>
                                                {[0, 1].map((i) => (
                                                    <div
                                                        key={i}
                                                        className="flex gap-2"
                                                    >
                                                        <select
                                                            name={`guarantors[${i}][member_id]`}
                                                            aria-label={t(
                                                                'Guarantor :n',
                                                                { n: i + 1 },
                                                            )}
                                                            defaultValue=""
                                                            className={
                                                                selectClass
                                                            }
                                                        >
                                                            <option value="">
                                                                {t('None')}
                                                            </option>
                                                            {members
                                                                .filter(
                                                                    (m) =>
                                                                        m.id !==
                                                                        me,
                                                                )
                                                                .map((m) => (
                                                                    <option
                                                                        key={
                                                                            m.id
                                                                        }
                                                                        value={
                                                                            m.id
                                                                        }
                                                                    >
                                                                        {`${m.member_no} ${m.name}`}
                                                                    </option>
                                                                ))}
                                                        </select>
                                                        <Input
                                                            name={`guarantors[${i}][amount]`}
                                                            aria-label={t(
                                                                'Pledge :n (KES)',
                                                                { n: i + 1 },
                                                            )}
                                                            inputMode="decimal"
                                                            placeholder="10,000"
                                                            className="w-32"
                                                        />
                                                    </div>
                                                ))}
                                                <InputError
                                                    message={
                                                        errors[
                                                            'guarantors.0.member_id'
                                                        ] ??
                                                        errors[
                                                            'guarantors.0.amount'
                                                        ] ??
                                                        errors[
                                                            'guarantors.1.amount'
                                                        ]
                                                    }
                                                />
                                            </fieldset>
                                            <InputError message={errors.loan} />
                                            <Button
                                                disabled={processing}
                                                data-test="apply-loan-button"
                                                className="w-full"
                                            >
                                                {t('Save the application')}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </section>
                        )}

                        {canManageProducts && (
                            <details className="rounded-xl border p-4">
                                <summary className="cursor-pointer text-sm font-medium">
                                    {t('Add a loan product')}
                                </summary>
                                <Form
                                    {...LoanProductController.store.form(
                                        currentGroup.id,
                                    )}
                                    resetOnSuccess
                                    className="mt-4 grid grid-cols-2 gap-3"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <div className="col-span-2 grid gap-2">
                                                <Label htmlFor="name">
                                                    {t('Name')}
                                                </Label>
                                                <Input
                                                    id="name"
                                                    name="name"
                                                    required
                                                    placeholder={t(
                                                        'Development',
                                                    )}
                                                />
                                            </div>
                                            <div className="col-span-2 grid gap-2">
                                                <Label htmlFor="interest_method">
                                                    {t('Interest')}
                                                </Label>
                                                <select
                                                    id="interest_method"
                                                    name="interest_method"
                                                    className={selectClass}
                                                >
                                                    <option value="reducing">
                                                        {t('reducing balance')}
                                                    </option>
                                                    <option value="flat">
                                                        {t('flat')}
                                                    </option>
                                                </select>
                                            </div>
                                            <NumberField
                                                name="rate_percent"
                                                label={t('% a month')}
                                                value="1"
                                            />
                                            <NumberField
                                                name="term_months"
                                                label={t('Months')}
                                                value="12"
                                            />
                                            <NumberField
                                                name="savings_multiple"
                                                label={t('× savings')}
                                                value="3"
                                            />
                                            <NumberField
                                                name="guarantors_required"
                                                label={t('Guarantors')}
                                                value="2"
                                            />
                                            <div className="col-span-2 grid gap-2">
                                                <Label htmlFor="fee_type">
                                                    {t('Processing fee')}
                                                </Label>
                                                <select
                                                    id="fee_type"
                                                    name="fee_type"
                                                    className={selectClass}
                                                >
                                                    <option value="percent">
                                                        {t('% of the loan')}
                                                    </option>
                                                    <option value="fixed">
                                                        {t('Fixed (KES)')}
                                                    </option>
                                                    <option value="none">
                                                        {t('none')}
                                                    </option>
                                                </select>
                                            </div>
                                            <NumberField
                                                name="fee_percent"
                                                label={t('Fee %')}
                                                value="1"
                                            />
                                            <NumberField
                                                name="fee_amount"
                                                label={t('Fee (KES)')}
                                                value=""
                                            />
                                            <NumberField
                                                name="penalty_percent"
                                                label={t('Late penalty %')}
                                                value="10"
                                            />
                                            <NumberField
                                                name="grace_days"
                                                label={t('Grace days')}
                                                value="5"
                                            />
                                            <NumberField
                                                name="min_membership_months"
                                                label={t('Months a member')}
                                                value="6"
                                            />
                                            <div className="col-span-2">
                                                <InputError
                                                    message={
                                                        errors.product ??
                                                        errors.name ??
                                                        errors.rate_percent ??
                                                        errors.fee_amount ??
                                                        errors.fee_percent
                                                    }
                                                />
                                            </div>
                                            <Button
                                                disabled={processing}
                                                className="col-span-2"
                                            >
                                                {t('Save the product')}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </details>
                        )}
                    </aside>
                </div>
            </div>
        </>
    );
}

function NumberField({
    name,
    label,
    value,
}: {
    name: string;
    label: string;
    value: string;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={name}>{label}</Label>
            <Input
                id={name}
                name={name}
                inputMode="decimal"
                defaultValue={value}
                autoComplete="off"
            />
        </div>
    );
}

Loans.layout = { groupSection: 'loans' };
